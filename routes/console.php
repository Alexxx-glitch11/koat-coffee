<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// F-38: PC kasir dimatikan setiap malam sehingga tidak ada jaminan PC menyala pada pukul 03:30 dini hari.
// Perintah koat:tandai-alpa bersifat idempoten dan hanya menandai jadwal yang jendela shiftnya sudah berakhir,
// sehingga aman dijalankan setiap jam (hourly) saat PC menyala.
\Illuminate\Support\Facades\Schedule::command('koat:tandai-alpa')->hourly();

// F-C4 (R13C-4): Jaring pengaman backup database per jam (-LewatiBilaHariIniAda) saat Laragon/MySQL sudah hidup.
// Hanya aktif bila config('koat.backup.aktif') bernilai true (bawaan false); kredensial dibaca dari berkas opsi MySQL
// tanpa pernah meneruskan kata sandi di baris perintah.
\Illuminate\Support\Facades\Schedule::exec('powershell.exe', [
    '-NoProfile',
    '-NonInteractive',
    '-ExecutionPolicy',
    'Bypass',
    '-File',
    base_path('scripts/deploy/backup-db.ps1'),
    '-FolderTujuan',
    (string) config('koat.backup.folder', 'D:\\BackupKoatCafe'),
    '-BerkasOpsi',
    (string) config('koat.backup.opsi', 'C:\\ProgramData\\KoatCafe\\backup.cnf'),
    '-LewatiBilaHariIniAda',
])
    ->hourly()
    ->withoutOverlapping(30)
    ->when(fn (): bool => (bool) config('koat.backup.aktif', false));
