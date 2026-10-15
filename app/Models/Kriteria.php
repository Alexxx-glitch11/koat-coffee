<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kriteria extends Model
{
    public const TIPE_BENEFIT = 'benefit';
    public const TIPE_COST = 'cost';

    public const SUMBER_OTOMATIS = 'otomatis';
    public const SUMBER_MANUAL = 'manual';

    protected $table = 'kriteria';

    protected $fillable = [
        'jabatan_id',
        'kode',
        'nama',
        'tipe',
        'sumber',
        'bobot',
        'deskripsi_rubrik',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'bobot' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeUntukJabatan(Builder $query, int $jabatanId): Builder
    {
        return $query->where('jabatan_id', $jabatanId);
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function detailPenilaian(): HasMany
    {
        return $this->hasMany(DetailPenilaian::class, 'kriteria_id');
    }
}