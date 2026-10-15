<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Absensi extends Model
{
    public const METODE_TOMBOL_WIFI = 'tombol_wifi';
    public const METODE_QR = 'qr';

    protected $table = 'absensi';

    protected $fillable = [
        'jadwal_kerja_id',
        'karyawan_id',
        'waktu_masuk',
        'waktu_pulang',
        'terlambat',
        'keterlambatan_menit',
        'pulang_awal',
        'metode',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'waktu_masuk' => 'datetime',
            'waktu_pulang' => 'datetime',
            'terlambat' => 'boolean',
            'keterlambatan_menit' => 'integer',
            'pulang_awal' => 'boolean',
        ];
    }

    public function jadwalKerja(): BelongsTo
    {
        return $this->belongsTo(JadwalKerja::class, 'jadwal_kerja_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id')->withTrashed();
    }
}