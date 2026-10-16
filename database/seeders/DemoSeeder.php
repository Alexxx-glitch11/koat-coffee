<?php

namespace Database\Seeders;

use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Menu;
use App\Models\Shift;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * DATA CONTOH. Berisi akun dengan password dan PIN yang mudah ditebak, jadi hanya boleh
 * berjalan di lingkungan lokal atau pengujian. Membutuhkan ReferensiSeeder lebih dulu.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('DemoSeeder hanya boleh dijalankan di lingkungan local atau testing.');
        }

        $this->buatShift();
        $this->buatKaryawan();
        $this->buatMenu();
    }

    private function buatShift(): void
    {
        // Jam shift ini asumsi, bukan jam asli Koat Cafe. Shift Sore melewati tengah malam.
        $shift = [
            ['Pagi', '07:00:00', '13:00:00'],
            ['Siang', '13:00:00', '19:00:00'],
            ['Sore', '19:00:00', '01:00:00'],
        ];

        foreach ($shift as [$nama, $mulai, $selesai]) {
            Shift::firstOrCreate(
                ['nama' => $nama],
                ['jam_mulai' => $mulai, 'jam_selesai' => $selesai, 'toleransi_terlambat_menit' => 15]
            );
        }
    }

    private function buatKaryawan(): void
    {
        $akun = [
            ['Admin Demo', 'admin@koat.test', Jabatan::KODE_ADMIN],
            ['Manajer Demo', 'manajer@koat.test', Jabatan::KODE_MANAJER],
            ['Barista Satu', 'barista1@koat.test', Jabatan::KODE_BARISTA],
            ['Barista Dua', 'barista2@koat.test', Jabatan::KODE_BARISTA],
            ['Kasir Satu', 'kasir1@koat.test', Jabatan::KODE_KASIR],
        ];

        foreach ($akun as [$nama, $email, $kodeJabatan]) {
            $jabatan = Jabatan::where('kode', $kodeJabatan)->firstOrFail();

            $karyawan = Karyawan::withTrashed()->firstOrNew(['email' => $email]);

            // Password diberikan sebagai teks biasa: cast 'hashed' yang menghash-nya.
            // PIN tidak punya cast, jadi di-hash eksplisit. deleted_at null memulihkan akun terhapus lunak.
            $karyawan->forceFill([
                'jabatan_id' => $jabatan->id,
                'nama' => $nama,
                'password' => 'password',
                'pin_hash' => Hash::make('1234'),
                'pin_attempts' => 0,
                'pin_locked_until' => null,
                'is_active' => true,
                'deleted_at' => null,
            ])->save();
        }
    }

    private function buatMenu(): void
    {
        // Harga Americano, Cappuccino, dan Latte dibaca dari tangkapan layar laporan lama.
        // Sisanya karangan generator. Semuanya data contoh.
        $menu = [
            ['Americano', 'Kopi', 18000],
            ['Cappuccino', 'Kopi', 22000],
            ['Latte', 'Kopi', 25000],
            ['Espresso', 'Kopi', 12000],
            ['Mocha', 'Kopi', 25000],
            ['Matcha Latte', 'Non-kopi', 25000],
            ['Coklat Panas', 'Non-kopi', 20000],
            ['Thai Tea', 'Non-kopi', 18000],
            ['Jus Jeruk', 'Non-kopi', 15000],
            ['Croissant', 'Makanan', 18000],
            ['Sandwich', 'Makanan', 25000],
            ['French Fries', 'Makanan', 15000],
            ['Roti Bakar', 'Makanan', 12000],
        ];

        foreach ($menu as [$nama, $kategori, $harga]) {
            Menu::withTrashed()->firstOrCreate(
                ['nama' => $nama],
                ['kategori' => $kategori, 'harga' => $harga, 'tersedia' => true]
            );
        }
    }
}