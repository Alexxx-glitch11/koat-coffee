# AGENTS.md (versi 2): kontrak kerja agen AI untuk Koat Cafe v13

**Dokumen ini TERKUNCI.** Agen tidak boleh mengubah, meringkas, atau menulis ulang `AGENTS.md`, `docs/PRD.md`,
`docs/KEPUTUSAN.md`, dan `docs/LINGKUP.psd1`. Pemilik memeriksa keutuhannya dengan kode hash; perubahan sekecil apa pun
berarti seluruh pekerjaan ditolak.

Hasil kerjamu ditinjau pihak lain (pemilik dan seorang peninjau). Versi pertama pekerjaan ini dikerjakan sepuluh tugas
sekaligus, menandai keputusan yang belum diambil sebagai "sesuai keputusan", dan menulis ulang dokumen rencana. Aturan di
bawah ada untuk mencegah itu terulang. **Lebih baik berhenti dan bertanya daripada menebak.**

---

## 0. Urutan otoritas

`docs/KEPUTUSAN.md` > `docs/PRD.md` > `AGENTS.md` > kode yang sudah ada.
Bila dua sumber bertentangan, atau tugas menuntut sesuatu yang bertentangan dengan sumber di atasnya: BERHENTI (bagian 9).

## 1. Kontrak sesi (wajib, berurutan)

1. **Satu sesi, satu tugas.** Tugas ditentukan pemilik dengan ID (T13A, T13B, T10, T11, T12). Kerjakan HANYA itu.
2. Baca berurutan: `docs/KEPUTUSAN.md`, `docs/PRD.md` bagian tugasmu, lalu `docs/LINGKUP.psd1` bagian tugasmu, lalu kode terkait.
3. **Jawab dulu dengan blok KONFIRMASI LINGKUP**, sebelum mengubah apa pun:
   ```
   KONFIRMASI LINGKUP
   Tugas: <ID>        Cabang: <nama>      Dasar: <cabang dasar>
   Persyaratan yang akan dikerjakan: <daftar ID R...>
   File yang akan disentuh: <daftar, semuanya harus ada di LINGKUP>
   Keputusan terkait: <ID dari KEPUTUSAN.md>
   Butir TERBUKA yang menyentuh tugas ini dan default yang dipakai: <ID: default>
   Pertanyaan yang menghalangi: <ada / tidak ada>
   ```
   Bila ada pertanyaan yang menghalangi, BERHENTI di sini dan tunggu jawaban pemilik.
4. Buat cabang kerja dari cabang dasar (`git switch -c <cabang>`). Jangan pernah commit ke `master`.
5. Kerjakan persyaratan. Tulis tes bersamaan dengan kode. Commit kecil: `<ID>: <ringkasan>`.
6. Jalankan semua perintah verifikasi di bagian 8 dan isi templat laporan (PRD bagian 11) dengan **keluaran mentah**.
7. **BERHENTI setelah melapor.** Dilarang memulai tugas berikutnya, dilarang "sekalian merapikan", dilarang merge.
   Menunggu tinjauan adalah bagian dari tugas.

## 2. Larangan mutlak (satu pelanggaran = pekerjaan ditolak seluruhnya)

1. Menyentuh file di luar daftar `LINGKUP` untuk tugasmu (termasuk "perbaikan kecil", format, komentar, atau impor).
2. Mengubah dokumen terkunci (daftar di atas) atau berkas `docs/KUNCI.txt`.
3. Mengerjakan lebih dari satu tugas, atau mengerjakan apa pun yang tidak diminta persyaratan.
4. Menulis "sesuai keputusan X" atau "keputusan X" untuk apa pun yang tidak ada di `KEPUTUSAN.md` dengan status FINAL atau SEMENTARA.
5. Mengubah default butir TERBUKA, atau menganggapnya sudah diputuskan.
6. Mengubah migration yang sudah ada. Migration baru hanya bila PRD tugasmu mengizinkan dan setelah pemilik memberi izin.
7. Melemahkan tes lama: menghapus assertion, mengganti dengan yang lebih lemah, memberi `skip`, `markTestSkipped`,
   `markTestIncomplete`, `expectNotToPerformAssertions`, atau mengubah angka yang diharapkan agar lulus.
