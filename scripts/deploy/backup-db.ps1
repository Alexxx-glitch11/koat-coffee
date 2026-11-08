param(
    [string]$FolderTujuan = "D:\BackupKoatCafe",
    [string]$Database = "koat_cafe_v13",
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3306,
    [string]$DbUser = "root",
    [string]$DbPassword = "",
    [string]$BerkasOpsi = "",
    [string]$MysqlBinDir = "",
    [switch]$LewatiBilaHariIniAda,
    [int]$HapusLebihDariHari = 30,
    [switch]$HanyaCetakArgumen
)

$ErrorActionPreference = "Stop"

function Test-BerkasBackupUtuh {
    param([Parameter(Mandatory = $true)][string]$JalurBerkas)

    if (-not (Test-Path -LiteralPath $JalurBerkas)) {
        return $false
    }

    $item = Get-Item -LiteralPath $JalurBerkas -ErrorAction SilentlyContinue
    if ($null -eq $item -or $item.Length -lt 512) {
        return $false
    }

    $barisTerakhir = (Get-Content -LiteralPath $JalurBerkas -Tail 5 -ErrorAction SilentlyContinue) -join "`n"
    return ($barisTerakhir -match "Dump completed")
}

function Invoke-RetensiBackup {
    param(
        [Parameter(Mandatory = $true)][string]$Folder,
        [Parameter(Mandatory = $true)][string]$PolaNama,
        [Parameter(Mandatory = $true)][int]$HariRetensi
    )

    if ($HariRetensi -le 0) {
        return
    }

    $semuaBackup = @(Get-ChildItem -LiteralPath $Folder -File -ErrorAction SilentlyContinue |
        Where-Object { $_.Name -match $PolaNama } |
        Sort-Object -Property LastWriteTime -Descending)

    # F-C4 (R13C-5): selalu menyisakan minimal 3 berkas backup terbaru berdasarkan LastWriteTime.
    if ($semuaBackup.Count -le 3) {
        return
    }

    $batasWaktu = (Get-Date).AddDays(-$HariRetensi)
    $kandidatHapus = $semuaBackup | Select-Object -Skip 3
    foreach ($berkas in $kandidatHapus) {
        if ($berkas.LastWriteTime -lt $batasWaktu) {
            Remove-Item -LiteralPath $berkas.FullName -Force -ErrorAction SilentlyContinue
        }
    }
}

$capWaktu = Get-Date -Format "yyyyMMdd_HHmmss"
$berkasBackup = Join-Path $FolderTujuan "${Database}_${capWaktu}.sql"

# R13C-2: bila -BerkasOpsi diisi, --defaults-extra-file menjadi argumen PERTAMA dan --user tidak ditambahkan.
$argumen = @()
if (-not [string]::IsNullOrWhiteSpace($BerkasOpsi)) {
    $argumen += "--defaults-extra-file=$BerkasOpsi"
    $argumen += "--host=$DbHost"
    $argumen += "--port=$DbPort"
} else {
    $argumen += "--host=$DbHost"
    $argumen += "--port=$DbPort"
    $argumen += "--user=$DbUser"
}

$argumen += @(
    "--no-tablespaces",
    "--single-transaction",
    "--routines",
    "--triggers",
    "--default-character-set=utf8mb4",
    "--result-file=$berkasBackup",
    $Database
)

if ($HanyaCetakArgumen) {
    foreach ($a in $argumen) {
        Write-Output $a
    }
    exit 0
}

if ((-not [string]::IsNullOrWhiteSpace($BerkasOpsi)) -and (-not (Test-Path -LiteralPath $BerkasOpsi))) {
    throw "Berkas opsi MySQL tidak ditemukan di: $BerkasOpsi (berkas tersebut hanya dapat dibaca Administrator; jalankan skrip ini sebagai Administrator / Run as Administrator)."
}

if (-not (Test-Path -LiteralPath $FolderTujuan)) {
    New-Item -ItemType Directory -Path $FolderTujuan -Force | Out-Null
}

$polaNamaBackup = "^$([regex]::Escape($Database))_\d{8}_\d{6}\.sql$"
$tanggalHariIni = Get-Date -Format "yyyyMMdd"
$polaHariIni = "^$([regex]::Escape($Database))_${tanggalHariIni}_\d{6}\.sql$"

# R13C-5: -LewatiBilaHariIniAda hanya menghitung berkas hari ini yang UTUH (>= 512 byte dan memuat 'Dump completed').
if ($LewatiBilaHariIniAda) {
    $sudahAdaHariIni = Get-ChildItem -LiteralPath $FolderTujuan -File -ErrorAction SilentlyContinue |
        Where-Object { $_.Name -match $polaHariIni -and (Test-BerkasBackupUtuh -JalurBerkas $_.FullName) } |
        Sort-Object -Property LastWriteTime -Descending |
        Select-Object -First 1
    if ($null -ne $sudahAdaHariIni) {
        Invoke-RetensiBackup -Folder $FolderTujuan -PolaNama $polaNamaBackup -HariRetensi $HapusLebihDariHari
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

# Kata sandi MySQL untuk pemakaian manual dikirim lewat variabel lingkungan MYSQL_PWD, bukan argumen baris perintah.
$mysqlPwdLama = $env:MYSQL_PWD
$kodeKeluar = 1
$pesanGalatEksekusi = $null
try {
    if ([string]::IsNullOrWhiteSpace($BerkasOpsi) -and (-not [string]::IsNullOrEmpty($DbPassword))) {
        $env:MYSQL_PWD = $DbPassword
    }
    & $mysqldumpExe @argumen
    $kodeKeluar = $LASTEXITCODE
} catch {
    $pesanGalatEksekusi = $_.Exception.Message
    $kodeKeluar = 1
} finally {
    $env:MYSQL_PWD = $mysqlPwdLama
}

if ($null -ne $pesanGalatEksekusi -or $kodeKeluar -ne 0) {
    if (Test-Path -LiteralPath $berkasBackup) {
        Remove-Item -LiteralPath $berkasBackup -Force -ErrorAction SilentlyContinue
    }
    if ($null -ne $pesanGalatEksekusi) {
        throw "mysqldump gagal dijalankan: $pesanGalatEksekusi"
    }
    throw "mysqldump gagal dengan kode keluar $kodeKeluar"
}

if (-not (Test-BerkasBackupUtuh -JalurBerkas $berkasBackup)) {
    $ukuranGagal = if (Test-Path -LiteralPath $berkasBackup) { (Get-Item -LiteralPath $berkasBackup).Length } else { 0 }
    if (Test-Path -LiteralPath $berkasBackup) {
        Remove-Item -LiteralPath $berkasBackup -Force -ErrorAction SilentlyContinue
    }
    throw "Berkas backup tidak utuh ($ukuranGagal byte) dan telah dihapus."
}

$ukuran = (Get-Item -LiteralPath $berkasBackup).Length
Invoke-RetensiBackup -Folder $FolderTujuan -PolaNama $polaNamaBackup -HariRetensi $HapusLebihDariHari
Write-Output "BACKUP_OK: $berkasBackup ($ukuran byte)"
