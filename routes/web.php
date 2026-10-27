<?php

use App\Http\Controllers\AbsensiKioskController;
use App\Http\Controllers\AdminJadwalController;
use App\Http\Controllers\AntreanController;
use App\Http\Controllers\BerandaController;
use App\Http\Controllers\KasirController;
use App\Http\Controllers\LoginController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/beranda');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'form'])->name('login');
    // Pembatasan percobaan: 5 per menit per IP+email (bawaan throttle) melawan tebak kata sandi.
    Route::post('/login', [LoginController::class, 'masuk'])->middleware('throttle:5,1')->name('login.proses');
});

// Layar kiosk bersama di PC kasir: pemilihan nama + PIN dilakukan per aksi di AntreanService.
Route::prefix('antrean')->name('antrean.')->group(function () {
    Route::get('/', [AntreanController::class, 'index'])->name('index');
    Route::post('/klaim', [AntreanController::class, 'klaim'])->name('klaim');
    Route::post('/pengerjaan/{pengerjaan}/selesai', [AntreanController::class, 'selesai'])->name('selesai');
    Route::post('/pengerjaan/{pengerjaan}/lepas', [AntreanController::class, 'lepas'])->name('lepas');
});

// Layar kiosk absensi bersama di PC kasir: pilih nama + PIN.
Route::prefix('absen')->name('absen.')->group(function () {
    Route::get('/', [AbsensiKioskController::class, 'index'])->name('index');
    Route::post('/masuk', [AbsensiKioskController::class, 'masuk'])->name('masuk');
    Route::post('/pulang', [AbsensiKioskController::class, 'pulang'])->name('pulang');
});

Route::middleware('auth')->group(function () {
    Route::post('/keluar', [LoginController::class, 'keluar'])->name('keluar');
    Route::get('/beranda', BerandaController::class)->name('beranda');

    // Otorisasi berlapis: middleware peran di sini, lalu pemeriksaan ulang di PesananService.
    Route::middleware('peran:kasir')->prefix('kasir')->name('kasir.')->group(function () {
        Route::get('/', [KasirController::class, 'index'])->name('index');
        Route::post('/pesanan', [KasirController::class, 'simpan'])->name('simpan');
        Route::post('/pesanan/{pesanan}/void', [KasirController::class, 'void'])->name('void');
    });

    // Pengelolaan shift, jadwal mingguan, izin penuh, koreksi alpa, dan koreksi pulang oleh admin.
    Route::middleware('peran:admin')->prefix('admin/jadwal')->name('admin.jadwal.')->group(function () {
        Route::get('/', [AdminJadwalController::class, 'index'])->name('index');
        Route::post('/shift', [AdminJadwalController::class, 'simpanShift'])->name('shift.simpan');
        Route::post('/shift/{shift}', [AdminJadwalController::class, 'perbaruiShift'])->name('shift.ubah');
        Route::post('/buat', [AdminJadwalController::class, 'buatJadwal'])->name('buat');
        Route::post('/{jadwal}/ganti-shift', [AdminJadwalController::class, 'gantiShift'])->name('ganti-shift');
        Route::post('/{jadwal}/hapus', [AdminJadwalController::class, 'hapusJadwal'])->name('hapus');
        Route::post('/{jadwal}/izin', [AdminJadwalController::class, 'tandaiIzin'])->name('izin');
        Route::post('/{jadwal}/koreksi-alpa', [AdminJadwalController::class, 'koreksiAlpa'])->name('koreksi-alpa');
        Route::post('/absensi/{absensi}/koreksi-pulang', [AdminJadwalController::class, 'koreksiPulang'])->name('koreksi-pulang');
    });
});
