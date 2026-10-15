<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PengerjaanPesanan extends Model
{
    public const STATUS_DIKERJAKAN = 'dikerjakan';
    public const STATUS_SELESAI = 'selesai';
    public const STATUS_DILEPAS = 'dilepas';

    protected $table = 'pengerjaan_pesanan';

    // PENTING: kolom virtual barista_aktif dan pesanan_aktif tidak boleh diisi dari aplikasi
    // (MySQL menolaknya), jadi sengaja tidak ada di $fillable. Jangan pakai replicate().
    // status, waktu_selesai, durasi_detik, is_outlier, catatan_outlier: hanya lewat service (forceFill).
    protected $fillable = ['pesanan_id', 'barista_id', 'waktu_mulai', 'remake_dari_id', 'alasan_remake'];

    protected function casts(): array
    {
        return [
            'waktu_mulai' => 'datetime',
            'waktu_selesai' => 'datetime',
            'durasi_detik' => 'integer',
            'is_outlier' => 'boolean',
        ];
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DIKERJAKAN);
    }

    // Untuk rata-rata durasi: baris remake adalah kerja ulang, bukan pesanan baru.
    public function scopeBukanRemake(Builder $query): Builder
    {
        return $query->whereNull('remake_dari_id');
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'pesanan_id');
    }

    public function barista(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'barista_id')->withTrashed();
    }

    public function remakeDari(): BelongsTo
    {
        return $this->belongsTo(self::class, 'remake_dari_id');
    }

    public function remake(): HasMany
    {
        return $this->hasMany(self::class, 'remake_dari_id');
    }
}