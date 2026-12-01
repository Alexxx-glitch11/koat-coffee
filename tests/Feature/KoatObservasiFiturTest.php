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
}
