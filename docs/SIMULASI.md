# Panduan Data Simulasi (`SimulasiSeeder`)

Dokumen ini menjelaskan cara menyiapkan, menjalankan, menguji alur penuh DSS SAW di antarmuka web, serta menghapus database simulasi pada sistem Koat Coffee.

---

## 1. Tujuan dan Ketentuan Utama

`SimulasiSeeder` membangkitkan data operasional mentah satu bulan penuh pada **bulan kalender lalu** (relatif terhadap waktu jalan) serta kasus batas minimal pada **bulan berjalan**. Seluruh karyawan dan menu yang dibuat diberi akhiran `' [SIMULASI]'` dan memunculkan pita peringatan **`DATA SIMULASI`** di bagian atas layar aplikasi agar tidak pernah tertukar dengan data operasional kafe.

Ketentuan khusus (`A-BARU-1` sampai `A-BARU-5`):

- **A-BARU-1 (Akun & Kredensial Simulasi)**: Selain 5 barista dan 1 kasir, seeder membuat `Admin Simulasi [SIMULASI]` dan `Manajer Simulasi [SIMULASI]` dengan domain email `.test`, kata sandi **`password`**, dan PIN kiosk **`1234`**.
- **A-BARU-2 (Periode Penilaian Draft Bulan Lalu)**: Seeder membuat **satu** baris `PeriodePenilaian` untuk bulan lalu (`status = 'aktif'`) beserta baris `Penilaian` berstatus `draft` untuk setiap barista dan kasir simulasi, **tanpa** nilai metrik otomatis (`detail_penilaian` kosong) dan **tanpa** nilai manual maupun hasil SAW (`hasil_dss` kosong). Perhitungan dilakukan oleh pengguna atau tes melalui layanan aplikasi.
- **A-BARU-3 (Tanpa Jejak Audit Seeder)**: Karena penyisipan dilakukan langsung ke tabel melalui `DB::table(...)->insert(...)` di dalam satu transaksi, `SimulasiSeeder` **tidak menulis** baris ke tabel `audit_log`. Jejak audit baru tercatat ketika pengguna menjalankan aksi melalui UI/service (seperti hitung otomatis, simpan manual C5/C6, hitung SAW, dan finalisasi).
- **A-BARU-4 (Syarat Tanggal Jalan Setelah Masa Izin Retroaktif)**: `SimulasiSeeder` memeriksa apakah tanggal hari ini sudah melewati `config('koat.izin.maks_retroaktif_hari')` hari (bawaan 2 hari) sejak akhir bulan lalu. Bila dijalankan terlalu awal pada awal bulan baru (misalnya tanggal 1 atau 2 saat `maks_retroaktif_hari = 2`), seeder menolak berjalan dengan pesan yang menyebutkan tanggal paling cepat seeder boleh dijalankan agar periode bulan lalu bebas dari hambatan `periode_belum_final`.
- **A-BARU-5 (Netralitas C5/C6 & Skor Sejawat)**: Skor penilaian sejawat yang dibangkitkan memakai nilai acak deterministik rentang `3` sampai `5` (seed tetap `20261112`) dan tidak dikaitkan dengan sifat tokoh. Saat menguji perbandingan peringkat murni berdasarkan metrik otomatis (`AC12-2`), isikan nilai manual netral `C5 = 3` dan `C6 manajer = 3` untuk seluruh staf.

---

## 2. Cara Membuat dan Mengisi Database Simulasi

`SimulasiSeeder` memiliki penjaga keamanan berlapis (`R12-2`) yang **wajib** dipenuhi sebelum satu baris pun ditulis:
1. `APP_ENV` tidak boleh `production`.
2. Nama database aktual pada koneksi aktif (`DB::connection()->getDatabaseName()`) **harus** berakhiran `_simulasi` atau `_coba`.
3. Belum ada karyawan (termasuk yang terhapus lunak) dengan nama berakhiran `' [SIMULASI]'`.
4. Tanggal hari ini telah melewati batas pengajuan izin retroaktif bulan lalu (`A-BARU-4`).
5. Data dasar dari `ReferensiSeeder` (`Jabatan`, `Shift` Pagi & Siang, dan `Kriteria`) sudah tersedia.

