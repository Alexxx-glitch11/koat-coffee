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

1. **Beri kata sandi pada akun `root` MySQL, buat pengguna khusus aplikasi (`koat_app`), serta pengguna khusus backup (`koat_backup`)** pada database `koat_cafe_v13`:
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

   CREATE USER IF NOT EXISTS 'koat_backup'@'127.0.0.1' IDENTIFIED BY '<kata-sandi-db-koat-backup>';
   CREATE USER IF NOT EXISTS 'koat_backup'@'localhost' IDENTIFIED BY '<kata-sandi-db-koat-backup>';

   GRANT SELECT, SHOW VIEW, TRIGGER ON `koat_cafe_v13`.* TO 'koat_backup'@'127.0.0.1';
   GRANT SELECT, SHOW VIEW, TRIGGER ON `koat_cafe_v13`.* TO 'koat_backup'@'localhost';
   FLUSH PRIVILEGES;
   ```
   Bukti 7 November 2026 (F-C3) pada MySQL 8.0.30 menunjukkan bahwa `mysqldump --no-tablespaces` dengan hak minimal `SELECT, SHOW VIEW, TRIGGER` menghasilkan dump utuh (kode keluar 0, trigger dan view ikut), sedangkan hak `koat_app` gagal bila skema memiliki view atau trigger. Catatan: skema saat ini tidak memiliki stored routine; bila kelak ada stored routine, pengguna `koat_backup` memerlukan tambahan `GRANT SHOW_ROUTINE ON *.*` (MySQL 8.0.20 ke atas) agar `--routines` mencakup definisinya.

2. **Buat berkas opsi MySQL khusus backup (`C:\ProgramData\KoatCafe\backup.cnf`)** sebagai **Administrator** (skrip meminta kata sandi `koat_backup` secara tersembunyi, menulis UTF-8 tanpa BOM, dan membatasi ACL hanya untuk `SYSTEM` serta `Administrators`):
   ```powershell
   cd C:\laragon\www\koat-cafe-v13
   powershell -ExecutionPolicy Bypass -File .\scripts\deploy\buat-berkas-opsi-backup.ps1
   ```

3. Sesuaikan `.env` di `C:\laragon\www\koat-cafe-v13\.env` mengikuti acuan `.env.production.example`:
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=http://127.0.0.1
   DB_DATABASE=koat_cafe_v13
   DB_USERNAME=koat_app
   DB_PASSWORD=<kata-sandi-db-koat-app>
   SESSION_DOMAIN=
   KOAT_ABSEN_IP_DIIZINKAN=127.0.0.1,::1
   KOAT_BACKUP_AKTIF=true
   KOAT_BACKUP_FOLDER='D:\BackupKoatCafe'
   KOAT_BACKUP_OPSI='C:\ProgramData\KoatCafe\backup.cnf'
   ```
   Gunakan tanda kutip tunggal pada nilai jalur Windows (`KOAT_BACKUP_FOLDER` dan `KOAT_BACKUP_OPSI`), karena tanda kutip ganda membuat karakter backslash (`\`) dibaca sebagai urutan escape oleh parser `.env` sehingga aplikasi gagal dimuat.
4. Bangun aset frontend, pasang data referensi, buat akun admin pertama, dan aktifkan cache konfigurasi produksi:
   ```powershell
   cd C:\laragon\www\koat-cafe-v13
   npm run build
   php artisan migrate --force
   php artisan db:seed --class=ReferensiSeeder --force
   php artisan koat:buat-admin
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
   **Catatan langkah pemasangan:**
   - `ReferensiSeeder` memasang data referensi dasar (jabatan, kriteria penilaian, dan shift). Seeder ini aman dijalankan berulang (`firstOrCreate`) dan tidak menimpa bobot kriteria atau jam shift yang sudah diubah.
   - `DemoSeeder` tidak dijalankan di produksi. Menu dan karyawan lain dibuat kemudian oleh admin melalui layar admin (`/admin/menu` dan `/admin/karyawan`).
   - `koat:buat-admin` meminta nama, email, dan kata sandi admin secara interaktif melalui prompt tersembunyi. Perintah ini menolak berjalan bila sudah ada akun admin yang aktif di sistem.

---

## 3. Pendaftaran Task Scheduler & Perilaku pada PC yang Dimatikan Setiap Malam (F-38, F-C4)

PC kasir dimatikan setiap malam setelah kafe tutup. Agar penandaan alpa dan backup database memiliki perlindungan berlapis:
- `koat:tandai-alpa` dijadwalkan setiap jam (`hourly()`, `0 * * * *`) di Laravel Scheduler dan bersifat idempoten.
- Jaring pengaman backup di Laravel Scheduler (`routes/console.php`) juga memanggil `backup-db.ps1 -LewatiBilaHariIniAda` setiap jam bila `KOAT_BACKUP_AKTIF=true`.
- Skrip `daftarkan-scheduler.ps1` mendaftarkan tiga tugas Windows yang berjalan sebagai akun `SYSTEM` (tanpa jendela berkedip, `StartWhenAvailable`, batas 10 menit, percobaan ulang `-RestartCount 3` tiap 10 menit, dan tidak menjalankan dua instans sekaligus):
  1. `KoatCafe-ScheduleRun`: dipicu saat PC menyala (`AtStartup`) dan diulang setiap 1 menit (`php artisan schedule:run`).
  2. `KoatCafe-AlpaSaatNyala`: dipicu saat PC menyala dengan tunda 2 menit (`php artisan koat:tandai-alpa`), sehingga jadwal shift kemarin yang belum absen ditandai alpa setelah MySQL siap.
  3. `KoatCafe-Backup`: dipicu setiap hari pukul `00:30` **dan** saat PC menyala dengan tunda 5 menit menggunakan `-BerkasOpsi "C:\ProgramData\KoatCafe\backup.cnf"` serta saklar `-LewatiBilaHariIniAda`. **Catatan jujur:** tugas saat-menyala (`AtStartup`) hanya berhasil bila MySQL sudah hidup, dan MySQL milik Laragon baru hidup setelah Laragon berjalan (biasanya setelah login Windows). Bila pada menit ke-5 MySQL belum hidup, pengaturan percobaan ulang Task Scheduler (3 kali tiap 10 menit) serta jaring pengaman per jam di Laravel Scheduler akan mencoba kembali setelah staf login dan Laragon menyalakan `mysqld`; bila backup utuh hari itu sudah ada, skrip keluar dengan aman (`BACKUP_SKIP`).

Jalankan PowerShell **sebagai Administrator** (pastikan `C:\ProgramData\KoatCafe\backup.cnf` sudah dibuat pada Bagian 2 langkah 2) untuk mendaftarkan ketiga tugas tersebut:

```powershell
cd C:\laragon\www\koat-cafe-v13
powershell -ExecutionPolicy Bypass -File .\scripts\deploy\daftarkan-scheduler.ps1 `
    -FolderBackup "D:\BackupKoatCafe" `
    -BerkasOpsiBackup "C:\ProgramData\KoatCafe\backup.cnf"
```

Pastikan proses `mysqld` sudah hidup dan cek status tugas terdaftar:
```powershell
Get-Process mysqld
Get-ScheduledTask -TaskName "KoatCafe-*"
```

Daftar periksa pasca-instalasi:
- [ ] **Uji setelah reboot di PC kasir** (*belum diverifikasi*): nyalakan ulang PC kasir, login ke Windows hingga Laragon menjalankan `mysqld` (`Get-Process mysqld`), lalu pastikan berkas backup utuh hari ini terbentuk di `D:\BackupKoatCafe`.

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
Folder tujuan backup (`D:\BackupKoatCafe`) **wajib berada di media penyimpanan eksternal** (flashdisk atau drive eksternal terpisah dari disk sistem `C:`), agar cadangan data selamat bila SSD/HDD utama PC kasir rusak. Pastikan media eksternal terpasang dan terdeteksi sebagai drive `Removable` / eksternal sebelum backup:
```powershell
Get-Volume | Select-Object DriveLetter, FileSystemLabel, DriveType, HealthStatus, SizeRemaining
Test-Path "D:\BackupKoatCafe"
```
**PENTING:** Perintah backup manual di bawah ini (serta Bagian 5B/5C bila memakai berkas opsi) **wajib dijalankan dari jendela PowerShell yang dibuka dengan "Run as Administrator"**, karena folder dan berkas `C:\ProgramData\KoatCafe\backup.cnf` hanya dapat dibaca oleh `SYSTEM` dan `Administrators`.
Jalankan backup manual menggunakan berkas opsi `koat_backup` (`-BerkasOpsi`, bukan `koat_app` dan bukan `root`; retensi bawaan menghapus berkas backup yang lebih tua dari 30 hari setelah backup utuh hari ini terverifikasi dan selalu menyisakan minimal 3 berkas terbaru):
```powershell
cd C:\laragon\www\koat-cafe-v13
powershell -ExecutionPolicy Bypass -File .\scripts\deploy\backup-db.ps1 `
    -FolderTujuan "D:\BackupKoatCafe" `
    -BerkasOpsi "C:\ProgramData\KoatCafe\backup.cnf"
```
Skrip memanggil `mysqldump --defaults-extra-file=... --no-tablespaces`, memverifikasi ukuran berkas (minimal 512 byte) dan penanda `Dump completed` sebelum mencetak `BACKUP_OK`, serta menghapus berkas parsial bila pencadangan gagal.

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

---

## 7. Pemulihan Kata Sandi Karyawan / Admin (Lupa Kata Sandi)

Bila akun staf (kasir, manajer, atau admin) lupa kata sandi login web, admin dapat mereset kata sandi melalui terminal PC kasir menggunakan penampung `<email-karyawan>`:
```powershell
cd C:\laragon\www\koat-cafe-v13
php artisan koat:atur-sandi <email-karyawan>
```
Perintah ini meminta kata sandi baru dan konfirmasi kata sandi melalui prompt tersembunyi (tidak pernah ditampilkan di layar), memanggil `PemasanganService::aturSandiTerminal`, dan mencatat audit `karyawan.atur_sandi_terminal` tanpa menyimpan data kata sandi. Perintah ini tidak mengubah status aktif, jabatan, atau PIN karyawan.
