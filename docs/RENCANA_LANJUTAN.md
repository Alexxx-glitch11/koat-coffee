# RENCANA LANJUTAN: Koat Cafe v13

Letakkan file ini di `docs/RENCANA_LANJUTAN.md`. Aturan kerja yang tetap ada di `AGENTS.md` (root repo).
Dokumen ini berubah seiring tahap: perbarui bagian 1 (status) dan 3 (keputusan terbuka) setiap tahap selesai.

---

## 1. Status saat serah terima

Selesai dan diuji (service dan skema, tanpa UI):

- Pesanan dan antrean: PIN, klaim FIFO, lepas, selesai, remake, void (`PesananService`, `AntreanService`, `RemakeService`).
- Pembuktian konkurensi dengan proses PHP paralel (`tests/Konkurensi`, skenario K1 sampai K6, mutan tertangkap).
- Absensi masuk dan pulang, koreksi pulang oleh admin (`AbsensiService`).
- Jadwal oleh admin, tandai izin, koreksi alpa menjadi izin (`JadwalService`).
- Penandaan alpa otomatis harian 03:30 (`AlpaService`, `koat:tandai-alpa`).
- Izin pulang awal: ajukan, setujui, tolak, ringkasan bulanan (`IzinPulangAwalService`).
- Kategori remake dan void oleh manajer (`KlasifikasiService`, migration `2026_10_23_000001`).
- Nilai otomatis kriteria (`MetrikService`): kehadiran, tepat waktu, durasi per item, laju remake, rasio tanpa void,
  plus `hambatan()` dan `tulisKePenilaian()`.

Baseline: `php artisan test` = 208 tes hijau (699 assertion). Skrip konkurensi K1 sampai K6 hijau.

Belum ada: penilaian sejawat, catatan kejadian, kriteria manual (C5, C6), `SawService`, dan SELURUH antarmuka
(tidak ada controller, route, Blade, middleware peran untuk halaman, atau login).

---

## 2. Keputusan yang sudah FINAL (dari pemilik proyek)

Absensi, izin, dan skor:

- Izin pulang awal yang disetujui dan izin penuh netral terhadap skor kehadiran.
- Pulang awal TANPA izin yang disetujui mengurangi skor: dihitung **0,5 hari hadir**.
- Kehadiran = (hari hadir, dengan kredit 0,5 untuk pulang awal tanpa izin) / (hari hadir + alpa); izin dikeluarkan.
  Tepat waktu = hari hadir tanpa terlambat / hari hadir.
- Koreksi alpa menjadi izin: boleh, hanya admin, dengan kategori dan alasan.
- Penyetuju izin pulang awal: admin dan manajer. Batas retroaktif: 2 hari. Ditandai bila 3 kali disetujui dalam sebulan.
- Kategori izin: sakit, keluarga, lainnya (tanpa diagnosis).

Penilaian:

- Periode bulanan, dijalankan manajer. Syarat minimal: 8 shift dan 30 item (di bawahnya nilai NULL, bukan 0).
- Batas durasi wajar bawaan 20 sampai 1200 detik (default, boleh disesuaikan setelah diukur).
- Remake dibedakan alasannya; hanya "salah buat" yang dihitung. Void: hanya "salah input" yang dihitung.
  Kategori ditetapkan manajer atau admin saat tinjauan, bukan oleh pencatat.
- Bobot kriteria memakai usulan seeder untuk sementara ("setuju dulu"), harus bisa diubah dan tersimpan per periode.
- Kasir C1 (waktu konfirmasi) nonaktif sampai ada QR meja.
- Penilaian sejawat: putaran tiap 2 minggu, minimal 3 penilai. Buang skor ekstrem bila penilai 5 atau lebih.
  Bobot sejawat dibanding catatan manajer 50:50.
- Karyawan melihat skornya sendiri; peringkat semua orang hanya untuk manajer.

Proyek:

- Demo: awal sampai pertengahan Desember 2026.
- UI: Blade + Tailwind + Alpine.js, tanpa SPA, bahasa Indonesia, login email dan kata sandi.
- Diasumsikan default (pemilik tidak menjawab): urutan layar seperti di bagian 5; PIN hanya diminta saat mengambil
  pesanan (bukan saat "Selesai"); QR meja, pesanan online, dan QR absensi ditunda sampai setelah MVP.

