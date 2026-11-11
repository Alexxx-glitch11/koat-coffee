# PRD: Koat Cafe v13, tahap penyelesaian

**Dokumen ini TERKUNCI.** Hanya pemilik proyek yang boleh mengubahnya. Agen tidak boleh mengubah, meringkas, atau menulis
ulang dokumen ini, `AGENTS.md`, `docs/KEPUTUSAN.md`, atau `docs/LINGKUP.psd1`.

Urutan otoritas bila ada pertentangan: `docs/KEPUTUSAN.md` > `docs/PRD.md` > `AGENTS.md` > kode yang ada.
Bila dua dokumen bertentangan, atau dokumen bertentangan dengan kode, agen BERHENTI dan bertanya (lihat AGENTS.md bagian 9).

---

## 1. Produk dan konteks

Sistem untuk Koat Cafe (Yogyakarta) yang melakukan dua hal:

1. **Operasional harian**: kasir mencatat pesanan; barista mengambil dan menyelesaikannya dari antrean; semua staf absen sesuai jadwal shift.
2. **Penilaian kinerja bulanan yang adil dan dapat diaudit**, dengan metode SAW.

Kafe: 1 kasir, 5 barista, 1 SPV (peran `manajer`); shift Pagi 08:00 sampai 16:00 dan Siang 16:00 sampai 00:00.
**Satu PC di kasir adalah server sekaligus satu-satunya perangkat.** Barista tidak punya akun login; mereka memakai model kiosk
(pilih nama, ketik PIN). PC dimatikan setiap malam (F-38). Aplikasi hanya diakses dari PC itu (`127.0.0.1`).

Yang sudah ada dan diuji (JANGAN dibangun ulang): seluruh service aturan bisnis, absensi, jadwal, izin pulang awal, remake/void
berkategori, `MetrikService`, `SawService`, penilaian sejawat, kriteria manual, antarmuka versi pertama, skrip deployment.
Baseline: 276 tes hijau (1127 assertion) dan skrip konkurensi K1 sampai K7 hijau. Tidak boleh turun.

## 2. Prinsip produk (dasar untuk menolak pekerjaan)

- **P1 Jujur.** Tidak seorang pun bisa bertindak atas nama orang lain tanpa bukti identitas. Identitas pelaku tidak pernah diambil dari benda yang sedang diubah.
- **P2 Adil.** Kosong bukan nol. Kategori kesalahan ditetapkan pihak ketiga, bukan orang yang dinilai. Satu syarat yang tak terpenuhi tidak boleh diam-diam menghapus seluruh skor seseorang.
- **P3 Privat.** Data kesehatan tidak masuk audit atau tampilan umum. Tamu kiosk tidak melihat data orang lain.
- **P4 Sederhana secara operasional.** Satu PC, mati tiap malam, dioperasikan non-teknisi. Tidak ada tugas yang bergantung pada jam tertentu menyala.
- **P5 Dapat diaudit.** Setiap perubahan penting tercatat: siapa, kapan, apa, dengan alasan bila diwajibkan.

## 3. Peta tugas dan gerbang

Dikerjakan berurutan. **Satu tugas per sesi agen. Setelah laporan, agen BERHENTI.** Tugas berikutnya hanya dimulai setelah
pemilik menyatakan tugas sebelumnya lulus tinjauan dan di-merge.

| Urutan | ID | Isi | Cabang kerja | Dasar |
|---|---|---|---|---|
| 1 | T13A | Perbaikan keamanan identitas, privasi, dan keadilan penilaian | `stage/T13A-keamanan` | `stage/T9-deployment` |
| 2 | T13B | Perbaikan operasional dan integritas finalisasi | `stage/T13B-operasional` | cabang T13A setelah lulus |
| 3 | T10 | Mencatat remake dari layar | `stage/T10-remake-ui` | cabang T13B setelah lulus |
| 4 | T11 | Halaman data induk (karyawan dan menu) | `stage/T11-data-induk` | cabang T10 setelah lulus |
| 5 | T12 | Seeder data simulasi | `stage/T12-simulasi` | cabang T11 setelah lulus |

Setiap tugas punya daftar file yang boleh disentuh di `docs/LINGKUP.psd1`. File di luar daftar TIDAK boleh disentuh.
Pemilik memeriksanya otomatis dengan `scripts/dev/periksa-lingkup.ps1`; satu pelanggaran saja berarti pekerjaan ditolak.

---

## 4. T13A: keamanan identitas, privasi, keadilan penilaian

**Tujuan.** Menutup empat cacat hasil tinjauan kode sebelum staf memakai sistem.
**Keputusan terkait:** F-21, F-22, F-31, F-39, F-40, A-10.

### Persyaratan

**R13A-1: Lepas dan Selesai wajib bukti identitas pemilik pesanan (F-31, F-39).**
- Pelaku HARUS berasal dari salah satu: (a) `karyawan_id` dari formulir + PIN yang diverifikasi lewat `PinService` (pola yang sama dengan klaim), DAN karyawan itu harus pemilik pengerjaan; atau (b) pengguna yang login berperan manajer atau admin, hanya bila `AntreanService` memang mengizinkan peran itu untuk aksi tersebut. Baca service dulu; jangan mengubah service. Bila service tidak mengizinkan, jangan buat jalur (b) dan laporkan.
- Dilarang mengambil pelaku dari `$pengerjaan->barista_id`, relasi pengerjaan, atau data apa pun milik benda yang sedang diubah.
- Verifikasi PIN dilakukan di luar transaksi yang mengubah status (sama dengan klaim), supaya percobaan salah tetap tercatat dan mengunci.
- Tampilan kiosk: tombol Selesai dan Lepas membuka komponen PIN yang sama dengan klaim. Hapus komentar kode yang menyatakan "Selesai tidak meminta PIN".

