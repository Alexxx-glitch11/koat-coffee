<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetailPenilaian extends Model
{
    protected $table = 'detail_penilaian';

    // nilai_mentah NULL = data tidak cukup (bukan 0).
    protected $fillable = [
        'penilaian_id',
        'kriteria_id',
        'nilai_mentah',
        'nilai_normalisasi',
        'jumlah_sampel',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'nilai_mentah' => 'decimal:4',
            'nilai_normalisasi' => 'decimal:6',
            'jumlah_sampel' => 'integer',
        ];
    }

    public function penilaian(): BelongsTo
    {
        return $this->belongsTo(Penilaian::class, 'penilaian_id');
    }

    public function kriteria(): BelongsTo
    {
        return $this->belongsTo(Kriteria::class, 'kriteria_id');
    }
}