param(
    [string]$RepoPath = "C:\laragon\www\koat-cafe-v13",
    [string]$FolderBackup = "D:\BackupKoatCafe",
    [string]$PhpExe = ""
)

$ErrorActionPreference = "Stop"

if ([string]::IsNullOrWhiteSpace($PhpExe)) {
    $kandidatPhp = Get-Command php -ErrorAction SilentlyContinue
    if ($null -ne $kandidatPhp) {
        $PhpExe = $kandidatPhp.Source
    } else {
        throw "Tidak dapat menemukan php.exe di PATH. Berikan parameter -PhpExe secara eksplisit."
    }
}

$aksiSchedule = New-ScheduledTaskAction `
    -Execute $PhpExe `
    -Argument "artisan schedule:run --no-interaction" `
    -WorkingDirectory $RepoPath

$pemicuMenit = New-ScheduledTaskTrigger `
    -Once `
    -At (Get-Date).Date `
    -RepetitionInterval (New-TimeSpan -Minutes 1) `
    -RepetitionDuration (New-TimeSpan -Days 3650)

Register-ScheduledTask `
    -TaskName "KoatCafe-ScheduleRun" `
    -Action $aksiSchedule `
    -Trigger $pemicuMenit `
    -Description "Menjalankan Laravel scheduler (koat:tandai-alpa) setiap menit untuk Koat Cafe" `
    -Force | Out-Null

$skripBackup = Join-Path $RepoPath "scripts\deploy\backup-db.ps1"
$aksiBackup = New-ScheduledTaskAction `
    -Execute "powershell.exe" `
    -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$skripBackup`" -FolderTujuan `"$FolderBackup`"" `
    -WorkingDirectory $RepoPath

$pemicuHarian = New-ScheduledTaskTrigger -Daily -At 04:00AM

Register-ScheduledTask `
    -TaskName "KoatCafe-BackupHarian" `
    -Action $aksiBackup `
    -Trigger $pemicuHarian `
    -Description "Backup harian database MySQL Koat Cafe ke media eksternal" `
    -Force | Out-Null

Write-Output "SCHEDULER_OK: Tugas KoatCafe-ScheduleRun dan KoatCafe-BackupHarian berhasil didaftarkan."