**R13A-2: halaman izin tidak membocorkan data (P3).**
- Tamu (tanpa login) TIDAK menerima daftar pengajuan izin sama sekali: hanya formulir pengajuan beserta daftar jadwal yang bisa dipilih (nama, tanggal, shift).
- Karyawan yang login hanya melihat pengajuan miliknya. Admin dan manajer melihat semuanya.
- `keterangan` bebas hanya tampil bagi pemilik pengajuan, admin, dan manajer.

**R13A-3: putaran sejawat ditetapkan server (A-10, F-20).**
- Tambahkan di `PenilaianSejawatService` satu metode yang menghitung rentang putaran dari `PeriodePenilaian`: putaran 1 = 14 hari pertama periode (dipotong ke `tanggal_selesai`); putaran 2 = hari sisanya sampai `tanggal_selesai`.
- Formulir dan request TIDAK lagi memuat tanggal putaran. Bila klien tetap mengirimnya, nilainya diabaikan. `putaran_ke` hanya boleh 1 atau 2.
- Hari shift bersama dihitung memakai rentang dari server.
- Tolak dengan kode baru di `AturanBisnisException`: `PUTARAN_TIDAK_VALID` (putaran selain 1 atau 2), `PUTARAN_BELUM_DIMULAI` (hari ini sebelum awal putaran), `PERIODE_TERTUTUP` (periode berstatus final atau selesai).
- Tampilan memilih putaran terakhir yang sudah dimulai sebagai bawaan.

**R13A-4: penilai minimal 2, dengan perlindungan tampilan (F-21, F-22).**
- `koat.sejawat.min_penilai` bawaan **2**. Tambah `koat.sejawat.min_penilai_tampil` bawaan **3**.
- Kepada karyawan yang dinilai: rata-rata rekan ditampilkan hanya bila jumlah penilai ≥ `min_penilai_tampil`; selain itu tampilkan teks "Penilaian rekan belum cukup untuk ditampilkan" tanpa angka.
- Kepada manajer: angka beserta jumlah penilai; bila penilai di bawah `min_penilai_tampil` beri label "anonimitas terbatas".
- Pembuangan skor ekstrem tetap hanya bila penilai ≥ `batas_penilai_buang_ekstrem` (5).

**R13A-5: C6 tidak boleh menghapus skor seseorang (P2, F-40).**
- Tambah `koat.sejawat.fallback_c6` dengan nilai `manajer_saja` (bawaan) atau `kosong`.
- Bila penilai < `min_penilai`: pada `manajer_saja`, nilai mentah C6 = skor manajer saja dan `keterangan` memuat kalimat persis `Tanpa penilaian rekan (penilai: N, minimal M).`; pada `kosong`, perilaku lama (NULL).
- Label itu tampil di dashboard dan laporan cetak.

**R13A-6: konkurensi tidak boleh melemah.** Bila tanda tangan `kirim()` berubah, perbarui skenario K7 di `tests/Konkurensi`. Setelah itu K7 harus tetap hijau DAN tetap tajam: lakukan uji mutan (hapus semua `->lockForUpdate()` dari `PenilaianSejawatService` sementara, K7 harus GAGAL, lalu `git checkout` file itu) dan sertakan keluarannya di laporan.

**R13A-7: adaptasi tes lama minimal.** Tes lama hanya boleh disesuaikan karena tanda tangan atau tampilan berubah. Tidak satu pun assertion boleh dihapus atau dilemahkan. Setiap berkas tes lama yang diubah dijelaskan di laporan: alasan, dan daftar assertion sebelum dan sesudah.

### Kriteria penerimaan (tes baru wajib ada, nama berkas boleh disesuaikan)

- **AC13A-1** `AntreanKioskPinTest`: Selesai tanpa PIN ditolak dan status pengerjaan serta audit tidak berubah; PIN barista lain ditolak (bukan pemilik); PIN pemilik berhasil dan audit mencatat pemilik sebagai pelaku; PIN salah 5 kali mengunci; hal yang sama untuk Lepas; bila jalur (b) dibuat, pengguna manajer login berhasil dan audit mencatat manajer.
- **AC13A-2** `IzinPrivasiTest`: dengan data berisi `keterangan` bertanda `RAHASIA-123`, respons untuk tamu tidak memuat kategori, keterangan, atau nama penyetuju siapa pun; karyawan A tidak melihat izin karyawan B; manajer melihat semuanya.
- **AC13A-3** `SejawatPutaranServerTest`: data dengan 4 hari shift bersama di putaran 1 dan 6 hari bila rentang diperlebar, ditolak walau klien mengirim rentang lebar; `putaran_ke=3` ditolak; periode final ditolak; putaran 2 sebelum awalnya ditolak; putaran 2 setelah awalnya dengan hari bersama cukup diterima.
- **AC13A-4** `SejawatTampilanTest`: 2 penilai menghasilkan skor yang dipakai tetapi karyawan tidak melihat angka rekan; 3 penilai karyawan melihat rata-rata; manajer melihat jumlah dan label pada 2 penilai; 5 penilai membuang ekstrem.
- **AC13A-5** `C6FallbackTest`: pada `manajer_saja` C6 terisi dengan keterangan yang persis seperti R13A-5 dan orang itu ikut SAW; pada `kosong` C6 NULL dan orang itu dikecualikan.
- **AC13A-6** Keluaran K1 sampai K7 hijau (10 putaran) dan keluaran uji mutan K7 gagal.
- **AC13A-7** `php artisan test` hijau, jumlah tes ≥ 276 + tes baru, tidak ada tes dilewati.

### Di luar lingkup T13A (dilarang)
Mengubah service selain `PenilaianSejawatService` dan `KriteriaManualService`; mengubah `AntreanService`, `PinService`, `AbsensiService`; menambah migration; mengubah `PemetaanGalat` (kode baru dipetakan 422 oleh pemetaan bawaan; bila ternyata tidak, laporkan); mengubah skema, rute, atau tampilan di luar yang disebut.

---

## 5. T13B: operasional dan integritas finalisasi

**Tujuan.** Membuat sistem bekerja pada PC yang mati tiap malam, dan membuat "final" benar-benar final dan segar.
**Keputusan terkait:** F-38, D-15, F-16.

