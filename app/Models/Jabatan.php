<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Jabatan extends Model
{
    // Kode stabil untuk otorisasi. Label tampilan ada di kolom nama.
    public const KODE_ADMIN = 'admin';
    public const KODE_MANAJER = 'manajer';
    public const KODE_BARISTA = 'barista';
    public const KODE_KASIR = 'kasir';

    protected $table = 'jabatan';

    protected $fillable = ['kode', 'nama', 'deskripsi'];

    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'jabatan_id');
    }

    public function kriteria(): HasMany
    {
        return $this->hasMany(Kriteria::class, 'jabatan_id');
    }
}