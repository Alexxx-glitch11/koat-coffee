<#
.SYNOPSIS
    Memeriksa bahwa pekerjaan agen tetap di dalam lingkup tugasnya. Dijalankan oleh PEMILIK, bukan oleh agen.

.DESCRIPTION
    Membandingkan semua perubahan (yang sudah di-commit, yang belum, dan file baru) terhadap cabang dasar.
    Melapor PELANGGARAN bila ada: file di luar lingkup, dokumen terkunci berubah, migration lama diubah,
    tes lama diubah atau dihapus di luar daftar adaptasi, tes yang dilewati, pola berbahaya pada baris baru,
    BOM, atau .env terlacak git. Keluar dengan kode 1 bila ada pelanggaran.

    Saran: simpan SALINAN skrip ini dan berkas kunci di luar repo (misalnya di Desktop) dan jalankan salinan itu,
    supaya agen tidak bisa mengubahnya.

.EXAMPLE
    # Sekali saja, setelah menaruh dokumen aturan di repo (dan setiap kali pemilik sengaja mengubahnya):
    powershell -File scripts\dev\periksa-lingkup.ps1 -BuatKunci

    # Setelah agen selesai satu tugas:
    powershell -File scripts\dev\periksa-lingkup.ps1 -Tugas T13A -Dasar stage/T9-deployment
#>
[CmdletBinding()]
param(
    [string]$Tugas,
    [string]$Dasar,
    [switch]$BuatKunci,
    [string]$BerkasKunci = 'docs/KUNCI.txt',
    [string]$BerkasLingkup = 'docs/LINGKUP.psd1'
)

$ErrorActionPreference = 'Stop'

# Dokumen yang tidak boleh diubah agen. Daftar ini sengaja ditulis di skrip, bukan dibaca dari berkas lain.
$dokumenTerkunci = @('AGENTS.md', 'docs/PRD.md', 'docs/KEPUTUSAN.md', 'docs/LINGKUP.psd1')

function JalankanGit {
    # stderr sengaja dibuang (2>$null): di Windows PowerShell 5.1, 2>&1 bersama $ErrorActionPreference='Stop'
    # mengubah peringatan git (misalnya soal CRLF) menjadi galat yang menghentikan skrip.
    $eapLama = $ErrorActionPreference; $ErrorActionPreference = 'Continue'; try { $keluaran = & git @args 2>$null } finally { $ErrorActionPreference = $eapLama }
    if ($LASTEXITCODE -ne 0) { throw "git gagal (kode $LASTEXITCODE): git $($args -join ' ')" }
    return @($keluaran | ForEach-Object { "$_" })
}

$akar = ([string](JalankanGit rev-parse --show-toplevel | Select-Object -First 1)).Trim()
Set-Location $akar

function JalurFisik([string]$jalur) {
    if ([System.IO.Path]::IsPathRooted($jalur)) { return $jalur }
    return (Join-Path $akar $jalur)
}

# ---------------------------------------------------------------- mode membuat kunci
if ($BuatKunci) {
    $baris = foreach ($f in $dokumenTerkunci) {
        if (-not (Test-Path -LiteralPath $f)) { throw "Dokumen terkunci tidak ditemukan: $f" }
        (Get-FileHash -Algorithm SHA256 -LiteralPath $f).Hash.ToLower() + '  ' + $f
    }
    [System.IO.File]::WriteAllText((JalurFisik $BerkasKunci), (($baris -join "`n") + "`n"), (New-Object System.Text.UTF8Encoding($false)))
    Write-Host "Kunci ditulis ke $BerkasKunci :" -ForegroundColor Green
    $baris | ForEach-Object { Write-Host "  $_" }
    Write-Host "Commit berkas ini. Jangan biarkan agen mengubahnya."
    exit 0
}

if (-not $Tugas -or -not $Dasar) { throw 'Wajib: -Tugas <T13A|T13B|T10|T11|T12> -Dasar <cabang dasar>' }

$pelanggaran = New-Object System.Collections.Generic.List[string]
$peringatan = New-Object System.Collections.Generic.List[string]

