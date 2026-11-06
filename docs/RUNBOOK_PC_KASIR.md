# Runbook Operasional PC Kasir — Koat Cafe

Dokumen satu halaman untuk instalasi, restart, backup, pemulihan database, dan reset PIN di PC kasir.

---

## 1. Laragon Auto-Start & Mengikat Web Server ke `127.0.0.1`

1. Buka **Laragon** &rarr; klik ikon roda gigi (**Preferences**):
   - Pada tab **General**: centang **Run Laragon when Windows starts** dan **Start All automatically**.
2. Ikat Apache/Nginx agar hanya mendengarkan `127.0.0.1` (bukan `0.0.0.0`):
   - **Apache** (`C:\laragon\bin\apache\httpd-*\conf\httpd.conf` dan `C:\laragon\etc\apache2\sites-enabled\*.conf`):
     Ubah `Listen 80` menjadi:
     ```apache
     Listen 127.0.0.1:80
     ```
   - **MySQL** (`C:\laragon\bin\mysql\mysql-*\my.ini`):
     Pastikan di bawah `[mysqld]` tercantum:
     ```ini
     bind-address = 127.0.0.1
     ```
3. Klik **Stop** lalu **Start All** di Laragon. Verifikasi hanya `127.0.0.1` yang mendengarkan:
   ```powershell
   Get-NetTCPConnection -LocalPort 80,3306 -State Listen | Select-Object LocalAddress,LocalPort
   ```

---

## 2. Pengamanan Pengguna MySQL, Konfigurasi `.env` Produksi & Cache Konfigurasi

1. **Beri kata sandi pada akun `root` MySQL dan buat pengguna khusus aplikasi (`koat_app`)** yang hanya memiliki hak pada database `koat_cafe_v13` (dan `koat_cafe_v13_restore_check` untuk uji pemulihan):
   ```sql
   -- Jalankan di konsol MySQL (mysql -u root):
   ALTER USER 'root'@'localhost' IDENTIFIED BY '<kata-sandi-root-mysql>';
   ALTER USER 'root'@'127.0.0.1' IDENTIFIED BY '<kata-sandi-root-mysql>';

   CREATE DATABASE IF NOT EXISTS `koat_cafe_v13` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER IF NOT EXISTS 'koat_app'@'127.0.0.1' IDENTIFIED BY '<kata-sandi-db-koat-app>';
   CREATE USER IF NOT EXISTS 'koat_app'@'localhost' IDENTIFIED BY '<kata-sandi-db-koat-app>';

   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
       ON `koat_cafe_v13`.* TO 'koat_app'@'127.0.0.1';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
       ON `koat_cafe_v13`.* TO 'koat_app'@'localhost';
   FLUSH PRIVILEGES;
   ```
2. Sesuaikan `.env` di `C:\laragon\www\koat-cafe-v13\.env` mengikuti acuan `.env.production.example`:
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=http://127.0.0.1
   DB_DATABASE=koat_cafe_v13
   DB_USERNAME=koat_app
   DB_PASSWORD=<kata-sandi-db-koat-app>
   SESSION_DOMAIN=
   KOAT_ABSEN_IP_DIIZINKAN=127.0.0.1,::1
   ```
3. Bangun aset frontend dan aktifkan cache konfigurasi produksi:
   ```powershell
   cd C:\laragon\www\koat-cafe-v13
   npm run build
   php artisan migrate --force
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

---

## 3. Pendaftaran Task Scheduler & Perilaku pada PC yang Dimatikan Setiap Malam (F-38)

PC kasir dimatikan setiap malam setelah kafe tutup. Agar penandaan alpa dan backup database tidak pernah terlewat walau PC mati pada tengah malam:
- `koat:tandai-alpa` dijadwalkan setiap jam (`hourly()`, `0 * * * *`) di Laravel Scheduler dan bersifat idempoten.
- Skrip `daftarkan-scheduler.ps1` mendaftarkan tiga tugas Windows yang berjalan sebagai akun `SYSTEM` (tanpa jendela berkedip, `StartWhenAvailable`, batas 10 menit, dan tidak menjalankan dua instans sekaligus):
  1. `KoatCafe-ScheduleRun`: dipicu saat PC menyala (`AtStartup`) dan diulang setiap 1 menit (`php artisan schedule:run`).
  2. `KoatCafe-AlpaSaatNyala`: dipicu saat PC menyala dengan tunda 2 menit (`php artisan koat:tandai-alpa`), sehingga jadwal shift kemarin yang belum absen langsung ditandai alpa pagi harinya.
  3. `KoatCafe-Backup`: dipicu setiap hari pukul `00:30` **dan** saat PC menyala dengan tunda 5 menit menggunakan saklar `-LewatiBilaHariIniAda`. Bila PC mati pukul `00:30`, backup tetap otomatis berjalan 5 menit setelah PC dinyalakan pagi hari; bila backup hari itu sudah ada, skrip keluar dengan aman tanpa menduplikasi berkas.

