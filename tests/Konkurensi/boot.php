<?php

/**
 * Dipakai bersama oleh jalankan.php dan pekerja.php.
 *
 * Memaksa proses memakai database uji SEBELUM Laravel menyala (variabel lingkungan proses
 * mengalahkan .env), lalu menolak berjalan bila ternyata tidak terhubung ke database
 * berakhiran _test. Skrip konkurensi menghapus semua tabel dan data, jadi pengaman ini wajib.
 */

const DB_UJI = 'koat_cafe_v13_test';
const PIN_UJI = '4827';

foreach (['DB_DATABASE' => DB_UJI, 'APP_ENV' => 'testing', 'BCRYPT_ROUNDS' => '4'] as $kunci => $nilai) {
    putenv("{$kunci}={$nilai}");
    $_ENV[$kunci] = $nilai;
    $_SERVER[$kunci] = $nilai;
}

require_once __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$terhubungKe = (string) Illuminate\Support\Facades\DB::connection()->getDatabaseName();

if (! str_ends_with($terhubungKe, '_test')) {
    fwrite(STDERR, "Pengaman: harus terhubung ke database berakhiran _test, tetapi terhubung ke [{$terhubungKe}]. Dihentikan.\n");
    exit(1);
}