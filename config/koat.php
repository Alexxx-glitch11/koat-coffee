<?php

return [

    'pin' => [
        // Salah PIN sebanyak ini berturut-turut mengunci PIN karyawan itu selama kunci_menit.
        'maks_percobaan' => (int) env('KOAT_PIN_MAKS_PERCOBAAN', 5),
        'kunci_menit' => (int) env('KOAT_PIN_KUNCI_MENIT', 5),
    ],

    'antrean' => [
        // Durasi pengerjaan satu pesanan di luar rentang ini ditandai outlier untuk ditinjau manajer.
        // Angka awal adalah asumsi, belum diukur di kafe.
        'durasi_min_detik' => (int) env('KOAT_DURASI_MIN_DETIK', 20),
        'durasi_maks_detik' => (int) env('KOAT_DURASI_MAKS_DETIK', 1200),

        // Absensi terbuka yang lebih tua dari ini tidak dianggap hadir (kemungkinan lupa absen pulang).
        'maks_jam_sejak_masuk' => (int) env('KOAT_MAKS_JAM_SEJAK_MASUK', 16),
    ],

    'remake' => [
        // Remake boleh dicatat paling lama sekian menit setelah pengerjaan terakhir pesanan selesai.
        'batas_menit' => (int) env('KOAT_REMAKE_BATAS_MENIT', 60),
    ],

];