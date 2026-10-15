<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class MiddlewareTest extends TestCase
{
    use MembuatData;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth', 'peran:admin,manajer'])
            ->get('/_uji/khusus-admin', fn () => 'ok');

        Route::middleware(['web', 'auth'])
            ->get('/_uji/umum', fn () => 'ok');
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/_uji/umum')->assertRedirect('/login');
    }

    public function test_admin_boleh_akses_route_khusus_admin(): void
    {
        $this->actingAs($this->buatKaryawan('admin'))
            ->get('/_uji/khusus-admin')
            ->assertOk();
    }

    public function test_manajer_boleh_akses_route_khusus_admin(): void
    {
        $this->actingAs($this->buatKaryawan('manajer'))
            ->get('/_uji/khusus-admin')
            ->assertOk();
    }

    public function test_kasir_ditolak_di_route_khusus_admin(): void
    {
        $this->actingAs($this->buatKaryawan('kasir'))
            ->get('/_uji/khusus-admin')
            ->assertForbidden();
    }

    public function test_label_jabatan_tidak_menentukan_akses(): void
    {
        // Nama tampilannya "Admin", tetapi kodenya kasir.
        $this->buatJabatan('kasir', 'Admin');
        $palsu = $this->buatKaryawan('kasir');

        $this->actingAs($palsu)->get('/_uji/khusus-admin')->assertForbidden();
    }

    public function test_kode_jabatan_menentukan_akses_walau_label_berbeda(): void
    {
        // Kodenya admin, tetapi nama tampilannya "Pemilik".
        $this->buatJabatan('admin', 'Pemilik');
        $pemilik = $this->buatKaryawan('admin');

        $this->actingAs($pemilik)->get('/_uji/khusus-admin')->assertOk();
    }

    public function test_akun_nonaktif_ditolak_dan_dikeluarkan_dari_sesi(): void
    {
        $nonaktif = $this->buatKaryawan('admin', ['is_active' => false]);

        $this->actingAs($nonaktif)->get('/_uji/khusus-admin')->assertForbidden();

        $this->assertGuest();
    }

    public function test_akun_nonaktif_ditolak_di_route_tanpa_peran(): void
    {
        $nonaktif = $this->buatKaryawan('barista', ['is_active' => false]);

        $this->actingAs($nonaktif)->get('/_uji/umum')->assertForbidden();
    }
}