### Persyaratan

**R13B-1: alpa tidak bergantung jam tertentu (F-38).** Di `routes/console.php`, jadwalkan `koat:tandai-alpa` per jam (`hourly()`), dengan komentar yang menjelaskan alasannya (PC mati malam hari; perintahnya idempoten).

**R13B-2: tugas Windows bertahan pada PC yang sering dimatikan.** Perbarui `scripts/deploy/daftarkan-scheduler.ps1` agar membuat, secara idempoten (hapus lalu buat ulang bila sudah ada) dan menolak berjalan tanpa hak administrator:
- `KoatCafe-ScheduleRun`: pemicu saat PC menyala, diulang tiap 1 menit, menjalankan `php artisan schedule:run`.
- `KoatCafe-AlpaSaatNyala`: pemicu saat PC menyala (tunda 2 menit), menjalankan `php artisan koat:tandai-alpa`.
- `KoatCafe-Backup`: pemicu harian pukul 00:30 DAN saat PC menyala (tunda 5 menit), menjalankan skrip backup dengan `-LewatiBilaHariIniAda`.
- Semua berjalan sebagai akun `SYSTEM` (tanpa jendela yang berkedip), dengan `StartWhenAvailable`, boleh jalan di baterai, batas waktu eksekusi 10 menit, dan tidak menjalankan dua instans sekaligus.
- Skrip mencetak hasil `Get-ScheduledTask` di akhir. Agen TIDAK menjalankan skrip ini di mesin dev dan tidak mendaftarkan tugas apa pun; ia hanya menulis dan menjelaskan apa yang tidak bisa diuji di sana.

**R13B-3: skrip backup.** Tambah parameter `-LewatiBilaHariIniAda` (keluar sukses tanpa membuat berkas bila sudah ada backup hari ini), retensi (`-HapusLebihDariHari`, bawaan 30, hanya berkas yang cocok dengan pola nama backup di folder backup), dan kata sandi MySQL lewat variabel lingkungan `MYSQL_PWD`, bukan argumen baris perintah. Verifikasi berkas yang sudah ada dipertahankan.

**R13B-4: konfigurasi SAW tidak boleh diam-diam salah (D-15).** Di `SawService`, bila patokan terbaik atau terburuk untuk kriteria aktif tidak ada di config, atau keduanya sama, lempar `AturanBisnisException` dengan kode baru `KONFIGURASI_TIDAK_VALID` dan pesan yang menyebut kriteria dan kuncinya. Dilarang memakai nilai bawaan tersembunyi.

**R13B-5: finalisasi tidak boleh membekukan data usang atau kosong.** `SawService::finalisasiPeriode` menolak bila:
- (a) belum ada hasil SAW untuk salah satu jabatan yang punya penilaian di periode itu (`SAW_BELUM_DIJALANKAN`);
- (b) hasil SAW lebih lama daripada perubahan terakhir pada detail penilaian periode itu (`SAW_USANG`);
- (c) ada baris kriteria manual aktif yang belum ada atau nilainya NULL, untuk penilaian yang ikut peringkat (`NILAI_MANUAL_KOSONG`). Baca `SawService` dulu untuk menentukan definisi "ikut peringkat". Bila definisinya tidak jelas, BERHENTI dan bertanya.
Tiga kode itu ditambahkan di `AturanBisnisException`.

**R13B-6: dokumen dan contoh konfigurasi.**
- `docs/RUNBOOK_PC_KASIR.md`: ganti contoh email dengan penampung `<email-karyawan>`; tambah langkah membuat pengguna MySQL khusus (bukan `root`) dengan kata sandi dan hak hanya pada database aplikasi, serta langkah memberi kata sandi pada `root`; sebut bahwa folder backup harus di media eksternal dan cara memastikannya; jelaskan perilaku tugas pada PC yang mati malam.
- `.env.production.example`: `SESSION_DOMAIN=` dikosongkan; `DB_USERNAME=koat_app`; `DB_PASSWORD=` diberi komentar WAJIB DIISI.
- `resources/views/auth/login.blade.php`: teks menjadi "Untuk admin, manajer, dan kasir. Absen, antrean, izin, dan penilaian rekan memakai nama dan PIN."

**R13B-7: penjaga pemulihan.** `scripts/deploy/restore-db.ps1` hanya menerima database tujuan yang namanya berakhiran `_restore_check`, kecuali dengan saklar `-IzinkanTimpaProduksi`.

### Kriteria penerimaan
- **AC13B-1** Keluaran `php artisan schedule:list` dilampirkan di laporan dan menampilkan entri `0 * * * *` untuk `koat:tandai-alpa`.
- **AC13B-2** `SawServiceTest` (tes baru): patokan hilang melempar `KONFIGURASI_TIDAK_VALID`; terbaik sama dengan terburuk melempar; patokan lengkap tetap bekerja.
- **AC13B-3** Tes finalisasi: ketiga penolakan (a), (b), (c) masing-masing punya tes; finalisasi pada kondisi bersih tetap berhasil.
- **AC13B-4** Skrip PowerShell lolos pemeriksaan sintaks, dan laporan mencantumkan perintah pemeriksaan yang dipakai serta apa yang TIDAK bisa diuji tanpa Windows dan hak admin.
- **AC13B-5** `php artisan test` hijau; skrip konkurensi K1 sampai K7 hijau.

### Di luar lingkup T13B (dilarang)
Mengubah service selain `SawService`; mengubah skema; mendaftarkan tugas Windows di mesin dev; mengubah `.env`; menyentuh kode UI selain teks halaman login.

---

## 6. T10: mencatat remake dari layar

**Tujuan.** Kriteria laju remake barista butuh kejadian remake; saat ini tidak ada layar untuk mencatatnya.
**Keputusan terkait:** F-13 (kategori ditetapkan manajer, BUKAN saat mencatat).

