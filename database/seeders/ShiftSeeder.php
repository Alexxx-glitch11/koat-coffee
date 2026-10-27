<?php

namespace Database\Seeders;

use App\Models\Shift;
use Illuminate\Database\Seeder;

/**
 * Shift nyata Koat Cafe (sumber: kafe, 26 Okt 2026). Idempoten dan tidak menimpa perubahan admin.
 */
class ShiftSeeder extends Seeder
{
    public function run(): void
    {
        // Jam shift adalah fakta dari kafe. Shift Siang berakhir 00:00 (tengah malam, hari berikutnya).
        // ASUMSI (D3): toleransi terlambat 15 menit untuk kedua shift; nilainya di config/koat.php.
        $shift = [
            ['Pagi', '08:00:00', '16:00:00'],
            ['Siang', '16:00:00', '00:00:00'],
        ];

        foreach ($shift as [$nama, $mulai, $selesai]) {
            Shift::firstOrCreate(
                ['nama' => $nama],
                [
                    'jam_mulai' => $mulai,
                    'jam_selesai' => $selesai,
                    'toleransi_terlambat_menit' => config('koat.shift.toleransi_terlambat_menit'),
                ]
            );
        }
    }
}