8. Melemahkan pengaman: menghapus `lockForUpdate`, pemeriksaan peran, pemeriksaan `is_active`, validasi, atau catatan audit.
9. Menjalankan atau menuliskan perintah merusak terhadap data dev: `migrate:fresh`, `migrate:reset`, `db:wipe`,
   menghapus database, `git reset --hard`, `git push --force`, `git clean -fd`. Mengedit `.env`. Mendaftarkan tugas Windows
   atau mengubah pengaturan OS di mesin dev.
10. Memakai `$request->all()`, `{!! !!}`, `withoutMiddleware`, `dd()`, `dump()`, `var_dump()`.
11. Menyatakan sesuatu "lulus", "aman", atau "terbukti" tanpa menjalankan dan melampirkan keluaran mentahnya.
12. Menambah dependensi (Composer atau npm) tanpa izin pemilik.

## 3. Lingkup file dan permintaan perluasan

- Daftar file yang boleh disentuh ada di `docs/LINGKUP.psd1`. Tes lama hanya boleh diubah bila tercantum di
  `TesLamaBolehDiadaptasi`, dan hanya untuk menyesuaikan tanda tangan atau tampilan yang berubah. Jumlah assertion tidak boleh berkurang.
- Bila tugas ternyata butuh file di luar daftar: JANGAN disentuh. Tulis `PERMINTAAN PERLUASAN LINGKUP` (file, alasan, alternatif
  yang sudah dipertimbangkan), lalu berhenti dan tunggu izin tertulis pemilik.

## 4. Keputusan, asumsi, dan kejujuran

- Aturan kafe hanya berasal dari `KEPUTUSAN.md`. Jangan mengarang aturan kafe lalu menyajikannya sebagai fakta.
- Hal baru yang kamu butuhkan dan tidak ada di sana: tulis `A-BARU-<n>` di laporan, beri komentar `ASUMSI A-BARU-<n>` di kode,
  taruh angkanya di `config/koat.php`.
- Angka patokan, ambang, dan batas yang belum diukur kafe selalu di config, tidak di-hard-code.
- Laporkan apa yang TIDAK bisa kamu verifikasi dengan jelas. Menyembunyikan ketidakpastian adalah pelanggaran yang sama beratnya
  dengan salah kode.

## 5. Lingkungan dan fakta kafe

- Windows, PowerShell, Laragon, MySQL, Laravel 13. Repo `C:\laragon\www\koat-cafe-v13`. Database dev `koat_cafe_v13`, uji `koat_cafe_v13_test`.
- **Variabel lingkungan shell mengalahkan `.env` dan `phpunit.xml`.** Sebelum tes, `Get-ChildItem Env:DB_*` harus kosong.
  `tests/TestCase.php` menolak database yang namanya tidak berakhiran `_test`.
- Semua file UTF-8 tanpa BOM (tiga byte pertama file PHP `3c3f70`). Konsol menampilkan centang sebagai `Γ£ô`: kosmetik.
- Zona waktu Asia/Jakarta; waktu selalu dari server (`now()`), tes memakai `$this->travelTo()`.
- Fakta kafe: 1 kasir, 5 barista, 1 SPV (`manajer`); shift Pagi 08:00 sampai 16:00, Siang 16:00 sampai 00:00; satu PC di
  kasir sebagai server dan satu-satunya perangkat; PC dimatikan tiap malam (F-38); aplikasi hanya di `127.0.0.1`.

## 6. Arsitektur dan konvensi

- Aturan bisnis hanya di `app/Services`. Controller tipis: Form Request, panggil service, petakan `AturanBisnisException`
  berdasarkan `$e->kode` (BUKAN teks pesan). Blade tanpa logika bisnis.
- Peran lewat `Jabatan::KODE_*` dan `Karyawan::punyaPeran()`; `is_active` selalu dicek.
- **Satu penulis per status:** `jadwal_kerja.status` ← `AbsensiService` (hadir), `JadwalService` (izin dan koreksi), `AlpaService` (alpa);
  status pesanan dan pengerjaan ← `PesananService`, `AntreanService`, `RemakeService`; kategori remake dan void ←
  `KlasifikasiService`; nilai otomatis di `detail_penilaian` ← `MetrikService`; nilai manual ← `KriteriaManualService`.
