param(
    [Parameter(Mandatory = $true)]
    [string]$BerkasSql,
    [string]$DatabaseTujuan = "koat_cafe_v13_restore_check",
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3306,
    [string]$DbUser = "root",
    [string]$DbPassword = "",
    [string]$MysqlBinDir = "",
    [switch]$IzinkanTimpaProduksi
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path -LiteralPath $BerkasSql)) {
    throw "Berkas SQL tidak ditemukan: $BerkasSql"
}

if ((-not $DatabaseTujuan.EndsWith("_restore_check", [System.StringComparison]::OrdinalIgnoreCase)) -and (-not $IzinkanTimpaProduksi)) {
    throw "Menolak memulihkan ke database '$DatabaseTujuan' karena namanya tidak berakhiran '_restore_check' (gunakan saklar -IzinkanTimpaProduksi untuk menimpa database produksi)."
}

if ([string]::IsNullOrWhiteSpace($MysqlBinDir)) {
    $kandidat = Get-ChildItem -Path "C:\laragon\bin\mysql" -Directory -ErrorAction SilentlyContinue |
        Sort-Object Name -Descending |
        Select-Object -First 1
    if ($null -ne $kandidat) {
        $MysqlBinDir = Join-Path $kandidat.FullName "bin"
    }
}

$mysqlExe = if (-not [string]::IsNullOrWhiteSpace($MysqlBinDir)) {
    Join-Path $MysqlBinDir "mysql.exe"
} else {
    "mysql"
}

$argDasar = @(
    "--host=$DbHost",
    "--port=$DbPort",
    "--user=$DbUser",
    "--default-character-set=utf8mb4"
)

# Kata sandi MySQL dikirim lewat variabel lingkungan MYSQL_PWD (dipulihkan di finally), bukan --password= di baris perintah.
$mysqlPwdLama = $env:MYSQL_PWD
try {
    if (-not [string]::IsNullOrEmpty($DbPassword)) {
        $env:MYSQL_PWD = $DbPassword
    }

    # Buat database tujuan bila belum ada
    & $mysqlExe @argDasar -e "CREATE DATABASE IF NOT EXISTS ``$DatabaseTujuan`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    if ($LASTEXITCODE -ne 0) {
        throw "Gagal menyiapkan database tujuan $DatabaseTujuan"
    }

    # Impor berkas SQL menggunakan opsi source agar aman untuk berkas besar
    $pathMaju = ($BerkasSql -replace '\\', '/')
    & $mysqlExe @argDasar $DatabaseTujuan -e "SOURCE $pathMaju;"
    if ($LASTEXITCODE -ne 0) {
        throw "Pemulihan database gagal dengan kode keluar $LASTEXITCODE"
    }

    $jumlahTabel = & $mysqlExe @argDasar -N -s $DatabaseTujuan -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$DatabaseTujuan';"
    Write-Output "RESTORE_OK: $DatabaseTujuan ($jumlahTabel tabel terpulihkan)"
} finally {
    $env:MYSQL_PWD = $mysqlPwdLama
}
