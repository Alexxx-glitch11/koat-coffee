<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\DetailPesanan;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Menu;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Alur pesanan: buat (kasir) -> [konfirmasi untuk QR/online] -> antre; void dari status mana pun
 * sebelum selesai. Setiap perubahan status terjadi di dalam transaksi dengan baris pesanan
 * dikunci, dan status dibaca ULANG setelah dikunci.
 */
class PesananService
{
    private const MAKS_JUMLAH_PER_ITEM = 99;
    private const MAKS_CATATAN = 500;
    private const MAKS_NOMOR_MEJA = 65535;
    private const MIN_PANJANG_ALASAN_VOID = 5;

    /**
     * @param  array<int, array{menu_id: int|string, jumlah: int|string, catatan?: ?string}>  $items
     *         Harga di dalam $items diabaikan: selalu dihitung dari tabel menu.
     */
    public function buatDariKasir(Karyawan $kasir, array $items, ?int $nomorMeja = null, ?string $namaPembeli = null): Pesanan
    {
        $this->wajibPeran($kasir, [Jabatan::KODE_KASIR]);

        if ($nomorMeja !== null && ($nomorMeja < 1 || $nomorMeja > self::MAKS_NOMOR_MEJA)) {
            throw new AturanBisnisException(
                AturanBisnisException::NOMOR_MEJA_TIDAK_VALID,
                'Nomor meja tidak valid.'
            );
        }

        $namaPembeliBersih = $namaPembeli !== null ? trim($namaPembeli) : '';
        $namaPembeliFinal = $namaPembeliBersih !== '' ? mb_substr($namaPembeliBersih, 0, 100) : null;

        $baris = $this->validasiItems($items);
        $totalSen = array_sum(array_column($baris, 'subtotal_sen'));
        $totalItemBar = array_sum(array_map(
            fn (array $b): int => ($b['stasiun'] ?? Menu::STASIUN_BAR) === Menu::STASIUN_BAR ? (int) $b['jumlah'] : 0,
            $baris
        ));
        $maksPerBatch = max(1, (int) config('koat.antrean.maks_item_per_batch', 4));
        $totalBatch = $totalItemBar > 0 ? min(255, (int) ceil($totalItemBar / $maksPerBatch)) : 1;

        return DB::transaction(function () use ($kasir, $baris, $totalSen, $nomorMeja, $namaPembeliFinal, $totalBatch): Pesanan {
            $pesanan = new Pesanan();
            $pesanan->fill([
                'kode' => (string) Str::uuid(), // sementara; diganti setelah id diketahui
                'kasir_id' => $kasir->id,
                'sumber' => Pesanan::SUMBER_KASIR,
                'nomor_meja' => $nomorMeja,
                'nama_pembeli' => $namaPembeliFinal,
                'total' => $this->uang($totalSen),
            ]);
            $pesanan->forceFill([
                'total_batch' => $totalBatch,
                'status' => Pesanan::STATUS_ANTRE,
                'dikonfirmasi_at' => now(),
                'dikonfirmasi_oleh' => $kasir->id,
            ])->save();

            // Kode dari id: unik tanpa risiko balapan antar kasir.
            $pesanan->forceFill(['kode' => sprintf('PSN-%s-%05d', now()->format('ymd'), $pesanan->id)])->save();

            foreach ($baris as $b) {
                DetailPesanan::create([
                    'pesanan_id' => $pesanan->id,
                    'menu_id' => $b['menu_id'],
                    'jumlah' => $b['jumlah'],
                    'harga_satuan' => $this->uang($b['harga_sen']),
                    'subtotal' => $this->uang($b['subtotal_sen']),
                    'catatan' => $b['catatan'],
                ]);
            }

            AuditService::catat('pesanan.buat', $pesanan, null, [
                'kode' => $pesanan->kode,
                'total' => $this->uang($totalSen),
                'jumlah_baris' => count($baris),
            ], $kasir->id);

            return $pesanan->refresh();
        });
    }

