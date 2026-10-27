<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenilaianSejawat extends Model
{
    protected $table = 'penilaian_sejawat';

    // skor 1-5 dan penilai != dinilai divalidasi di aplikasi.
    protected $fillable = [
        'periode_penilaian_id',
        'putaran_ke',
        'tanggal_mulai_putaran',
        'tanggal_selesai_putaran',
        'penilai_id',
        'dinilai_id',
        'skor',
        'skor_pertanyaan',
        'skor_rata',
        'komentar',
    ];

    protected function casts(): array
    {
        return [
            'putaran_ke' => 'integer',
            'tanggal_mulai_putaran' => 'date',
            'tanggal_selesai_putaran' => 'date',
            'skor' => 'integer',
            'skor_pertanyaan' => 'array',
            'skor_rata' => 'decimal:4',
        ];
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePenilaian::class, 'periode_penilaian_id');
    }

    public function penilai(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'penilai_id')->withTrashed();
    }

    public function dinilai(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'dinilai_id')->withTrashed();
    }
}