### Persyaratan
- **R10-1** Rute `GET /remake` dan `POST /remake/{pesanan}`, dengan middleware `auth` dan peran kasir atau manajer. Barista, admin, dan tamu tidak boleh.
- **R10-2** Halaman `/remake` menampilkan pesanan yang berstatus selesai dan masih dalam batas `koat.remake.batas_menit`. Memanggil `RemakeService::catat` **apa adanya**; aturan batas dan status tidak diduplikasi di controller. Galat service ditampilkan lewat pemetaan galat yang ada.
- **R10-3** Formulir hanya memuat alasan (wajib; panjang minimal mengikuti service). **Tidak ada pilihan kategori** pada formulir ini.
- **R10-4** Layar `/antrean` memberi lencana "REMAKE" dan alasannya pada pesanan hasil remake, memakai data pesanan yang sudah ada. Urutan antrean mengikuti perilaku service yang sudah ada.
- **R10-5** Tautan "Remake" muncul di navigasi hanya untuk peran yang boleh.

### Kriteria penerimaan
- **AC10-1** `RemakeUiTest`: kasir berhasil; manajer berhasil; barista dan tamu ditolak; pesanan bukan selesai ditolak; lewat batas menit ditolak; alasan pendek ditolak; remake kedua pada saat yang sama ditolak; pesanan muncul lagi di antrean dengan lencana; audit mencatat pelaku yang benar.
- **AC10-2** Seluruh tes lain dan K1 sampai K7 hijau.

### Di luar lingkup (dilarang)
Mengubah `RemakeService`, `KlasifikasiService`, atau skema; memberi kategori pada formulir; laporan.

---

## 7. T11: halaman data induk

**Tujuan.** Karyawan dan menu bisa dikelola dari aplikasi tanpa seeder. **Keputusan terkait:** D-17.

### Persyaratan
- **R11-1** `KaryawanService` baru, hanya untuk admin, semua aksi tercatat di audit TANPA kata sandi dan PIN: buat, ubah (nama, email, jabatan), atur kata sandi (admin mengetik; minimal 8 karakter; di-hash), atur dan buka kunci PIN (lewat `PinService::atur`; 4 sampai 6 digit), nonaktifkan, aktifkan.
- **R11-2** Aturan: email unik; tidak boleh menonaktifkan diri sendiri, admin aktif terakhir, atau karyawan yang punya pengerjaan aktif atau absensi terbuka; tidak boleh mengubah jabatan karyawan yang punya pengerjaan aktif atau absensi terbuka; **tidak ada hapus permanen** karyawan.
- **R11-3** `MenuService` baru, hanya untuk admin: buat, ubah (nama, kategori, harga bilangan bulat > 0), atur tersedia atau tidak, hapus lunak. Mengubah harga tidak mengubah pesanan lama (harga satuan pesanan sudah tersimpan). Audit sebelum dan sesudah.
- **R11-4** Halaman `/admin/karyawan` dan `/admin/menu`, middleware `auth` dan peran admin; validasi lewat Form Request; galat bisnis lewat pemetaan galat yang ada.
- **R11-5** Layar `/kasir` hanya menawarkan menu yang tersedia (sudah demikian; pertahankan dan uji).

### Kriteria penerimaan
- **AC11-1** `KaryawanServiceTest` dan `MenuServiceTest`: setiap aturan R11-2 dan R11-3 punya tes untuk jalur sukses dan gagal, termasuk peran salah dan akun nonaktif, plus bukti audit tidak memuat kata sandi atau PIN.
- **AC11-2** `AdminDataIndukUiTest`: hanya admin yang bisa mengakses; satu alur buat, ubah, dan nonaktifkan untuk karyawan serta menu; menu yang tidak tersedia tidak muncul di `/kasir`.
- **AC11-3** `php artisan test` dan K1 sampai K7 hijau.

### Di luar lingkup (dilarang)
Migration (bila menurutmu perlu, BERHENTI dan minta izin); mengubah `PinService`; impor CSV; peran baru.

---

## 8. T12: seeder data simulasi

**Tujuan.** Satu bulan data simulasi berlabel jelas supaya dashboard, SAW, dan peringkat bisa dicoba dan didemokan.
Prasyarat: T10 selesai. **Aturan penjaga adalah persyaratan utama tugas ini.**

### Persyaratan
- **R12-1** `database/seeders/SimulasiSeeder.php`, dijalankan manual (`php artisan db:seed --class=SimulasiSeeder`), TIDAK dipanggil dari `DatabaseSeeder`.
- **R12-2** Penjaga: melempar galat bila `app()->isProduction()`, atau nama database tidak berakhiran `_coba` atau `_simulasi`, atau data simulasi sudah ada (tidak boleh dijalankan dua kali).
- **R12-3** Semua nama staf dan menu simulasi diakhiri ` [SIMULASI]` (tidak dobel). Pita peringatan "DATA SIMULASI" tampil di layout bila ada karyawan berlabel itu.
- **R12-4** Hasil deterministik (benih acak tetap). Semua angka volume (pesanan per hari, item per pesanan, durasi) ditandai `ASUMSI SIMULASI` dan dikumpulkan di satu tempat di atas kelas.
- **R12-5** Data mentah (jadwal, absensi, pesanan, detail pesanan, pengerjaan, remake, void, izin) dimasukkan langsung ke tabel untuk BULAN LALU (sudah lewat lebih dari 2 hari). Perhitungan nilai TIDAK dilakukan di seeder; dijalankan lewat `MetrikService` dan `SawService` asli.
- **R12-6** Watak tokoh: Barista Satu cepat dan tepat waktu; Barista Dua cepat tetapi sering terlambat; Barista Tiga rata-rata dengan banyak remake `salah_buat`; Barista Empat lambat, 3 alpa, 1 izin sakit, 1 pulang awal tanpa izin, 1 pulang awal dengan izin disetujui; Barista Lima hanya 5 shift (harus menghasilkan "data tidak cukup"); Kasir Satu sekitar 100 pesanan dengan 3 void `salah_input` dan 1 void `pelanggan_batal`.
- **R12-7** Kasus tepi: 1 alpa dikoreksi menjadi izin; 1 remake `permintaan_pelanggan`; pada BULAN BERJALAN 1 remake dan 1 void belum dikategorikan (untuk menampilkan hambatan); satu skenario penilaian rekan dengan penilai cukup dan satu dengan penilai kurang dari minimum.

