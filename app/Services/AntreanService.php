<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Absensi;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Menu;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Antrean barista: ambil pesanan berikutnya (FIFO), lepas, dan selesai.
 *
 * Urutan penguncian (dijaga konsisten agar tidak saling tunggu): baris barista -> baris pesanan
 * -> baris pengerjaan. Pemanggil harus memberikan model Karyawan yang baru dimuat dari database
 * pada permintaan yang sama; service tidak mengandalkan sesi login, karena sesi di layar bersama
 * adalah akun layar, bukan barista yang bertindak.
 *
 * Pesanan yang kembali ke antrean setelah pernah selesai adalah REMAKE (lihat RemakeService):
 * pengerjaan barunya menunjuk ke pengerjaan terakhir yang selesai (remake_dari_id) dan mewarisi alasannya.
 */
class AntreanService
{
    private const MIN_PANJANG_ALASAN = 5;

    public function __construct(private readonly PinService $pin)
    {
    }

    /**
     * Barista yang boleh mengambil pesanan sekarang: aktif, sedang hadir, dan tidak sedang
     * mengerjakan pesanan. Untuk daftar nama di layar pemilihan.
     *
     * @return Collection<int, Karyawan>
     */
    public function baristaYangBolehKlaim(): Collection
    {
        return Karyawan::query()
            ->where('is_active', true)
            ->where(function ($q): void {
                $q->whereHas('jabatan', fn ($j) => $j->where('kode', Jabatan::KODE_BARISTA))
                    ->orWhere(function ($r): void {
                        $r->where('bisa_bar', true)
                            ->whereHas('jabatan', fn ($j) => $j->where('kode', Jabatan::KODE_KASIR));
                    });
            })
            ->whereHas('absensi', fn ($q) => $q->terbuka())
            ->whereDoesntHave('pengerjaanPesanan', fn ($q) => $q->aktif())
            ->orderBy('nama')
            ->get(['id', 'nama']);
    }

    /**
     * Mengambil pesanan antre yang paling lama menunggu. PIN diverifikasi DI LUAR transaksi klaim
     * (PinService melakukan commit sendiri); jangan memanggil ini di dalam transaksi lain.
     */
    public function klaimBerikutnya(Karyawan $barista, string $pin): PengerjaanPesanan
    {
        // Syarat yang tidak melibatkan rahasia diperiksa lebih dulu, supaya orang yang tidak
        // berhak tidak menghabiskan percobaan PIN.
        $this->wajibBolehKlaim($barista);

        if (! $this->pin->verifikasi($barista, $pin)) {
            throw new AturanBisnisException(AturanBisnisException::PIN_SALAH, 'PIN salah.');
        }

        try {
            return DB::transaction(fn (): PengerjaanPesanan => $this->klaimDalamTransaksi($barista));
        } catch (UniqueConstraintViolationException $e) {
            // Jaring pengaman: penguncian baris seharusnya sudah mencegah sampai ke sini. Jalur ini
            // baru terpicu bila penguncian gagal, jadi tidak bisa diuji tanpa konkurensi nyata.
            if (str_contains($e->getMessage(), 'uq_pengerjaan_barista_aktif')) {
                throw new AturanBisnisException(
                    AturanBisnisException::SUDAH_ADA_PEKERJAAN_AKTIF,
                    'Anda masih mengerjakan pesanan lain.'
                );
            }

            throw new AturanBisnisException(
                AturanBisnisException::PESANAN_SUDAH_DIAMBIL,
                'Pesanan itu baru saja diambil barista lain. Coba lagi.'
            );
        }
    }

