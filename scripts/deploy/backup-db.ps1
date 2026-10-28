param(
    [string]$FolderTujuan = "D:\BackupKoatCafe",
    [string]$Database = "koat_cafe_v13",
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3306,
    [string]$DbUser = "root",
    [string]$DbPassword = "",
    [string]$MysqlBinDir = ""
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path -LiteralPath $FolderTujuan)) {
    New-Item -ItemType Directory -Path $FolderTujuan -Force | Out-Null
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
    "--default-character-set=utf8mb4"
)

if (-not [string]::IsNullOrEmpty($DbPassword)) {
    $argumen += "--password=$DbPassword"
}

$argumen += @("--result-file=$berkasBackup", $Database)

& $mysqldumpExe @argumen
if ($LASTEXITCODE -ne 0) {
    throw "mysqldump gagal dengan kode keluar $LASTEXITCODE"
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
