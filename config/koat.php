<?php

return [

    'pin' => [
        // Salah PIN sebanyak ini berturut-turut mengunci PIN karyawan itu selama kunci_menit.
        'maks_percobaan' => (int) env('KOAT_PIN_MAKS_PERCOBAAN', 5),
        'kunci_menit' => (int) env('KOAT_PIN_KUNCI_MENIT', 5),
    ],

];