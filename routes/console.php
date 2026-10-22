<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Menandai jadwal yang shiftnya sudah berakhir tanpa absen masuk sebagai alpa.
\Illuminate\Support\Facades\Schedule::command('koat:tandai-alpa')->dailyAt('03:30');
