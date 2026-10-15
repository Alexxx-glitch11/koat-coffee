<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatatanKejadian extends Model
{
    public const TIPE_POSITIF = 'positif';
    public const TIPE_NEGATIF = 'negatif';
    public const TIPE_NETRAL = 'netral';

    protected $table = 'catatan_kejadian';

    protected $fillable = ['karyawan_id', 'pencatat_id', 'tipe', 'deskripsi', 'tanggal_kejadian'];

    protected function casts(): array
    {
        return [
            'tanggal_kejadian' => 'date',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id')->withTrashed();
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pencatat_id')->withTrashed();
    }
}