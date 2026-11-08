param(
    [string]$JalurBerkas = "C:\ProgramData\KoatCafe\backup.cnf",
    [string]$DbUser = "koat_backup",
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3306,
    [switch]$HanyaMuatFungsi
)

$ErrorActionPreference = "Stop"

function Format-IsiBerkasOpsiBackup {
    param(
        [Parameter(Mandatory = $true)][AllowEmptyString()][string]$Password,
        [string]$User = "koat_backup",
        [string]$HostDb = "127.0.0.1",
        [int]$PortDb = 3306
    )

    if ([string]::IsNullOrEmpty($Password)) {
        throw "Kata sandi pengguna backup tidak boleh kosong."
    }

    if ($Password.IndexOf([char]0) -ge 0 -or $Password.Contains("`r") -or $Password.Contains("`n")) {
        throw "Kata sandi tidak boleh mengandung karakter baris baru (CR/LF) atau karakter NUL."
    }

    # Aturan kutipan berkas opsi MySQL: bungkus dalam tanda kutip ganda, escape \ menjadi \\ dan " menjadi \"
    $passwordTerlindung = $Password.Replace('\', '\\').Replace('"', '\"')

    $baris = @(
        "[client]",
        "user=$User",
        "host=$HostDb",
        "port=$PortDb",
        "password=`"$passwordTerlindung`""
    )

    return ($baris -join "`n") + "`n"
}

function Write-BerkasOpsiBackupTanpaBom {
    param(
        [Parameter(Mandatory = $true)][string]$JalurTujuan,
        [Parameter(Mandatory = $true)][AllowEmptyString()][string]$Password,
        [string]$User = "koat_backup",
        [string]$HostDb = "127.0.0.1",
        [int]$PortDb = 3306
    )

    $isi = Format-IsiBerkasOpsiBackup -Password $Password -User $User -HostDb $HostDb -PortDb $PortDb
    $folderInduk = Split-Path -Parent $JalurTujuan
    if (-not [string]::IsNullOrWhiteSpace($folderInduk) -and (-not (Test-Path -LiteralPath $folderInduk))) {
        New-Item -ItemType Directory -Path $folderInduk -Force | Out-Null
    }

    # Wajib UTF-8 TANPA BOM (MySQL menolak berkas opsi yang diawali EF BB BF).
    $utf8TanpaBom = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($JalurTujuan, $isi, $utf8TanpaBom)
}

function Set-AclFolderOpsiBackup {
    param(
        [Parameter(Mandatory = $true)][string]$FolderTujuan
    )

    if ([string]::IsNullOrWhiteSpace($FolderTujuan)) {
        return
    }

    if (-not (Test-Path -LiteralPath $FolderTujuan)) {
        New-Item -ItemType Directory -Path $FolderTujuan -Force | Out-Null
    }

    # Gunakan SID agar tahan Windows berbahasa Indonesia:
    # S-1-5-18 = SYSTEM, S-1-5-32-544 = Administrators.
    # Matikan pewarisan (/inheritance:r) dan ganti hak eksplisit (/grant:r) dengan pewarisan objek/kontainer (OI)(CI)F
    # SEBELUM berkas opsi ditulis agar BUILTIN\Users tidak pernah sempat membaca berkas baru.
    & icacls.exe $FolderTujuan /inheritance:r /grant:r "*S-1-5-18:(OI)(CI)F" "*S-1-5-32-544:(OI)(CI)F" | Out-Null
    if ($LASTEXITCODE -ne 0) {
        throw "Gagal membatasi ACL folder opsi backup: $FolderTujuan (kode keluar $LASTEXITCODE)"
    }
}

function Set-AclBerkasOpsiBackup {
    param(
        [Parameter(Mandatory = $true)][string]$JalurTujuan
    )

    & icacls.exe $JalurTujuan /inheritance:r /grant:r "*S-1-5-18:(F)" "*S-1-5-32-544:(F)" | Out-Null
    $kodeIcacls = $LASTEXITCODE
    if ($kodeIcacls -ne 0) {
        if (Test-Path -LiteralPath $JalurTujuan) {
            Remove-Item -LiteralPath $JalurTujuan -Force -ErrorAction SilentlyContinue
        }
        throw "Gagal membatasi ACL berkas opsi backup: $JalurTujuan (kode keluar $kodeIcacls)"
    }
}

if ($HanyaMuatFungsi -or $MyInvocation.InvocationName -eq '.') {
    return
}

$identitas = [Security.Principal.WindowsIdentity]::GetCurrent()
$prinsipal = New-Object Security.Principal.WindowsPrincipal($identitas)
if (-not $prinsipal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw "Skrip ini wajib dijalankan dengan hak Administrator (Run as Administrator)."
}

$securePwd = Read-Host -Prompt "Masukkan kata sandi MySQL untuk pengguna '$DbUser'" -AsSecureString
$bstr = [IntPtr]::Zero
$plainPwd = $null
try {
    $bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePwd)
    $plainPwd = [Runtime.InteropServices.Marshal]::PtrToStringAuto($bstr)

    # 1. Buat folder induk dan kunci ACL folder lebih dulu sebelum menulis berkas berisi password
    $folderIndukUtama = Split-Path -Parent $JalurBerkas
    if (-not [string]::IsNullOrWhiteSpace($folderIndukUtama) -and (-not (Test-Path -LiteralPath $folderIndukUtama))) {
        New-Item -ItemType Directory -Path $folderIndukUtama -Force | Out-Null
    }
    Set-AclFolderOpsiBackup -FolderTujuan $folderIndukUtama

    # 2. Tulis berkas opsi tanpa BOM di dalam folder yang sudah terkunci
    Write-BerkasOpsiBackupTanpaBom `
        -JalurTujuan $JalurBerkas `
        -Password $plainPwd `
        -User $DbUser `
        -HostDb $DbHost `
        -PortDb $DbPort

    # 3. Kunci ACL berkas; bila gagal, hapus berkas yang baru ditulis sebelum melempar galat
    try {
        Set-AclBerkasOpsiBackup -JalurTujuan $JalurBerkas
    } catch {
        if (Test-Path -LiteralPath $JalurBerkas) {
            Remove-Item -LiteralPath $JalurBerkas -Force -ErrorAction SilentlyContinue
        }
        throw
    }
} finally {
    $plainPwd = $null
    if ($bstr -ne [IntPtr]::Zero) {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
    }
}

Write-Output "OPSI_BACKUP_OK: Berkas opsi backup berhasil dibuat dan dikunci di $JalurBerkas"