### Langkah-langkah di PowerShell (Laragon)

1. Buat database baru berakhiran `_simulasi`:
   ```powershell
   C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS koat_cafe_v13_simulasi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   ```

2. Ubah variabel `DB_DATABASE` pada berkas `.env` agar menunjuk ke database simulasi:
   ```dotenv
   DB_DATABASE=koat_cafe_v13_simulasi
   ```

3. Jalankan migrasi, `ReferensiSeeder`, lalu `SimulasiSeeder`:
   ```powershell
   php artisan migrate
   php artisan db:seed --class=ReferensiSeeder
   php artisan db:seed --class=SimulasiSeeder
   ```

> **Catatan**: Jangan memanggil `SimulasiSeeder` dari `DatabaseSeeder`. `SimulasiSeeder` hanya dijalankan secara manual ketika dibutuhkan.

---

## 3. Daftar Akun dan Sifat Tokoh Simulasi

Seluruh akun di bawah ini menggunakan kata sandi login **`password`** dan PIN kiosk **`1234`**:

| Nama di Sistem | Email | Peran | Sifat & Skenario Data Bulan Lalu (`R12-6`, `R12-7`) |
|---|---|---|---|
| `Admin Simulasi [SIMULASI]` | `admin@simulasi.test` | Admin | Mengelola shift, jadwal kerja, koreksi kehadiran, dan audit sejawat. |
| `Manajer Simulasi [SIMULASI]` | `manajer@simulasi.test` | Manajer | Menjalankan perhitungan metrik otomatis, mengisi C5/C6, menjalankan SAW, finalisasi periode, dan mengkategorikan remake/void. |
| `Barista Satu [SIMULASI]` | `barista1@simulasi.test` | Barista | **Cepat & tepat waktu**: hadir 20 shift tepat waktu (0 terlambat, 0 alpa), 23 pesanan selesai (46 item), durasi cepat (~52–64 detik/item), 0 remake `salah_buat`. Dinilai oleh 3 rekan sejawat (`>= min_penilai_tampil`). |
| `Barista Dua [SIMULASI]` | `barista2@simulasi.test` | Barista | **Cepat tetapi sering terlambat**: hadir 20 shift namun terlambat pada 7 hari, 23 pesanan selesai (46 item), durasi cepat (~55–67 detik/item), 1 remake berkategori `permintaan_pelanggan` (bukan kesalahan barista). Hanya dinilai oleh 1 rekan sejawat (`< min_penilai`). |
| `Barista Tiga [SIMULASI]` | `barista3@simulasi.test` | Barista | **Kecepatan rata-rata dengan banyak remake salah buat**: hadir 20 shift (terlambat 1 hari), 23 pesanan selesai (46 item), durasi rata-rata (~110–126 detik/item), 5 kejadian remake berkategori `salah_buat` (10 item). Dinilai oleh 3 rekan sejawat. |
| `Barista Empat [SIMULASI]` | `barista4@simulasi.test` | Barista | **Lambat & bermasalah kehadiran**: 20 jadwal (16 hadir, **tepat 3 alpa**, **tepat 1 izin** dari koreksi alpa, terlambat 3 hari, **1 pulang awal tanpa izin**, **1 pulang awal dengan izin disetujui**), 22 pesanan selesai (44 item), durasi lambat (~185–205 detik/item), 1 remake `salah_buat`. Dinilai oleh 3 rekan sejawat. |
| `Barista Lima [SIMULASI]` | `barista5@simulasi.test` | Barista | **Karyawan baru (sampel kurang)**: hanya hadir **5 shift** (`< min_shift` 8) dan menyelesaikan **5 pesanan / 10 item** (`< min_item` 30), sehingga seluruh kriteria otomatis `C1`–`C4` bernilai `NULL` (*"data tidak cukup"*) dan dikecualikan dari pemeringkatan SAW. |
| `Kasir Satu [SIMULASI]` | `kasir1@simulasi.test` | Kasir | **Kasir utama**: hadir 20 shift tepat waktu, melayani total **100 pesanan** pada bulan lalu (96 selesai, **tepat 3 void `salah_input`**, dan **tepat 1 void `pelanggan_batal`**). Dinilai oleh 3 rekan sejawat. |

