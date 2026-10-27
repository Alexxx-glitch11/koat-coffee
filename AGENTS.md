# AGENTS.md: aturan kerja untuk agen AI (Koat Cafe v13)

Baca seluruh file ini SEBELUM mengubah apa pun. Rencana kerja, keputusan, dan daftar tugas ada di
`docs/RENCANA_LANJUTAN.md`. Aturan di sini bersifat tetap; rencana di sana berubah per tahap.

Proyek: sistem monitoring kinerja karyawan dan antrean pesanan untuk Koat Cafe (Yogyakarta), dibangun ulang
dengan Laravel 13 dan MySQL. Penilaian memakai SAW. Seluruh lapisan aturan bisnis (service) sudah ditulis dan
diuji; yang belum ada: penilaian sejawat, SAW, dan seluruh antarmuka (UI).

Hasil kerjamu akan ditinjau oleh pihak lain (Claude) setelah selesai. Karena itu laporan harus jujur, mentah, dan
bisa diperiksa. Lebih baik melaporkan "belum terbukti" daripada mengklaim berlebihan.

---

## 1. Fakta kafe (sumber: kafe, 26 Okt 2026)

- Shift: **Pagi 08:00 sampai 16:00**, **Siang 16:00 sampai 00:00** (berakhir tengah malam, yaitu hari berikutnya).
- Staf: **1 kasir, 5 barista, 1 SPV**. SPV dianggap peran `manajer` (BELUM dikonfirmasi pemilik).
- Perangkat: **1 perangkat di kasir**. Server: **1 PC di kasir**. Absensi hanya lewat perangkat kafe.
- BELUM diketahui: menu dan harga asli, toleransi terlambat, jam buka dan tutup pasti, jumlah barista per shift,
  bobot final dari pemilik, target kinerja per kriteria. Semua angka ini di kode adalah ASUMSI dan harus ada di config.

Akibat langsung dari fakta di atas (wajib dipatuhi saat membangun UI dan deployment):

1. **Satu perangkat dipakai bersama.** Barista mengambil pesanan dan semua orang absen di perangkat yang sama.
   Maka alur "kiosk": pilih nama lalu masukkan PIN (pakai `PinService`), bukan login dan logout bergantian.
   Halaman manajemen (admin, manajer) tetap memakai email dan kata sandi.
2. **Server dan perangkat adalah PC yang sama**, jadi aplikasi diakses lewat `localhost`. Isi
   `KOAT_ABSEN_IP_DIIZINKAN=127.0.0.1,::1`. Web server harus mendengarkan `127.0.0.1` saja (atau dibatasi
   firewall) supaya pelanggan yang memakai WiFi kafe tidak bisa membuka aplikasi.
3. **Kasir hanya satu orang**, jadi "peringkat kasir" tidak bermakna. Jangan menampilkan peringkat untuk kelompok
   kurang dari 3 orang (lihat keputusan D1 di rencana).
4. **PC tunggal adalah titik kegagalan tunggal.** Backup database terjadwal adalah syarat deployment, bukan tambahan.
5. **Shift Siang berakhir 00:00.** Aturan shift lewat tengah malam sudah ada di
   `AbsensiService::jendelaShift`. Jangan menulis ulang logika itu di tempat lain.

---

## 2. Lingkungan

- Windows, PowerShell, Laragon. Repo: `C:\laragon\www\koat-cafe-v13`. MySQL, user `root` tanpa kata sandi.
- Database dev: `koat_cafe_v13`. Database uji: `koat_cafe_v13_test`.
- **Variabel lingkungan shell mengalahkan `.env` dan `phpunit.xml`.** Sebelum menjalankan tes, `Get-ChildItem Env:DB_*`
  harus kosong. `tests/TestCase.php` menolak berjalan di database yang namanya tidak berakhiran `_test`.
- Semua file harus **UTF-8 tanpa BOM**. BOM sebelum `<?php` merusak keluaran. Periksa: tiga byte pertama file PHP baru
  harus `3c3f70` (`"<?p"`). Contoh pemeriksaan:
  `php -r "echo bin2hex(substr(file_get_contents('app/Services/X.php'), 0, 3));"`