---

## 3. Keputusan TERBUKA (jangan dikerjakan sebelum dijawab pemilik)

Setiap butir punya rekomendasi; rekomendasi BUKAN keputusan.

**D1. Cara menormalkan skor SAW (diperlukan sebelum T2).** Kasir hanya 1 orang dan barista 5 orang. SAW klasik
(x/maks per kolom) membuat skor seseorang bergantung pada rekannya, dan kelompok berisi satu orang selalu mendapat 1,0.
Pilihan: (A) SAW relatif klasik, hanya bermakna untuk 3 orang atau lebih; (B) normalisasi terhadap dua angka patokan
tetap per kriteria (terbaik dan terburuk yang bisa diterima, skala linier dan dibatasi 0 sampai 1) yang ditetapkan
manajer. Rekomendasi: B sebagai skor resmi (bisa dibandingkan antarbulan, bermakna untuk satu orang), dan A hanya
sebagai informasi urutan untuk 5 barista. Pemilik harus menetapkan patokan terbaik dan terburuk tiap kriteria
(durasi per item dalam detik, remake per 100 item, kehadiran, tepat waktu, rasio tanpa void, skor kualitas dan
kerja sama).

**D2. Peran SPV dan siapa admin.** Apakah SPV = `manajer`? Siapa memegang akun `admin` (jadwal, koreksi)? Izin milik
SPV diputuskan admin (tidak boleh menyetujui diri sendiri), jadi admin harus orang yang nyata dan bisa dihubungi.
Rekomendasi: SPV = manajer, admin = pemilik atau pengembang.

**D3. Toleransi terlambat per shift.** Bawaan sementara 15 menit untuk Pagi dan Siang.

**D4. Menu dan harga asli, jam buka dan tutup pasti, hari libur.** Dari shift disimpulkan buka 08:00 sampai 00:00,
belum dikonfirmasi.

**D5. Jumlah barista per shift dan pola rotasi.** Menentukan apakah syarat "minimal 5 hari satu shift" dan
"minimal 3 penilai" realistis untuk 5 barista dalam 2 shift.

**D6. Isi penilaian sejawat dan rubrik catatan.** 3 sampai 4 pertanyaan (draf awal: membantu rekan saat ramai; serah
terima shift rapi; komunikatif; opsional menjaga suasana kerja), dan contoh perilaku untuk skor 5 dan skor 2 di catatan
kejadian manajer. Draf dari agen boleh dibuat, tetapi pemilik harus menyetujuinya.

**D7. Ambang predikat dan teks rekomendasi.** Draf lama: 0,85 Sangat Baik; 0,70 Baik; 0,50 Cukup; di bawahnya Perlu
Pembinaan. Teks rekomendasi harus berlabel "saran" dan dikonfirmasi manajer sebelum berdampak ke orang.

**D8. Tata letak satu perangkat bersama.** Apakah kasir dan barista bergantian di satu layar, atau ada layar kedua?
Menentukan apakah halaman kasir dan layar antrean dibuat dalam satu jendela terbagi atau dua halaman terpisah.

**D9. Bobot final dan siapa yang berwenang mengubahnya.**

**D10. Peringkat untuk kelompok kecil.** Rekomendasi: tampilkan peringkat hanya untuk kelompok 3 orang atau lebih;
kasir tampil sebagai skor tanpa peringkat.

**D11. Anonimitas penilaian sejawat di tim 7 orang.** Anonim terhadap yang dinilai nyaris tidak mungkin dijamin.
Rekomendasi: tampilkan ke yang dinilai hanya rata-rata, hanya bila penilai tiga orang atau lebih, tanpa komentar bebas;
admin tetap bisa mengaudit siapa menilai siapa.

---

## 4. Asumsi yang sedang dipakai (tebakan, belum diverifikasi kafe)

