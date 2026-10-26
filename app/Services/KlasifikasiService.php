<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pengategorian remake dan void oleh manajer atau admin saat tinjauan.
 *
 * Mengapa bukan pencatat yang memilih kategori: yang dikurangi skornya (barista asal untuk remake, kasir
 * untuk void) bisa memilih kategori yang menguntungkan dirinya. Maka kategori ditetapkan pihak ketiga,
 * dan tidak boleh ditetapkan untuk kejadian yang atribusinya adalah dirinya sendiri.
 *
 * Yang dihitung sebagai kesalahan hanya remake "salah_buat" dan void "salah_input". Kejadian yang belum
 * dikategorikan (NULL) tidak dihitung sampai ditinjau; remakeBelumDikategorikan dan voidBelumDikategorikan
 * memberi manajer daftar tinjauannya. Perhitungan di MetrikService wajib memeriksa daftar ini.
 *
 * Satu kejadian remake adalah satu baris pengerjaan yang remake_dari_id-nya terisi; yang dihitung adalah
 * barista pada pengerjaan asal. Mengubah kategori yang sudah ditetapkan wajib beralasan dan tercatat di audit.
 */
class KlasifikasiService
{
    public const REMAKE_SALAH_BUAT = 'salah_buat';
    public const REMAKE_PERMINTAAN_PELANGGAN = 'permintaan_pelanggan';
    public const REMAKE_BAHAN_BERMASALAH = 'bahan_bermasalah';

    public const VOID_SALAH_INPUT = 'salah_input';
    public const VOID_PELANGGAN_BATAL = 'pelanggan_batal';
    public const VOID_LAINNYA = 'lainnya';

    private const MIN_PANJANG_ALASAN = 5;