    /**
     * Pesanan dari QR meja atau online menunggu konfirmasi kasir sebelum masuk antrean barista.
     */
    public function konfirmasi(Pesanan $pesanan, Karyawan $kasir): Pesanan
    {
        $this->wajibPeran($kasir, [Jabatan::KODE_KASIR]);

        return DB::transaction(function () use ($pesanan, $kasir): Pesanan {
            $terkunci = $this->kunciPesanan($pesanan);

            if ($terkunci->status !== Pesanan::STATUS_MENUNGGU_KONFIRMASI) {
                throw $this->statusTidakValid($terkunci->status, 'dikonfirmasi');
            }

            $terkunci->forceFill([
                'status' => Pesanan::STATUS_ANTRE,
                'dikonfirmasi_at' => now(),
                'dikonfirmasi_oleh' => $kasir->id,
            ])->save();

            AuditService::catat(
                'pesanan.konfirmasi',
                $terkunci,
                ['status' => Pesanan::STATUS_MENUNGGU_KONFIRMASI],
                ['status' => Pesanan::STATUS_ANTRE],
                $kasir->id
            );

            return $terkunci;
        });
    }

    /**
     * Void dari menunggu_konfirmasi, antre, atau diproses. Void saat diproses menutup pengerjaan
     * yang sedang aktif sebagai 'dilepas', supaya barista tidak terkunci pada pesanan yang batal.
     */
    public function void(Pesanan $pesanan, Karyawan $pelaku, string $alasan): Pesanan
    {
        $this->wajibPeran($pelaku, [Jabatan::KODE_KASIR, Jabatan::KODE_MANAJER, Jabatan::KODE_ADMIN]);

        $alasan = trim($alasan);

        if (mb_strlen($alasan) < self::MIN_PANJANG_ALASAN_VOID) {
            throw new AturanBisnisException(
                AturanBisnisException::ALASAN_WAJIB,
                'Alasan void wajib diisi (minimal '.self::MIN_PANJANG_ALASAN_VOID.' karakter).'
            );
        }

        return DB::transaction(function () use ($pesanan, $pelaku, $alasan): Pesanan {
            $terkunci = $this->kunciPesanan($pesanan);
            $statusAwal = $terkunci->status;

            $bolehVoid = [
                Pesanan::STATUS_MENUNGGU_KONFIRMASI,
                Pesanan::STATUS_ANTRE,
                Pesanan::STATUS_DIPROSES,
            ];

            if (! in_array($statusAwal, $bolehVoid, true)) {
                throw $this->statusTidakValid($statusAwal, 'di-void');
            }

            if ($statusAwal === Pesanan::STATUS_DIPROSES) {
                PengerjaanPesanan::query()
                    ->where('pesanan_id', $terkunci->id)
                    ->where('status', PengerjaanPesanan::STATUS_DIKERJAKAN)
                    ->update([
                        'status' => PengerjaanPesanan::STATUS_DILEPAS,
                        'waktu_selesai' => now(),
                    ]);
            }

            $terkunci->forceFill([
                'status' => Pesanan::STATUS_VOID,
                'void_at' => now(),
                'void_oleh' => $pelaku->id,
                'void_alasan' => $alasan,
            ])->save();

            AuditService::catat(
                'pesanan.void',
                $terkunci,
                ['status' => $statusAwal],
                ['status' => Pesanan::STATUS_VOID, 'alasan' => $alasan],
                $pelaku->id
            );

            return $terkunci;
        });
    }

    private function kunciPesanan(Pesanan $pesanan): Pesanan
    {
        return Pesanan::query()->whereKey($pesanan->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  string[]  $kodeJabatan
     */
    private function wajibPeran(Karyawan $pelaku, array $kodeJabatan): void
    {
        $lolos = $pelaku->is_active && (
            $pelaku->punyaPeran(...$kodeJabatan)
            || (in_array(Jabatan::KODE_KASIR, $kodeJabatan, true) && $pelaku->bisaAksesKasir())
        );

        if (! $lolos) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Karyawan ini tidak berhak melakukan tindakan tersebut.'
            );
        }
    }

