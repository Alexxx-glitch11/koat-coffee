<?php

namespace Tests\Feature;

use App\Models\Karyawan;
use App\Models\Pesanan;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class KaryawanModelTest extends TestCase
{
    use MembuatData;

    public function test_mass_assignment_hanya_menerima_nama_email_password(): void
    {
        $karyawan = (new Karyawan())->fill([
            'nama' => 'Uji',
            'email' => 'x@uji.test',
            'password' => 'rahasia',
            'jabatan_id' => 99,
            'is_active' => false,
            'pin_hash' => 'x',
            'pin_attempts' => 9,
            'pin_locked_until' => now(),
        ]);

        $this->assertSame('Uji', $karyawan->nama);
        $this->assertEqualsCanonicalizing(
            ['nama', 'email', 'password'],
            array_keys($karyawan->getAttributes())
        );
    }

    public function test_password_disimpan_sebagai_hash(): void
    {
        $karyawan = $this->buatKaryawan('barista', ['password' => 'rahasia-uji']);

        $this->assertNotSame('rahasia-uji', $karyawan->password);
        $this->assertTrue(Hash::check('rahasia-uji', $karyawan->password));
    }

    public function test_kolom_sensitif_tersembunyi_saat_serialisasi(): void
    {
        $karyawan = $this->buatKaryawan('barista', [
            'pin_hash' => Hash::make('1234'),
            'remember_token' => 'token-uji',
        ]);

        $data = $karyawan->toArray();

        foreach (['password', 'pin_hash', 'remember_token'] as $kolom) {
            $this->assertArrayNotHasKey($kolom, $data);
        }
    }

    public function test_punya_peran_memakai_kode_jabatan(): void
    {
        $barista = $this->buatKaryawan('barista');

        $this->assertTrue($barista->punyaPeran('barista'));
        $this->assertTrue($barista->punyaPeran('kasir', 'barista'));
        $this->assertFalse($barista->punyaPeran('admin'));
        $this->assertFalse($barista->punyaPeran());
    }

    public function test_pesanan_tetap_menemukan_kasir_yang_sudah_dihapus_lunak(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = Pesanan::create([
            'kode' => 'UJI-001',
            'kasir_id' => $kasir->id,
            'sumber' => 'kasir',
            'total' => 0,
        ]);

        $kasir->delete();

        $this->assertNull(Karyawan::find($kasir->id));
        $this->assertSame($kasir->id, $pesanan->fresh()->kasir->id);
    }

    public function test_status_pesanan_tidak_bisa_diisi_massal(): void
    {
        $pesanan = Pesanan::create([
            'kode' => 'UJI-002',
            'sumber' => 'kasir',
            'total' => 0,
            'status' => 'selesai',
            'void_alasan' => 'tidak boleh masuk',
        ]);

        $segar = $pesanan->fresh();

        $this->assertSame('menunggu_konfirmasi', $segar->status);
        $this->assertNull($segar->void_alasan);
    }
}