### Kriteria penerimaan
- **AC12-1** Tes: seeder menolak database yang tidak berakhiran `_coba`/`_simulasi`; menolak dijalankan dua kali; menolak di produksi.
- **AC12-2** Laporan memuat peringkat yang dihasilkan SAW dibandingkan dengan watak di R12-6, ditulis jujur (cocok atau tidak, dan bila tidak, apa yang tampak salah). Agen TIDAK menyetel data agar peringkat cocok.
- **AC12-3** Seluruh tes dan K1 sampai K7 hijau.

### Di luar lingkup (dilarang)
Mengubah service, skema, atau aturan perhitungan agar hasil simulasi "terlihat bagus".

---

## 9. Persyaratan lintas tugas

- **Keamanan:** otorisasi berlapis (middleware di rute DAN pemeriksaan di service); CSRF aktif; data tervalidasi saja, tanpa `$request->all()`; PIN dan kata sandi tidak pernah dikembalikan ke formulir, log, atau audit; tidak ada `{!! !!}` atau `withoutMiddleware`.
- **Privasi:** tampilan untuk tamu kiosk tidak memuat data pribadi orang lain di luar nama pada daftar pilih.
- **Konkurensi:** urutan kunci baris dan aturan di AGENTS.md bagian 5 berlaku untuk setiap kode baru yang mengubah status.
- **Bahasa:** seluruh teks tampilan berbahasa Indonesia; pesan galat bisnis ditampilkan apa adanya dari service.
- **Kinerja:** satu PC lokal; tidak ada ketergantungan layanan internet pada operasi harian.

## 10. Definisi selesai (berlaku untuk setiap tugas)

Sebuah tugas selesai HANYA bila: semua persyaratan R-nya berstatus SELESAI dengan bukti; semua tes (lama dan baru) hijau tanpa ada yang dilewati; K1 sampai K7 hijau bila tugas menyentuh area konkurensi; `scripts/dev/periksa-lingkup.ps1` menyatakan lingkup bersih; laporan lengkap sesuai templat; tidak ada butir di luar lingkup yang dikerjakan.

## 11. Templat laporan (wajib; keluaran perintah disalin mentah)

```
TUGAS:                      (mis. T13A)
CABANG DAN DASAR:
HASH COMMIT TERAKHIR:

MATRIKS PERSYARATAN
| ID | Status (SELESAI / SEBAGIAN / TIDAK) | Bukti (nama tes atau perintah) | Catatan |

ASUMSI BARU YANG DIPAKAI (A-BARU-n, dan lokasi di kode):
PERTANYAAN YANG MENGHALANGI (jika ada; jangan dijawab sendiri):
FILE DI LUAR LINGKUP YANG DIPERLUKAN (jika ada; jangan disentuh, mintalah izin):

git status --short:
git diff --stat <dasar>..HEAD:
Get-ChildItem Env:DB_* (harus kosong):
php artisan test (6 baris terakhir, mentah):
php tests\Konkurensi\jalankan.php 10 (mentah, bila relevan):
Uji mutan (bila diwajibkan), mentah:
Tes lama yang diadaptasi: berkas, alasan, assertion sebelum dan sesudah:
Byte awal file PHP baru (harus 3c3f70):

YANG BELUM DIUJI ATAU TIDAK BISA DIVERIFIKASI (jujur):
TEMUAN DI LUAR TUGAS (hanya dilaporkan, tidak dikerjakan):
```

## 12. Prosedur tinjauan pemilik

1. Jalankan salinan skrip pemeriksa di luar repo: `powershell -File <salinan>\periksa-lingkup.ps1 -Tugas <ID> -Dasar <cabang dasar>`. **Bila DITOLAK, kembalikan ke agen tanpa membaca isinya.**
2. Jalankan sendiri `Get-ChildItem Env:DB_*`, `php artisan test`, dan skrip konkurensi.
3. Kirim ke peninjau: laporan agen, keluaran skrip pemeriksa, keluaran perintah di atas, dan isi file yang berubah.
4. Hanya setelah peninjau menyatakan lulus, pemilik me-merge dan menyatakan tugas berikutnya boleh dimulai.


---

## T13C: ketahanan deployment dan finalisasi (ditambahkan 7 November 2026)

Latar: tinjauan T13B menemukan bahwa backup terjadwal tidak punya kredensial yang valid setelah penguatan MySQL, hak `koat_app` tidak cukup untuk `mysqldump` bila skema punya view atau trigger, backup tidak dicoba ulang saat MySQL belum hidup, dan finalisasi bisa membekukan periode tanpa hasil SAW. Keputusan terkait: F-C1, F-C2, F-C3, F-C4, F-34, F-38.

**R13C-1: finalisasi tidak boleh menutup periode yang tidak punya peringkat (F-C1).** Di `SawService::finalisasiPeriode`, setelah pemeriksaan (c) `NILAI_MANUAL_KOSONG` dan sebelum (a), bila tidak ada satu pun penilaian yang ikut peringkat (definisi sama dengan T13B, termasuk bila periode tidak punya penilaian sama sekali), lempar `AturanBisnisException` dengan kode baru `TIDAK_ADA_YANG_DIPERINGKAT` dan pesan yang jelas bagi manajer. Status periode dan penilaian tidak berubah. Tes: (i) semua penilaian gugur data otomatis ditolak dan status tidak berubah; (ii) periode tanpa penilaian ditolak; (iii) satu penilaian yang ikut peringkat tetap berperilaku seperti sebelumnya; (iv) galat tampil sebagai pesan kilat, bukan 500. Tes lama SawServiceTest yang terkena aturan ini boleh diadaptasi HANYA dengan menambah data pembanding (misalnya satu barista yang lolos penuh) sehingga setiap assertion lama tetap ada dan tidak dilemahkan; tulis sebelum dan sesudahnya di laporan.

