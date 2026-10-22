<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use Illuminate\Support\Facades\DB;

/**
 * Menandai jadwal yang shiftnya sudah berakhir tanpa absen masuk sebagai alpa. Dijalankan scheduler
 * harian lewat perintah koat:tandai-alpa; aman dijalankan berulang (idempoten) dan aman bila satu hari
 * terlewat, karena yang diperiksa adalah semua jadwal berstatus "dijadwalkan" sampai hari ini.
 *
 * Batas waktunya persis berseberangan dengan absen masuk: absen masuk masih boleh sampai jam selesai
 * (inklusif), alpa baru berlaku setelahnya. Definisi jam selesai (termasuk shift lewat tengah malam)
 * diambil dari AbsensiService::jendelaShift supaya hanya ada satu sumber kebenaran.
 *
 * Urutan kunci baris: karyawan lalu jadwal, sama dengan AbsensiService::masuk dan JadwalService.
 * Tindakan ini aksi sistem, jadi kolom pelaku di audit log sengaja kosong.
 */
class AlpaService
{
    public function __construct(private readonly AbsensiService $absensi)
    {
    }

    /**
     * @return int jumlah jadwal yang ditandai alpa pada pemanggilan ini
     */
    public function tandaiYangTerlewat(): int
    {
        $idJadwal = JadwalKerja::query()
            ->where('status', JadwalKerja::STATUS_DIJADWALKAN)
            ->whereDate('tanggal', '<=', now()->toDateString())
            ->whereDoesntHave('absensi')
            ->orderBy('id')
            ->pluck('id');

        $jumlah = 0;

        foreach ($idJadwal as $id) {
            if ($this->tandai((int) $id)) {
                $jumlah++;
            }
        }

        return $jumlah;
    }

    private function tandai(int $idJadwal): bool
    {
        return DB::transaction(function () use ($idJadwal): bool {
            $awal = JadwalKerja::query()->whereKey($idJadwal)->first();

            if ($awal === null) {
                return false;
            }

            Karyawan::withTrashed()->whereKey($awal->karyawan_id)->lockForUpdate()->first();

            $jadwal = JadwalKerja::query()->with('shift')->whereKey($idJadwal)->lockForUpdate()->first();

            // Diperiksa ulang setelah kunci: bisa saja karyawan baru saja absen atau admin baru saja mengubahnya.
            if ($jadwal === null || $jadwal->status !== JadwalKerja::STATUS_DIJADWALKAN) {
                return false;
            }

            if (Absensi::query()->where('jadwal_kerja_id', $jadwal->id)->exists()) {
                return false;
            }

            [, $selesai] = $this->absensi->jendelaShift($jadwal);

            if (! now()->greaterThan($selesai)) {
                return false;
            }

            $jadwal->forceFill(['status' => JadwalKerja::STATUS_ALPA])->save();

            AuditService::catat(
                'jadwal.alpa',
                $jadwal,
                ['status' => JadwalKerja::STATUS_DIJADWALKAN],
                [
                    'status' => JadwalKerja::STATUS_ALPA,
                    'karyawan_id' => $jadwal->karyawan_id,
                    'tanggal' => $jadwal->tanggal->toDateString(),
                ],
                null
            );

            return true;
        });
    }
}