### Kasus Batas Bulan Berjalan (`R12-7`)

Pada tanggal 1 bulan berjalan, seeder membuat data minimal berupa:
- 1 pesanan selesai dengan **1 remake yang belum dikategorikan** (`kategori_remake = null`).
- 1 pesanan **void yang belum dikategorikan** (`void_kategori = null`).

Dengan demikian:
- Pada **periode bulan lalu**, `MetrikService::hambatan()` menghasilkan daftar **kosong (`[]`)** sehingga siap difinalisasi.
- Pada **periode bulan berjalan**, `MetrikService::hambatan()` menghasilkan tepat 3 hambatan: `remake_belum_dikategorikan`, `void_belum_dikategorikan`, dan `periode_belum_final`.

---

## 4. Langkah Mencoba Fitur di Antarmuka Web (UI)

1. **Verifikasi Pita Peringatan**:
   - Buka halaman publik `/antrean` atau `/login`. Pastikan pita kuning **`DATA SIMULASI: data pada sistem ini adalah contoh, bukan data kafe.`** tampil di bagian paling atas halaman.
2. **Masuk sebagai Manajer**:
   - Login di `/login` menggunakan email `manajer@simulasi.test` dan kata sandi `password`.
3. **Uji Alur Penuh Penilaian & SAW (`/penilaian`)**:
   - Buka menu **Penilaian & SAW** (`/penilaian`). Periode bulan lalu (`Periode <Bulan> <Tahun> [SIMULASI]`) sudah terpilih dalam status **Aktif** dengan 6 baris penilaian berstatus `draft` dan tanpa hambatan.
   - Klik tombol **Hitung Nilai Otomatis (C1–C4)** untuk menjalankan `MetrikService`. Perhatikan bahwa `Barista Satu` sampai `Barista Empat` serta `Kasir Satu` memperoleh nilai mentah lengkap, sedangkan `Barista Lima` bertanda `NULL` (*data tidak cukup*).
   - Pada setiap baris staf operasional (`Barista Satu` s.d. `Barista Lima` dan `Kasir Satu`), isi formulir **Kriteria Manual (C5 & C6)** (misalnya skor `3`, catatan minimal 5 karakter) lalu simpan.
   - Klik tombol **Jalankan Perhitungan SAW**. Sistem akan memperingkat 4 barista yang memenuhi syarat, mengecualikan `Barista Lima`, dan menghitung skor patokan `Kasir Satu`. Dengan angka patokan SAW bawaan saat ini (`ASUMSI`, `A-06`, butir `TERBUKA D-15`) serta nilai manual netral `C5 = 3` dan `C6 manajer = 3`, urutan yang teramati adalah `Barista Satu` > `Barista Dua` > `Barista Tiga` > `Barista Empat`; urutan ini dapat berubah apabila angka patokan atau bobot kriteria diubah oleh pemilik.
   - Klik tombol **Finalisasi Periode** untuk mengunci periode bulan lalu menjadi `selesai`, lalu buka **Laporan Cetak** untuk melihat ringkasan hasil akhir.
4. **Uji Tinjauan Kategori Remake & Void Bulan Berjalan (`/tinjauan-kategori`)**:
   - Buka menu **Kategori Remake/Void** (`/tinjauan-kategori`). Akan tampak 1 kejadian remake dan 1 kejadian void dari bulan berjalan yang menunggu klasifikasi manajer.
5. **Uji Audit Sejawat & Dashboard Kinerja**:
   - Buka **Dashboard Kinerja** (`/kinerja`) sebagai `barista1@simulasi.test` (penilai `>= 3`, skor sejawat ditampilkan) dan bandingkan dengan `barista2@simulasi.test` (penilai `1 < 3`, skor sejawat disembunyikan demi privasi).

