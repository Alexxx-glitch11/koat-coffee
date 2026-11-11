<?php

namespace App\Console\Commands;

use App\Exceptions\AturanBisnisException;
use App\Services\PemasanganService;
use Illuminate\Console\Command;

/**
 * Perintah CLI untuk mengatur atau mereset kata sandi karyawan dari terminal PC kasir.
 */
class AturSandiKaryawan extends Command
{
    protected $signature = 'koat:atur-sandi
                            {email : Email karyawan yang akan diatur kata sandinya}';

    protected $description = 'Mengatur ulang kata sandi karyawan dari terminal PC kasir melalui PemasanganService';

    public function handle(PemasanganService $pemasanganService): int
    {
        $email = (string) $this->argument('email');

        // Kata sandi tidak boleh diterima lewat argumen/opsi/lingkungan; wajib lewat prompt tersembunyi.
        // Tanpa interaksi, perintah berhenti sebelum membaca atau menulis database.
        if (! $this->input->isInteractive()) {
            $this->error('Perintah koat:atur-sandi memerlukan interaksi terminal untuk memasukkan kata sandi tersembunyi.');

            return self::FAILURE;
        }

        // Argumen kedua false wajib: jika terminal tidak mendukung penyembunyian, berhenti dengan galat (tidak menampilkan teks).
        $sandi = (string) $this->secret('Kata sandi baru', false);
        $konfirmasi = (string) $this->secret('Konfirmasi kata sandi baru', false);

        if ($sandi !== $konfirmasi) {
            $this->error('Konfirmasi kata sandi tidak cocok.');

            return self::FAILURE;
        }

        try {
            $karyawan = $pemasanganService->aturSandiTerminal($email, $sandi);
        } catch (AturanBisnisException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Kata sandi untuk {$karyawan->nama} ({$karyawan->email}) berhasil diatur ulang.");

        return self::SUCCESS;
    }
}