    /**
     * Melepas pesanan yang sedang dikerjakan: kembali ke antrean dengan waktu konfirmasi aslinya
     * (otomatis berada di depan). Boleh oleh pemilik pengerjaan, manajer, atau admin.
     */
    public function lepas(Karyawan $pelaku, PengerjaanPesanan $pengerjaan, string $alasan): PengerjaanPesanan
    {
        $alasan = trim($alasan);

        if (mb_strlen($alasan) < self::MIN_PANJANG_ALASAN) {
            throw new AturanBisnisException(
                AturanBisnisException::ALASAN_WAJIB,
                'Alasan wajib diisi (minimal '.self::MIN_PANJANG_ALASAN.' karakter).'
            );
        }

        return DB::transaction(function () use ($pelaku, $pengerjaan, $alasan): PengerjaanPesanan {
            [$pesanan, $terkunci] = $this->kunciPengerjaan($pengerjaan);

            $pemilik = (int) $terkunci->barista_id === (int) $pelaku->id;
            $penyelia = $pelaku->punyaPeran(Jabatan::KODE_MANAJER, Jabatan::KODE_ADMIN);

            if (! $pelaku->is_active || (! $pemilik && ! $penyelia)) {
                throw new AturanBisnisException(
                    AturanBisnisException::BUKAN_PEMILIK_PENGERJAAN,
                    'Hanya pemilik pengerjaan, manajer, atau admin yang boleh melepas pesanan ini.'
                );
            }

            $this->wajibSedangDikerjakan($pesanan, $terkunci);

            $terkunci->forceFill([
                'status' => PengerjaanPesanan::STATUS_DILEPAS,
                'waktu_selesai' => now(),
            ])->save();

            // dikonfirmasi_at sengaja tidak diubah: itulah yang membuat pesanan ini kembali di depan.
            $masihAdaBatchAktif = PengerjaanPesanan::query()
                ->where('pesanan_id', $pesanan->id)
                ->aktif()
                ->exists();
            $pesanan->forceFill([
                'status' => $masihAdaBatchAktif ? Pesanan::STATUS_DIPROSES : Pesanan::STATUS_ANTRE,
            ])->save();

            AuditService::catat(
                'antrean.lepas',
                $terkunci,
                ['status' => PengerjaanPesanan::STATUS_DIKERJAKAN],
                [
                    'status' => PengerjaanPesanan::STATUS_DILEPAS,
                    'alasan' => $alasan,
                    'pesanan_id' => $pesanan->id,
                ],
                $pelaku->id
            );

            return $terkunci->refresh();
        });
    }

    /**
     * Menyelesaikan pesanan. Hanya pemilik pengerjaan. Durasi dihitung dari timestamp, dan durasi
     * di luar rentang wajar ditandai outlier (ditandai, bukan dibuang).
     */
    public function selesai(Karyawan $barista, PengerjaanPesanan $pengerjaan): PengerjaanPesanan
    {
        return DB::transaction(function () use ($barista, $pengerjaan): PengerjaanPesanan {
            [$pesanan, $terkunci] = $this->kunciPengerjaan($pengerjaan);

            if (! $barista->is_active || (int) $terkunci->barista_id !== (int) $barista->id) {
                throw new AturanBisnisException(
                    AturanBisnisException::BUKAN_PEMILIK_PENGERJAAN,
                    'Hanya pemilik pengerjaan yang boleh menyelesaikan pesanan ini.'
                );
            }

            $this->wajibSedangDikerjakan($pesanan, $terkunci);

            $sekarang = now();
            $durasi = max(0, $sekarang->getTimestamp() - $terkunci->waktu_mulai->getTimestamp());
            [$outlier, $catatan] = $this->nilaiOutlier($durasi);

            $terkunci->forceFill([
                'status' => PengerjaanPesanan::STATUS_SELESAI,
                'waktu_selesai' => $sekarang,
                'durasi_detik' => $durasi,
                'is_outlier' => $outlier,
                'catatan_outlier' => $catatan,
            ])->save();

            $totalBatch = max(1, (int) ($pesanan->total_batch ?? 1));
            if ($pesanan->remake_at !== null || $totalBatch <= 1) {
                $statusPesananBaru = Pesanan::STATUS_SELESAI;
            } else {
                $batchSelesai = PengerjaanPesanan::query()
                    ->where('pesanan_id', $pesanan->id)
                    ->where('status', PengerjaanPesanan::STATUS_SELESAI)
                    ->whereNull('remake_dari_id')
                    ->distinct()
                    ->count('batch_ke');

                if ($batchSelesai >= $totalBatch) {
                    $statusPesananBaru = Pesanan::STATUS_SELESAI;
                } else {
                    $masihAdaBatchAktif = PengerjaanPesanan::query()
                        ->where('pesanan_id', $pesanan->id)
                        ->aktif()
                        ->exists();
                    $statusPesananBaru = $masihAdaBatchAktif ? Pesanan::STATUS_DIPROSES : Pesanan::STATUS_ANTRE;
                }
            }

            $pesanan->forceFill(['status' => $statusPesananBaru])->save();

            AuditService::catat(
                'antrean.selesai',
                $terkunci,
                ['status' => PengerjaanPesanan::STATUS_DIKERJAKAN],
                [
                    'status' => PengerjaanPesanan::STATUS_SELESAI,
                    'durasi_detik' => $durasi,
                    'is_outlier' => $outlier,
                    'pesanan_id' => $pesanan->id,
                ],
                $barista->id
            );

            return $terkunci->refresh();
        });
    }

