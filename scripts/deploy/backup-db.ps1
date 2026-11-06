param(
    [string]$FolderTujuan = "D:\BackupKoatCafe",
    [string]$Database = "koat_cafe_v13",
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3306,
    [string]$DbUser = "root",
    [string]$DbPassword = "",
    [string]$MysqlBinDir = "",
    [switch]$LewatiBilaHariIniAda,
    [int]$HapusLebihDariHari = 30
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path -LiteralPath $FolderTujuan)) {
    New-Item -ItemType Directory -Path $FolderTujuan -Force | Out-Null
}

# Retensi: hapus hanya berkas yang cocok dengan pola nama backup (${Database}_YYYYMMDD_HHMMSS.sql)
# di dalam folder backup yang usianya melebihi $HapusLebihDariHari hari.
$polaNamaBackup = "^$([regex]::Escape($Database))_\d{8}_\d{6}\.sql$"
if ($HapusLebihDariHari -gt 0) {
    $batasWaktu = (Get-Date).AddDays(-$HapusLebihDariHari)
    Get-ChildItem -LiteralPath $FolderTujuan -File -ErrorAction SilentlyContinue |
        Where-Object { $_.Name -match $polaNamaBackup -and $_.LastWriteTime -lt $batasWaktu } |
        ForEach-Object { Remove-Item -LiteralPath $_.FullName -Force }
}

$tanggalHariIni = Get-Date -Format "yyyyMMdd"
$polaHariIni = "^$([regex]::Escape($Database))_${tanggalHariIni}_\d{6}\.sql$"
if ($LewatiBilaHariIniAda) {
    $sudahAdaHariIni = Get-ChildItem -LiteralPath $FolderTujuan -File -ErrorAction SilentlyContinue |
        Where-Object { $_.Name -match $polaHariIni -and $_.Length -ge 512 } |
        Select-Object -First 1
    if ($null -ne $sudahAdaHariIni) {
        Write-Output "BACKUP_SKIP: $($sudahAdaHariIni.FullName) sudah ada untuk hari ini."
        exit 0
    }
}

if ([string]::IsNullOrWhiteSpace($MysqlBinDir)) {
    $kandidat = Get-ChildItem -Path "C:\laragon\bin\mysql" -Directory -ErrorAction SilentlyContinue |
        Sort-Object Name -Descending |
        Select-Object -First 1
    if ($null -ne $kandidat) {
        $MysqlBinDir = Join-Path $kandidat.FullName "bin"
    }
}

$mysqldumpExe = if (-not [string]::IsNullOrWhiteSpace($MysqlBinDir)) {
    Join-Path $MysqlBinDir "mysqldump.exe"
} else {
    "mysqldump"
}

$capWaktu = Get-Date -Format "yyyyMMdd_HHmmss"
$berkasBackup = Join-Path $FolderTujuan "${Database}_${capWaktu}.sql"

$argumen = @(
    "--host=$DbHost",
    "--port=$DbPort",
    "--user=$DbUser",
    "--single-transaction",
    "--routines",
    "--triggers",
    "--default-character-set=utf8mb4",
    "--result-file=$berkasBackup",
    $Database
)

# Kata sandi MySQL dikirim lewat variabel lingkungan MYSQL_PWD, bukan argumen baris perintah.
$mysqlPwdLama = $env:MYSQL_PWD
try {
    if (-not [string]::IsNullOrEmpty($DbPassword)) {
        $env:MYSQL_PWD = $DbPassword
    }
    & $mysqldumpExe @argumen
    $kodeKeluar = $LASTEXITCODE
} finally {
    $env:MYSQL_PWD = $mysqlPwdLama
}

if ($kodeKeluar -ne 0) {
    throw "mysqldump gagal dengan kode keluar $kodeKeluar"
}

if (-not (Test-Path -LiteralPath $berkasBackup)) {
    throw "Berkas backup tidak ditemukan di $berkasBackup"
}

$ukuran = (Get-Item -LiteralPath $berkasBackup).Length
$barisTerakhir = (Get-Content -LiteralPath $berkasBackup -Tail 5) -join "`n"

if ($ukuran -lt 512 -or ($barisTerakhir -notmatch "Dump completed")) {
    throw "Berkas backup tidak utuh ($ukuran byte)."
}

Write-Output "BACKUP_OK: $berkasBackup ($ukuran byte)"
