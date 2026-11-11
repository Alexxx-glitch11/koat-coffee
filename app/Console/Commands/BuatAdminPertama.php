<?php

namespace App\Console\Commands;

use App\Exceptions\AturanBisnisException;
use App\Services\PemasanganService;
use Illuminate\Console\Command;

/**
 * Perintah CLI untuk membuat akun admin pertama pada instalasi baru.
 */
class BuatAdminPertama extends Command
{
    protected $signature = 'koat:buat-admin
                            {--nama= : Nama lengkap admin}
                            {--email= : Alamat email admin}';

    protected $description = 'Membuat akun admin pertama pada instalasi baru melalui PemasanganService';

    public function handle(PemasanganService $pemasanganService): int
    {
        $nama = (string) ($this->option('nama') ?? '');
        $email = (string) ($this->option('email') ?? '');

        // Kata sandi tidak boleh diterima lewat argumen/opsi/lingkungan; wajib lewat prompt tersembunyi.
        // Tanpa interaksi, perintah berhenti sebelum membaca atau menulis database.
        if (! $this->input->isInteractive()) {
            $this->error('Perintah koat:buat-admin memerlukan interaksi terminal untuk memasukkan kata sandi tersembunyi.');

            return self::FAILURE;
        }

        if (trim($nama) === '') {
            $nama = (string) $this->ask('Nama admin');
        }

        if (trim($email) === '') {
            $email = (string) $this->ask('Email admin');
        }

        // Argumen kedua false wajib: jika terminal tidak mendukung penyembunyian, berhenti dengan galat (tidak menampilkan teks).
        $sandi = (string) $this->secret('Kata sandi', false);
        $konfirmasi = (string) $this->secret('Konfirmasi kata sandi', false);

        if ($sandi !== $konfirmasi) {
            $this->error('Konfirmasi kata sandi tidak cocok.');

            return self::FAILURE;
        }

        try {
            $admin = $pemasanganService->buatAdminPertama($nama, $email, $sandi);
        } catch (AturanBisnisException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Akun admin [{$admin->nama}] ({$admin->email}) berhasil dibuat.");
        $this->line('Silakan masuk melalui halaman login, lalu atur PIN melalui layar Karyawan atau perintah koat:atur-pin.');

        return self::SUCCESS;
    }
}
