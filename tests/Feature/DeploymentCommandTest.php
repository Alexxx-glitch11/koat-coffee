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
            $berkasDuaHariLalu = $folderSementara.DIRECTORY_SEPARATOR.'db_palsu_20261104_010000.sql';
            $berkasKemarin = $folderSementara.DIRECTORY_SEPARATOR.'db_palsu_20261105_010000.sql';
            $berkasHariIni = $folderSementara.DIRECTORY_SEPARATOR."db_palsu_{$hariIni}_020000.sql";
            $berkasLain = $folderSementara.DIRECTORY_SEPARATOR.'catatan_penting.txt';

            file_put_contents($berkasLama, $isiPalsu);
            file_put_contents($berkasDuaHariLalu, $isiPalsu);
            file_put_contents($berkasKemarin, $isiPalsu);
            file_put_contents($berkasHariIni, $isiPalsu);
            file_put_contents($berkasLain, 'jangan dihapus');

            $waktu45HariLalu = time() - (45 * 86400);
            touch($berkasLama, $waktu45HariLalu);
            touch($berkasDuaHariLalu, time() - (2 * 86400));
            touch($berkasKemarin, time() - 86400);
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

    public function test_backup_cetak_argumen_dan_berkas_opsi_tanpa_bom_sesuai_r13c2_dan_r13c3(): void
    {
        $skripBackup = base_path('scripts/deploy/backup-db.ps1');
        $skripBuatOpsi = base_path('scripts/deploy/buat-berkas-opsi-backup.ps1');
        $this->assertFileExists($skripBuatOpsi);

        // R13C-2: -BerkasOpsi menjadikan --defaults-extra-file argumen PERTAMA, tanpa --user, dengan --no-tablespaces
        $perintahOpsi = sprintf(
            'powershell -NoProfile -ExecutionPolicy Bypass -File %s -BerkasOpsi %s -Database koat_cafe_v13 -HanyaCetakArgumen 2>&1',
            escapeshellarg($skripBackup),
            escapeshellarg('C:\ProgramData\KoatCafe\backup.cnf')
        );
        $barisArgOpsi = [];
        $kodeOpsi = 0;
        exec($perintahOpsi, $barisArgOpsi, $kodeOpsi);

        $this->assertSame(0, $kodeOpsi);
        $this->assertNotEmpty($barisArgOpsi);
        $this->assertSame('--defaults-extra-file=C:\ProgramData\KoatCafe\backup.cnf', trim($barisArgOpsi[0]));
        $gabungArgOpsi = implode("\n", $barisArgOpsi);
        $this->assertStringNotContainsString('--user=', $gabungArgOpsi);
        $this->assertStringContainsString('--no-tablespaces', $gabungArgOpsi);
        $this->assertStringContainsString('--single-transaction', $gabungArgOpsi);
        $this->assertStringContainsString('--routines', $gabungArgOpsi);
        $this->assertStringContainsString('--triggers', $gabungArgOpsi);

        // R13C-2: pemakaian manual tanpa -BerkasOpsi tetap menyertakan --user dan --no-tablespaces, tanpa --password di argumen
        $perintahManual = sprintf(
            'powershell -NoProfile -ExecutionPolicy Bypass -File %s -DbUser koat_manual -DbPassword rahasia_uji -Database koat_cafe_v13 -HanyaCetakArgumen 2>&1',
            escapeshellarg($skripBackup)
        );
        $barisArgManual = [];
        $kodeManual = 0;
        exec($perintahManual, $barisArgManual, $kodeManual);

        $this->assertSame(0, $kodeManual);
        $gabungArgManual = implode("\n", $barisArgManual);
        $this->assertStringContainsString('--user=koat_manual', $gabungArgManual);
        $this->assertStringContainsString('--no-tablespaces', $gabungArgManual);
        $this->assertStringNotContainsString('rahasia_uji', $gabungArgManual);

        // R13C-3: uji fungsi penyusun isi dan penulis berkas opsi tanpa BOM di %TEMP% dengan password sulit: p#ss "x" \ akhir
        $folderSementara = rtrim(sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'koat_uji_opsi_'.uniqid();
        mkdir($folderSementara, 0777, true);
        $berkasCnfUji = $folderSementara.DIRECTORY_SEPARATOR.'backup_uji.cnf';

        try {
            $kodePs = sprintf(
                ". '%s'; \$pw = 'p#ss \"x\" \\ akhir'; Write-BerkasOpsiBackupTanpaBom -JalurTujuan '%s' -Password \$pw",
                str_replace("'", "''", $skripBuatOpsi),
                str_replace("'", "''", $berkasCnfUji)
            );
            $encodedPs = base64_encode(mb_convert_encoding($kodePs, 'UTF-16LE', 'UTF-8'));
            $perintahPs = 'powershell -NoProfile -ExecutionPolicy Bypass -EncodedCommand '.$encodedPs.' 2>&1';
            $keluaranPs = [];
            $statusPs = 0;
            exec($perintahPs, $keluaranPs, $statusPs);

            $this->assertSame(0, $statusPs, implode("\n", $keluaranPs));
            $this->assertFileExists($berkasCnfUji);

            $mentah = (string) file_get_contents($berkasCnfUji);
            $this->assertGreaterThan(10, strlen($mentah));
            // Pastikan 3 byte pertama BUKAN UTF-8 BOM (EF BB BF)
            $tigaByteAwal = substr($mentah, 0, 3);
            $this->assertNotSame("\xEF\xBB\xBF", $tigaByteAwal);

            $this->assertStringContainsString('[client]', $mentah);
            $this->assertStringContainsString('user=koat_backup', $mentah);
            $this->assertStringContainsString('host=127.0.0.1', $mentah);
            $this->assertStringContainsString('port=3306', $mentah);
            $this->assertStringContainsString('password="p#ss \"x\" \\\\ akhir"', $mentah);

            // Karakter baris baru atau NUL pada password ditolak dengan galat
            $kodePsBarisBaru = sprintf(
                ". '%s'; Format-IsiBerkasOpsiBackup -Password \"abc`ndef\"",
                str_replace("'", "''", $skripBuatOpsi)
            );
            $encodedGagal = base64_encode(mb_convert_encoding($kodePsBarisBaru, 'UTF-16LE', 'UTF-8'));
            $keluaranGagal = [];
            $statusGagal = 0;
            exec('powershell -NoProfile -ExecutionPolicy Bypass -EncodedCommand '.$encodedGagal.' 2>&1', $keluaranGagal, $statusGagal);
            $this->assertNotSame(0, $statusGagal);
        } finally {
            @unlink($berkasCnfUji);
            @rmdir($folderSementara);
        }
    }

    public function test_scheduler_jaring_pengaman_backup_dan_ketahanan_retensi_sesuai_r13c4_dan_r13c5(): void
    {
        // R13C-4: periksa jaring pengaman di Laravel Scheduler
        $jadwal = app(\Illuminate\Console\Scheduling\Schedule::class);
        $daftarEventBackup = array_values(array_filter(
            $jadwal->events(),
            fn ($e) => str_contains((string) $e->command, 'backup-db.ps1')
        ));
        $this->assertCount(1, $daftarEventBackup);
        $eventBackup = $daftarEventBackup[0];

        $this->assertSame('0 * * * *', $eventBackup->expression);
        $this->assertTrue($eventBackup->withoutOverlapping);
        $this->assertSame(30, $eventBackup->expiresAt);
        $this->assertStringContainsString('-LewatiBilaHariIniAda', (string) $eventBackup->command);
        $this->assertStringNotContainsString('DbPassword', (string) $eventBackup->command);

        config(['koat.backup.aktif' => false]);
        $this->assertFalse($eventBackup->filtersPass($this->app));

        config(['koat.backup.aktif' => true]);
        $this->assertTrue($eventBackup->filtersPass($this->app));
        config(['koat.backup.aktif' => false]);

        // R13C-5: uji 4 skenario di %TEMP% dengan -MysqlBinDir menunjuk ke folder sementara KOSONG (mysqldump tidak pernah berjalan)
        $folderSementara = rtrim(sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'koat_uji_r13c5_'.uniqid();
        $folderBinKosong = rtrim(sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'koat_bin_kosong_'.uniqid();
        mkdir($folderSementara, 0777, true);
        mkdir($folderBinKosong, 0777, true);

        try {
            $skripBackup = base_path('scripts/deploy/backup-db.ps1');
            $isiUtuh = str_repeat('-- baris sql cadangan koat cafe ', 25)."\n-- Dump completed on 2026-11-08 05:00:00\n";
            $isiParsial = "-- dump terputus di tengah jalan tanpa penanda selesai\n";
            $hariIni = now()->format('Ymd');

            // Siapkan 4 berkas lama (> 30 hari) dan 1 berkas hari ini yang PARSIAL
            $berkasLama1 = $folderSementara.DIRECTORY_SEPARATOR.'db_uji_20260901_010000.sql';
            $berkasLama2 = $folderSementara.DIRECTORY_SEPARATOR.'db_uji_20260902_010000.sql';
            $berkasLama3 = $folderSementara.DIRECTORY_SEPARATOR.'db_uji_20260903_010000.sql';
            $berkasLama4 = $folderSementara.DIRECTORY_SEPARATOR.'db_uji_20260904_010000.sql';
            $berkasHariIniParsial = $folderSementara.DIRECTORY_SEPARATOR."db_uji_{$hariIni}_010000.sql";

            file_put_contents($berkasLama1, $isiUtuh);
            file_put_contents($berkasLama2, $isiUtuh);
            file_put_contents($berkasLama3, $isiUtuh);
            file_put_contents($berkasLama4, $isiUtuh);
            file_put_contents($berkasHariIniParsial, $isiParsial);

            touch($berkasLama1, time() - (65 * 86400));
            touch($berkasLama2, time() - (60 * 86400));
            touch($berkasLama3, time() - (55 * 86400));
            touch($berkasLama4, time() - (50 * 86400));

            // (i) & (ii): berkas hari ini parsial TIDAK menghasilkan BACKUP_SKIP, kode keluar != 0, dan berkas lama TIDAK terhapus
            $perintahGagal = sprintf(
                'powershell -NoProfile -ExecutionPolicy Bypass -File %s -FolderTujuan %s -Database db_uji -MysqlBinDir %s -LewatiBilaHariIniAda -HapusLebihDariHari 30 2>&1',
                escapeshellarg($skripBackup),
                escapeshellarg($folderSementara),
                escapeshellarg($folderBinKosong)
            );
            $keluaranGagal = [];
            $kodeGagal = 0;
            exec($perintahGagal, $keluaranGagal, $kodeGagal);

            $this->assertNotSame(0, $kodeGagal);
            $this->assertStringNotContainsString('BACKUP_SKIP:', implode("\n", $keluaranGagal));
            $this->assertFileExists($berkasLama1);
            $this->assertFileExists($berkasLama2);
            $this->assertFileExists($berkasLama3);
            $this->assertFileExists($berkasLama4);

            // (iii) & (iv): ganti berkas hari ini menjadi UTUH -> menghasilkan BACKUP_SKIP, retensi berjalan,
            // tetapi karena 3 berkas lainnya (Lama2, Lama3, Lama4) juga berusia > 30 hari, retensi menyisakan minimal 3 berkas terbaru
            // berdasarkan LastWriteTime (HariIni + Lama4 + Lama3 = 3 berkas), sehingga Lama1 dan Lama2 dihapus sementara 3 berkas terbaru tetap ada!
            file_put_contents($berkasHariIniParsial, $isiUtuh);
            touch($berkasHariIniParsial, time());

            $keluaranSkip = [];
            $kodeSkip = 0;
            exec($perintahGagal, $keluaranSkip, $kodeSkip);

            $this->assertSame(0, $kodeSkip);
            $this->assertStringContainsString('BACKUP_SKIP:', implode("\n", $keluaranSkip));
            $this->assertFileDoesNotExist($berkasLama1);
            $this->assertFileDoesNotExist($berkasLama2);
            $this->assertFileExists($berkasLama3);
            $this->assertFileExists($berkasLama4);
            $this->assertFileExists($berkasHariIniParsial);

            // Pastikan jumlah berkas .sql yang tersisa tepat 3 walaupun Lama3 & Lama4 berumur > 30 hari
            $sisaSql = glob($folderSementara.DIRECTORY_SEPARATOR.'db_uji_*.sql') ?: [];
            $this->assertCount(3, $sisaSql);
        } finally {
            foreach (glob($folderSementara.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($folderSementara);
            @rmdir($folderBinKosong);
        }
    }

    public function test_runbook_dan_skrip_deploy_sesuai_r13c6(): void
    {
        $isiRunbook = (string) file_get_contents(base_path('docs/RUNBOOK_PC_KASIR.md'));
        $this->assertStringContainsString('koat_backup', $isiRunbook);
        $this->assertStringContainsString('GRANT SELECT, SHOW VIEW, TRIGGER ON `koat_cafe_v13`.*', $isiRunbook);
        $this->assertStringContainsString('buat-berkas-opsi-backup.ps1', $isiRunbook);
        $this->assertStringContainsString('-BerkasOpsi "C:\ProgramData\KoatCafe\backup.cnf"', $isiRunbook);
        $this->assertStringContainsString('7 November 2026', $isiRunbook);
        $this->assertStringContainsString('Get-Process mysqld', $isiRunbook);
        $this->assertStringContainsString('belum diverifikasi', $isiRunbook);
        $this->assertStringNotContainsString('backup tetap otomatis berjalan', $isiRunbook);

        $isiRestore = (string) file_get_contents(base_path('scripts/deploy/restore-db.ps1'));
        $this->assertStringContainsString('MYSQL_PWD', $isiRestore);
        $this->assertStringContainsString('finally', $isiRestore);
        $this->assertStringNotContainsString('--password=$DbPassword', $isiRestore);

        $isiScheduler = (string) file_get_contents(base_path('scripts/deploy/daftarkan-scheduler.ps1'));
        $this->assertStringContainsString('BerkasOpsiBackup', $isiScheduler);
        $this->assertStringContainsString('-RestartCount 3', $isiScheduler);
        $this->assertStringContainsString('-RestartInterval', $isiScheduler);

        $isiEnv = (string) file_get_contents(base_path('.env.production.example'));
        $this->assertStringContainsString('KOAT_BACKUP_AKTIF=true', $isiEnv);
        $this->assertStringContainsString('KOAT_BACKUP_FOLDER=', $isiEnv);
        $this->assertStringContainsString('KOAT_BACKUP_OPSI=', $isiEnv);

        // Rev-2: uji urutan teks pada bagian utama buat-berkas-opsi-backup.ps1 (bukan uji perilaku ACL runtime):
        // pemanggilan pengunci folder (Set-AclFolderOpsiBackup) muncul sebelum penulis berkas (Write-BerkasOpsiBackupTanpaBom),
        // diikuti pengunci berkas (Set-AclBerkasOpsiBackup) dan pengosongan $plainPwd = $null di blok finally.
        $isiBuatOpsi = (string) file_get_contents(base_path('scripts/deploy/buat-berkas-opsi-backup.ps1'));
        $posReadHost = strpos($isiBuatOpsi, 'Read-Host');
        $this->assertNotFalse($posReadHost);
        $bagianUtamaOpsi = substr($isiBuatOpsi, (int) $posReadHost);
        $posKunciFolder = strpos($bagianUtamaOpsi, 'Set-AclFolderOpsiBackup -FolderTujuan');
        $posTulisBerkas = strpos($bagianUtamaOpsi, 'Write-BerkasOpsiBackupTanpaBom');
        $posKunciBerkas = strpos($bagianUtamaOpsi, 'Set-AclBerkasOpsiBackup -JalurTujuan');
        $this->assertNotFalse($posKunciFolder);
        $this->assertNotFalse($posTulisBerkas);
        $this->assertNotFalse($posKunciBerkas);
        $this->assertLessThan($posTulisBerkas, $posKunciFolder);
        $this->assertLessThan($posKunciBerkas, $posTulisBerkas);
        $this->assertStringContainsString('$plainPwd = $null', $bagianUtamaOpsi);

        // Rev-4: uji urutan teks pada daftarkan-scheduler.ps1: pemeriksaan hak Administrator sebelum Test-Path $BerkasOpsiBackup
        $posAdminScheduler = strpos($isiScheduler, 'WindowsBuiltInRole]::Administrator');
        $posTestPathOpsi = strpos($isiScheduler, 'Test-Path -LiteralPath $BerkasOpsiBackup');
        $this->assertNotFalse($posAdminScheduler);
        $this->assertNotFalse($posTestPathOpsi);
        $this->assertLessThan($posTestPathOpsi, $posAdminScheduler);

        // Rev-5 & Rev-6: pemeriksaan teks runbook dan pesan galat backup-db.ps1
        $this->assertStringContainsString('(minimal 512 byte)', $isiRunbook);
        $this->assertStringContainsString('`Removable`', $isiRunbook);
        $this->assertStringNotContainsString('` Removable`', $isiRunbook);
        $this->assertStringContainsString('GRANT SHOW_ROUTINE ON *.*', $isiRunbook);
        $this->assertStringContainsString('Run as Administrator', $isiRunbook);

        $isiBackupPs1 = (string) file_get_contents(base_path('scripts/deploy/backup-db.ps1'));
        $this->assertStringContainsString('Berkas opsi MySQL tidak ditemukan di: $BerkasOpsi', $isiBackupPs1);
        $this->assertStringContainsString('Administrator', $isiBackupPs1);
    }
}
