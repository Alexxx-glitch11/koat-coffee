<?php

namespace Database\Seeders;

use App\Models\Jabatan;
use Illuminate\Database\Seeder;

class JabatanSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            [Jabatan::KODE_ADMIN, 'Admin', 'Mengelola data master, jadwal, dan pengaturan sistem.'],
            [Jabatan::KODE_MANAJER, 'Manajer', 'Menilai kinerja, menjalankan perhitungan DSS, dan menyetujui izin.'],
            [Jabatan::KODE_BARISTA, 'Barista', 'Mengerjakan pesanan dari antrean.'],
            [Jabatan::KODE_KASIR, 'Kasir', 'Menerima dan mengonfirmasi pesanan pelanggan.'],
        ];

        foreach ($data as [$kode, $nama, $deskripsi]) {
            // firstOrCreate: menjalankan ulang tidak menimpa label yang sudah diubah.
            Jabatan::firstOrCreate(
                ['kode' => $kode],
                ['nama' => $nama, 'deskripsi' => $deskripsi]
            );
        }
    }
}