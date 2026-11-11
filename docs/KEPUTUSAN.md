# KEPUTUSAN: register tunggal keputusan dan asumsi

**Dokumen ini TERKUNCI.** Hanya pemilik proyek yang boleh mengubahnya. Agen tidak boleh mengubah, menulis ulang,
meringkas, atau menyalinnya ke dokumen lain dengan isi yang berbeda.

Aturan pemakaian oleh agen:

1. Kata "keputusan" hanya boleh dipakai untuk butir yang ID-nya ada di sini dan berstatus FINAL atau SEMENTARA.
   Menulis "sesuai keputusan D1" di komentar atau laporan tanpa ID yang tercantum di sini adalah pelanggaran.
2. Butir TERBUKA punya **default aman**. Agen memakai default itu, tidak boleh mengubahnya, dan tidak boleh
   menganggapnya sudah diputuskan. Bila tugas menuntut jawaban yang tidak ada di sini, agen BERHENTI dan bertanya.
3. Aturan baru yang agen butuhkan dan tidak ada di sini ditulis di laporan sebagai `A-BARU-<n>` (asumsi baru),
   diberi komentar `ASUMSI A-BARU-<n>` di kode, dan angkanya ditaruh di `config/koat.php`.

Status: **FINAL** = diputuskan pemilik. **SEMENTARA** = disetujui sebagai titik awal, harus ditinjau pemilik sebelum dipakai
menilai orang sungguhan. **TERBUKA** = belum diputuskan, ada default aman. **ASUMSI** = tebakan teknis yang bisa diubah lewat config.

---

## A. Absensi, izin, dan kehadiran

| ID | Keputusan | Status |
|---|---|---|
| F-01 | Izin pulang awal yang disetujui netral terhadap skor kehadiran | FINAL |
| F-02 | Izin penuh (sakit, keluarga, lainnya) yang disetujui netral: dikeluarkan dari penyebut kehadiran | FINAL |
| F-03 | Pulang awal TANPA izin yang disetujui dihitung **0,5 hari hadir** | FINAL |
| F-04 | Kehadiran = (hari hadir, dengan kredit 0,5 untuk pulang awal tanpa izin) ÷ (hari hadir + alpa). Tepat waktu = hari hadir tanpa terlambat ÷ hari hadir | FINAL |
| F-05 | Koreksi alpa menjadi izin: boleh, hanya admin, kategori dan alasan wajib, tercatat di audit | FINAL |
| F-06 | Penyetuju izin pulang awal: admin dan manajer | FINAL |
| F-07 | Izin pulang awal boleh diajukan atau disetujui paling lama 2 hari setelah tanggal jadwal; ditandai ke manajer bila 3 kali atau lebih disetujui dalam sebulan; kategori sakit, keluarga, lainnya, tanpa diagnosis | FINAL |

## B. Penilaian dan SAW

| ID | Keputusan | Status |
|---|---|---|
| F-10 | Periode penilaian bulanan, perhitungan dijalankan manajer | FINAL |
| F-11 | Syarat minimal 8 shift dan 30 item; di bawahnya nilai KOSONG (NULL), bukan 0 | FINAL |
| F-12 | Batas durasi wajar bawaan 20 sampai 1200 detik per pengerjaan | SEMENTARA |
| F-13 | Remake dan void dibedakan alasannya. Hanya remake `salah_buat` dan void `salah_input` yang dihitung. Kategori ditetapkan manajer atau admin saat tinjauan, BUKAN oleh pencatat | FINAL |
| F-14 | Bobot kriteria memakai usulan seeder untuk sementara ("setuju dulu"); harus bisa diubah dan tersimpan per periode | SEMENTARA |
| F-15 | Kriteria kasir C1 (waktu konfirmasi) nonaktif sampai ada QR meja | FINAL |
| F-16 | SAW: skor resmi memakai normalisasi terhadap patokan tetap terbaik dan terburuk (opsi B). Opsi relatif (A) hanya informasi urutan barista. Peringkat hanya untuk kelompok 3 orang atau lebih. Ambang predikat 0,85 / 0,70 / 0,50, teks rekomendasi berlabel "saran". **Angka patokan adalah ASUMSI (A-06)** | SEMENTARA |
| F-17 | Karyawan melihat skornya sendiri; peringkat semua orang hanya untuk manajer | FINAL |

