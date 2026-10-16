<?php

namespace Tests\Concerns;

use App\Exceptions\AturanBisnisException;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Menu;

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

    protected function buatMenu(string $nama, int $harga, bool $tersedia = true): Menu
    {
        return Menu::create([
            'nama' => $nama,
            'kategori' => 'Kopi',
            'harga' => $harga,
            'tersedia' => $tersedia,
        ]);
    }

    /**
     * Memastikan aksi melempar AturanBisnisException dengan kode tertentu.
     */
    protected function harapkanAturanBisnis(string $kode, callable $aksi): void
    {
        try {
            $aksi();
        } catch (AturanBisnisException $e) {
            $this->assertSame($kode, $e->kode, "Kode berbeda. Pesan: {$e->getMessage()}");

            return;
        }

        $this->fail("Diharapkan AturanBisnisException [{$kode}], tetapi tidak ada yang dilempar.");
    }
}