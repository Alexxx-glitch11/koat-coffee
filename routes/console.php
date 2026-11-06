<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// F-38: PC kasir dimatikan setiap malam sehingga tidak ada jaminan PC menyala pada pukul 03:30 dini hari.
// Perintah koat:tandai-alpa bersifat idempoten dan hanya menandai jadwal yang jendela shiftnya sudah berakhir,
// sehingga aman dijalankan setiap jam (hourly) saat PC menyala.
\Illuminate\Support\Facades\Schedule::command('koat:tandai-alpa')->hourly();