- Jendela absen masuk dibuka 30 menit sebelum shift; toleransi pulang awal 0 menit; scheduler alpa pukul 03:30.
- Batas durasi outlier 20 sampai 1200 detik; batas remake 60 menit setelah pengerjaan selesai.
- Koreksi alpa menjadi izin dibatasi 2 hari (sama dengan batas retroaktif izin).
- Outlier dikecualikan dari rata-rata durasi, jumlahnya selalu tampil di keterangan.
- Minimum 8 shift untuk kehadiran dihitung dari hari hadir + alpa; minimum 30 juga berlaku untuk rasio void kasir.
- Void berkategori "lainnya" tidak dihitung sebagai kesalahan.
- Remake dicatat per pesanan, bukan per item, sehingga laju remake per 100 item agak berlebih bila hanya sebagian
  item yang salah.
- Penyetuju tidak boleh memutuskan izinnya sendiri; pencatat tidak boleh menetapkan kategori atas kejadian miliknya.

---

## 5. Daftar tugas (kerjakan berurutan; satu cabang per tugas)

### T0. Data nyata kafe di seeder

- Seeder referensi: shift **Pagi 08:00:00 sampai 16:00:00** dan **Siang 16:00:00 sampai 00:00:00**, toleransi 15
  menit (ASUMSI, D3). Hapus shift contoh yang tidak nyata (misalnya "Sore 19:00 sampai 01:00").
- Seeder demo (hanya lokal, email `.test`): 1 admin, 1 manajer (SPV), 1 kasir, 5 barista. Menu tetap ditandai data uji
  sampai D4 dijawab.
- Baca dulu dua tes seeder yang ada. Ubah jumlah yang diharapkan HANYA karena datanya memang berubah, dan jelaskan di
  laporan. Jangan melemahkan assertion.
- Selesai bila: tes hijau (208 atau lebih), tidak ada migration lama yang diubah, dan laporan mencantumkan asumsi D3.

### T1. Penilaian sejawat, catatan kejadian, kriteria manual (C5 dan C6)

Aturan final ada di bagian 2. Celah skema yang HARUS dibahas sebelum menulis kode: tabel `penilaian_sejawat` saat ini
punya satu kolom `skor` dan unique `(periode, penilai, dinilai)`. Putaran tiap 2 minggu dan skor per pertanyaan butuh
kolom atau tabel tambahan. Agen wajib mengusulkan migration (aditif) dan menunggu persetujuan sebelum mengerjakan.

Aturan: tidak boleh menilai diri sendiri; penilai hanya boleh menilai rekan yang berbagi minimal 5 hari shift yang sama
dalam rentang putaran (definisi ASUMSI: keduanya `hadir` pada tanggal dan `shift_id` yang sama); minimal 3 penilai agar
hasil dipakai; skor sejawat per orang = rata-rata antar pertanyaan per penilai, lalu rata-rata antar penilai, dengan
membuang tertinggi dan terendah bila penilai 5 atau lebih; skor C6 = 0,5 × sejawat + 0,5 × catatan manajer; C5
(kualitas) adalah skor 1 sampai 5 dari manajer per karyawan per periode dengan catatan.

Penulisan ke `detail_penilaian` untuk C5 dan C6 dilakukan service baru (BUKAN `MetrikService`), hanya untuk penilaian
draft, dengan audit.

Selesai bila: tes batas (tepat 3 penilai, tepat 5 penilai dengan pembuangan, 4 penilai tanpa pembuangan, tumpang
tindih 4 versus 5 hari, menilai diri sendiri, penilaian ganda), anonimitas (karyawan hanya melihat agregat dan hanya
bila penilai 3 atau lebih; admin bisa mengaudit), serta tes konkurensi atau penguncian untuk dua kiriman bersamaan pada
pasangan yang sama.

### T2. `SawService` (DIBLOKIR sampai D1 dijawab)

Aturan yang sudah disepakati sebelumnya: data kosong tidak dihitung 0; karyawan dengan nilai otomatis NULL dikecualikan
dari peringkat dan alasannya dilaporkan; kriteria cost tidak boleh runtuh saat nilainya nol; skor sama berbagi
peringkat; semua penulisan dalam satu transaksi; bobot dan tipe divalidasi (jumlah bobot per jabatan = 1,00, hanya
kriteria aktif); ukuran kelompok minimum dicek; hasil per (periode, jabatan) ditulis ulang dalam transaksi yang sama;
hitung ulang hanya untuk periode yang belum final atau lewat tindakan manajer yang diaudit; ambang predikat di config;
rekomendasi berlabel saran; `snapshot_bobot` dan `snapshot_nilai` per kode kriteria tersimpan di `hasil_dss`; memakai
`penilaian.jabatan_id` (snapshot), bukan jabatan karyawan sekarang; finalisasi hanya bila `MetrikService::hambatan()`
kosong dan semua kriteria manual terisi.

