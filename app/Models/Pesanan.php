<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pesanan extends Model
{
    // menunggu_konfirmasi -> antre -> diproses -> selesai; void dari status mana pun sebelum selesai.
    // Remake: selesai -> antre (hanya lewat RemakeService).
    public const STATUS_MENUNGGU_KONFIRMASI = 'menunggu_konfirmasi';
    public const STATUS_ANTRE = 'antre';
    public const STATUS_DIPROSES = 'diproses';
    public const STATUS_SELESAI = 'selesai';
    public const STATUS_VOID = 'void';

    public const SUMBER_KASIR = 'kasir';
    public const SUMBER_QR_MEJA = 'qr_meja';
    public const SUMBER_GOFOOD = 'gofood';
    public const SUMBER_SHOPEE = 'shopee';

    protected $table = 'pesanan';

    // status, dikonfirmasi_*, void_*, remake_*: hanya lewat service alur pesanan (forceFill di dalam transaksi).
    protected $fillable = ['kode', 'kasir_id', 'sumber', 'kode_eksternal', 'nomor_meja', 'nama_pembeli', 'total'];

    protected function casts(): array
    {
        return [
            'nomor_meja' => 'integer',
            'total' => 'decimal:2',
            'dikonfirmasi_at' => 'datetime',
            'void_at' => 'datetime',
            'remake_at' => 'datetime',
        ];
    }

    public function kasir(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kasir_id')->withTrashed();
    }

    public function dikonfirmasiOleh(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'dikonfirmasi_oleh')->withTrashed();
    }

    public function voidOleh(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'void_oleh')->withTrashed();
    }

    public function remakeOleh(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'remake_oleh')->withTrashed();
    }

    public function detail(): HasMany
    {
        return $this->hasMany(DetailPesanan::class, 'pesanan_id');
    }

    public function pengerjaan(): HasMany
    {
        return $this->hasMany(PengerjaanPesanan::class, 'pesanan_id');
    }
}