    public function kategorikanRemake(Karyawan $pelaku, PengerjaanPesanan $remake, string $kategori, ?string $alasanUbah = null): PengerjaanPesanan
    {
        $this->wajibBolehMengkategorikan($pelaku);
        $this->wajibKategoriValid(
            $kategori,
            [self::REMAKE_SALAH_BUAT, self::REMAKE_PERMINTAAN_PELANGGAN, self::REMAKE_BAHAN_BERMASALAH]
        );

        return DB::transaction(function () use ($pelaku, $remake, $kategori, $alasanUbah): PengerjaanPesanan {
            $terkunci = PengerjaanPesanan::query()->whereKey($remake->getKey())->lockForUpdate()->firstOrFail();

            if ($terkunci->remake_dari_id === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::STATUS_TIDAK_VALID,
                    'Baris pengerjaan ini bukan kejadian remake, jadi tidak bisa dikategorikan.'
                );
            }

            $asal = PengerjaanPesanan::query()->findOrFail($terkunci->remake_dari_id);

            if ($asal->barista_id === $pelaku->id) {
                throw new AturanBisnisException(
                    AturanBisnisException::PERSETUJUAN_DIRI_SENDIRI,
                    'Remake atas pekerjaan Anda sendiri tidak boleh Anda kategorikan.'
                );
            }

            $lama = $terkunci->kategori_remake;

            if ($lama === $kategori) {
                return $terkunci;
            }

            $alasanUbah = $this->alasanPerubahan($lama, $alasanUbah);

            $terkunci->forceFill(['kategori_remake' => $kategori])->save();

            $sesudah = [
                'kategori_remake' => $kategori,
                'pengerjaan_asal_id' => $asal->id,
                'barista_asal_id' => $asal->barista_id,
            ];

            if ($alasanUbah !== null) {
                $sesudah['alasan_ubah'] = $alasanUbah;
            }

            AuditService::catat('remake.kategori', $terkunci, ['kategori_remake' => $lama], $sesudah, $pelaku->id);

            return $terkunci;
        });
    }

    public function kategorikanVoid(Karyawan $pelaku, Pesanan $pesanan, string $kategori, ?string $alasanUbah = null): Pesanan
    {
        $this->wajibBolehMengkategorikan($pelaku);
        $this->wajibKategoriValid(
            $kategori,
            [self::VOID_SALAH_INPUT, self::VOID_PELANGGAN_BATAL, self::VOID_LAINNYA]
        );

        return DB::transaction(function () use ($pelaku, $pesanan, $kategori, $alasanUbah): Pesanan {
            $terkunci = Pesanan::query()->whereKey($pesanan->getKey())->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== Pesanan::STATUS_VOID) {
                throw new AturanBisnisException(
                    AturanBisnisException::STATUS_TIDAK_VALID,
                    "Pesanan berstatus [{$terkunci->status}]; hanya pesanan yang di-void yang bisa dikategorikan."
                );
            }

            if ($terkunci->void_oleh === $pelaku->id) {
                throw new AturanBisnisException(
                    AturanBisnisException::PERSETUJUAN_DIRI_SENDIRI,
                    'Void yang Anda lakukan sendiri tidak boleh Anda kategorikan.'
                );
            }

            $lama = $terkunci->void_kategori;

            if ($lama === $kategori) {
                return $terkunci;
            }

            $alasanUbah = $this->alasanPerubahan($lama, $alasanUbah);

            $terkunci->forceFill(['void_kategori' => $kategori])->save();

            $sesudah = [
                'void_kategori' => $kategori,
                'void_oleh' => $terkunci->void_oleh,
            ];

            if ($alasanUbah !== null) {
                $sesudah['alasan_ubah'] = $alasanUbah;
            }

            AuditService::catat('void.kategori', $terkunci, ['void_kategori' => $lama], $sesudah, $pelaku->id);

            return $terkunci;
        });
    }

    /**
     * Kejadian remake pada rentang tanggal (berdasarkan waktu mulai baris remake) yang belum dikategorikan.
     *
     * @return Collection<int, PengerjaanPesanan>
     */
    public function remakeBelumDikategorikan(Carbon $dari, Carbon $sampai): Collection
    {
        return PengerjaanPesanan::query()
            ->whereNotNull('remake_dari_id')
            ->whereNull('kategori_remake')
            ->whereBetween('waktu_mulai', [$dari->copy()->startOfDay(), $sampai->copy()->endOfDay()])
            ->orderBy('waktu_mulai')
            ->orderBy('id')
            ->get();
    }

    /**
     * Pesanan yang di-void pada rentang tanggal (berdasarkan void_at) yang belum dikategorikan.
     *
     * @return Collection<int, Pesanan>
     */
    public function voidBelumDikategorikan(Carbon $dari, Carbon $sampai): Collection
    {
        return Pesanan::query()
            ->where('status', Pesanan::STATUS_VOID)
            ->whereNull('void_kategori')
            ->whereBetween('void_at', [$dari->copy()->startOfDay(), $sampai->copy()->endOfDay()])
            ->orderBy('void_at')
            ->orderBy('id')
            ->get();
    }

    private function wajibBolehMengkategorikan(Karyawan $pelaku): void
    {
        if (! $pelaku->is_active) {
            throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Akun pelaku tidak aktif.');
        }

        if (! $pelaku->punyaPeran(Jabatan::KODE_ADMIN, Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya admin atau manajer yang boleh menetapkan kategori.'
            );
        }
    }

    /**
     * @param  array<int, string>  $valid
     */
    private function wajibKategoriValid(string $kategori, array $valid): void
    {
        if (! in_array($kategori, $valid, true)) {
            throw new AturanBisnisException(
                AturanBisnisException::KATEGORI_TIDAK_VALID,
                'Kategori harus salah satu dari: '.implode(', ', $valid).'.'
            );
        }
    }

    /**
     * Menetapkan kategori pertama kali tidak butuh alasan; mengubah kategori yang sudah ada wajib beralasan.
     */
    private function alasanPerubahan(?string $kategoriLama, ?string $alasanUbah): ?string
    {
        if ($kategoriLama === null) {
            return null;
        }

        $alasanUbah = $alasanUbah === null ? '' : trim($alasanUbah);

        if (mb_strlen($alasanUbah) < self::MIN_PANJANG_ALASAN) {
            throw new AturanBisnisException(
                AturanBisnisException::ALASAN_WAJIB,
                'Mengubah kategori yang sudah ditetapkan wajib beralasan (minimal '.self::MIN_PANJANG_ALASAN.' karakter).'
            );
        }

        return $alasanUbah;
    }
}