- Konsol Windows menampilkan centang sebagai `Γ£ô`. Itu kosmetik, abaikan.
- Zona waktu aplikasi: Asia/Jakarta. Waktu selalu dari server (`now()`), tidak pernah dari klien.

Titik awal (baseline) saat serah terima: `php artisan test` hijau dengan **208 tes (699 assertion)**, dan skrip
konkurensi `php tests\Konkurensi\jalankan.php 10` hijau di enam skenario (K1 sampai K6). Setiap pekerjaanmu tidak boleh
menurunkan keduanya.

---

## 3. Aturan emas (tidak boleh dilanggar)

1. **Jangan menebak nama kelas, kolom, metode, atau konstanta.** Baca kode yang ada dulu (`app/Services`, `app/Models`,
   `database/migrations`, `tests/Concerns/MembuatData.php`). Banyak kesalahan proyek ini lahir dari nama yang ditebak.
2. **Satu tahap pada satu waktu.** Kerjakan hanya tugas yang diminta. Jangan merapikan, merefaktor, atau "memperbaiki"
   hal lain di luar tugas. Temuan di luar tugas dilaporkan, bukan dikerjakan.
3. **Jangan mengubah tes agar lulus.** Tes gagal berarti laporkan selisih mentahnya dan perbaiki kode. Tes baru boleh
   ditambah. Mengubah tes lama hanya bila tes itu sendiri salah, dan alasannya wajib dijelaskan di laporan.
4. **Jangan menulis "lulus" tanpa menjalankan.** Salin keluaran mentah perintahnya.
5. **Jangan mengubah migration yang sudah ada.** Selalu tambah migration baru yang aditif (`->nullable()` atau default).
6. **Jangan menyentuh data dev dan `.env`.** Dilarang tanpa izin tertulis pemilik: `migrate:fresh`, `migrate:reset`,
   `db:wipe`, menghapus database, mengedit `.env`, `git reset --hard`, `git push --force`, `git clean -fd`.
   `php artisan migrate` (aditif) pada database dev boleh bila tugasnya memang menambah migration.
7. **Setiap asumsi diberi label `ASUMSI`** di komentar kode dan di laporan. Angka yang belum diukur ada di
   `config/koat.php` dengan nilai bawaan yang bisa diubah lewat `.env`, bukan hard-coded.
8. **Aturan kafe yang belum diputuskan: berhenti dan tanya pemilik.** Jangan mengarang aturan lalu menyajikannya
   sebagai fakta. Daftar keputusan terbuka ada di `docs/RENCANA_LANJUTAN.md` bagian 3.
9. **Jangan melemahkan pengaman.** Dilarang menghapus penguncian baris, pemeriksaan peran, pemeriksaan `is_active`,
   validasi, atau catatan audit demi membuat sesuatu "lebih mudah".

---

## 4. Arsitektur dan konvensi

**Lapisan.** Aturan bisnis hanya di `app/Services`. Controller tipis: validasi (Form Request) lalu panggil service,
lalu petakan `AturanBisnisException` ke respons berdasarkan `$e->kode` (BUKAN teks pesan). Blade tidak berisi logika
bisnis.

**Service yang ada** (semuanya sudah diuji): `AuditService` (statis), `PinService`, `PesananService`,
`AntreanService`, `RemakeService`, `AbsensiService`, `JadwalService`, `AlpaService`, `IzinPulangAwalService`,
`KlasifikasiService`, `MetrikService`. Perintah artisan: `koat:tandai-alpa` (terjadwal harian 03:30).

**Peran** lewat `Jabatan::KODE_ADMIN`, `KODE_MANAJER`, `KODE_BARISTA`, `KODE_KASIR` dan `Karyawan::punyaPeran(...)`.
Jangan pernah mencocokkan peran lewat nama jabatan. `is_active` selalu dicek.

**Siapa boleh apa** (sudah ditegakkan di service; UI harus selaras, bukan menggantikannya):

