<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HasilDss extends Model
{
    protected $table = 'hasil_dss';

    protected $fillable = [
        'periode_penilaian_id',
        'karyawan_id',
        'jabatan_id',
        'snapshot_bobot',
        'snapshot_nilai',
        'skor_akhir',
        'ranking',
        'predikat',
        'rekomendasi',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_bobot' => 'array',
            'snapshot_nilai' => 'array',
            'skor_akhir' => 'decimal:6',
            'ranking' => 'integer',
        ];
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePenilaian::class, 'periode_penilaian_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id')->withTrashed();
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }
}