**R13C-2: skrip backup memakai pengguna khusus dan opsi yang terbukti (F-C2, F-C3).** Di `scripts/deploy/backup-db.ps1`: tambah parameter `-BerkasOpsi`. Bila diisi, tambahkan `--defaults-extra-file=<jalur>` sebagai argumen PERTAMA `mysqldump` dan jangan menambahkan `--user`; kata sandi lewat `MYSQL_PWD` tetap didukung untuk pemakaian manual. Tambah `--no-tablespaces` pada semua pemanggilan `mysqldump`. Pertahankan `--single-transaction`, `--routines`, `--triggers`, dan verifikasi `Dump completed`.

**R13C-3: skrip pembuat berkas opsi backup.** Buat `scripts/deploy/buat-berkas-opsi-backup.ps1`, yang menolak berjalan tanpa hak Administrator. Skrip meminta kata sandi `koat_backup` lewat `Read-Host -AsSecureString` (tidak pernah menampilkannya), menulis `C:\ProgramData\KoatCafe\backup.cnf` berisi bagian `[client]` dengan `user=koat_backup`, `host=127.0.0.1`, `port=3306`, dan `password` yang dikutip dengan benar, lalu membatasi hak akses berkas hanya untuk SYSTEM dan Administrators (nonaktifkan pewarisan). Pisahkan fungsi yang menyusun isi berkas dari bagian yang mengubah ACL, supaya penyusunan isi bisa diuji ke folder sementara. Bagian ACL dan penulisan ke ProgramData TIDAK dijalankan di mesin dev: tulis "tidak diverifikasi".

**R13C-4: penjadwalan yang tahan MySQL belum hidup (F-C4).**
- `scripts/deploy/daftarkan-scheduler.ps1`: parameter baru `-BerkasOpsiBackup` (bawaan `C:\ProgramData\KoatCafe\backup.cnf`), diteruskan ke tugas `KoatCafe-Backup` sebagai `-BerkasOpsi`; skrip berhenti dengan pesan jelas bila berkas itu tidak ada. Semua tugas diberi `-RestartCount 3` dan `-RestartInterval` 10 menit pada pengaturannya.
- `routes/console.php` dan `config/koat.php`: tambah jaring pengaman di Laravel Scheduler yang menjalankan skrip backup tiap jam dengan `-LewatiBilaHariIniAda`, `withoutOverlapping()`, dan hanya bila `config('koat.backup.aktif')` bernilai true (env `KOAT_BACKUP_AKTIF`, bawaan false; folder dan berkas opsi dari env `KOAT_BACKUP_FOLDER` dan `KOAT_BACKUP_OPSI`). Tambahkan ketiga variabel ke `.env.production.example` (aktif bernilai true). Tes memastikan entri itu tidak akan dijalankan saat nonaktif (misalnya lewat filtersPass).

**R13C-5: backup tidak boleh gagal diam-diam (F-C4).** Di `backup-db.ps1`:
- `-LewatiBilaHariIniAda` hanya menghitung berkas hari ini yang UTUH (ukuran minimal 512 byte dan 5 baris terakhir memuat `Dump completed`). Berkas parsial tidak dianggap.
- Bila `mysqldump` atau verifikasi gagal, hapus berkas parsial yang baru dibuat oleh pemanggilan itu (hanya yang itu), lalu lempar galat.
- Retensi (`-HapusLebihDariHari`) hanya dijalankan SESUDAH ada backup utuh hari ini (baru dibuat atau sudah ada), tidak pernah sebelum atau saat gagal, dan selalu menyisakan paling sedikit 3 berkas backup terbaru yang cocok pola.
- Tes di folder sementara %TEMP% dengan berkas palsu dan `-MysqlBinDir` menunjuk folder sementara KOSONG sehingga `mysqldump` tidak pernah berjalan: (i) berkas hari ini parsial tidak menghasilkan `BACKUP_SKIP` dan kode keluar bukan 0; (ii) setelah kegagalan, berkas lama TIDAK terhapus; (iii) berkas hari ini utuh menghasilkan `BACKUP_SKIP` dan retensi berjalan; (iv) retensi tidak menyisakan kurang dari 3 berkas.

**R13C-6: runbook dan pemulihan.**
- `docs/RUNBOOK_PC_KASIR.md`: tambah langkah membuat pengguna `koat_backup` ('127.0.0.1' dan 'localhost') dengan `GRANT SELECT, SHOW VIEW, TRIGGER ON koat_cafe_v13.*`, langkah menjalankan `buat-berkas-opsi-backup.ps1`, dan contoh backup manual yang memakai `-BerkasOpsi` (bukan `koat_app`, bukan `root`). Jelaskan bukti 7 November 2026 (F-C3) dengan satu kalimat singkat. Ganti klaim bahwa backup "tetap otomatis berjalan" dengan penjelasan jujur: tugas saat-menyala hanya berhasil bila MySQL sudah hidup, dan MySQL milik Laragon baru hidup setelah Laragon berjalan (biasanya setelah login Windows). Sertakan perintah memeriksa `Get-Process mysqld` dan satu butir "uji setelah reboot di PC kasir" yang ditandai belum diverifikasi.
- `scripts/deploy/restore-db.ps1`: kirim kata sandi lewat `MYSQL_PWD` (dipulihkan di `finally`), bukan `--password=`. Penjaga `_restore_check` tidak berubah.

**Larangan T13C:** jangan menjalankan skrip deploy terhadap mesin atau database nyata (tidak ada pendaftaran tugas, tidak ada pembuatan pengguna MySQL, tidak ada penulisan ke ProgramData). Pemeriksaan sintaks lewat parser PowerShell (`ParseFile`) boleh. Jangan mengubah patokan SAW atau ambang predikat, dokumen terkunci, migration, atau file di luar LINGKUP T13C. Contoh kata sandi hanya penampung.

## T14: instalasi baru dan admin pertama (ditambahkan 10 November 2026)