Kasus regresi dari laporan lama: bobot 30/25/25/20, empat alternatif, hasil 0,950; 0,939; 0,911; 0,880 (rata-rata
0,92); dengan bobot sama rata dua alternatif seri 0,944. **Matriks nilai asalnya ada di laporan (hlm. 76) dan TIDAK ada
di repo.** Agen tidak boleh mengarang matriksnya; pemilik harus memberikan tabelnya.

Selesai bila: uji normalisasi, urutan dan seri, pengecualian NULL, ketahanan snapshot (mengubah bobot sesudahnya tidak
mengubah hasil lama), hitung ulang idempoten, dan rollback saat gagal di tengah.

### T3. UI fondasi

Layout Blade + Tailwind + Alpine (Vite), halaman login (email dan kata sandi), middleware peran (`peran:admin,manajer`)
yang juga memeriksa `is_active`, dan pemetaan tunggal `AturanBisnisException` ke respons: usulan 403 untuk
`PERAN_TIDAK_SESUAI` dan `PERSETUJUAN_DIRI_SENDIRI`; 409 untuk konflik (`SUDAH_ABSEN_MASUK`, `IZIN_SUDAH_ADA`,
`JADWAL_SUDAH_ADA`, `SUDAH_ADA_PEKERJAAN_AKTIF`, `PESANAN_SUDAH_DIAMBIL`, `IZIN_SUDAH_DIPROSES`); 422 untuk sisanya;
pesan berbahasa Indonesia ditampilkan sebagai pesan kilat. Rancang mode kiosk (nama + PIN) sebagai komponen yang bisa
dipakai ulang untuk absen dan antrean.

Selesai bila: tes HTTP (tamu dialihkan ke login, 403 untuk peran salah, akun nonaktif dikeluarkan) dan pemetaan galat
diuji lewat beberapa kode.

### T4. UI kasir

Input pesanan (menu, jumlah, nomor meja bila perlu), konfirmasi, void dengan alasan, dan daftar pesanan hari ini. Baca
tanda tangan `PesananService` dulu. Tanpa logika bisnis di controller atau Blade.

### T5. UI antrean bar (kiosk)

Daftar antrean FIFO, "Ambil" (PIN), "Selesai", "Lepas" (dengan alasan); penyegaran berkala sederhana (polling, tanpa
websocket); hanya barista yang absensinya terbuka (`AntreanService::baristaYangBolehKlaim`) yang bisa mengambil. Tata
letak mengikuti D8.

### T6. UI absensi (kiosk) dan jadwal admin

Kiosk: pilih nama, masukkan PIN, lalu absen masuk atau pulang, tampilkan status dan pesan galat yang jelas. Admin:
data master shift, jadwal mingguan (buat, ganti shift, hapus, tandai izin, koreksi alpa menjadi izin, koreksi pulang).

### T7. UI izin dan tinjauan kategori

Pengajuan izin pulang awal, keputusan oleh admin atau manajer, ringkasan bulanan dengan penanda "3 kali atau lebih";
daftar remake dan void yang belum dikategorikan (dari `KlasifikasiService`) dengan penetapan kategori oleh manajer.

### T8. UI penilaian, SAW, dan dashboard

Periode dan penilaian draft, tombol "Hitung nilai otomatis" (manajer) yang menampilkan daftar `hambatan`, input C5 dan
C6 dan penilaian sejawat, jalankan SAW dan finalisasi, dashboard (karyawan melihat skor sendiri; manajer melihat per
jabatan; peringkat hanya untuk kelompok 3 orang atau lebih), halaman cetak atau ekspor laporan.

### T9. Deployment di PC kasir

Laragon jalan otomatis saat PC menyala; web server hanya mendengarkan `127.0.0.1`; `.env` produksi
(`APP_ENV=production`, `APP_DEBUG=false`, `KOAT_ABSEN_IP_DIIZINKAN=127.0.0.1,::1`); `php artisan config:cache`;
tugas Task Scheduler yang menjalankan `php artisan schedule:run` tiap menit; backup `mysqldump` harian ke media di
luar PC (diuji dengan pemulihan nyata); satu halaman runbook (restart, backup, pemulihan, reset PIN).

