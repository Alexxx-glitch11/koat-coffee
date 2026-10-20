<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;

/**
 * Remake: pesanan yang sudah selesai dikembalikan ke antrean karena ada masalah (rasa salah, tumpah, dst).
 *
 * Aturan: hanya kasir atau manajer yang aktif; pesanan harus berstatus selesai; paling lama
 * koat.remake.batas_menit setelah pengerjaan terakhir selesai. dikonfirmasi_at sengaja tidak diubah,
 * sehingga pesanan remake otomatis berada di depan antrean. Penghubung ke pengerjaan asal
 * (remake_dari_id) diisi AntreanService saat barista mengklaim ulang pesanan ini.
 */
class RemakeService
{
    private const MIN_PANJANG_ALASAN = 5;

    public function catat(Pesanan $pesanan, Karyawan $pelaku, string $alasan): Pesanan
    {
        if (! $pelaku->is_active || ! $pelaku->punyaPeran(Jabatan::KODE_KASIR, Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya kasir atau manajer yang boleh mencatat remake.'
            );
        }

        $alasan = trim($alasan);

        if (mb_strlen($alasan) < self::MIN_PANJANG_ALASAN) {
            throw new AturanBisnisException(
                AturanBisnisException::ALASAN_WAJIB,
                'Alasan remake wajib diisi (minimal '.self::MIN_PANJANG_ALASAN.' karakter).'
            );
        }

        return DB::transaction(function () use ($pesanan, $pelaku, $alasan): Pesanan {
            // Kunci baris lalu baca ulang status: dua permintaan remake serentak tidak bisa sama-sama lolos.
            $terkunci = Pesanan::query()->whereKey($pesanan->getKey())->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== Pesanan::STATUS_SELESAI) {
                throw new AturanBisnisException(
                    AturanBisnisException::STATUS_TIDAK_VALID,
                    "Pesanan berstatus [{$terkunci->status}]; hanya pesanan yang sudah selesai yang bisa di-remake.",
                    ['status' => $terkunci->status]
                );
            }

            $asal = PengerjaanPesanan::query()
                ->where('pesanan_id', $terkunci->id)
                ->where('status', PengerjaanPesanan::STATUS_SELESAI)
                ->orderByDesc('waktu_selesai')
                ->orderByDesc('id')
                ->first();

            if ($asal === null || $asal->waktu_selesai === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::STATUS_TIDAK_VALID,
                    'Pesanan ini tidak punya catatan pengerjaan yang selesai, jadi tidak bisa di-remake.'
                );
            }

            $batasMenit = max(1, (int) config('koat.remake.batas_menit'));
            $lewatDetik = now()->getTimestamp() - $asal->waktu_selesai->getTimestamp();

            if ($lewatDetik > $batasMenit * 60) {
                throw new AturanBisnisException(
                    AturanBisnisException::REMAKE_LEWAT_BATAS,
                    "Remake hanya boleh dicatat paling lama {$batasMenit} menit setelah pesanan selesai.",
                    ['batas_menit' => $batasMenit, 'lewat_menit' => intdiv($lewatDetik, 60)]
                );
            }

            $terkunci->forceFill([
                'status' => Pesanan::STATUS_ANTRE,
                'remake_at' => now(),
                'remake_oleh' => $pelaku->id,
                'remake_alasan' => $alasan,
            ])->save();

            AuditService::catat(
                'pesanan.remake',
                $terkunci,
                ['status' => Pesanan::STATUS_SELESAI],
                [
                    'status' => Pesanan::STATUS_ANTRE,
                    'alasan' => $alasan,
                    'pengerjaan_asal_id' => $asal->id,
                    'barista_asal_id' => $asal->barista_id,
                ],
                $pelaku->id
            );

            return $terkunci;
        });
    }
}