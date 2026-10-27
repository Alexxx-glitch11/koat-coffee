<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Pesanan;
use App\Services\PesananService;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class KasirUiTest extends TestCase
{
    use MembuatData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function buatPesananAntre($kasir, $menu): Pesanan
    {
        return app(PesananService::class)->buatDariKasir($kasir, [['menu_id' => $menu->id, 'jumlah' => 1]]);
    }

    public function test_tamu_dialihkan_ke_login(): void
    {
        $this->get('/kasir')->assertRedirect('/login');
        $this->post('/kasir/pesanan', [])->assertRedirect('/login');
    }

    public function test_peran_selain_kasir_mendapat_403(): void
    {
        foreach (['barista', 'manajer', 'admin'] as $peran) {
            $u = $this->buatKaryawan($peran);
            $this->actingAs($u)->get('/kasir')->assertForbidden();
            $this->actingAs($u)->post('/kasir/pesanan', ['items' => [['menu_id' => 1, 'jumlah' => 1]]])->assertForbidden();
        }
    }

    public function test_halaman_menampilkan_menu_tersedia_dan_pesanan_hari_ini(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $latte = $this->buatMenu('Latte Uji', 25000);
        $this->buatMenu('Menu Habis', 10000, false);
        $pesanan = $this->buatPesananAntre($kasir, $latte);

        $this->actingAs($kasir)->get('/kasir')
            ->assertOk()
            ->assertSee('Latte Uji')
            ->assertDontSee('Menu Habis')
            ->assertSee($pesanan->kode);
    }

    public function test_simpan_pesanan_menghitung_harga_dari_server(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $a = $this->buatMenu('Americano Uji', 18000);
        $b = $this->buatMenu('Latte Uji', 25000);

        $this->actingAs($kasir)->post('/kasir/pesanan', [
            'items' => [
                $a->id => ['menu_id' => $a->id, 'jumlah' => 2, 'harga' => 1],  // harga dari klien diabaikan
                $b->id => ['menu_id' => $b->id, 'jumlah' => 0],                // tidak dipesan
            ],
            'nomor_meja' => 7,
        ])->assertRedirect('/kasir')->assertSessionHas('sukses');

        $pesanan = Pesanan::firstOrFail();
        $this->assertSame(Pesanan::STATUS_ANTRE, $pesanan->status);
        $this->assertSame($kasir->id, $pesanan->kasir_id);
        $this->assertSame(7, $pesanan->nomor_meja);
        $this->assertSame('36000.00', (string) $pesanan->total);
        $this->assertSame(1, $pesanan->detail()->count());
        $this->assertSame(1, AuditLog::where('aksi', 'pesanan.buat')->count());
    }

    public function test_semua_jumlah_nol_ditolak_service_dengan_pesan_kilat(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $a = $this->buatMenu('Americano Uji', 18000);

        $this->actingAs($kasir)->from('/kasir')->post('/kasir/pesanan', [
            'items' => [$a->id => ['menu_id' => $a->id, 'jumlah' => 0]],
        ])->assertRedirect('/kasir')->assertSessionHas('galat_kode', 'pesanan_kosong');

        $this->assertSame(0, Pesanan::count());
    }

    public function test_menu_tidak_tersedia_ditolak(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $habis = $this->buatMenu('Menu Habis', 10000, false);

        $this->actingAs($kasir)->from('/kasir')->post('/kasir/pesanan', [
            'items' => [$habis->id => ['menu_id' => $habis->id, 'jumlah' => 1]],
        ])->assertSessionHas('galat_kode', 'menu_tidak_tersedia');

        $this->assertSame(0, Pesanan::count());
    }

    public function test_jumlah_di_atas_batas_dan_nomor_meja_tidak_valid_ditolak_service(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $a = $this->buatMenu('Americano Uji', 18000);

        $this->actingAs($kasir)->from('/kasir')->post('/kasir/pesanan', [
            'items' => [$a->id => ['menu_id' => $a->id, 'jumlah' => 100]],
        ])->assertSessionHas('galat_kode', 'jumlah_tidak_valid');

        $this->actingAs($kasir)->from('/kasir')->post('/kasir/pesanan', [
            'items' => [$a->id => ['menu_id' => $a->id, 'jumlah' => 1]],
            'nomor_meja' => 0,
        ])->assertSessionHas('galat_kode', 'nomor_meja_tidak_valid');

        $this->assertSame(0, Pesanan::count());
    }

    public function test_bentuk_input_salah_ditolak_validasi(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $a = $this->buatMenu('Americano Uji', 18000);

        $this->actingAs($kasir)->from('/kasir')->post('/kasir/pesanan', [])->assertSessionHasErrors('items');
        $this->actingAs($kasir)->from('/kasir')->post('/kasir/pesanan', [
            'items' => [$a->id => ['menu_id' => $a->id, 'jumlah' => 'abc']],
        ])->assertSessionHasErrors('items.'.$a->id.'.jumlah');
        $this->actingAs($kasir)->from('/kasir')->post('/kasir/pesanan', [
            'items' => [$a->id => ['menu_id' => $a->id, 'jumlah' => -1]],
        ])->assertSessionHasErrors('items.'.$a->id.'.jumlah');

        $this->assertSame(0, Pesanan::count());
    }

    public function test_void_berhasil_dengan_alasan_dan_tercatat(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = $this->buatPesananAntre($kasir, $this->buatMenu('Latte Uji', 25000));

        $this->actingAs($kasir)->post("/kasir/pesanan/{$pesanan->id}/void", ['alasan' => 'Pelanggan salah pesan'])
            ->assertRedirect('/kasir')->assertSessionHas('sukses');

        $pesanan->refresh();
        $this->assertSame(Pesanan::STATUS_VOID, $pesanan->status);
        $this->assertSame($kasir->id, $pesanan->void_oleh);
        $this->assertSame('Pelanggan salah pesan', $pesanan->void_alasan);
        $this->assertSame(1, AuditLog::where('aksi', 'pesanan.void')->count());
    }

    public function test_void_tanpa_atau_alasan_terlalu_pendek_ditolak(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = $this->buatPesananAntre($kasir, $this->buatMenu('Latte Uji', 25000));

        $this->actingAs($kasir)->from('/kasir')->post("/kasir/pesanan/{$pesanan->id}/void", [])
            ->assertSessionHasErrors('alasan');
        $this->actingAs($kasir)->from('/kasir')->post("/kasir/pesanan/{$pesanan->id}/void", ['alasan' => 'abc'])
            ->assertSessionHas('galat_kode', 'alasan_wajib');

        $this->assertSame(Pesanan::STATUS_ANTRE, $pesanan->fresh()->status);
    }

    public function test_void_pesanan_yang_sudah_void_ditolak(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = $this->buatPesananAntre($kasir, $this->buatMenu('Latte Uji', 25000));
        $this->actingAs($kasir)->post("/kasir/pesanan/{$pesanan->id}/void", ['alasan' => 'Pelanggan batal']);

        $this->actingAs($kasir)->from('/kasir')->post("/kasir/pesanan/{$pesanan->id}/void", ['alasan' => 'Void kedua kali'])
            ->assertSessionHas('galat_kode', 'status_tidak_valid');
    }

    public function test_void_oleh_non_kasir_ditolak_403(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = $this->buatPesananAntre($kasir, $this->buatMenu('Latte Uji', 25000));

        $this->actingAs($this->buatKaryawan('barista'))
            ->post("/kasir/pesanan/{$pesanan->id}/void", ['alasan' => 'Tidak berhak'])
            ->assertForbidden();

        $this->assertSame(Pesanan::STATUS_ANTRE, $pesanan->fresh()->status);
    }

    public function test_kasir_nonaktif_dikeluarkan(): void
    {
        $kasir = $this->buatKaryawan('kasir', ['is_active' => false]);

        $this->actingAs($kasir)->get('/kasir')->assertForbidden();
        $this->assertGuest();
    }
}