| Tindakan | Pelaku |
|---|---|
| Menyusun jadwal, ganti shift, hapus, tandai izin penuh, koreksi alpa menjadi izin, koreksi absen pulang | admin |
| Absen masuk dan pulang | barista, kasir, manajer (diri sendiri) |
| Ajukan izin pulang awal | barista, kasir, manajer (diri sendiri) |
| Putuskan izin pulang awal | admin atau manajer, tidak boleh untuk izinnya sendiri |
| Kategorikan remake dan void | admin atau manajer, tidak boleh untuk kejadian yang atribusinya dirinya sendiri |
| Jalankan perhitungan nilai otomatis (`MetrikService::tulisKePenilaian`) | manajer |
| Klaim, lepas, selesai pesanan | barista (klaim butuh PIN dan absensi terbuka) |

**Satu penulis per status** (jangan menulis kolom ini dari tempat lain):

- `jadwal_kerja.status`: `AbsensiService` (hadir), `JadwalService` (izin, koreksi alpa menjadi izin), `AlpaService` (alpa).
- Status `pesanan` dan `pengerjaan_pesanan`: `PesananService`, `AntreanService`, `RemakeService`.
- `kategori_remake`, `void_kategori`: hanya `KlasifikasiService`.
- Nilai otomatis di `detail_penilaian`: hanya `MetrikService`.

**Model.** `$fillable` ketat. Perubahan status memakai `forceFill` di dalam service. Kolom virtual (`barista_aktif`,
`pesanan_aktif`) tidak pernah diisi. Gunakan konstanta model untuk status, bukan string mentah.

**Audit.** `AuditService::catat($aksi, $model, $sebelum, $sesudah, $pelakuId)`. Pelaku diberikan eksplisit; `null`
hanya untuk aksi sistem (scheduler). **Jangan memasukkan diagnosis atau keterangan bebas tentang kesehatan ke audit.**
Izin hanya memakai kategori (sakit, keluarga, lainnya). Alasan bebas hanya untuk koreksi yang harus
dipertanggungjawabkan, dan UI wajib mengingatkan pengguna untuk tidak menulis diagnosis.

**Gaya.** Domain dan komentar berbahasa Indonesia. Komentar menjelaskan MENGAPA, bukan APA. Ikuti gaya file di
sekitarnya. Tipe kembalian dan tipe parameter selalu ditulis. Kode galat berupa konstanta di `AturanBisnisException`.

---

## 5. Konkurensi (bagian paling rawan)

- Semua perubahan status dilakukan di dalam `DB::transaction` dengan `lockForUpdate()`, lalu **periksa ulang setelah
  kunci diperoleh**.
- **Urutan kunci baris: karyawan lebih dulu, lalu jadwal, absensi, izin, atau pesanan, lalu pengerjaan.** Urutan ini
  dipakai di semua service agar tidak ada kunci silang. Service baru wajib mengikutinya.
- Unique index di database adalah jaring pengaman, bukan pengganti penguncian.
- Verifikasi PIN dilakukan DI LUAR transaksi yang mungkin di-rollback (agar percobaan gagal tetap tercatat).
- Setiap perubahan pada `AntreanService`, `AbsensiService`, `IzinPulangAwalService`, `JadwalService`, `AlpaService`,
  `RemakeService`, atau `PesananService` WAJIB diverifikasi dengan `php tests\Konkurensi\jalankan.php 10`.
  Bila menambah service yang bisa dipanggil bersamaan oleh orang berbeda, tambahkan skenario baru di
  `tests/Konkurensi/jalankan.php` (K7 dan seterusnya) dan buktikan ketajamannya dengan uji mutan: buang satu
  `lockForUpdate()` sementara, pastikan skenario itu GAGAL, lalu kembalikan lewat `git checkout`.
- Jangan menyatakan "aman dari balapan" hanya karena tes berurutan lulus.

---

## 6. Waktu

- Selalu `now()`. Pada tes pakai `$this->travelTo(...)`. Jangan memakai `Carbon::now()` mentah atau `date()`.
- Batas inklusif: absen masuk boleh sampai jam selesai shift (inklusif); alpa baru berlaku setelahnya.
- Jam selesai shift diambil dari `AbsensiService::jendelaShift` (termasuk shift lewat tengah malam). Satu sumber kebenaran.
- Retroaktif: izin pulang awal dan koreksi alpa boleh maksimal `koat.izin.maks_retroaktif_hari` (2) hari setelah
  tanggal jadwal. Karena itu periode penilaian baru "final" setelah masa itu lewat (`MetrikService::hambatan`).

---

## 7. Pengujian