# ---------------------------------------------------------------- konfigurasi lingkup
$konfig = Import-PowerShellDataFile -Path (JalurFisik $BerkasLingkup)
if (-not $konfig.Tugas.ContainsKey($Tugas)) { throw "Tugas tidak dikenal di ${BerkasLingkup}: $Tugas" }
$polaFile = @($konfig.Tugas[$Tugas].File)
$tesLama = @($konfig.Tugas[$Tugas].TesLamaBolehDiadaptasi)

# ---------------------------------------------------------------- dokumen terkunci
$berkasKunciFisik = JalurFisik $BerkasKunci
if (-not (Test-Path -LiteralPath $berkasKunciFisik)) {
    $pelanggaran.Add("Berkas kunci tidak ada ($BerkasKunci). Jalankan sekali dengan -BuatKunci.")
} else {
    foreach ($l in (Get-Content -LiteralPath $berkasKunciFisik | Where-Object { $_.Trim() })) {
        $bagian = $l -split '\s+', 2
        $hashTercatat = $bagian[0]; $f = $bagian[1].Trim()
        if (-not (Test-Path -LiteralPath $f)) { $pelanggaran.Add("Dokumen terkunci HILANG: $f"); continue }
        $hashSekarang = (Get-FileHash -Algorithm SHA256 -LiteralPath $f).Hash.ToLower()
        if ($hashSekarang -ne $hashTercatat) { $pelanggaran.Add("Dokumen terkunci BERUBAH: $f") }
    }
    foreach ($f in $dokumenTerkunci) {
        if (-not (Select-String -LiteralPath $berkasKunciFisik -SimpleMatch $f -Quiet)) { $pelanggaran.Add("Dokumen terkunci tidak tercantum di berkas kunci: $f") }
    }
}

# ---------------------------------------------------------------- daftar file yang berubah
$diCommit = JalankanGit diff --name-only --no-renames "$Dasar...HEAD"
$diKerja = JalankanGit status --porcelain --untracked-files=all | Where-Object { $_.Length -gt 3 } | ForEach-Object { $_.Substring(3).Trim('"') }
$berubah = @($diCommit) + @($diKerja) | Where-Object { $_ } | ForEach-Object { $_ -replace '\\', '/' } | Sort-Object -Unique

function AdaDiDasar([string]$f) {
    $eapLama = $ErrorActionPreference; $ErrorActionPreference = 'Continue'; try { & git cat-file -e "$($Dasar):$f" 2>$null | Out-Null } finally { $ErrorActionPreference = $eapLama }
    return ($LASTEXITCODE -eq 0)
}

foreach ($f in $berubah) {
    $ada = AdaDiDasar $f
    $adaSekarang = Test-Path -LiteralPath $f

    if ($f -eq 'docs/KUNCI.txt' -or $f -eq $BerkasKunci -or $dokumenTerkunci -contains $f) { $pelanggaran.Add("File terkunci disentuh: $f"); continue }

    $diizinkan = $false
    foreach ($p in $polaFile) { if ($f -like $p) { $diizinkan = $true; break } }
    if (-not $diizinkan) { $pelanggaran.Add("Di luar lingkup ${Tugas}: $f"); continue }

    if ($f -like 'database/migrations/*' -and $ada) { $pelanggaran.Add("Migration LAMA diubah atau dihapus: $f") }

    if ($f -like 'tests/*' -and $ada) {
        if (-not $adaSekarang) { $pelanggaran.Add("Tes lama DIHAPUS: $f"); continue }
        if ($tesLama -notcontains $f) { $pelanggaran.Add("Tes lama diubah di luar daftar adaptasi: $f"); continue }
        # Hitung assertion yang hilang dan yang ditambahkan pada tes lama ini (di mana pun posisinya dalam baris).
        $polaAssert = '->(assert\w*|expect\w*|harapkan\w+)\(|\bself::assert\w*\('
        $diffTes = JalankanGit diff -U0 $Dasar -- $f
        $barisHilang = @($diffTes | Where-Object { $_ -match '^-' -and $_ -notmatch '^---' })
        $barisTambah = @($diffTes | Where-Object { $_ -match '^\+' -and $_ -notmatch '^\+\+\+' })
        $jumlahHilang = 0; foreach ($b in $barisHilang) { $jumlahHilang += [regex]::Matches($b, $polaAssert).Count }
        $jumlahTambah = 0; foreach ($b in $barisTambah) { $jumlahTambah += [regex]::Matches($b, $polaAssert).Count }
        if ($jumlahHilang -gt $jumlahTambah) {
            $pelanggaran.Add("Tes lama ${f}: jumlah assertion BERKURANG ($jumlahHilang dihapus, $jumlahTambah ditambah).")
        }
        if ($jumlahHilang -gt 0) {
            $peringatan.Add("Tes lama ${f}: $jumlahHilang assertion dihapus atau diubah, $jumlahTambah ditambah. Tinjau manual agar tidak ada yang dilemahkan:")
            $barisHilang | Where-Object { [regex]::IsMatch($_, $polaAssert) } | ForEach-Object { $peringatan.Add("    $_") }
        }
    }

    if ($adaSekarang -and $f -like '*.php') {
        $b = [System.IO.File]::ReadAllBytes((Join-Path $akar $f))
        if ($b.Length -ge 3 -and $b[0] -eq 0xEF -and $b[1] -eq 0xBB -and $b[2] -eq 0xBF) { $pelanggaran.Add("File berisi BOM: $f") }
    }
}