---

## 5. Cara Mereset atau Menghapus Database Simulasi

### Opsi A: Mengulang Simulasi dari Awal
Karena `SimulasiSeeder` menolak dijalankan dua kali pada database yang sudah memiliki data `[SIMULASI]`, buat ulang database simulasi terlebih dahulu:
```powershell
C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe -u root -e "DROP DATABASE IF EXISTS koat_cafe_v13_simulasi; CREATE DATABASE koat_cafe_v13_simulasi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan migrate
php artisan db:seed --class=ReferensiSeeder
php artisan db:seed --class=SimulasiSeeder
```

### Opsi B: Menghapus Database Simulasi & Kembali ke Database Utama
1. Kembalikan `DB_DATABASE` di `.env` ke nama database kerja Anda (misalnya `koat_cafe_v13`).
2. Hapus database simulasi dari MySQL:
   ```powershell
   C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe -u root -e "DROP DATABASE IF EXISTS koat_cafe_v13_simulasi;"
   ```

---

## 6. Keterbatasan Data Simulasi

- **Asumsi Volume (`R12-4`)**: Seluruh angka jumlah pesanan, jumlah item, rentang durasi pengerjaan, dan frekuensi keterlambatan di dalam `SimulasiSeeder` diberi penanda `// ASUMSI SIMULASI` dan semata-mata dirancang untuk menguji rumus serta kasus batas aplikasi, bukan cerminan statistik historis Koat Coffee.
- **Tidak Ada Baris `audit_log` dari Seeder (`A-BARU-3`)**: Penyisipan data awal oleh `SimulasiSeeder` tidak membuat catatan di `audit_log`.
- **Sebaran Waktu Pesanan Bulan Lalu**: Seluruh 100 pesanan pada bulan lalu (96 selesai dan 4 void) hanya jatuh pada tanggal 1 sampai 14 di pagi/siang hari (di dalam jam Shift Pagi `08:00`–`16:00`).
- **Sebaran Tanggal Jadwal Kerja**: Jadwal kerja bulan lalu dibuat untuk 20 hari berturut-turut sejak tanggal 1 (tanggal 1 s.d. 20 untuk `Barista Satu`–`Empat` dan `Kasir Satu`; tanggal 1 s.d. 5 untuk `Barista Lima`), dan tidak ada data jadwal maupun pesanan pada sisa hari bulan tersebut.
- **Keseragaman Jumlah Item dan Pesanan**: Setiap pesanan berstatus `selesai` pada bulan lalu memiliki tepat 2 item (`detail_pesanan`), dan jumlah pesanan selesai antarbarista hampir seragam (`23`, `23`, `23`, `22`, serta `5` untuk `Barista Lima`).
- **Penulisan Kategori Menu**: Kategori menu pada `SimulasiSeeder` ditulis dengan huruf kecil bergaris bawah (`'kopi'`, `'non_kopi'`, `'makanan'`), berbeda dari konvensi penulisan pada `DemoSeeder` (`'Kopi'`, `'Non-kopi'`, `'Makanan'`).
- **Format Kode Pesanan**: Kode pesanan simulasi berawalan `SIM-` (`SIM-YYYYMM-NNN`), berbeda dari format kode pesanan aplikasi di `PesananService` (`PSN-yymmdd-00001` berbasis `id`).
- **Satu Baris Jadwal `izin` pada Barista Empat**: Satu baris jadwal kerja berstatus `izin` milik `Barista Empat` (tanggal 20 bulan lalu) melayani sekaligus pemenuhan `"1 izin sakit"` (`R12-6`) dan `"1 alpa dikoreksi menjadi izin"` (`R12-7`) sebagai tafsir seeder (mengingat tabel `jadwal_kerja` hanya menyimpan status akhir `'izin'` dan seeder tidak menulis ke `audit_log` sesuai `A-BARU-3`).
