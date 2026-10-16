<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Absensi yang masih terbuka: belum absen pulang dan masuknya belum terlalu lama.
     * Sengaja bukan "hari kalender ini": shift yang melewati tengah malam tetap dianggap hadir.
     * Batas jam melindungi dari lupa absen pulang kemarin yang membuat karyawan "hadir" selamanya.
     */
    public function scopeTerbuka(Builder $query): Builder
    {
        $batas = now()->subHours((int) config('koat.antrean.maks_jam_sejak_masuk'));

        return $query->whereNull('waktu_pulang')->where('waktu_masuk', '>=', $batas);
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