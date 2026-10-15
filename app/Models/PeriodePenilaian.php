<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PeriodePenilaian extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_AKTIF = 'aktif';
    public const STATUS_SELESAI = 'selesai';

    protected $table = 'periode_penilaian';

    // status: hanya lewat metode pengaktifan/penyelesaian periode (forceFill).
    protected $fillable = ['nama', 'tanggal_mulai', 'tanggal_selesai'];

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
        ];
    }

    public function penilaian(): HasMany
    {
        return $this->hasMany(Penilaian::class, 'periode_penilaian_id');
    }

    public function penilaianSejawat(): HasMany
    {
        return $this->hasMany(PenilaianSejawat::class, 'periode_penilaian_id');
    }

    public function hasilDss(): HasMany
    {
        return $this->hasMany(HasilDss::class, 'periode_penilaian_id');
    }
}