Latar: pada instalasi baru yang hanya menjalankan `php artisan migrate --force` (runbook Bagian 2 langkah 4), tabel `jabatan`, `kriteria`, `shift`, `karyawan`, dan `menu` kosong. Terbukti 10 November 2026 pada database sementara kosong: 28 migrasi selesai dan kelima tabel itu berisi 0 baris. Tidak ada akun yang bisa masuk, padahal layar Karyawan dan Menu (T11) hanya dibuka admin yang sudah masuk. `DemoSeeder` menolak berjalan di luar lingkungan `local` dan `testing`, jadi bukan jalan keluar. Bila satu-satunya admin lupa kata sandi, tidak ada jalan pemulihan. Keputusan terkait: F-D1, F-D2, F-D3. Dasar cabang T14: `stage/T9-deployment` sesudah dokumen T14 ini dikomit; pemeriksa lingkup memakai hash commit itu.

**R14-1: perintah pembuat admin pertama (F-D1).** Buat `app/Console/Commands/BuatAdminPertama.php` dengan tanda tangan `koat:buat-admin {--nama=} {--email=}`. Nama dan email yang tidak diberikan sebagai opsi ditanyakan lewat prompt. Kata sandi HANYA lewat prompt tersembunyi (`secret` dengan `$fallback = false`, sehingga berhenti dengan galat, bukan menampilkan sandi, bila penyembunyian tidak tersedia), diminta dua kali dan harus sama; tidak pernah lewat argumen, opsi, atau variabel lingkungan. Tanpa interaksi (`--no-interaction`) dan tanpa input lengkap, perintah berhenti dengan pesan jelas dan kode keluar bukan 0. Aturan bisnis ada di service baru `app/Services/PemasanganService.php` (perintah hanya meneruskan dan menampilkan hasil) dan dijalankan dalam satu `DB::transaction`:
- kunci baris jabatan `admin` dengan `lockForUpdate()`; bila baris itu tidak ada, tolak dengan pesan yang menyebut `php artisan db:seed --class=ReferensiSeeder --force`;
- bila sudah ada karyawan aktif berjabatan admin, tolak (pesan: perintah ini hanya untuk pemasangan awal, gunakan layar Karyawan) dan tidak menulis apa pun. Bila semua admin yang ada nonaktif, pembuatan admin baru diizinkan;
- nama wajib (trim, maksimal 255); email berformat valid, maksimal 255, dan unik termasuk baris terhapus lunak tanpa membedakan huruf besar dan kecil; panjang kata sandi mengikuti `koat.karyawan.sandi_min` dan `koat.karyawan.sandi_maks` (A-BARU-2 dari T11);
- karyawan dibuat aktif, berjabatan admin, tanpa PIN (`pin_hash` NULL); kata sandi diisi sebagai teks biasa karena cast `hashed` pada model `Karyawan` yang meng-hash;
- audit `karyawan.buat_admin_pertama` dengan pelaku NULL (aksi sistem; `audit_log.karyawan_id` memang nullable) dan data sesudah berisi nama, email, dan jabatan_kode, TANPA kata sandi dalam bentuk apa pun;
- keluaran akhir mengingatkan: masuk lewat halaman login, lalu atur PIN lewat layar Karyawan atau `koat:atur-pin`.
Perintah berjalan di lingkungan mana pun, termasuk `production`.

**R14-2: perintah pemulihan kata sandi (F-D3).** Buat `app/Console/Commands/AturSandiKaryawan.php`, `koat:atur-sandi {email}`. Kata sandi baru lewat prompt tersembunyi dua kali dengan aturan yang sama seperti R14-1 (termasuk `$fallback = false` dan penolakan tanpa interaksi). Karyawan dicari lewat email (baris terhapus lunak dianggap tidak ada); bila tidak ditemukan, galat jelas. Logikanya di `PemasanganService`: isi kata sandi teks biasa lewat `forceFill`, audit `karyawan.atur_sandi_terminal` dengan pelaku NULL dan TANPA kata sandi. Perintah ini tidak mengubah status aktif, jabatan, atau PIN.

**R14-3: runbook dan data referensi (F-D1, F-D2, F-D3).** Di `docs/RUNBOOK_PC_KASIR.md` Bagian 2 langkah 4, urutan perintahnya menjadi: `npm run build`, `php artisan migrate --force`, `php artisan db:seed --class=ReferensiSeeder --force`, `php artisan koat:buat-admin`, lalu `config:cache`, `route:cache`, `view:cache`. Tambahkan penjelasan singkat: `ReferensiSeeder` aman dijalankan berulang dan tidak menimpa bobot kriteria atau jam shift yang sudah diubah; `DemoSeeder` tidak dijalankan di produksi; menu dan karyawan lain dibuat lewat layar admin. Tambahkan bagian pemulihan kata sandi (`koat:atur-sandi`) di dekat Bagian 6 (reset PIN). Contoh perintah di runbook tidak boleh memuat kata sandi atau PIN sungguhan.

**R14-4: tes dan bukti.** Tes baru di `tests/Feature/*` (berkas baru boleh, mis. `PemasanganTest.php`) memenuhi kriteria di bawah. Laporan wajib menyatakan "tidak diverifikasi" untuk: penyembunyian input kata sandi di PowerShell Windows nyata, dan hak pengguna `koat_app` pada instalasi nyata.

