<?php

namespace App\Console\Commands;

use App\Exceptions\AturanBisnisException;
use App\Models\Karyawan;
use App\Services\PinService;
use Illuminate\Console\Command;

/**
 * Perintah CLI untuk mengatur atau mereset PIN karyawan (serta membuka kunci PIN) dari terminal PC kasir.
 */
class AturPinKaryawan extends Command
{
    protected $signature = 'koat:atur-pin
                            {email : Email karyawan yang akan diatur PIN-nya}
                            {pin : PIN baru (4 sampai 6 digit angka)}
                            {--pelaku= : Email admin pelaku untuk pencatatan audit_log}';

    protected $description = 'Mengatur ulang PIN karyawan dan membuka kunci percobaan PIN melalui PinService';

    public function handle(PinService $pinService): int
    {
        $email = (string) $this->argument('email');
        $pin = (string) $this->argument('pin');
        $emailPelaku = $this->option('pelaku');

        $karyawan = Karyawan::where('email', $email)->first();
        if ($karyawan === null) {
            $this->error("Karyawan dengan email [{$email}] tidak ditemukan.");

            return self::FAILURE;
        }

        $pelaku = null;
        if (is_string($emailPelaku) && $emailPelaku !== '') {
            $pelaku = Karyawan::where('email', $emailPelaku)->first();
            if ($pelaku === null) {
                $this->error("Pelaku dengan email [{$emailPelaku}] tidak ditemukan.");

                return self::FAILURE;
            }
        }

        try {
            $pinService->atur($karyawan, $pin, $pelaku);
        } catch (AturanBisnisException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("PIN untuk {$karyawan->nama} ({$karyawan->email}) berhasil diatur ulang.");

        return self::SUCCESS;
    }
}
