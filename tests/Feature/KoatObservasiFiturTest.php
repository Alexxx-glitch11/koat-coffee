<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Menu;
use App\Models\Shift;
use App\Services\AntreanService;
use App\Services\PesananService;
use Database\Seeders\KoatMenuSeeder;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class KoatObservasiFiturTest extends TestCase
{
    private function buatStaf(string $kodeJabatan, array $atribut = []): Karyawan
    {
        $jabatan = Jabatan::where('kode', $kodeJabatan)->firstOrFail();

        $k = new Karyawan();
        $k->fill([
            'nama' => $atribut['nama'] ?? ucfirst($kodeJabatan).' Uji',
            'email' => $atribut['email'] ?? $kodeJabatan.'-'.uniqid().'@koat.test',
            'password' => 'password',
        ]);
        $k->forceFill([
            'jabatan_id' => $jabatan->id,
            'pin_hash' => Hash::make('1234'),
            'is_active' => true,
            'bisa_kasir' => $atribut['bisa_kasir'] ?? false,
            'bisa_bar' => $atribut['bisa_bar'] ?? false,
        ])->save();

        return $k->refresh();
    }

    public function test_kasir_menyimpan_nama_pembeli_catatan_dan_menampilkan_struk_serta_tiket_dapur(): void
    {
        $this->seed(ReferensiSeeder::class);
        $kasir = $this->buatStaf(Jabatan::KODE_KASIR, ['nama' => 'Kasir Budi']);

        $minuman = Menu::create([
            'nama' => 'Koat OG (R)',
            'kategori' => 'Coffee Milk',
            'stasiun' => Menu::STASIUN_BAR,
            'harga' => 22000,
            'tersedia' => true,
        ]);
        $makanan = Menu::create([
            'nama' => 'Spicy Chicken Noodle',
            'kategori' => 'Noodle',
            'stasiun' => Menu::STASIUN_KITCHEN,
            'harga' => 20000,
            'tersedia' => true,
        ]);

        $respons = $this->actingAs($kasir)->post(route('kasir.simpan'), [
            'nama_pembeli' => 'Pelanggan Ani',
            'nomor_meja' => 7,
            'items' => [
                $minuman->id => ['menu_id' => $minuman->id, 'jumlah' => 1, 'catatan' => 'Less Sugar'],
                $makanan->id => ['menu_id' => $makanan->id, 'jumlah' => 2, 'catatan' => 'Level 3'],
            ],
        ]);

        $respons->assertRedirect(route('kasir.index'));
        $this->assertDatabaseHas('pesanan', [
            'kasir_id' => $kasir->id,
            'nama_pembeli' => 'Pelanggan Ani',
            'nomor_meja' => 7,
        ]);

        $pesananId = session('pesanan_terakhir_id');
        $this->assertNotNull($pesananId);

        $this->actingAs($kasir)
            ->get(route('kasir.struk', $pesananId))
            ->assertOk()
            ->assertSee('Kasir Budi')
            ->assertSee('Pelanggan Ani')
            ->assertSee('Koat OG (R)')
            ->assertSee('Less Sugar')
            ->assertSee('Spicy Chicken Noodle')
            ->assertSee('Level 3');

        $this->actingAs($kasir)
            ->get(route('kasir.struk', ['pesanan' => $pesananId, 'bagian' => 'dapur']))
            ->assertOk()
            ->assertSee('Spicy Chicken Noodle')
            ->assertSee('Level 3')
            ->assertDontSee('Koat OG (R)');
    }

    public function test_pesanan_khusus_kitchen_tidak_masuk_antrean_bar_dan_tampil_di_layar_kitchen(): void
    {
        $this->seed(ReferensiSeeder::class);
        $kasir = $this->buatStaf(Jabatan::KODE_KASIR);

        $makanan = Menu::create([
            'nama' => 'Ayam Geprek Sambal Koat',
            'kategori' => 'Main Course',
            'stasiun' => Menu::STASIUN_KITCHEN,
            'harga' => 27000,
            'tersedia' => true,
        ]);

        $pesanan = app(PesananService::class)->buatDariKasir(
            $kasir,
            [['menu_id' => $makanan->id, 'jumlah' => 1, 'catatan' => 'Sambal pisah']],
            3,
            'Rina'
        );

        $this->get(route('antrean.index'))
            ->assertOk()
            ->assertDontSee($pesanan->kode);

        $this->get(route('kitchen.index'))
            ->assertOk()
            ->assertSee($pesanan->kode)
            ->assertSee('Rina')
            ->assertSee('Ayam Geprek Sambal Koat');
    }

    public function test_staf_rolling_kasir_bisa_bar_dan_barista_bisa_kasir(): void
    {
        $this->seed(ReferensiSeeder::class);
        $this->seed(KoatMenuSeeder::class);

        $kasirRolling = $this->buatStaf(Jabatan::KODE_KASIR, ['nama' => 'Kasir Rolling', 'bisa_bar' => true]);
        $baristaRolling = $this->buatStaf(Jabatan::KODE_BARISTA, ['nama' => 'Barista Rolling', 'bisa_kasir' => true]);

        $shift = Shift::firstOrFail();
        $jadwal = JadwalKerja::create([
            'karyawan_id' => $kasirRolling->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
            'status' => JadwalKerja::STATUS_HADIR,
        ]);
        Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $kasirRolling->id,
            'waktu_masuk' => now(),
        ]);

        // Barista dengan flag bisa_kasir boleh buka kasir dan simpan pesanan.
        $this->actingAs($baristaRolling)->get(route('kasir.index'))->assertOk();
        $menuBar = Menu::where('stasiun', Menu::STASIUN_BAR)->firstOrFail();
        $pesanan = app(PesananService::class)->buatDariKasir(
            $baristaRolling,
            [['menu_id' => $menuBar->id, 'jumlah' => 1]],
            null,
            'Dian'
        );

        // Kasir dengan flag bisa_bar muncul di antrean dan bisa mengklaim pesanan Bar.
        $antrean = app(AntreanService::class);
        $this->assertTrue($antrean->baristaYangBolehKlaim()->contains('id', $kasirRolling->id));

        $pengerjaan = $antrean->klaimBerikutnya($kasirRolling, '1234');
        $this->assertSame($pesanan->id, $pengerjaan->pesanan_id);
        $this->assertSame($kasirRolling->id, $pengerjaan->barista_id);
    }

    public function test_auto_split_batch_memecah_pesanan_10_item_ke_3_barista_secara_paralel_dan_adil_di_c1(): void
    {
        $this->seed(ReferensiSeeder::class);
        config()->set('koat.antrean.maks_item_per_batch', 4);
        config()->set('koat.penilaian.min_item', 1);

        $kasir = $this->buatStaf(Jabatan::KODE_KASIR);
        $b1 = $this->buatStaf(Jabatan::KODE_BARISTA, ['nama' => 'Barista Satu']);
        $b2 = $this->buatStaf(Jabatan::KODE_BARISTA, ['nama' => 'Barista Dua']);
        $b3 = $this->buatStaf(Jabatan::KODE_BARISTA, ['nama' => 'Barista Tiga']);

        $shift = Shift::firstOrFail();
        foreach ([$b1, $b2, $b3] as $b) {
            $jadwal = JadwalKerja::create([
                'karyawan_id' => $b->id,
                'shift_id' => $shift->id,
                'tanggal' => now()->toDateString(),
                'status' => JadwalKerja::STATUS_HADIR,
            ]);
            Absensi::create([
                'jadwal_kerja_id' => $jadwal->id,
                'karyawan_id' => $b->id,
                'waktu_masuk' => now(),
            ]);
        }

        $kopi = Menu::create([
            'nama' => 'Koat OG (R)',
            'kategori' => 'Coffee Milk',
            'stasiun' => Menu::STASIUN_BAR,
            'harga' => 22000,
            'tersedia' => true,
        ]);

        // 1 pesanan berisi 10 minuman -> otomatis 3 batch (4 + 4 + 2)
        $pesanan = app(PesananService::class)->buatDariKasir(
            $kasir,
            [['menu_id' => $kopi->id, 'jumlah' => 10]],
            null,
            'Rombongan'
        );

        $this->assertSame(3, $pesanan->total_batch);

        $antrean = app(AntreanService::class);
        $p1 = $antrean->klaimBerikutnya($b1, '1234');
        $p2 = $antrean->klaimBerikutnya($b2, '1234');
        $p3 = $antrean->klaimBerikutnya($b3, '1234');

        $this->assertSame(1, $p1->batch_ke);
        $this->assertSame(4, $p1->jumlah_item_batch);
        $this->assertSame(2, $p2->batch_ke);
        $this->assertSame(4, $p2->jumlah_item_batch);
        $this->assertSame(3, $p3->batch_ke);
        $this->assertSame(2, $p3->jumlah_item_batch);

        // Selesaikan batch 1 (240 detik -> 60 dtk/item) dan batch 2 (200 detik -> 50 dtk/item)
        $this->travel(240)->seconds();
        $antrean->selesai($b1, $p1);
        $this->assertSame(\App\Models\Pesanan::STATUS_DIPROSES, $pesanan->fresh()->status);

        $antrean->selesai($b2, $p2);
        $this->assertSame(\App\Models\Pesanan::STATUS_DIPROSES, $pesanan->fresh()->status);

        // Selesaikan batch 3 (240 detik untuk 2 item -> 120 dtk/item) -> pesanan baru selesai
        $antrean->selesai($b3, $p3);
        $this->assertSame(\App\Models\Pesanan::STATUS_SELESAI, $pesanan->fresh()->status);

        $jabatanBarista = Jabatan::where('kode', Jabatan::KODE_BARISTA)->firstOrFail();
        $metrik = app(\App\Services\MetrikService::class);
        $c1B1 = $metrik->hitung($b1->id, $jabatanBarista, now()->startOfDay(), now()->endOfDay())['C1'];
        $c1B3 = $metrik->hitung($b3->id, $jabatanBarista, now()->startOfDay(), now()->endOfDay())['C1'];

        $this->assertSame(4, $c1B1['sampel']);
        $this->assertEquals(60.0, $c1B1['nilai']);
        $this->assertSame(2, $c1B3['sampel']);
        $this->assertEquals(120.0, $c1B3['nilai']);
    }
}
