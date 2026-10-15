<?php

namespace Tests\Concerns;

use App\Models\Jabatan;
use App\Models\Karyawan;

trait MembuatData
{
    protected function buatJabatan(string $kode, ?string $nama = null): Jabatan
    {
        return Jabatan::firstOrCreate(['kode' => $kode], ['nama' => $nama ?? ucfirst($kode)]);
    }

    /**
     * Status dan kolom terlarang di mass assignment diisi lewat forceFill.
     */
    protected function buatKaryawan(string $kodeJabatan, array $atribut = []): Karyawan
    {
        static $urut = 0;
        $urut++;

        $karyawan = new Karyawan();
        $karyawan->forceFill(array_merge([
            'jabatan_id' => $this->buatJabatan($kodeJabatan)->id,
            'nama' => "Karyawan Uji {$urut}",
            'email' => "uji{$urut}@uji.test",
            'password' => 'rahasia-uji',
            'is_active' => true,
        ], $atribut))->save();

        return $karyawan;
    }
}