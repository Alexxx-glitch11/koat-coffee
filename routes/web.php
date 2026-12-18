<?php

use App\Http\Controllers\AbsensiKioskController;
use App\Http\Controllers\AdminJadwalController;
use App\Http\Controllers\AdminKaryawanController;
use App\Http\Controllers\AdminMenuController;
use App\Http\Controllers\AntreanController;
use App\Http\Controllers\BerandaController;
use App\Http\Controllers\DashboardKinerjaController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\IzinPulangAwalController;
use App\Http\Controllers\KasirController;
use App\Http\Controllers\KitchenController;
use App\Http\Controllers\KlasifikasiController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PenilaianController;
use App\Http\Controllers\RemakeController;
use App\Http\Controllers\SejawatKioskController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/beranda');

Route::post('/bahasa', function (\Illuminate\Http\Request $request) {
    $data = $request->validate([
        'locale' => ['required', 'string', 'in:id,en,ja'],
    ]);
    $request->session()->put('koat_locale', $data['locale']);

    return redirect()->back()->withCookie(cookie('koat_locale', $data['locale'], 60 * 24 * 365));
})->name('bahasa.ubah');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'form'])->name('login');
    // Pembatasan percobaan: 5 per menit per IP+email (bawaan throttle) melawan tebak kata sandi.
    Route::post('/login', [LoginController::class, 'masuk'])->middleware('throttle:5,1')->name('login.proses');
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:10,1')->name('auth.google.callback');
});

// Layar kiosk antrean bar bersama di PC kasir: pemilihan nama + PIN dilakukan per aksi di AntreanService.
Route::prefix('antrean')->name('antrean.')->group(function () {
    Route::get('/', [AntreanController::class, 'index'])->name('index');
    Route::post('/klaim', [AntreanController::class, 'klaim'])->name('klaim');
    Route::post('/pengerjaan/{pengerjaan}/selesai', [AntreanController::class, 'selesai'])->name('selesai');
    Route::post('/pengerjaan/{pengerjaan}/lepas', [AntreanController::class, 'lepas'])->name('lepas');
});

Route::get('/kitchen', [KitchenController::class, 'index'])->name('kitchen.index');

// Layar kiosk absensi bersama di PC kasir: pilih nama + PIN.
Route::prefix('absen')->name('absen.')->group(function () {
    Route::get('/', [AbsensiKioskController::class, 'index'])->name('index');
    Route::post('/masuk', [AbsensiKioskController::class, 'masuk'])->name('masuk');
    Route::post('/pulang', [AbsensiKioskController::class, 'pulang'])->name('pulang');
});

// Izin pulang awal: halaman pengajuan bisa diakses dari perangkat kafe (dengan PIN) maupun saat login.
Route::prefix('izin')->name('izin.')->group(function () {
    Route::get('/', [IzinPulangAwalController::class, 'index'])->name('index');
    Route::post('/ajukan', [IzinPulangAwalController::class, 'ajukan'])->name('ajukan');
    Route::middleware(['auth', 'peran:admin,manajer'])->group(function () {
        Route::post('/{izin}/setujui', [IzinPulangAwalController::class, 'setujui'])->name('setujui');
        Route::post('/{izin}/tolak', [IzinPulangAwalController::class, 'tolak'])->name('tolak');
    });
});

// Penilaian sejawat: dapat diisi dari perangkat kafe dengan PIN maupun saat login.
Route::prefix('sejawat')->name('sejawat.')->group(function () {
    Route::get('/', [SejawatKioskController::class, 'index'])->name('index');
    Route::post('/', [SejawatKioskController::class, 'kirim'])->name('kirim');
});

