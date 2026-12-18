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
        $this->freezeTime();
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
        $this->assertSame(3, $p2->jumlah_item_batch);
        $this->assertSame(3, $p3->batch_ke);
        $this->assertSame(3, $p3->jumlah_item_batch);

        // Selesaikan batch 1 (240 detik -> 60 dtk/item) dan batch 2 (210 detik -> 70 dtk/item)
        $this->travel(240)->seconds();
        $antrean->selesai($b1, $p1);
        $this->assertSame(\App\Models\Pesanan::STATUS_DIPROSES, $pesanan->fresh()->status);

        $antrean->selesai($b2, $p2);
        $this->assertSame(\App\Models\Pesanan::STATUS_DIPROSES, $pesanan->fresh()->status);

        // Selesaikan batch 3 (240 detik untuk 3 item -> 80 dtk/item) -> pesanan baru selesai
        $antrean->selesai($b3, $p3);
        $this->assertSame(\App\Models\Pesanan::STATUS_SELESAI, $pesanan->fresh()->status);

        $jabatanBarista = Jabatan::where('kode', Jabatan::KODE_BARISTA)->firstOrFail();
        $metrik = app(\App\Services\MetrikService::class);
        $c1B1 = $metrik->hitung($b1->id, $jabatanBarista, now()->startOfDay(), now()->endOfDay())['C1'];
        $c1B3 = $metrik->hitung($b3->id, $jabatanBarista, now()->startOfDay(), now()->endOfDay())['C1'];

        $this->assertSame(4, $c1B1['sampel']);
        $this->assertEquals(60.0, $c1B1['nilai']);
        $this->assertSame(3, $c1B3['sampel']);
        $this->assertEquals(80.0, $c1B3['nilai']);
    }

    public function test_split_batch_memecah_item_bar_secara_merata_dan_menampilkan_rincian_per_batch_di_antrean(): void
    {
        $this->seed(ReferensiSeeder::class);
        config()->set('koat.antrean.maks_item_per_batch', 4);

        $kasir = $this->buatStaf(Jabatan::KODE_KASIR);
        $b1 = $this->buatStaf(Jabatan::KODE_BARISTA, ['nama' => 'Barista Satu']);
        $b2 = $this->buatStaf(Jabatan::KODE_BARISTA, ['nama' => 'Barista Dua']);

        $shift = Shift::firstOrFail();
        foreach ([$b1, $b2] as $b) {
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

        $butterscotch = Menu::create([
            'nama' => 'Butterscotch (L)',
            'kategori' => 'Signature',
            'stasiun' => Menu::STASIUN_BAR,
            'harga' => 28000,
            'tersedia' => true,
        ]);

        // Kasus 1: 6 Butterscotch -> Batch 1 = 3 Butterscotch, Batch 2 = 3 Butterscotch
        $pesananTunggal = app(PesananService::class)->buatDariKasir(
            $kasir,
            [['menu_id' => $butterscotch->id, 'jumlah' => 6]],
            5,
            'Tamu Satu'
        );

        $this->assertSame(2, $pesananTunggal->total_batch);
        $this->assertSame([['nama' => 'Butterscotch (L)', 'jumlah' => 3, 'catatan' => null]], $pesananTunggal->rincianItemUntukBatch(1));
        $this->assertSame([['nama' => 'Butterscotch (L)', 'jumlah' => 3, 'catatan' => null]], $pesananTunggal->rincianItemUntukBatch(2));

        $antrean = app(AntreanService::class);
        $p1 = $antrean->klaimBerikutnya($b1, '1234');
        $p2 = $antrean->klaimBerikutnya($b2, '1234');

        $this->assertSame(3, $p1->jumlah_item_batch);
        $this->assertSame(3, $p2->jumlah_item_batch);

        $htmlAntrean = $this->get(route('antrean.index'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($htmlAntrean, 'Butterscotch (L)'));
        $this->assertStringNotContainsString('6 &times;', $htmlAntrean);

        // Selesaikan dulu sebelum uji kasus campuran
        $antrean->selesai($b1, $p1);
        $antrean->selesai($b2, $p2);

        // Kasus 2: 3 Butterscotch + 2 Coconut + 1 Kalpa + 1 Kitchen -> Batch 1 hanya 3 Butterscotch, Batch 2 hanya 2 Coconut & 1 Kalpa
        $coconut = Menu::create([
            'nama' => 'Coconut (R)',
            'kategori' => 'Signature',
            'stasiun' => Menu::STASIUN_BAR,
            'harga' => 24000,
            'tersedia' => true,
        ]);
        $kalpa = Menu::create([
            'nama' => 'Kalpa (L)',
            'kategori' => 'Signature',
            'stasiun' => Menu::STASIUN_BAR,
            'harga' => 26000,
            'tersedia' => true,
        ]);
        $makanan = Menu::create([
            'nama' => 'Chicken Ricebowl',
            'kategori' => 'Main Course',
            'stasiun' => Menu::STASIUN_KITCHEN,
            'harga' => 29000,
            'tersedia' => true,
        ]);

        $pesananCampur = app(PesananService::class)->buatDariKasir(
            $kasir,
            [
                ['menu_id' => $butterscotch->id, 'jumlah' => 3],
                ['menu_id' => $coconut->id, 'jumlah' => 2],
                ['menu_id' => $kalpa->id, 'jumlah' => 1],
                ['menu_id' => $makanan->id, 'jumlah' => 1],
            ],
            6,
            'Tamu Dua'
        );

        $this->assertSame(2, $pesananCampur->total_batch);
        $this->assertSame([['nama' => 'Butterscotch (L)', 'jumlah' => 3, 'catatan' => null]], $pesananCampur->rincianItemUntukBatch(1));
        $this->assertSame([
            ['nama' => 'Coconut (R)', 'jumlah' => 2, 'catatan' => null],
            ['nama' => 'Kalpa (L)', 'jumlah' => 1, 'catatan' => null],
        ], $pesananCampur->rincianItemUntukBatch(2));

        $this->get(route('antrean.index'))
            ->assertOk()
            ->assertDontSee('Chicken Ricebowl');
    }

    public function test_ganti_operator_kasir_rolling_mencatat_kasir_id_void_dan_remake_sesuai_pelaku_aktif(): void
    {
        $this->seed(ReferensiSeeder::class);

        $kasirSatu = $this->buatStaf(Jabatan::KODE_KASIR, ['nama' => 'Kasir Satu']);
        $baristaSatu = $this->buatStaf(Jabatan::KODE_BARISTA, ['nama' => 'Barista Satu', 'bisa_kasir' => true]);
        $baristaBiasa = $this->buatStaf(Jabatan::KODE_BARISTA, ['nama' => 'Barista Biasa', 'bisa_kasir' => false]);

        $shift = Shift::firstOrFail();
        $jadwal = JadwalKerja::create([
            'karyawan_id' => $kasirSatu->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
            'status' => JadwalKerja::STATUS_HADIR,
        ]);
        Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $kasirSatu->id,
            'waktu_masuk' => now(),
        ]);

        // Kasir Satu (dengan bisa_bar = true) sedang meracik Pesanan 1 di Bar
        $kasirSatu->forceFill(['bisa_bar' => true])->save();
        $kopi = Menu::create([
            'nama' => 'Americano Rolling',
            'kategori' => 'Classic',
            'stasiun' => Menu::STASIUN_BAR,
            'harga' => 18000,
            'tersedia' => true,
        ]);

        $this->actingAs($kasirSatu)->post(route('kasir.simpan'), [
            'items' => [$kopi->id => ['menu_id' => $kopi->id, 'jumlah' => 1]],
            'nama_pembeli' => 'Tamu Satu',
        ])->assertRedirect(route('kasir.index'));

        app(AntreanService::class)->klaimBerikutnya($kasirSatu->fresh(), '1234');

        // Halaman /kasir memperingatkan bahwa Kasir Satu sedang memegang batch di Bar
        $this->actingAs($kasirSatu)
            ->get(route('kasir.index'))
            ->assertOk()
            ->assertSee('Operator: Kasir Satu')
            ->assertSee('masih mengerjakan batch di Antrean Bar')
            ->assertSee('Cari menu atau kategori...');

        // Barista tanpa izin bisa_kasir ditolak tanpa membakar percobaan PIN
        $this->actingAs($kasirSatu)->from(route('kasir.index'))->post(route('kasir.operator.ganti'), [
            'karyawan_id' => $baristaBiasa->id,
            'pin' => '0000',
        ])->assertSessionHas('galat_kode', 'peran_tidak_sesuai');
        $this->assertSame(0, $baristaBiasa->fresh()->pin_attempts);

        // PIN salah ditolak
        $this->actingAs($kasirSatu)->from(route('kasir.index'))->post(route('kasir.operator.ganti'), [
            'karyawan_id' => $baristaSatu->id,
            'pin' => '9999',
        ])->assertSessionHas('galat_kode', 'pin_salah');

        // Barista Satu (bisa_kasir = true) ganti cepat operator kasir dengan PIN benar
        $this->actingAs($kasirSatu)->post(route('kasir.operator.ganti'), [
            'karyawan_id' => $baristaSatu->id,
            'pin' => '1234',
        ])->assertRedirect(route('kasir.index'))->assertSessionHas('sukses');

        $this->actingAs($kasirSatu)
            ->get(route('kasir.index'))
            ->assertOk()
            ->assertSee('Operator: Barista Satu');

        // Pesanan 2 tercatat atas nama Barista Satu (bukan Kasir Satu)
        $this->actingAs($kasirSatu)->post(route('kasir.simpan'), [
            'items' => [$kopi->id => ['menu_id' => $kopi->id, 'jumlah' => 1]],
            'nama_pembeli' => 'Tamu Dua',
        ])->assertRedirect(route('kasir.index'));

        $pesananDuaId = session('pesanan_terakhir_id');
        $pesananDua = \App\Models\Pesanan::findOrFail($pesananDuaId);
        $this->assertSame($baristaSatu->id, $pesananDua->kasir_id);

        $this->actingAs($kasirSatu)
            ->get(route('kasir.struk', $pesananDua))
            ->assertOk()
            ->assertSee('Barista Satu');

        // Void oleh operator aktif mencatat void_oleh = Barista Satu
        $this->actingAs($kasirSatu)->post(route('kasir.void', $pesananDua), [
            'alasan' => 'Pelanggan ganti pilihan menu',
        ])->assertRedirect(route('kasir.index'));
        $this->assertSame($baristaSatu->id, $pesananDua->fresh()->void_oleh);

        // Remake oleh operator aktif mencatat remake_oleh = Barista Satu
        $pesananSelesai = app(PesananService::class)->buatDariKasir($kasirSatu, [['menu_id' => $kopi->id, 'jumlah' => 1]]);
        $baristaLain = $this->buatStaf(Jabatan::KODE_BARISTA, ['nama' => 'Barista Lain']);
        $jadwalLain = JadwalKerja::create([
            'karyawan_id' => $baristaLain->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
            'status' => JadwalKerja::STATUS_HADIR,
        ]);
        Absensi::create([
            'jadwal_kerja_id' => $jadwalLain->id,
            'karyawan_id' => $baristaLain->id,
            'waktu_masuk' => now(),
        ]);
        $pengerjaanSelesai = app(AntreanService::class)->klaimBerikutnya($baristaLain, '1234');
        app(AntreanService::class)->selesai($baristaLain, $pengerjaanSelesai);

        $this->actingAs($kasirSatu)->post(route('remake.catat', $pesananSelesai), [
            'alasan' => 'Rasa kurang manis sesuai permintaan',
        ])->assertRedirect(route('remake.index'));
        $this->assertSame($baristaSatu->id, $pesananSelesai->fresh()->remake_oleh);
    }
}