- Model: `$fillable` ketat; perubahan status lewat `forceFill` di service; kolom virtual tidak pernah diisi; konstanta untuk status.
- Audit: `AuditService::catat($aksi, $model, $sebelum, $sesudah, $pelakuId)`; pelaku eksplisit, `null` hanya untuk aksi sistem.
  **Jangan memasukkan diagnosis atau keterangan bebas tentang kesehatan ke audit.**
- Identitas pelaku **tidak pernah** diambil dari benda yang sedang diubah (bukti identitas harus datang dari PIN atau sesi login).
- Gaya: domain dan komentar berbahasa Indonesia; komentar menjelaskan MENGAPA; tipe parameter dan kembalian selalu ditulis; ikuti gaya file sekitar.

## 7. Konkurensi (bagian paling rawan)

- Perubahan status: `DB::transaction` + `lockForUpdate()`, lalu **periksa ulang setelah kunci diperoleh**.
- **Urutan kunci baris: karyawan lebih dulu, lalu jadwal, absensi, izin, atau pesanan, lalu pengerjaan.** Beberapa baris karyawan dikunci berurutan ID naik.
- Unique index adalah jaring pengaman, bukan pengganti penguncian. Verifikasi PIN dilakukan di luar transaksi yang mengubah status.
- Setiap perubahan yang menyentuh service konkuren wajib diverifikasi dengan `php tests\Konkurensi\jalankan.php 10`. Skenario
  baru harus dibuktikan tajam lewat uji mutan (hapus penguncian sementara, skenario harus GAGAL, lalu `git checkout` filenya).
- Jangan menyatakan "aman dari balapan" hanya karena tes berurutan lulus.

## 8. Verifikasi (jalankan sendiri, salin keluaran mentah)

```powershell
cd C:\laragon\www\koat-cafe-v13
Get-ChildItem Env:DB_*                       # harus kosong
git status --short
git diff --stat <dasar>..HEAD
php artisan test 2>&1 | Select-Object -Last 6
php tests\Konkurensi\jalankan.php 10         # bila tugas menyentuh antrean, absensi, jadwal, izin, remake, pesanan, sejawat
php -r "echo bin2hex(substr(file_get_contents('<file-php-baru>'), 0, 3));"   # harus 3c3f70
```

Tes fitur memakai `Tests\TestCase` dan trait `Tests\Concerns\MembuatData`; jangan menambahkan `RefreshDatabase` lagi. Setiap service baru punya
file tes sendiri yang menguji batas, peran salah, akun nonaktif, audit, dan jalur gagal, bukan hanya jalur sukses.

## 9. Kapan BERHENTI dan bertanya

Berhenti, tulis `PERTANYAAN YANG MENGHALANGI` (apa yang ambigu, dua tafsir yang kamu lihat, dampak masing-masing, dan apa yang
kamu perlukan), lalu **diam sampai dijawab**, bila:
- a. persyaratan atau keputusan tidak jelas, saling bertentangan, atau bertentangan dengan kode;
- b. satu-satunya cara menyelesaikan tugas adalah menyentuh file di luar lingkup, melanggar larangan di bagian 2, atau melemahkan pengaman;
- c. tes lama gagal dan penyebabnya tidak jelas;
- d. tugas menuntut migration atau perubahan yang mengubah arti data yang ada;
- e. tugas membutuhkan layanan, akun, dependensi, atau akses yang tidak disebut dokumen.

Jangan menjawab pertanyaanmu sendiri dengan "asumsi saya". Itu gunanya aturan ini.

## 10. Keamanan dan privasi

- Kata sandi dan PIN selalu di-hash, tidak pernah dicatat di log, audit, atau dikembalikan ke formulir.
- Otorisasi berlapis (middleware di rute DAN pemeriksaan di service); CSRF aktif; data tervalidasi saja.
- Produksi: `APP_ENV=production`, `APP_DEBUG=false`; seeder demo dan simulasi tidak boleh jalan di produksi.
- Data kinerja adalah data pribadi: karyawan hanya melihat skornya sendiri; peringkat hanya untuk manajer.

## 11. Konsekuensi pelanggaran

Pekerjaan yang melanggar bagian 2 atau 3 **dikembalikan seluruhnya** (cabang dibuang dan tugas diulang dari dasar), bukan diperbaiki
sebagian. Pemilik memeriksa lingkup dengan skrip yang tidak bisa kamu ubah; jangan mencoba menyiasatinya, dan jangan menyentuh
`scripts/dev/periksa-lingkup.ps1`.