Route::middleware('auth')->group(function () {
    Route::post('/keluar', [LoginController::class, 'keluar'])->name('keluar');
    Route::get('/beranda', BerandaController::class)->name('beranda');
    Route::get('/kinerja', DashboardKinerjaController::class)->name('kinerja.index');

    // Otorisasi berlapis: middleware peran di sini, lalu pemeriksaan ulang di PesananService.
    Route::middleware('peran:kasir')->prefix('kasir')->name('kasir.')->group(function () {
        Route::get('/', [KasirController::class, 'index'])->name('index');
        Route::post('/operator', [KasirController::class, 'gantiOperator'])->name('operator.ganti');
        Route::post('/pesanan', [KasirController::class, 'simpan'])->name('simpan');
        Route::get('/pesanan/{pesanan}/struk', [KasirController::class, 'struk'])->name('struk');
        Route::post('/pesanan/{pesanan}/void', [KasirController::class, 'void'])->name('void');
    });

    // Pencatatan remake pesanan selesai oleh kasir (R10-1, F-13: tanpa kategori).
    Route::middleware('peran:kasir')->prefix('remake')->name('remake.')->group(function () {
        Route::get('/', [RemakeController::class, 'index'])->name('index');
        Route::post('/{pesanan}', [RemakeController::class, 'catat'])->name('catat');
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

    // Pengelolaan data induk karyawan oleh admin atau manajer (manajer terbatas pada kasir & barista).
    Route::middleware('peran:admin,manajer')->prefix('admin/karyawan')->name('admin.karyawan.')->group(function () {
        Route::get('/', [AdminKaryawanController::class, 'index'])->name('index');
        Route::post('/buat', [AdminKaryawanController::class, 'buat'])->name('buat');
        Route::post('/{karyawan}/ubah', [AdminKaryawanController::class, 'ubah'])->name('ubah');
        Route::post('/{karyawan}/sandi', [AdminKaryawanController::class, 'sandi'])->name('sandi');
        Route::post('/{karyawan}/pin', [AdminKaryawanController::class, 'pin'])->name('pin');
        Route::post('/{karyawan}/nonaktifkan', [AdminKaryawanController::class, 'nonaktifkan'])->name('nonaktifkan');
        Route::post('/{karyawan}/aktifkan', [AdminKaryawanController::class, 'aktifkan'])->name('aktifkan');
    });

    // Pengelolaan data induk menu oleh admin (R11-4, D-17).
    Route::middleware('peran:admin')->prefix('admin/menu')->name('admin.menu.')->group(function () {
        Route::get('/', [AdminMenuController::class, 'index'])->name('index');
        Route::post('/buat', [AdminMenuController::class, 'buat'])->name('buat');
        Route::post('/{menu}/ubah', [AdminMenuController::class, 'ubah'])->name('ubah');
        Route::post('/{menu}/tersedia', [AdminMenuController::class, 'tersedia'])->name('tersedia');
        Route::post('/{menu}/hapus', [AdminMenuController::class, 'hapus'])->name('hapus');
    });

    // Audit rincian penilaian sejawat khusus admin (D11).
    Route::middleware('peran:admin')->get('/admin/sejawat-audit', [SejawatKioskController::class, 'auditAdmin'])->name('sejawat.audit');

    // Tinjauan kategori remake dan void oleh manajer atau admin.
    Route::middleware('peran:admin,manajer')->prefix('tinjauan-kategori')->name('kategori.')->group(function () {
        Route::get('/', [KlasifikasiController::class, 'index'])->name('index');
        Route::post('/remake/{pengerjaan}', [KlasifikasiController::class, 'kategorikanRemake'])->name('remake');
        Route::post('/void/{pesanan}', [KlasifikasiController::class, 'kategorikanVoid'])->name('void');
    });

    // Penilaian & SAW khusus manajer (D2: SPV = manajer).
    Route::middleware('peran:manajer')->prefix('penilaian')->name('penilaian.')->group(function () {
        Route::get('/', [PenilaianController::class, 'index'])->name('index');
        Route::post('/periode', [PenilaianController::class, 'buatPeriode'])->name('periode.buat');
        Route::post('/periode/{periode}/hitung-otomatis', [PenilaianController::class, 'hitungOtomatis'])->name('hitung-otomatis');
        Route::post('/{penilaian}/manual', [PenilaianController::class, 'simpanManual'])->name('simpan-manual');
        Route::post('/kejadian', [PenilaianController::class, 'catatKejadian'])->name('kejadian');
        Route::post('/jabatan/{jabatan}/bobot', [PenilaianController::class, 'ubahBobot'])->name('bobot');
        Route::post('/periode/{periode}/saw', [PenilaianController::class, 'jalankanSaw'])->name('saw');
        Route::post('/periode/{periode}/finalisasi', [PenilaianController::class, 'finalisasi'])->name('finalisasi');
        Route::get('/periode/{periode}/laporan', [PenilaianController::class, 'laporan'])->name('laporan');
    });
});
