<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\PinService;
use Database\Seeders\ReferensiSeeder;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class DeploymentCommandTest extends TestCase
{
    use MembuatData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferensiSeeder::class);
    }

    public function test_perintah_atur_pin_berhasil_mengatur_pin_membuka_kunci_dan_mencatat_audit(): void
    {
        $admin = $this->buatKaryawan('admin', ['email' => 'admin.uji@koat.local']);
        $barista = $this->buatKaryawan('barista', ['email' => 'barista.uji@koat.local']);
        $barista->forceFill([
            'pin_attempts' => 4,
            'pin_locked_until' => now()->addMinutes(5),
        ])->save();

        $this->artisan('koat:atur-pin', [
            'email' => 'barista.uji@koat.local',
            'pin' => '654321',
            '--pelaku' => 'admin.uji@koat.local',
        ])->assertExitCode(0);

        $segar = $barista->fresh();
        $this->assertSame(0, $segar->pin_attempts);
        $this->assertNull($segar->pin_locked_until);
        $this->assertTrue(app(PinService::class)->verifikasi($segar, '654321'));

        $audit = AuditLog::where('aksi', 'pin.atur')
            ->where('model_id', $barista->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->karyawan_id);
    }

    public function test_perintah_atur_pin_menolak_email_tidak_dikenal_atau_pin_tidak_valid(): void
    {
        $barista = $this->buatKaryawan('barista', ['email' => 'barista2.uji@koat.local']);

        $this->artisan('koat:atur-pin', [
            'email' => 'tidak.ada@koat.local',
            'pin' => '123456',
        ])->assertExitCode(1);

        $this->artisan('koat:atur-pin', [
            'email' => $barista->email,
            'pin' => 'abc',
        ])->assertExitCode(1);

        $this->artisan('koat:atur-pin', [
            'email' => $barista->email,
            'pin' => '123456',
            '--pelaku' => 'admin.hantu@koat.local',
        ])->assertExitCode(1);
    }

    public function test_berkas_deployment_dan_runbook_tersedia_lengkap(): void
    {
        $envProd = base_path('.env.production.example');
        $this->assertFileExists($envProd);
        $isiEnv = (string) file_get_contents($envProd);
        $this->assertStringContainsString('APP_ENV=production', $isiEnv);
        $this->assertStringContainsString('APP_DEBUG=false', $isiEnv);
        $this->assertStringContainsString('KOAT_ABSEN_IP_DIIZINKAN=127.0.0.1,::1', $isiEnv);

        $this->assertFileExists(base_path('scripts/deploy/backup-db.ps1'));
        $this->assertFileExists(base_path('scripts/deploy/restore-db.ps1'));
        $this->assertFileExists(base_path('scripts/deploy/daftarkan-scheduler.ps1'));
        $this->assertFileExists(base_path('docs/RUNBOOK_PC_KASIR.md'));
    }

    public function test_konfigurasi_produksi_runbook_dan_teks_halaman_login_sesuai_r13b(): void
    {
        $this->withoutVite();

        $isiEnv = (string) file_get_contents(base_path('.env.production.example'));
        $this->assertStringContainsString('DB_USERNAME=koat_app', $isiEnv);
        $this->assertStringContainsString('WAJIB DIISI', $isiEnv);
        $this->assertMatchesRegularExpression('/^SESSION_DOMAIN=\s*$/m', $isiEnv);

        $isiRunbook = (string) file_get_contents(base_path('docs/RUNBOOK_PC_KASIR.md'));
        $this->assertStringContainsString('<email-karyawan>', $isiRunbook);
        $this->assertStringContainsString('koat_app', $isiRunbook);
        $this->assertStringContainsString('KoatCafe-AlpaSaatNyala', $isiRunbook);
        $this->assertStringContainsString('KoatCafe-Backup', $isiRunbook);
        $this->assertStringContainsString('-LewatiBilaHariIniAda', $isiRunbook);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Untuk admin, manajer, dan kasir. Absen, antrean, izin, dan penilaian rekan memakai nama dan PIN.');

        // Uji aman retensi (-HapusLebihDariHari), -LewatiBilaHariIniAda, dan penjaga restore-db.ps1 di folder sementara %TEMP%
        $folderSementara = rtrim(sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'koat_uji_retensi_'.uniqid();
        mkdir($folderSementara, 0777, true);

        try {
            $isiPalsu = str_repeat('-- data uji backup palsu ', 30)."\n-- Dump completed on 2026-11-06\n";
            $hariIni = now()->format('Ymd');
            $berkasLama = $folderSementara.DIRECTORY_SEPARATOR.'db_palsu_20200101_010000.sql';
            $berkasHariIni = $folderSementara.DIRECTORY_SEPARATOR."db_palsu_{$hariIni}_020000.sql";
            $berkasLain = $folderSementara.DIRECTORY_SEPARATOR.'catatan_penting.txt';

            file_put_contents($berkasLama, $isiPalsu);
            file_put_contents($berkasHariIni, $isiPalsu);
            file_put_contents($berkasLain, 'jangan dihapus');

            $waktu45HariLalu = time() - (45 * 86400);
            touch($berkasLama, $waktu45HariLalu);
            touch($berkasLain, $waktu45HariLalu);

            $skripBackup = base_path('scripts/deploy/backup-db.ps1');
            $perintahBackup = sprintf(
                'powershell -NoProfile -ExecutionPolicy Bypass -File %s -FolderTujuan %s -Database db_palsu -LewatiBilaHariIniAda -HapusLebihDariHari 30 2>&1',
                escapeshellarg($skripBackup),
                escapeshellarg($folderSementara)
            );
            $keluaranBackup = [];
            $kodeBackup = 0;
            exec($perintahBackup, $keluaranBackup, $kodeBackup);

            $this->assertSame(0, $kodeBackup);
            $this->assertStringContainsString('BACKUP_SKIP:', implode("\n", $keluaranBackup));
            $this->assertFileDoesNotExist($berkasLama);
            $this->assertFileExists($berkasHariIni);
            $this->assertFileExists($berkasLain);

            // Penjaga restore-db.ps1 menolak database tujuan yang tidak berakhiran _restore_check tanpa -IzinkanTimpaProduksi
            $skripRestore = base_path('scripts/deploy/restore-db.ps1');
            $perintahRestore = sprintf(
                'powershell -NoProfile -ExecutionPolicy Bypass -File %s -BerkasSql %s -DatabaseTujuan db_palsu_produksi 2>&1',
                escapeshellarg($skripRestore),
                escapeshellarg($berkasHariIni)
            );
            $keluaranRestore = [];
            $kodeRestore = 0;
            exec($perintahRestore, $keluaranRestore, $kodeRestore);

            $this->assertNotSame(0, $kodeRestore);
            $this->assertStringContainsString('_restore_check', implode("\n", $keluaranRestore));
        } finally {
            foreach (glob($folderSementara.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($folderSementara);
        }
    }
}