    private function statusTidakValid(string $statusSekarang, string $tindakan): AturanBisnisException
    {
        return new AturanBisnisException(
            AturanBisnisException::STATUS_TIDAK_VALID,
            "Pesanan berstatus [{$statusSekarang}] dan tidak bisa {$tindakan}.",
            ['status' => $statusSekarang]
        );
    }

    /**
     * Memvalidasi seluruh item SEBELUM ada yang ditulis ke database, jadi pesanan yang gagal
     * tidak meninggalkan baris setengah jadi.
     *
     * @return array<int, array{menu_id: int, jumlah: int, catatan: ?string, harga_sen: int, subtotal_sen: int}>
     */
    private function validasiItems(array $items): array
    {
        if ($items === []) {
            throw new AturanBisnisException(AturanBisnisException::PESANAN_KOSONG, 'Pesanan tidak boleh kosong.');
        }

        $baris = [];

        foreach (array_values($items) as $item) {
            $item = (array) $item;

            $jumlah = $this->bulat($item['jumlah'] ?? null, 1, self::MAKS_JUMLAH_PER_ITEM);
            if ($jumlah === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::JUMLAH_TIDAK_VALID,
                    'Jumlah harus bilangan bulat 1 sampai '.self::MAKS_JUMLAH_PER_ITEM.'.'
                );
            }

            $menuId = $this->bulat($item['menu_id'] ?? null, 1, PHP_INT_MAX);
            if ($menuId === null) {
                throw new AturanBisnisException(AturanBisnisException::MENU_TIDAK_DITEMUKAN, 'Menu tidak ditemukan.');
            }

            $catatan = isset($item['catatan']) ? trim((string) $item['catatan']) : '';

            $baris[] = [
                'menu_id' => $menuId,
                'jumlah' => $jumlah,
                'catatan' => $catatan === '' ? null : mb_substr($catatan, 0, self::MAKS_CATATAN),
            ];
        }

        $menus = Menu::query()
            ->whereIn('id', array_values(array_unique(array_column($baris, 'menu_id'))))
            ->get()
            ->keyBy('id');

        foreach ($baris as $i => $b) {
            $menu = $menus->get($b['menu_id']);

            if ($menu === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::MENU_TIDAK_DITEMUKAN,
                    'Menu tidak ditemukan.',
                    ['menu_id' => $b['menu_id']]
                );
            }

            if (! $menu->tersedia) {
                throw new AturanBisnisException(
                    AturanBisnisException::MENU_TIDAK_TERSEDIA,
                    "Menu [{$menu->nama}] sedang tidak tersedia.",
                    ['menu_id' => $menu->id]
                );
            }

            // Harga selalu dari server. Dihitung dalam sen (bilangan bulat) karena bcmath belum aktif.
            $hargaSen = (int) round(((float) $menu->harga) * 100);

            $baris[$i]['harga_sen'] = $hargaSen;
            $baris[$i]['subtotal_sen'] = $hargaSen * $b['jumlah'];
            $baris[$i]['stasiun'] = $menu->stasiun ?? Menu::STASIUN_BAR;
        }

        return $baris;
    }

    /**
     * Hanya int, atau string yang seluruhnya digit. Desimal, boolean, null, dan angka negatif ditolak.
     */
    private function bulat(mixed $nilai, int $min, int $maks): ?int
    {
        if (is_string($nilai) && ctype_digit($nilai)) {
            $nilai = (int) $nilai;
        }

        if (! is_int($nilai) || $nilai < $min || $nilai > $maks) {
            return null;
        }

        return $nilai;
    }

    private function uang(int $sen): string
    {
        return number_format($sen / 100, 2, '.', '');
    }
}