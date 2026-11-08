<?php

namespace Tests\Feature;

use Dotenv\Dotenv;
use Tests\TestCase;

class EnvContohTest extends TestCase
{
    public function test_env_production_example_dapat_diparse_dotenv_dan_memuat_variabel_backup(): void
    {
        $jalur = base_path('.env.production.example');
        $this->assertFileExists($jalur);

        $isi = (string) file_get_contents($jalur);
        $hasil = Dotenv::parse($isi);

        $this->assertSame('true', $hasil['KOAT_BACKUP_AKTIF'] ?? null);
        $this->assertSame('D:\BackupKoatCafe', $hasil['KOAT_BACKUP_FOLDER'] ?? null);
        $this->assertSame('C:\ProgramData\KoatCafe\backup.cnf', $hasil['KOAT_BACKUP_OPSI'] ?? null);
    }

    public function test_blok_dotenv_pada_runbook_dapat_diparse_dotenv_dan_memuat_variabel_backup(): void
    {
        $jalurRunbook = base_path('docs/RUNBOOK_PC_KASIR.md');
        $this->assertFileExists($jalurRunbook);

        $isiRunbook = (string) file_get_contents($jalurRunbook);
        $cocok = preg_match('/```dotenv\s*\R(.*?)\R\s*```/s', $isiRunbook, $tangkapan);
        $this->assertSame(1, $cocok, 'Blok kode ```dotenv tidak ditemukan di docs/RUNBOOK_PC_KASIR.md.');

        $hasil = Dotenv::parse($tangkapan[1]);

        $this->assertSame('true', $hasil['KOAT_BACKUP_AKTIF'] ?? null);
        $this->assertSame('D:\BackupKoatCafe', $hasil['KOAT_BACKUP_FOLDER'] ?? null);
        $this->assertSame('C:\ProgramData\KoatCafe\backup.cnf', $hasil['KOAT_BACKUP_OPSI'] ?? null);
    }
}
