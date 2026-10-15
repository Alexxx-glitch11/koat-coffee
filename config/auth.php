<?php

use App\Models\Karyawan;

return [

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    // Pengguna sistem adalah Karyawan (tabel karyawan). Nama provider 'users' dipertahankan
    // karena dirujuk konfigurasi lain; yang diganti adalah modelnya.
    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', Karyawan::class),
        ],
    ],

    // Reset password lewat email belum dipakai dan tabel password_reset_tokens sudah dibuang.
    // Blok ini dipertahankan agar konfigurasi tetap utuh; aktifkan fiturnya lewat migration baru.
    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];