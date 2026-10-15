<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenilaianSejawat extends Model
{
    protected $table = 'penilaian_sejawat';

    // skor 1-5 dan penilai != dinilai divalidasi di aplikasi.
    protected $fillable = ['periode_penilaian_id', 'penilai_id', 'dinilai_id', 'skor', 'komentar'];

    protected function casts(): array
    {
        return [
            'skor' => 'integer',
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