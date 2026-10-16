<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Karyawan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * PIN dipakai untuk memastikan siapa yang bertindak di layar bersama (barista memilih nama, lalu PIN).
 *
 * PENTING: verifikasi() melakukan commit-nya sendiri. Panggil SEBELUM membuka transaksi bisnis
 * (misalnya klaim pesanan). Bila dipanggil di dalam transaksi yang kemudian di-rollback,
 * hitungan salah PIN ikut hilang dan pembatasan percobaan tidak berfungsi.
 */
class PinService
{
    /**
     * Mengatur PIN. Siapa yang berhak memanggil ini ditentukan pemanggil (controller/policy),
     * bukan service ini. $pelaku hanya dicatat di audit.
     */
    public function atur(Karyawan $karyawan, string $pin, ?Karyawan $pelaku = null): void
    {
        if (preg_match('/^\d{4,6}\z/', $pin) !== 1) {
            throw new AturanBisnisException(
                AturanBisnisException::PIN_TIDAK_VALID,
                'PIN harus 4 sampai 6 digit angka.'
            );
        }

        DB::transaction(function () use ($karyawan, $pin, $pelaku): void {
            $k = Karyawan::query()->whereKey($karyawan->getKey())->lockForUpdate()->firstOrFail();

            $k->forceFill([
                'pin_hash' => Hash::make($pin),
                'pin_attempts' => 0,
                'pin_locked_until' => null,
            ])->save();

            AuditService::catat('pin.atur', $k, null, null, $pelaku?->id);
        });
    }

    /**
     * True bila PIN benar, false bila salah. Melempar AturanBisnisException bila karyawan nonaktif,
     * belum punya PIN, atau PIN-nya sedang terkunci (termasuk pada percobaan yang memicu kunci).
     * Model yang diberikan tidak diperbarui: baca ulang bila perlu.
     */
    public function verifikasi(Karyawan $karyawan, string $pin): bool
    {
        $maks = max(1, (int) config('koat.pin.maks_percobaan'));
        $kunciMenit = max(1, (int) config('koat.pin.kunci_menit'));

        // Hasil dihitung di dalam transaksi, tetapi pengecualian terkunci dilempar SETELAH commit.
        // Kalau dilempar di dalam, transaksi di-rollback dan kunci yang baru dipasang ikut hilang.
        $hasil = DB::transaction(function () use ($karyawan, $pin, $maks, $kunciMenit): array {
            // Kunci baris karyawan: dua percobaan serentak tidak bisa sama-sama membaca hitungan lama.
            $k = Karyawan::query()
                ->whereKey($karyawan->getKey())
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($k === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                    'Karyawan tidak ditemukan atau tidak aktif.'
                );
            }

            if ($k->pin_hash === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::PIN_BELUM_DIATUR,
                    'PIN karyawan ini belum diatur.'
                );
            }

            // Selama terkunci, percobaan tidak dihitung dan kunci tidak diperpanjang.
            if ($k->pin_locked_until !== null && $k->pin_locked_until->isFuture()) {
                return ['status' => 'terkunci', 'sampai' => $k->pin_locked_until];
            }

            if (Hash::check($pin, $k->pin_hash)) {
                if ($k->pin_attempts !== 0 || $k->pin_locked_until !== null) {
                    $k->forceFill(['pin_attempts' => 0, 'pin_locked_until' => null])->save();
                }

                return ['status' => 'benar'];
            }

            $percobaan = $k->pin_attempts + 1;

            if ($percobaan >= $maks) {
                $sampai = now()->addMinutes($kunciMenit);
                $k->forceFill(['pin_attempts' => 0, 'pin_locked_until' => $sampai])->save();
                AuditService::catat('pin.terkunci', $k, null, ['sampai' => $sampai->toDateTimeString()]);

                return ['status' => 'terkunci', 'sampai' => $sampai];
            }

            $k->forceFill(['pin_attempts' => $percobaan, 'pin_locked_until' => null])->save();
            AuditService::catat('pin.salah', $k, null, ['percobaan' => $percobaan]);

            return ['status' => 'salah'];
        });

        if ($hasil['status'] === 'terkunci') {
            throw new AturanBisnisException(
                AturanBisnisException::PIN_TERKUNCI,
                'PIN terkunci sementara karena terlalu banyak percobaan yang salah.',
                ['sampai' => $hasil['sampai']]
            );
        }

        return $hasil['status'] === 'benar';
    }
}