# ---------------------------------------------------------------- pola berbahaya pada baris BARU
$polaTerlarang = 'markTestSkipped|markTestIncomplete|->skip\(|expectNotToPerformAssertions|@group\s+skip|withoutMiddleware|\bdd\(|\bdump\(|var_dump\(|\{!!'
$polaWaspada = 'migrate:fresh|migrate:reset|db:wipe|reset --hard|push --force|clean -fd'

$barisBaru = New-Object System.Collections.Generic.List[string]
JalankanGit diff -U0 $Dasar | Where-Object { $_ -match '^\+' -and $_ -notmatch '^\+\+\+' } | ForEach-Object { $barisBaru.Add($_) }
foreach ($u in (JalankanGit ls-files --others --exclude-standard)) {
    if ($u -match '\.(php|ps1|md|blade\.php)$' -and (Test-Path -LiteralPath $u)) {
        Get-Content -LiteralPath $u | ForEach-Object { $barisBaru.Add("+" + $_) }
    }
}
foreach ($b in $barisBaru) {
    if ($b -match $polaTerlarang) { $pelanggaran.Add("Pola terlarang pada baris baru: $($b.Trim())") }
    elseif ($b -match $polaWaspada) { $peringatan.Add("Perintah berisiko tertulis pada baris baru (pastikan hanya dokumentasi atau tes): $($b.Trim())") }
}

# ---------------------------------------------------------------- .env
if ((JalankanGit ls-files .env .env.production .env.local | Where-Object { $_ }).Count -gt 0) { $pelanggaran.Add('.env terlacak oleh git.') }

# ---------------------------------------------------------------- laporan
Write-Host ''
Write-Host "Tugas: $Tugas   Dasar: $Dasar   File berubah: $($berubah.Count)" -ForegroundColor Cyan
$berubah | ForEach-Object { Write-Host "  $_" }
Write-Host ''

if ($peringatan.Count -gt 0) {
    Write-Host "PERINGATAN ($($peringatan.Count)) - perlu mata manusia:" -ForegroundColor Yellow
    $peringatan | ForEach-Object { Write-Host "  $_" -ForegroundColor Yellow }
    Write-Host ''
}

if ($pelanggaran.Count -gt 0) {
    Write-Host "PELANGGARAN ($($pelanggaran.Count)):" -ForegroundColor Red
    $pelanggaran | ForEach-Object { Write-Host "  $_" -ForegroundColor Red }
    Write-Host ''
    Write-Host 'HASIL: DITOLAK. Pekerjaan ini tidak boleh di-merge. Kembalikan ke agen dengan daftar di atas.' -ForegroundColor Red
    exit 1
}

Write-Host 'HASIL: lingkup bersih. Ini BELUM berarti benar. Lanjutkan pemeriksaan:' -ForegroundColor Green
Write-Host '  Get-ChildItem Env:DB_*                    (harus kosong)'
Write-Host '  php artisan test 2>&1 | Select-Object -Last 6'
Write-Host '  php tests\Konkurensi\jalankan.php 10      (bila menyentuh antrean, absensi, jadwal, izin, remake, pesanan, sejawat)'
Write-Host '  lalu kirim laporan agen + keluaran ini + keluaran perintah di atas untuk ditinjau.'
exit 0