---

## 6. Jadwal kasar menuju demo (perkiraan, bukan janji)

Waktu tersisa sekitar 5 sampai 7 minggu dari 26 Oktober. Sangat ketat. Urutan yang memberi alur paling utuh lebih awal:

- Minggu 1: T0 dan T3. Minggu 2: T4 dan T5. Minggu 3: T6.
- Minggu 4: T1 (setelah D5, D6 dijawab). Minggu 5: T2 (setelah D1 dijawab) dan T7.
- Minggu 6: T8 dan T9, lalu latihan demo.

Bila waktu habis, korbankan berurutan: laporan cetak atau ekspor, UI penilaian sejawat yang rumit (cukup form sederhana),
lalu UI tinjauan kategori (boleh lewat halaman sederhana). Jangan mengorbankan konkurensi, audit, dan peran.

Catatan data: sampai menu, harga, dan target dijawab pemilik, uji coba oleh staf tidak bermakna. Minta lima hal itu
secepatnya: toleransi shift, menu dan harga, jumlah barista per shift, tata letak perangkat, dan patokan terbaik
serta terburuk per kriteria.

---

## 7. Perintah awal untuk agen (salin dan isi `<TUGAS>`)

```
Kamu bekerja di repo C:\laragon\www\koat-cafe-v13 (Windows, PowerShell, Laravel 13).
1. Baca AGENTS.md dan docs/RENCANA_LANJUTAN.md sampai habis, lalu baca kode yang terkait tugas.
2. Kerjakan HANYA tugas <TUGAS> dari bagian 5. Patuhi aturan emas di AGENTS.md bagian 3.
3. Buat cabang `git switch -c stage/<nama-tahap>`. Jangan commit ke master.
4. Mulai dengan rencana singkat (maks 10 baris) dan daftar keputusan terbuka (bagian 3) yang menghalangi. Bila ada,
   BERHENTI dan tanyakan; jangan menulis kode lebih dulu.
5. Jangan mengubah tes yang sudah ada kecuali tes itu salah (jelaskan). Jangan menjalankan migrate:fresh pada database
   dev. Jangan menyentuh .env.
6. Setelah selesai, isi templat laporan (AGENTS.md bagian 9) dengan keluaran MENTAH dari perintah, bukan ringkasan
   buatanmu. Tandai semua asumsi. Jangan merge.
```

---

## 8. Protokol tinjauan

**Yang kamu (pemilik) jalankan sendiri sebelum mengirim**, jangan hanya percaya laporan agen:

```powershell
cd C:\laragon\www\koat-cafe-v13
git switch stage/<nama-tahap>
Get-ChildItem Env:DB_*
git log --oneline -n 8
git status --short
git diff --stat master..HEAD
php artisan test 2>&1 | Select-Object -Last 6
php tests\Konkurensi\jalankan.php 10      # bila menyentuh antrean, absensi, jadwal, izin, remake, pesanan
```

**Yang dikirim ke peninjau:** laporan agen, keluaran perintah di atas, dan isi file yang berubah (tempel atau unggah,
terutama file service, migration, dan tes baru).

**Yang diperiksa peninjau:**

1. Angka di laporan cocok dengan keluaran mentah (jumlah tes, assertion, status git).
2. Nama kelas, kolom, dan konstanta sesuai kode yang ada (tidak ditebak).
3. Urutan kunci baris, pemeriksaan ulang setelah kunci, dan satu penulis per status.
4. Audit: pelaku benar, tidak ada keterangan bebas tentang kesehatan.
5. Tes menguji batas dan jalur gagal, bukan hanya jalur sukses; tidak ada tes lama yang dilemahkan.
6. Asumsi berlabel dan angka ada di config; tidak ada aturan kafe yang dikarang.
7. Tidak ada perluasan lingkup, dan tidak ada migration lama yang diubah.
8. Keamanan: otorisasi berlapis, CSRF, mass-assignment, tidak ada rahasia di log atau kode.
9. Hal yang tidak terbukti ditulis sebagai "belum terbukti", bukan disamarkan.

Hanya setelah tinjauan lolos, pemilik merge cabang ke `master`.
