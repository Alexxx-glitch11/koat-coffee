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
     * Menghitung jumlah item stasiun Bar untuk nomor batch tertentu (1..total_batch)
     * secara merata (balanced split: 6 item / 2 batch = 3 + 3, 10 item / 3 batch = 4 + 3 + 3).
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

        if ($batchKe < 1 || $batchKe > $totalBatch) {
            return null;
        }

        $dasar = intdiv($totalItemBar, $totalBatch);
        $sisa = $totalItemBar % $totalBatch;

        return $dasar + ($batchKe <= $sisa ? 1 : 0);
    }

    /**
     * Mengembalikan rincian item stasiun Bar khusus untuk satu batch pengerjaan.
     * Contoh: 6 Butterscotch (2 batch) -> Batch 1: 3 Butterscotch, Batch 2: 3 Butterscotch.
     * Untuk remake atau single batch, seluruh item Bar dikembalikan.
     *
     * @return array<int, array{nama: string, jumlah: int, catatan: ?string}>
     */
    public function rincianItemUntukBatch(int $batchKe, bool $adalahRemake = false): array
    {
        $semuaDetail = $this->relationLoaded('detail')
            ? $this->detail->sortBy('id')->values()
            : $this->detail()->with(['menu' => fn ($q) => $q->withTrashed()])->orderBy('id')->get();

        $detailBar = $semuaDetail
            ->filter(fn (DetailPesanan $d): bool => ($d->menu?->stasiun ?? Menu::STASIUN_BAR) === Menu::STASIUN_BAR)
            ->values();

        if ($detailBar->isEmpty()) {
            return [];
        }

        $totalBatch = max(1, (int) ($this->total_batch ?? 1));

        if ($adalahRemake || $totalBatch <= 1) {
            return $detailBar->map(fn (DetailPesanan $d): array => [
                'nama' => $d->menu?->nama ?? '-',
                'jumlah' => (int) $d->jumlah,
                'catatan' => $d->catatan,
            ])->all();
        }

        if ($batchKe < 1 || $batchKe > $totalBatch) {
            return [];
        }

        $totalItemBar = (int) $detailBar->sum('jumlah');
        if ($totalItemBar <= 0) {
            return [];
        }

        $dasar = intdiv($totalItemBar, $totalBatch);
        $sisa = $totalItemBar % $totalBatch;

        $offsetMulai = 0;
        for ($k = 1; $k < $batchKe; $k++) {
            $offsetMulai += $dasar + ($k <= $sisa ? 1 : 0);
        }

        $kapasitas = $dasar + ($batchKe <= $sisa ? 1 : 0);
        $offsetAkhir = $offsetMulai + $kapasitas;

        $hasil = [];
        $posisi = 0;

        foreach ($detailBar as $d) {
            $jumlahItem = max(0, (int) $d->jumlah);
            $akhirItem = $posisi + $jumlahItem;
            $ambil = max(0, min($akhirItem, $offsetAkhir) - max($posisi, $offsetMulai));

            if ($ambil > 0) {
                $hasil[] = [
                    'nama' => $d->menu?->nama ?? '-',
                    'jumlah' => $ambil,
                    'catatan' => $d->catatan,
                ];
            }

            $posisi = $akhirItem;
        }

        return $hasil;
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