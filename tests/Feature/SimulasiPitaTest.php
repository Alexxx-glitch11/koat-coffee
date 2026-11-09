<?php

namespace Tests\Feature;

use Tests\Concerns\MembuatData;
use Tests\TestCase;

class SimulasiPitaTest extends TestCase
{
    use MembuatData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_pita_data_simulasi_muncul_pada_kerangka_auth_dan_guest_bila_ada_karyawan_berlabel_simulasi(): void
    {
        $kasir = $this->buatKaryawan('kasir', ['nama' => 'Kasir Operasional']);
        $this->buatKaryawan('barista', ['nama' => 'Barista Contoh [SIMULASI]']);

        $responsGuest = $this->get(route('antrean.index'));
        $responsGuest->assertOk();
        $responsGuest->assertSee('DATA SIMULASI: data pada sistem ini adalah contoh, bukan data kafe.');

        $responsAuth = $this->actingAs($kasir)->get(route('beranda'));
        $responsAuth->assertOk();
        $responsAuth->assertSee('DATA SIMULASI: data pada sistem ini adalah contoh, bukan data kafe.');
    }

    public function test_pita_data_simulasi_tidak_muncul_bila_tidak_ada_karyawan_berlabel_simulasi(): void
    {
        $kasir = $this->buatKaryawan('kasir', ['nama' => 'Kasir Operasional']);
        $this->buatKaryawan('barista', ['nama' => 'Barista Operasional']);

        $responsGuest = $this->get(route('antrean.index'));
        $responsGuest->assertOk();
        $responsGuest->assertDontSee('DATA SIMULASI');

        $responsAuth = $this->actingAs($kasir)->get(route('beranda'));
        $responsAuth->assertOk();
        $responsAuth->assertDontSee('DATA SIMULASI');
    }

    public function test_pita_data_simulasi_tidak_muncul_bila_karyawan_berlabel_simulasi_sudah_terhapus_lunak(): void
    {
        $kasir = $this->buatKaryawan('kasir', ['nama' => 'Kasir Operasional']);
        $baristaSimulasi = $this->buatKaryawan('barista', ['nama' => 'Barista Lama [SIMULASI]']);
        $baristaSimulasi->delete();

        $responsGuest = $this->get(route('antrean.index'));
        $responsGuest->assertOk();
        $responsGuest->assertDontSee('DATA SIMULASI');

        $responsAuth = $this->actingAs($kasir)->get(route('beranda'));
        $responsAuth->assertOk();
        $responsAuth->assertDontSee('DATA SIMULASI');
    }

    public function test_pita_data_simulasi_tetap_muncul_meski_karyawan_berlabel_simulasi_nonaktif(): void
    {
        $kasir = $this->buatKaryawan('kasir', ['nama' => 'Kasir Operasional']);
        $this->buatKaryawan('barista', [
            'nama' => 'Barista Nonaktif [SIMULASI]',
            'is_active' => false,
        ]);

        $responsGuest = $this->get(route('antrean.index'));
        $responsGuest->assertOk();
        $responsGuest->assertSee('DATA SIMULASI: data pada sistem ini adalah contoh, bukan data kafe.');

        $responsAuth = $this->actingAs($kasir)->get(route('beranda'));
        $responsAuth->assertOk();
        $responsAuth->assertSee('DATA SIMULASI: data pada sistem ini adalah contoh, bukan data kafe.');
    }
}
