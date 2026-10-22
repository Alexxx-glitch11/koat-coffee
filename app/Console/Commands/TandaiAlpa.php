<?php

namespace App\Console\Commands;

use App\Services\AlpaService;
use Illuminate\Console\Command;

class TandaiAlpa extends Command
{
    protected $signature = 'koat:tandai-alpa';

    protected $description = 'Menandai jadwal yang shiftnya sudah berakhir tanpa absen masuk sebagai alpa';

    public function handle(AlpaService $alpa): int
    {
        $jumlah = $alpa->tandaiYangTerlewat();

        $this->line("Jadwal ditandai alpa: {$jumlah}");

        return self::SUCCESS;
    }
}