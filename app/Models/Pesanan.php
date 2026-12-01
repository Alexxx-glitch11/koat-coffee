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
            'total_batch' => 'integer',
            'dikonfirmasi_at' => 'datetime',
            'void_at' => 'datetime',
            'remake_at' => 'datetime',
        ];
    }

    /**
     * Menghitung jumlah item stasiun Bar untuk nomor batch tertentu (1..total_batch).
     * Mengembalikan null bila pesanan tidak memiliki rincian item bar (misal fixture uji).
     */
    public function jumlahItemUntukBatch(int $batchKe): ?int
    {
        $totalItemBar = (int) $this->detail()
            ->whereHas('menu', fn ($q) => $q->withTrashed()->where('stasiun', Menu::STASIUN_BAR))
            ->sum('jumlah');

        if ($totalItemBar <= 0) {
            return null;
        }

        $totalBatch = max(1, (int) ($this->total_batch ?? 1));
        if ($totalBatch <= 1) {
            return $totalItemBar;
        }

        $maksPerBatch = max(1, (int) config('koat.antrean.maks_item_per_batch', 4));
        $sudahDialokasi = ($batchKe - 1) * $maksPerBatch;
        $sisa = max(0, $totalItemBar - $sudahDialokasi);

        if ($batchKe >= $totalBatch) {
            return $sisa > 0 ? $sisa : 1;
        }

        return min($maksPerBatch, $sisa);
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