Perintah verifikasi standar (jalankan sendiri, salin keluaran mentah ke laporan):

```powershell
cd C:\laragon\www\koat-cafe-v13
Get-ChildItem Env:DB_*                       # harus kosong
git status --short
php artisan test 2>&1 | Select-Object -Last 6
php tests\Konkurensi\jalankan.php 10         # wajib bila menyentuh service yang disebut di bagian 5
```

- Tes fitur memakai `Tests\TestCase` (sudah RefreshDatabase dan penjaga database `_test`) dan trait
  `Tests\Concerns\MembuatData` (`buatKaryawan`, `buatMenu`, `harapkanAturanBisnis`, dan sebagainya). Jangan
  menambahkan `RefreshDatabase` lagi di kelas tes.
- Setiap service baru punya file tes sendiri. Uji batas (inklusif dan eksklusif), peran salah, akun nonaktif, audit,
  dan jalur gagal, bukan hanya jalur sukses.
- Tes HTTP untuk UI: jalur sukses, 403 untuk peran salah, dan jalur galat bisnis.
- Skrip konkurensi menggunakan database `_test` dan menjalankan `migrate:fresh` di sana, jadi aman.

---

## 8. Alur kerja per tahap

1. Baca `docs/RENCANA_LANJUTAN.md` dan tugas yang diminta. Baca kode terkait yang sudah ada.
2. Buat cabang: `git switch -c stage/<nama-tahap>`. Jangan commit langsung ke `master`.
3. Tulis rencana singkat (maks 10 baris): file yang akan diubah dan apa yang diuji. Bila ada keputusan terbuka yang
   menghalangi, BERHENTI dan tanyakan.
4. Implementasi dengan tes. Jalankan perintah verifikasi.
5. Commit kecil dengan pesan `Stage <kode>: <ringkasan>`.
6. Tulis laporan dengan templat di bagian 9. Jangan merge ke `master`; pemilik merge setelah tinjauan lolos.

---

## 9. Templat laporan (wajib, diisi dengan keluaran mentah)

```
TAHAP:
RINGKASAN (maks 10 baris, apa yang benar-benar dikerjakan):
ASUMSI YANG DIAMBIL (tandai mana yang tebakan, dan di mana ada di kode):
KEPUTUSAN TERBUKA YANG DITEMUKAN (tidak dikerjakan, perlu jawaban pemilik):
git status --short:
git diff --stat <cabang-awal>..HEAD:
php artisan test (6 baris terakhir, mentah):
php tests\Konkurensi\jalankan.php 10 (bila relevan, mentah):
BYTE AWAL FILE PHP BARU (harus 3c3f70):
YANG BELUM DIUJI ATAU BERISIKO (jujur, termasuk hal yang tidak bisa kamu verifikasi):
TEMUAN DI LUAR TUGAS (hanya dilaporkan):
```

---

## 10. Keamanan dan privasi

- Kata sandi dan PIN selalu di-hash. PIN dibatasi percobaannya dan terkunci sementara (sudah di `PinService`).
- Jangan mencatat kata sandi, PIN, atau token di log. `AuditService` sudah menyensor kolom sensitif.
- Otorisasi berlapis: middleware peran di route DAN pemeriksaan di service. Jangan mengandalkan menyembunyikan tombol.
- CSRF aktif pada semua form. Hindari `create($request->all())`; pakai data tervalidasi.
- Produksi: `APP_ENV=production`, `APP_DEBUG=false`. Seeder demo (kata sandi dan PIN bawaan) tidak boleh jalan di produksi.
- Data kinerja adalah data pribadi karyawan: karyawan hanya melihat skornya sendiri; peringkat semua orang hanya
  untuk manajer (keputusan pemilik no. 27).

---

## 11. Kapan harus berhenti dan bertanya

Berhenti dan tanyakan pemilik bila: (a) aturan kafe tidak tertulis di `docs/RENCANA_LANJUTAN.md`; (b) satu-satunya
cara menyelesaikan tugas adalah melemahkan aturan emas atau pengaman; (c) tes lama gagal dan penyebabnya tidak jelas;
(d) tugas menuntut migration yang mengubah arti data yang sudah ada; (e) ada kebutuhan jaringan, akun, atau
layanan eksternal yang tidak tercantum.