## C. Penilaian sejawat

| ID | Keputusan | Status |
|---|---|---|
| F-20 | Putaran penilaian rekan tiap 2 minggu. Hanya boleh menilai rekan yang berbagi minimal 5 hari shift (tanggal dan shift sama, keduanya hadir) pada putaran itu. Buang skor tertinggi dan terendah bila penilai 5 atau lebih. Bobot rekan dibanding catatan manajer pada C6 adalah 50:50 | FINAL |
| F-21 | **Penilai minimal 2** (diturunkan dari 3 atas keputusan pemilik) | FINAL |
| F-22 | Kepada karyawan yang dinilai hanya ditampilkan rata-rata, hanya bila penilai 3 orang atau lebih; admin bisa mengaudit siapa menilai siapa | SEMENTARA |
| F-23 | Pertanyaan penilaian rekan memakai draf empat pertanyaan yang ada di kode (skala 1 sampai 5) | SEMENTARA |

## D. Identitas, perangkat, dan proyek

| ID | Keputusan | Status |
|---|---|---|
| F-30 | Absen, antrean, izin, dan penilaian sejawat memakai model kiosk (nama + PIN). Kasir, admin, dan manajer memakai email + kata sandi | FINAL |
| F-31 | **Melepas pesanan (Lepas) wajib PIN pemilik pesanan** | FINAL |
| F-32 | SPV = peran `manajer`; admin = pemilik proyek | SEMENTARA |
| F-33 | Shift Pagi 08:00 sampai 16:00 dan Siang 16:00 sampai 00:00 (berakhir tengah malam) | FINAL |
| F-34 | Satu perangkat di kasir, server satu PC yang sama, absensi hanya lewat perangkat kafe. Web server dan MySQL hanya mendengarkan 127.0.0.1 | FINAL |
| F-35 | UI: Blade + Tailwind + Alpine.js, tanpa SPA, bahasa Indonesia. Halaman `/kasir` dan `/antrean` terpisah | FINAL |
| F-36 | Demo: awal sampai pertengahan Desember 2026 | FINAL |
| F-37 | QR meja, pesanan online, dan QR absensi ditunda sampai setelah MVP | FINAL |
| F-38 | **PC kasir dimatikan setiap malam** (disampaikan pengembang proyek; belum diverifikasi ke kafe). Tidak boleh ada tugas yang bergantung pada PC menyala pada jam tertentu | FINAL |
| F-39 | **"Selesai" wajib PIN pemilik pesanan**, sama dengan "Lepas" (F-31) | FINAL |
| F-40 | Bila penilai rekan kurang dari minimum (2): nilai C6 = skor manajer saja, berlabel "tanpa penilaian rekan" (config `fallback_c6` = `manajer_saja`; alternatif `kosong`) | FINAL |
| F-41 | Catatan kejadian TIDAK memengaruhi skor otomatis. Skor C6 dari manajer diketik manual; catatan hanya bukti | FINAL |

---

## E. Butir TERBUKA, dengan default aman

| ID | Pertanyaan | Default yang dipakai agen |
|---|---|---|
| D-03 | Toleransi terlambat per shift | 15 menit, di config |
| D-04 | Menu dan harga asli | Data uji berlabel, sampai pemilik memberi daftar |
| D-09 | Siapa berwenang mengubah bobot kriteria | Manajer, dengan alasan wajib dan audit |
| D-15 | Angka patokan terbaik dan terburuk per kriteria SAW dan ambang predikat | Angka bawaan di config, berlabel ASUMSI |
| D-17 | Siapa mengelola menu | Admin saja |

## F. Asumsi teknis (bisa diubah lewat `config/koat.php`)