Jalankan PowerShell **sebagai Administrator** untuk mendaftarkan ketiga tugas tersebut:

```powershell
cd C:\laragon\www\koat-cafe-v13
powershell -ExecutionPolicy Bypass -File .\scripts\deploy\daftarkan-scheduler.ps1 -FolderBackup "D:\BackupKoatCafe"
```

Cek status tugas terdaftar:
```powershell
Get-ScheduledTask -TaskName "KoatCafe-*"
```

---

## 4. Prosedur Restart Saat Gangguan

Bila aplikasi di PC kasir terasa lambat atau tidak merespons:
1. Buka jendela **Laragon**, klik **Stop**, tunggu 5 detik, lalu klik **Start All**.
2. Bersihkan dan muat ulang cache aplikasi:
   ```powershell
   cd C:\laragon\www\koat-cafe-v13
   php artisan optimize:clear
   php artisan config:cache
   ```

---

## 5. Backup Manual & Pemulihan Database (Diujikan Nyata)

### A. Memastikan Media Eksternal & Menjalankan Backup
Folder tujuan backup (`D:\BackupKoatCafe`) **wajib berada di media penyimpanan eksternal** (flashdisk atau drive eksternal terpisah dari disk sistem `C:`), agar cadangan data selamat bila SSD/HDD utama PC kasir rusak. Pastikan media eksternal terpasang dan terdeteksi sebagai drive ` Removable` / eksternal sebelum backup:
```powershell
Get-Volume | Select-Object DriveLetter, FileSystemLabel, DriveType, HealthStatus, SizeRemaining
Test-Path "D:\BackupKoatCafe"
```
Jalankan backup manual (kata sandi dikirim lewat variabel lingkungan `MYSQL_PWD` di dalam skrip, retensi bawaan menghapus berkas backup yang lebih tua dari 30 hari):
```powershell
cd C:\laragon\www\koat-cafe-v13
powershell -ExecutionPolicy Bypass -File .\scripts\deploy\backup-db.ps1 `
    -FolderTujuan "D:\BackupKoatCafe" `
    -DbUser "koat_app" `
    -DbPassword "<kata-sandi-db-koat-app>"
```
Skrip memverifikasi ukuran berkas dan penanda `Dump completed` sebelum mencetak `BACKUP_OK`.

### B. Menguji Pemulihan ke Database Pemeriksaan (`koat_cafe_v13_restore_check`)
`restore-db.ps1` secara bawaan menolak memulihkan ke database yang namanya tidak berakhiran `_restore_check`:
```powershell
cd C:\laragon\www\koat-cafe-v13
powershell -ExecutionPolicy Bypass -File .\scripts\deploy\restore-db.ps1 `
    -BerkasSql "D:\BackupKoatCafe\koat_cafe_v13_YYYYMMDD_HHMMSS.sql" `
    -DatabaseTujuan "koat_cafe_v13_restore_check" `
    -DbUser "root" `
    -DbPassword "<kata-sandi-root-mysql>"
```

### C. Pemulihan Darurat ke Database Produksi (`koat_cafe_v13`)
Hanya bila database utama rusak dan harus dipulihkan dari backup terakhir (wajib menyertakan `-IzinkanTimpaProduksi`):
```powershell
cd C:\laragon\www\koat-cafe-v13
powershell -ExecutionPolicy Bypass -File .\scripts\deploy\restore-db.ps1 `
    -BerkasSql "D:\BackupKoatCafe\koat_cafe_v13_YYYYMMDD_HHMMSS.sql" `
    -DatabaseTujuan "koat_cafe_v13" `
    -DbUser "root" `
    -DbPassword "<kata-sandi-root-mysql>" `
    -IzinkanTimpaProduksi
```

---

## 6. Reset PIN Karyawan (Lupa PIN / Terkunci)

Bila staf lupa PIN atau PIN terkunci karena salah 5 kali berturut-turut, admin dapat mereset PIN melalui terminal dengan penampung `<email-karyawan>` dan `<email-admin>`:
```powershell
cd C:\laragon\www\koat-cafe-v13
php artisan koat:atur-pin <email-karyawan> 123456 --pelaku=<email-admin>
```
Perintah ini memanggil `PinService::atur`, mereset hitungan salah (`pin_attempts = 0`), membuka kunci (`pin_locked_until = null`), dan mencatat peristiwa `pin.atur` ke `audit_log`.
