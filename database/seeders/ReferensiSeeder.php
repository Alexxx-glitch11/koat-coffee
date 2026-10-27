<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Data referensi yang dibutuhkan sistem di lingkungan mana pun, termasuk produksi.
 * Idempoten: aman dijalankan berulang.
 */
class ReferensiSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            JabatanSeeder::class,
            KriteriaSeeder::class,
            ShiftSeeder::class,
        ]);
    }
}