<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditService
{
    private const DISAMARKAN = '[DISAMARKAN]';

    private const KOLOM_SENSITIF = ['password', 'pin_hash', 'remember_token'];

    /**
     * Catat satu aksi. Pelaku diambil dari sesi login; tanpa login (scheduler, seeder)
     * karyawan_id bernilai null. Kolom sensitif disamarkan, termasuk di data bersarang.
     *
     * Jangan dipanggil untuk mencatat sesuatu yang harus bertahan walau transaksi pemanggil
     * di-rollback: catatan ikut dibatalkan bersama transaksi itu.
     */
    public static function catat(
        string $aksi,
        ?Model $model = null,
        ?array $dataSebelum = null,
        ?array $dataSesudah = null
    ): AuditLog {
        $request = request();

        return AuditLog::create([
            'karyawan_id' => Auth::id(),
            'aksi' => mb_substr($aksi, 0, 100),
            'model_type' => $model ? $model::class : null,
            'model_id' => $model?->getKey(),
            'data_sebelum' => $dataSebelum === null ? null : self::samarkan($dataSebelum),
            'data_sesudah' => $dataSesudah === null ? null : self::samarkan($dataSesudah),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    private static function samarkan(array $data): array
    {
        foreach ($data as $kunci => $nilai) {
            if (is_string($kunci) && in_array(strtolower($kunci), self::KOLOM_SENSITIF, true)) {
                $data[$kunci] = self::DISAMARKAN;
            } elseif (is_array($nilai)) {
                $data[$kunci] = self::samarkan($nilai);
            }
        }

        return $data;
    }
}