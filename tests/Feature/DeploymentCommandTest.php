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
}
