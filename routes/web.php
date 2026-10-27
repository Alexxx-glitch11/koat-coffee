<?php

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

Route::middleware('auth')->group(function () {
    Route::post('/keluar', [LoginController::class, 'keluar'])->name('keluar');
    Route::get('/beranda', BerandaController::class)->name('beranda');

    // Otorisasi berlapis: middleware peran di sini, lalu pemeriksaan ulang di PesananService.
    Route::middleware('peran:kasir')->prefix('kasir')->name('kasir.')->group(function () {
        Route::get('/', [KasirController::class, 'index'])->name('index');
        Route::post('/pesanan', [KasirController::class, 'simpan'])->name('simpan');
        Route::post('/pesanan/{pesanan}/void', [KasirController::class, 'void'])->name('void');
    });
});