| ID | Asumsi |
|---|---|
| A-01 | Absen masuk dibuka 30 menit sebelum jam mulai shift |
| A-02 | Toleransi pulang awal 0 menit |
| A-03 | Koreksi alpa menjadi izin dibatasi 2 hari setelah tanggal jadwal |
| A-04 | Penyetuju atau pengategori tidak boleh memutuskan perkara miliknya sendiri |
| A-05 | Pengerjaan outlier dikecualikan dari rata-rata durasi dan jumlahnya selalu ditulis di keterangan |
| A-06 | Angka patokan SAW awal (durasi 45 sampai 240 detik per item, kehadiran 1,0 sampai 0,70, dan seterusnya) dibuat agen, belum disetujui pemilik |
| A-07 | Minimum 8 shift untuk kehadiran dihitung dari hari hadir + alpa; minimum 30 berlaku juga untuk rasio void kasir |
| A-08 | Void berkategori "lainnya" tidak dihitung sebagai kesalahan |
| A-09 | Remake dicatat per pesanan, bukan per item |
| A-10 | Putaran sejawat dihitung server: putaran 1 = 14 hari pertama periode, putaran 2 = sisanya; putaran boleh diisi sejak mulai sampai periode final |


## Keputusan tambahan T13C (7 November 2026)

| ID | Keputusan | Status |
|---|---|---|
| F-C1 | Finalisasi periode DIBLOKIR bila tidak ada satu pun penilaian yang ikut peringkat pada periode itu (kode galat `TIDAK_ADA_YANG_DIPERINGKAT`), supaya periode awal dengan data kurang tidak tertutup permanen | FINAL |
| F-C2 | Backup terjadwal memakai pengguna MySQL khusus `koat_backup` dengan hak SELECT, SHOW VIEW, TRIGGER pada `koat_cafe_v13.*`, bukan `root` dan bukan `koat_app`. Kredensialnya dibaca dari berkas opsi MySQL yang hanya dapat dibaca SYSTEM dan Administrators | FINAL |
| F-C3 | `mysqldump` memakai `--no-tablespaces`. Terbukti 7 November 2026 pada MySQL 8.0.30: dengan hak minimal F-C2 dump utuh (kode keluar 0, trigger dan view ikut); hak `koat_app` pada runbook lama gagal bila skema punya view atau trigger | FINAL |
| F-C4 | Backup tidak boleh gagal diam-diam: percobaan ulang saat MySQL belum hidup, berkas parsial dihapus, retensi hanya sesudah backup baru terverifikasi, dan selalu menyisakan minimal 3 backup terbaru | FINAL |

## Keputusan tambahan T14 (10 November 2026)

| ID | Keputusan | Status |
|---|---|---|
| F-D1 | Admin pertama pada instalasi baru dibuat lewat perintah terminal `php artisan koat:buat-admin` (kata sandi lewat prompt tersembunyi), bukan lewat halaman web, seeder, atau akun bawaan. Perintah menolak berjalan bila sudah ada admin aktif | FINAL |
| F-D2 | Data referensi (jabatan, kriteria, shift) pada instalasi baru dipasang dengan `php artisan db:seed --class=ReferensiSeeder --force`. Seeder itu memakai firstOrCreate: aman diulang dan tidak menimpa bobot atau jam shift yang sudah diubah. `DemoSeeder` tidak dijalankan di produksi | FINAL |
| F-D3 | Lupa kata sandi (termasuk admin) dipulihkan lewat terminal PC: `php artisan koat:atur-sandi <email>`, kata sandi lewat prompt tersembunyi, tercatat di audit tanpa kata sandi, seperti reset PIN | FINAL |

## Keputusan tambahan T15 (11 November 2026)

| ID | Keputusan | Status |
|---|---|---|
| F-E1 | Karyawan nonaktif tidak tampil di pilihan atau daftar nama pada halaman perangkat kafe yang dapat dibuka tanpa login (absen, antrean, izin, sejawat). Riwayat dan ringkasan untuk admin dan manajer tetap menampilkan mereka | FINAL |
