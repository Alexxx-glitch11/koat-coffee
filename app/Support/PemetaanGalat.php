<?php

namespace App\Support;

use App\Exceptions\AturanBisnisException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Satu-satunya tempat yang memetakan AturanBisnisException ke respons HTTP.
 * Pencocokan lewat $e->kode, BUKAN lewat teks pesan. Kode yang belum terdaftar jatuh ke 422,
 * jadi menambah kode baru di service tidak pernah menghasilkan 500.
 */
class PemetaanGalat
{
    /** Pelaku tidak berhak melakukan tindakan ini. */
    public const KODE_403 = [
        AturanBisnisException::PERAN_TIDAK_SESUAI,
        AturanBisnisException::PERSETUJUAN_DIRI_SENDIRI,
    ];

    /** Bentrok dengan keadaan data saat ini (biasanya karena orang lain lebih dulu). */
    public const KODE_409 = [
        AturanBisnisException::SUDAH_ABSEN_MASUK,
        AturanBisnisException::IZIN_SUDAH_ADA,
        AturanBisnisException::JADWAL_SUDAH_ADA,
        AturanBisnisException::SUDAH_ADA_PEKERJAAN_AKTIF,
        AturanBisnisException::PESANAN_SUDAH_DIAMBIL,
        AturanBisnisException::IZIN_SUDAH_DIPROSES,
        AturanBisnisException::PENILAIAN_SEJAWAT_SUDAH_ADA,
    ];

    public static function status(string $kode): int
    {
        if (in_array($kode, self::KODE_403, true)) {
            return 403;
        }

        if (in_array($kode, self::KODE_409, true)) {
            return 409;
        }

        return 422;
    }

    /**
     * Permintaan JSON mendapat status asli; permintaan form kembali ke halaman asal dengan
     * pesan kilat (flash "galat") dan input lama, karena redirect tidak bisa membawa 403/409/422.
     */
    public static function respons(AturanBisnisException $e, Request $request): Response
    {
        $status = self::status($e->kode);

        if ($request->expectsJson()) {
            return new JsonResponse(['kode' => $e->kode, 'pesan' => $e->getMessage()], $status);
        }

        // Jangan pernah mengembalikan input rahasia ke sesi.
        /** @var RedirectResponse $balik */
        $balik = back()->withInput($request->except(['pin', 'password']));

        return $balik->with('galat', $e->getMessage())->with('galat_kode', $e->kode);
    }
}
