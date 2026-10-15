<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    protected $table = 'shift';

    protected $fillable = ['nama', 'jam_mulai', 'jam_selesai', 'toleransi_terlambat_menit'];

    protected function casts(): array
    {
        return [
            'toleransi_terlambat_menit' => 'integer',
        ];
    }

    public function jadwalKerja(): HasMany
    {
        return $this->hasMany(JadwalKerja::class, 'shift_id');
    }
}