    private function klaimDalamTransaksi(Karyawan $barista): PengerjaanPesanan
    {
        // Kunci baris barista: dua klaim serentak dari orang yang sama (klik ganda, dua tab) berurutan,
        // dan pemeriksaan "sudah punya pekerjaan aktif" di bawah tidak bisa saling menyalip.
        $b = Karyawan::query()
            ->with('jabatan')
            ->whereKey($barista->getKey())
            ->lockForUpdate()
            ->first();

        if ($b === null) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Karyawan tidak ditemukan atau tidak aktif.'
            );
        }

        // Diulang setelah baris dikunci: keadaan bisa berubah sejak pemeriksaan pertama.
        $this->wajibBolehKlaim($b);

        $sudahAktif = PengerjaanPesanan::query()->where('barista_id', $b->id)->aktif()->exists();

        if ($sudahAktif) {
            throw new AturanBisnisException(
                AturanBisnisException::SUDAH_ADA_PEKERJAAN_AKTIF,
                'Anda masih mengerjakan pesanan lain. Selesaikan atau lepas dulu.'
            );
        }

        $kandidat = Pesanan::query()
            ->where(function ($q): void {
                $q->where('status', Pesanan::STATUS_ANTRE)
                    ->orWhere(function ($m): void {
                        $m->where('status', Pesanan::STATUS_DIPROSES)
                            ->where('total_batch', '>', 1);
                    });
            })
            ->where(function ($q): void {
                $q->whereHas('detail.menu', fn ($m) => $m->withTrashed()->where('stasiun', Menu::STASIUN_BAR))
                    ->orWhereDoesntHave('detail');
            })
            ->orderBy('dikonfirmasi_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $pesanan = null;
        $batchKe = null;

        foreach ($kandidat as $k) {
            $batchBerikut = $this->batchTersedia($k);
            if ($batchBerikut !== null) {
                $pesanan = $k;
                $batchKe = $batchBerikut;
                break;
            }
        }

        if ($pesanan === null || $batchKe === null) {
            throw new AturanBisnisException(AturanBisnisException::ANTREAN_KOSONG, 'Tidak ada pesanan dalam antrean.');
        }

        // Bila pesanan ini pernah selesai, ia kembali ke antrean sebagai remake.
        $asalRemake = $this->pengerjaanAsalRemake($pesanan);
        $jumlahItemBatch = $asalRemake !== null
            ? null
            : $pesanan->jumlahItemUntukBatch($batchKe);

        $pengerjaan = new PengerjaanPesanan();
        $pengerjaan->forceFill([
            'pesanan_id' => $pesanan->id,
            'batch_ke' => $batchKe,
            'jumlah_item_batch' => $jumlahItemBatch,
            'barista_id' => $b->id,
            'waktu_mulai' => now(),
            'status' => PengerjaanPesanan::STATUS_DIKERJAKAN,
            'remake_dari_id' => $asalRemake?->id,
            'alasan_remake' => $asalRemake !== null ? $pesanan->remake_alasan : null,
        ])->save();

        $pesanan->forceFill(['status' => Pesanan::STATUS_DIPROSES])->save();

        AuditService::catat(
            'antrean.klaim',
            $pengerjaan,
            null,
            [
                'pesanan_id' => $pesanan->id,
                'pesanan_kode' => $pesanan->kode,
                'batch_ke' => $batchKe,
                'total_batch' => max(1, (int) ($pesanan->total_batch ?? 1)),
                'jumlah_item_batch' => $jumlahItemBatch,
                'waktu_mulai' => $pengerjaan->waktu_mulai->toDateTimeString(),
                'remake_dari_id' => $asalRemake?->id,
            ],
            $b->id
        );

        return $pengerjaan->refresh();
    }

    /**
     * Mengembalikan nomor batch (1..total_batch) terkecil yang belum dikerjakan/diselesaikan
     * untuk pesanan ini, atau null bila seluruh batch sudah diklaim/selesai.
     */
    public function batchTersedia(Pesanan $pesanan): ?int
    {
        if ($pesanan->remake_at !== null) {
            if ($pesanan->status !== Pesanan::STATUS_ANTRE) {
                return null;
            }

            $adaAktif = PengerjaanPesanan::query()
                ->where('pesanan_id', $pesanan->id)
                ->aktif()
                ->exists();

            return $adaAktif ? null : 1;
        }

        $totalBatch = max(1, (int) ($pesanan->total_batch ?? 1));

        $batchTerpakai = PengerjaanPesanan::query()
            ->where('pesanan_id', $pesanan->id)
            ->whereIn('status', [PengerjaanPesanan::STATUS_DIKERJAKAN, PengerjaanPesanan::STATUS_SELESAI])
            ->pluck('batch_ke')
            ->map(fn ($v) => (int) $v)
            ->all();

        for ($ke = 1; $ke <= $totalBatch; $ke++) {
            if (! in_array($ke, $batchTerpakai, true)) {
                return $ke;
            }
        }

        return null;
    }

    /**
     * Pesanan yang kembali ke antrean setelah pernah selesai adalah remake. Pengerjaan asalnya
     * adalah yang terakhir selesai (untuk remake kedua, itu pengerjaan remake pertama).
     */
    private function pengerjaanAsalRemake(Pesanan $pesanan): ?PengerjaanPesanan
    {
        return PengerjaanPesanan::query()
            ->where('pesanan_id', $pesanan->id)
            ->where('status', PengerjaanPesanan::STATUS_SELESAI)
            ->orderByDesc('waktu_selesai')
            ->orderByDesc('id')
            ->first();
    }

    private function wajibBolehKlaim(Karyawan $barista): void
    {
        if (! $barista->is_active) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Karyawan tidak ditemukan atau tidak aktif.'
            );
        }

        if (! $barista->bisaAksesBar()) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya barista yang boleh mengambil pesanan.'
            );
        }

        if (! Absensi::terbuka()->where('karyawan_id', $barista->id)->exists()) {
            throw new AturanBisnisException(
                AturanBisnisException::BELUM_ABSEN_MASUK,
                'Absen masuk dulu sebelum mengambil pesanan.'
            );
        }
    }

    /**
     * @return array{0: Pesanan, 1: PengerjaanPesanan}
     */
    private function kunciPengerjaan(PengerjaanPesanan $pengerjaan): array
    {
        $pesanan = Pesanan::query()->whereKey($pengerjaan->pesanan_id)->lockForUpdate()->firstOrFail();
        $terkunci = PengerjaanPesanan::query()->whereKey($pengerjaan->getKey())->lockForUpdate()->firstOrFail();

        return [$pesanan, $terkunci];
    }

    private function wajibSedangDikerjakan(Pesanan $pesanan, PengerjaanPesanan $pengerjaan): void
    {
        if ($pengerjaan->status !== PengerjaanPesanan::STATUS_DIKERJAKAN) {
            throw new AturanBisnisException(
                AturanBisnisException::STATUS_TIDAK_VALID,
                "Pengerjaan berstatus [{$pengerjaan->status}] dan tidak bisa diubah lagi.",
                ['status' => $pengerjaan->status]
            );
        }

        if ($pesanan->status !== Pesanan::STATUS_DIPROSES) {
            throw new AturanBisnisException(
                AturanBisnisException::STATUS_TIDAK_VALID,
                "Pesanan berstatus [{$pesanan->status}], bukan sedang diproses.",
                ['status' => $pesanan->status]
            );
        }
    }

    /**
     * @return array{0: bool, 1: ?string}
     */
    private function nilaiOutlier(int $durasi): array
    {
        $min = (int) config('koat.antrean.durasi_min_detik');
        $maks = (int) config('koat.antrean.durasi_maks_detik');

        if ($durasi < $min) {
            return [true, "Terlalu cepat: {$durasi} detik (batas minimum {$min})."];
        }

        if ($durasi > $maks) {
            return [true, "Terlalu lama: {$durasi} detik (batas maksimum {$maks})."];
        }

        return [false, null];
    }
}