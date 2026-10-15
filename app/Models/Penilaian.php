<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Penilaian extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_FINAL = 'final';

    protected $table = 'penilaian';

    // jabatan_id adalah snapshot jabatan saat penilaian dibuat (dipakai SAW untuk pengelompokan).
    // status: hanya lewat metode finalisasi (forceFill).
    protected $fillable = ['periode_penilaian_id', 'karyawan_id', 'penilai_id', 'jabatan_id'];

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePenilaian::class, 'periode_penilaian_id');
    }

    // karyawan yang dinilai
    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id')->withTrashed();
    }

    public function penilai(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'penilai_id')->withTrashed();
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function detail(): HasMany
    {
        return $this->hasMany(DetailPenilaian::class, 'penilaian_id');
    }
}