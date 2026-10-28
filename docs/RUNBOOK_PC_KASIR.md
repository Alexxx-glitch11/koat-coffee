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

## 2. Konfigurasi `.env` Produksi & Cache Konfigurasi

1. Sesuaikan `.env` di `C:\laragon\www\koat-cafe-v13\.env` mengikuti acuan `.env.production.example`:
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=http://127.0.0.1
   KOAT_ABSEN_IP_DIIZINKAN=127.0.0.1,::1
   ```
2. Bangun aset frontend dan aktifkan cache konfigurasi produksi:
   ```powershell
   cd C:\laragon\www\koat-cafe-v13
   npm run build
   php artisan migrate --force
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

---

## 3. Pendaftaran Task Scheduler (`schedule:run` & Backup Harian)

Jalankan PowerShell sebagai Administrator untuk mendaftarkan tugas penjadwalan otomatis (menjalankan `php artisan schedule:run` tiap menit dan backup database tiap pukul 04:00 pagi ke flashdisk/drive eksternal `D:\BackupKoatCafe`):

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

### A. Menjalankan Backup Manual ke Media di Luar PC
Pasang drive eksternal (misal `D:\BackupKoatCafe`), lalu jalankan:
```powershell
cd C:\laragon\www\koat-cafe-v13
powershell -ExecutionPolicy Bypass -File .\scripts\deploy\backup-db.ps1 -FolderTujuan "D:\BackupKoatCafe"
```
Skrip memverifikasi ukuran berkas dan penanda `Dump completed` sebelum mencetak `BACKUP_OK`.

### B. Menguji Pemulihan ke Database Pemeriksaan (`koat_cafe_v13_restore_check`)
Untuk memastikan berkas `.sql` tidak rusak tanpa menyentuh database aktif:
```powershell
cd C:\laragon\www\koat-cafe-v13
powershell -ExecutionPolicy Bypass -File .\scripts\deploy\restore-db.ps1 -BerkasSql "D:\BackupKoatCafe\koat_cafe_v13_YYYYMMDD_HHMMSS.sql"
```

### C. Pemulihan Darurat ke Database Produksi (`koat_cafe_v13`)
Hanya bila database utama rusak dan harus dipulihkan dari backup terakhir:
```powershell
cd C:\laragon\www\koat-cafe-v13
powershell -ExecutionPolicy Bypass -File .\scripts\deploy\restore-db.ps1 `
    -BerkasSql "D:\BackupKoatCafe\koat_cafe_v13_YYYYMMDD_HHMMSS.sql" `
    -DatabaseTujuan "koat_cafe_v13" `
    -IzinkanTimpaProduksi
```

---

## 6. Reset PIN Karyawan (Lupa PIN / Terkunci)

Bila staf lupa PIN atau PIN terkunci karena salah 5 kali berturut-turut, admin dapat mereset PIN melalui terminal:
```powershell
cd C:\laragon\www\koat-cafe-v13
php artisan koat:atur-pin barista1@koat.local 123456 --pelaku=admin@koat.local
```
Perintah ini memanggil `PinService::atur`, mereset hitungan salah (`pin_attempts = 0`), membuka kunci (`pin_locked_until = null`), dan mencatat peristiwa `pin.atur` ke `audit_log`.
