param(
    [string]$RepoPath = "C:\laragon\www\koat-cafe-v13",
    [string]$FolderBackup = "D:\BackupKoatCafe",
    [string]$BerkasOpsiBackup = "C:\ProgramData\KoatCafe\backup.cnf",
    [string]$PhpExe = ""
)

$ErrorActionPreference = "Stop"

# Wajib dijalankan sebagai Administrator terlebih dahulu (folder berkas opsi backup terkunci untuk pengguna biasa).
$identitas = [Security.Principal.WindowsIdentity]::GetCurrent()
$prinsipal = New-Object Security.Principal.WindowsPrincipal($identitas)
if (-not $prinsipal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw "Skrip ini wajib dijalankan dengan hak Administrator (Run as Administrator)."
}

# R13C-4: pastikan berkas opsi kredensial backup MySQL sudah tersedia sebelum mendaftarkan tugas.
if (-not (Test-Path -LiteralPath $BerkasOpsiBackup)) {
    throw "Berkas opsi backup MySQL tidak ditemukan di '$BerkasOpsiBackup'. Jalankan scripts\deploy\buat-berkas-opsi-backup.ps1 terlebih dahulu."
}

if ([string]::IsNullOrWhiteSpace($PhpExe)) {
    $kandidatPhp = Get-Command php -ErrorAction SilentlyContinue
    if ($null -ne $kandidatPhp) {
        $PhpExe = $kandidatPhp.Source
    } else {
        throw "Tidak dapat menemukan php.exe di PATH. Berikan parameter -PhpExe secara eksplisit."
    }
}

# Idempoten: hapus tugas lama bila sudah ada sebelum membuat ulang.
$daftarNamaTugas = @(
    "KoatCafe-ScheduleRun",
    "KoatCafe-AlpaSaatNyala",
    "KoatCafe-Backup",
    "KoatCafe-BackupHarian"
)
foreach ($namaTugas in $daftarNamaTugas) {
    $tugasLama = Get-ScheduledTask -TaskName $namaTugas -ErrorAction SilentlyContinue
    if ($null -ne $tugasLama) {
        Unregister-ScheduledTask -TaskName $namaTugas -Confirm:$false
    }
}

# Berjalan sebagai SYSTEM (tanpa jendela berkedip), StartWhenAvailable, boleh di baterai,
# batas waktu eksekusi 10 menit, dan tidak menjalankan dua instans sekaligus (IgnoreNew).
$akunSystem = New-ScheduledTaskPrincipal `
    -UserId "SYSTEM" `
    -LogonType ServiceAccount `
    -RunLevel Highest

$pengaturanUmum = New-ScheduledTaskSettingsSet `
    -StartWhenAvailable `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries `
    -ExecutionTimeLimit (New-TimeSpan -Minutes 10) `
    -MultipleInstances IgnoreNew `
    -RestartCount 3 `
    -RestartInterval (New-TimeSpan -Minutes 10)

# 1. KoatCafe-ScheduleRun: pemicu saat PC menyala, diulang tiap 1 menit, menjalankan php artisan schedule:run
$aksiSchedule = New-ScheduledTaskAction `
    -Execute $PhpExe `
    -Argument "artisan schedule:run --no-interaction" `
    -WorkingDirectory $RepoPath

$pemicuSchedule = New-ScheduledTaskTrigger -AtStartup
$polaUlangMenit = New-ScheduledTaskTrigger `
    -Once `
    -At (Get-Date).Date `
    -RepetitionInterval (New-TimeSpan -Minutes 1)
$pemicuSchedule.Repetition = $polaUlangMenit.Repetition

Register-ScheduledTask `
    -TaskName "KoatCafe-ScheduleRun" `
    -Action $aksiSchedule `
    -Trigger $pemicuSchedule `
    -Principal $akunSystem `
    -Settings $pengaturanUmum `
    -Description "Menjalankan php artisan schedule:run setiap 1 menit sejak PC menyala" | Out-Null

# 2. KoatCafe-AlpaSaatNyala: pemicu saat PC menyala (tunda 2 menit), menjalankan php artisan koat:tandai-alpa
$aksiAlpa = New-ScheduledTaskAction `
    -Execute $PhpExe `
    -Argument "artisan koat:tandai-alpa --no-interaction" `
    -WorkingDirectory $RepoPath

$pemicuAlpa = New-ScheduledTaskTrigger -AtStartup
$pemicuAlpa.Delay = "PT2M"

Register-ScheduledTask `
    -TaskName "KoatCafe-AlpaSaatNyala" `
    -Action $aksiAlpa `
    -Trigger $pemicuAlpa `
    -Principal $akunSystem `
    -Settings $pengaturanUmum `
    -Description "Menandai jadwal shift yang terlewat sebagai alpa 2 menit setelah PC kasir menyala" | Out-Null

# 3. KoatCafe-Backup: pemicu harian pukul 00:30 DAN saat PC menyala (tunda 5 menit), dengan -BerkasOpsi dan -LewatiBilaHariIniAda
$skripBackup = Join-Path $RepoPath "scripts\deploy\backup-db.ps1"
$aksiBackup = New-ScheduledTaskAction `
    -Execute "powershell.exe" `
    -Argument "-NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File `"$skripBackup`" -FolderTujuan `"$FolderBackup`" -BerkasOpsi `"$BerkasOpsiBackup`" -LewatiBilaHariIniAda" `
    -WorkingDirectory $RepoPath

$pemicuBackupHarian = New-ScheduledTaskTrigger -Daily -At "00:30"
$pemicuBackupNyala = New-ScheduledTaskTrigger -AtStartup
$pemicuBackupNyala.Delay = "PT5M"

Register-ScheduledTask `
    -TaskName "KoatCafe-Backup" `
    -Action $aksiBackup `
    -Trigger @($pemicuBackupHarian, $pemicuBackupNyala) `
    -Principal $akunSystem `
    -Settings $pengaturanUmum `
    -Description "Backup harian database MySQL Koat Cafe (pukul 00:30 atau 5 menit saat PC menyala bila hari ini belum ada)" | Out-Null

Get-ScheduledTask -TaskName "KoatCafe-*"
Write-Output "SCHEDULER_OK: Tugas KoatCafe-ScheduleRun, KoatCafe-AlpaSaatNyala, dan KoatCafe-Backup berhasil didaftarkan."