**Kriteria penerimaan T14.**
- **AC14-1** Instalasi dari nol: pada database yang baru dimigrasi, `ReferensiSeeder` lalu `koat:buat-admin` menghasilkan admin aktif yang bisa masuk lewat POST /login dengan kata sandi yang diketik dan membuka GET /admin/karyawan (200). PIN-nya NULL. Audit ada, dan nilai kata sandi serta hash-nya tidak muncul di JSON audit (periksa nilai, bukan hanya nama kunci).
- **AC14-2** Penolakan: admin aktif sudah ada; baris jabatan admin tidak ada (pesan menyebut `ReferensiSeeder`, tidak ada karyawan terbentuk); email ganda termasuk yang hanya beda huruf; email tidak valid; kata sandi terlalu pendek dan terlalu panjang; konfirmasi kata sandi berbeda; tanpa interaksi tanpa input lengkap. Pada semua penolakan, jumlah baris karyawan dan audit tidak berubah. Bila hanya ada admin nonaktif, pembuatan diizinkan. Dua pemanggilan beruntun: yang kedua ditolak.
- **AC14-3** `koat:atur-sandi`: kata sandi baru berlaku untuk login nyata dan yang lama gagal; email tidak dikenal ditolak; kata sandi pendek ditolak; status aktif, jabatan, dan PIN tidak berubah; audit tanpa kata sandi.
- **AC14-4** `ReferensiSeeder` dijalankan dua kali: jumlah baris jabatan, kriteria, dan shift tidak berubah, dan bobot satu kriteria yang diubah sebelum menjalankan ulang tidak ditimpa.
- **AC14-5** Tes teks pada runbook (dilaporkan sebagai tes teks, bukan bukti perilaku): `db:seed --class=ReferensiSeeder --force` muncul sebelum `koat:buat-admin`, dan keduanya sebelum `config:cache` pada Bagian 2; `koat:atur-sandi` disebut; `DemoSeeder` tidak muncul pada langkah pemasangan.
- **AC14-6** Uji mutan wajib, keluaran mentah ditempel dan mutan dikembalikan: M1 hapus penolakan "admin aktif sudah ada"; M2 masukkan kata sandi ke data audit; M3 hapus pemeriksaan email unik; M4 hapus batas minimal panjang kata sandi. Tiap mutan HARUS menggagalkan tes yang relevan.

**Larangan T14:** jangan mengubah `KaryawanService`, `PinService`, `AuditService`, seeder apa pun, migration, rute, atau model; jangan menjalankan kedua perintah terhadap database selain database uji; jangan menerima kata sandi lewat argumen, opsi, atau variabel lingkungan; jangan membuat akun atau kata sandi bawaan; jangan mengubah dokumen terkunci.

## T15: karyawan nonaktif tidak tampil di pilihan kiosk (ditambahkan 11 November 2026)

Latar: sejak T11 admin dapat menonaktifkan karyawan. Daftar `$jadwalBisaAjukan` pada `GET /izin` (halaman yang dapat dibuka tanpa login) di `IzinPulangAwalController::index` memuat jadwal yang sudah absen masuk dalam rentang retroaktif tanpa menyaring `karyawan.is_active` (kode baris 40 sampai 45, dibaca 11 November 2026). Pengajuannya tetap ditolak (`IzinPulangAwalService::wajibBolehMengajukan` menolak akun tidak aktif), sehingga dampaknya: pilihan yang menyesatkan, dan nama staf nonaktif tampil di perangkat kafe. Daftar nama pada kiosk absen dan sejawat serta ringkasan bulanan izin sudah menyaring `is_active`. Keputusan terkait: F-E1. Dasar cabang T15: `stage/T9-deployment` sesudah dokumen T15 ini dikomit; pemeriksa lingkup memakai hash commit itu.

**R15-1: dropdown izin (F-E1).** Di `IzinPulangAwalController::index`, daftar `$jadwalBisaAjukan` hanya memuat jadwal milik karyawan aktif dan tidak terhapus lunak (mis. `whereHas('karyawan', fn ($q) => $q->where('is_active', true))`). Kolom, urutan, dan rentang retroaktif tidak berubah. Daftar pengajuan (`$daftarIzin`) tidak diubah: riwayat izin bagi admin dan manajer tetap menampilkan karyawan yang sudah nonaktif. `IzinPulangAwalService`, `PinService`, rute, view, dan pesan galat tidak diubah.

**R15-2: halaman kiosk lain (F-E1).** Agen memeriksa semua halaman yang dapat dibuka tanpa login (absen, antrean, izin, sejawat) dan melaporkan setiap daftar nama atau jadwal yang masih memuat karyawan nonaktif, dengan kutipan baris kode. Daftar yang melanggar dan berada di `AbsensiKioskController` atau `SejawatKioskController` diperbaiki dengan penyaring yang sama dan diuji. Pelanggaran di file lain tidak diubah: tulis PERMINTAAN PERLUASAN LINGKUP.

**R15-3: temuan tanpa perbaikan.** Agen melaporkan (tanpa mengubah apa pun) apakah `koat:tandai-alpa` atau `AlpaService`, dan `MetrikService`, memperlakukan jadwal milik karyawan nonaktif (mis. menandainya alpa, atau menyertakannya dalam hitungan nilai), dengan kutipan kode. Hasilnya dicatat sebagai tindak lanjut, bukan diperbaiki di T15.

**Kriteria penerimaan T15.**
- **AC15-1** Tes: karyawan aktif dan karyawan nonaktif masing-masing punya jadwal yang sudah absen masuk dalam rentang retroaktif; `GET /izin` sebagai tamu memuat jadwal karyawan aktif dan TIDAK memuat nama atau jadwal karyawan nonaktif; setelah karyawan itu diaktifkan kembali, jadwalnya muncul lagi. Tes memakai nama yang unik, bukan kata umum.
- **AC15-2** Tes: POST `/izin/ajukan` untuk jadwal karyawan nonaktif tetap ditolak dan tidak membuat baris `izin_pulang_awal`; admin atau manajer yang login tetap melihat riwayat izin karyawan nonaktif di `GET /izin`.
- **AC15-3** Bila R15-2 memperbaiki halaman lain: tes serupa untuk halaman itu.
- **AC15-4** Uji mutan, keluaran mentah ditempel dan mutan dikembalikan: hapus penyaring aktif pada `$jadwalBisaAjukan`; tes AC15-1 HARUS gagal.

**Larangan T15:** jangan mengubah service, model, `PinService`, rute, view, migration, seeder, config, atau tes lama (tidak ada tes lama yang boleh diadaptasi); jangan mengubah dokumen terkunci.
