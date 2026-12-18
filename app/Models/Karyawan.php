<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Karyawan extends Authenticatable
{
    use SoftDeletes;

    protected $table = 'karyawan';

    // Sengaja sempit: jabatan_id, is_active, dan kolom PIN diubah lewat metode eksplisit
    // (forceFill di service) agar mass assignment tidak bisa menaikkan jabatan atau mereset PIN.
    protected $fillable = ['nama', 'email', 'password'];

    protected $hidden = ['password', 'pin_hash', 'google_id', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'bisa_kasir' => 'boolean',
            'bisa_bar' => 'boolean',
            'pin_attempts' => 'integer',
            'pin_locked_until' => 'datetime',
        ];
    }

    /**
     * Cek peran berdasarkan jabatan.kode (stabil), bukan jabatan.nama (label tampilan).
     * Tanpa daftar kode, hasilnya selalu false: kelalaian berarti menolak, bukan mengizinkan.
     */
    public function punyaPeran(string ...$kode): bool
    {
        $jabatan = $this->jabatan;

        if ($jabatan === null) {
            return false;
        }

        return in_array($jabatan->kode, $kode, true);
    }

    public function bisaAksesKasir(): bool
    {
        return $this->is_active && (
            $this->punyaPeran(Jabatan::KODE_KASIR)
            || ($this->punyaPeran(Jabatan::KODE_BARISTA) && (bool) $this->bisa_kasir)
        );
    }

    public function bisaAksesBar(): bool
    {
        return $this->is_active && (
            $this->punyaPeran(Jabatan::KODE_BARISTA)
            || ($this->punyaPeran(Jabatan::KODE_KASIR) && (bool) $this->bisa_bar)
        );
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function jadwalKerja(): HasMany
    {
        return $this->hasMany(JadwalKerja::class, 'karyawan_id');
    }

    public function absensi(): HasMany
    {
        return $this->hasMany(Absensi::class, 'karyawan_id');
    }

    public function izinPulangAwal(): HasMany
    {
        return $this->hasMany(IzinPulangAwal::class, 'karyawan_id');
    }

    public function pesananSebagaiKasir(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'kasir_id');
    }

    public function pengerjaanPesanan(): HasMany
    {
        return $this->hasMany(PengerjaanPesanan::class, 'barista_id');
    }

    public function penilaianDiterima(): HasMany
    {
        return $this->hasMany(Penilaian::class, 'karyawan_id');
    }

    public function penilaianDiberikan(): HasMany
    {
        return $this->hasMany(Penilaian::class, 'penilai_id');
    }

    public function penilaianSejawatDiberikan(): HasMany
    {
        return $this->hasMany(PenilaianSejawat::class, 'penilai_id');
    }

    public function penilaianSejawatDiterima(): HasMany
    {
        return $this->hasMany(PenilaianSejawat::class, 'dinilai_id');
    }

    public function catatanKejadian(): HasMany
    {
        return $this->hasMany(CatatanKejadian::class, 'karyawan_id');
    }

    public function hasilDss(): HasMany
    {
        return $this->hasMany(HasilDss::class, 'karyawan_id');
    }
}