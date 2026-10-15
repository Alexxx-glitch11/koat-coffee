<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JadwalKerja extends Model
{
    public const STATUS_DIJADWALKAN = 'dijadwalkan';
    public const STATUS_HADIR = 'hadir';
    public const STATUS_ALPA = 'alpa';
    public const STATUS_IZIN = 'izin';

    protected $table = 'jadwal_kerja';

    // status sengaja tidak mass-assignable: hanya satu service yang boleh mengubahnya.
    protected $fillable = ['karyawan_id', 'shift_id', 'tanggal'];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id')->withTrashed();
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function absensi(): HasOne
    {
        return $this->hasOne(Absensi::class, 'jadwal_kerja_id');
    }

    public function izinPulangAwal(): HasMany
    {
        return $this->hasMany(IzinPulangAwal::class, 'jadwal_kerja_id');
    }
}