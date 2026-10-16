<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferensiSeeder::class);

        // Data demo (akun dengan password dan PIN yang mudah ditebak) hanya di lingkungan lokal.
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}