<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\CatatanKejadian;
use App\Models\DetailPenilaian;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Kriteria;
use App\Models\Penilaian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan kejadian perilaku dan penulisan kriteria manual C5 (Kualitas Kerja) serta C6 (Kerja Sama Tim)
 * ke detail_penilaian.
 *
 * Sesuai RENCANA_LANJUTAN T1 & AGENTS.md:
 * - Penulisan C5 dan C6 ke detail_penilaian dilakukan service ini (BUKAN MetrikService).
 * - Hanya boleh dilakukan oleh manajer aktif untuk penilaian yang masih berstatus draft.
 * - C5 adalah skor 1 sampai 5 dari manajer dengan catatan wajib.
 * - C6 = 0,5 x skor sejawat + 0,5 x skor catatan manajer (F-20, F-41). Bila penilai sejawat kurang dari
 *   min_penilai, perilaku mengikuti config koat.sejawat.fallback_c6 (F-40): pada 'manajer_saja', nilai_mentah C6
 *   diambil dari skor manajer saja dengan keterangan "Tanpa penilaian rekan (penilai: N, minimal M).";
 *   pada 'kosong', nilai_mentah C6 menjadi NULL.
 */
class KriteriaManualService
{
    private const MIN_PANJANG_CATATAN = 5;

    public function __construct(private readonly PenilaianSejawatService $sejawat)
    {
    }

    /**
     * Mencatat kejadian perilaku (positif/negatif/netral) dengan skor 1-5 oleh manajer atau admin.
     */
    public function catatKejadian(
        Karyawan $pencatat,
        Karyawan $karyawan,
        string $tipe,
        int $skor,
        string $deskripsi,
        Carbon $tanggal,
    ): CatatanKejadian {
        if (! $pencatat->is_active || ! $pencatat->punyaPeran(Jabatan::KODE_MANAJER, Jabatan::KODE_ADMIN)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya manajer atau admin yang boleh mencatat kejadian perilaku.'
            );
        }

        if (! $karyawan->is_active || ! $karyawan->punyaPeran(Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR, Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Catatan kejadian hanya untuk staf operasional aktif.'
            );
        }

        if ($pencatat->id === $karyawan->id) {
            throw new AturanBisnisException(
                AturanBisnisException::PERSETUJUAN_DIRI_SENDIRI,
                'Tidak boleh mencatat kejadian untuk diri sendiri.'
            );
        }

        $tipeValid = [CatatanKejadian::TIPE_POSITIF, CatatanKejadian::TIPE_NEGATIF, CatatanKejadian::TIPE_NETRAL];
        if (! in_array($tipe, $tipeValid, true)) {
            throw new AturanBisnisException(
                AturanBisnisException::KATEGORI_TIDAK_VALID,
                'Tipe kejadian harus positif, negatif, atau netral.'
            );
        }

        if ($skor < 1 || $skor > 5) {
            throw new AturanBisnisException(
                AturanBisnisException::SKOR_TIDAK_VALID,
                'Skor catatan kejadian harus antara 1 sampai 5.'
            );
        }

        $deskripsi = $this->validasiCatatan($deskripsi);

        return DB::transaction(function () use ($pencatat, $karyawan, $tipe, $skor, $deskripsi, $tanggal): CatatanKejadian {
            $kejadian = CatatanKejadian::create([
                'karyawan_id' => $karyawan->id,
                'pencatat_id' => $pencatat->id,
                'tipe' => $tipe,
                'skor' => $skor,
                'deskripsi' => $deskripsi,
                'tanggal_kejadian' => $tanggal->toDateString(),
            ]);

            AuditService::catat(
                'kejadian.catat',
                $kejadian,
                null,
                [
                    'karyawan_id' => $karyawan->id,
                    'tipe' => $tipe,
                    'skor' => $skor,
                    'tanggal_kejadian' => $tanggal->toDateString(),
                ],
                $pencatat->id
            );

            return $kejadian;
        });
    }

    /**
     * Mengisi kriteria manual C5 (Kualitas Kerja, skala 1-5) pada penilaian draft.
     */
    public function isiC5Kualitas(Karyawan $manajer, Penilaian $penilaian, int|float $skor, string $catatan): DetailPenilaian
    {
        $this->wajibManajerAktif($manajer);
        $skorAngka = $this->validasiSkorSatuSampaiLima($skor);
        $catatan = $this->validasiCatatan($catatan);

        return DB::transaction(function () use ($manajer, $penilaian, $skorAngka, $catatan): DetailPenilaian {
            $terkunci = $this->kunciPenilaianDraft($penilaian);
            $kriteria = $this->ambilKriteriaManual($terkunci->jabatan_id, 'C5');

            $detail = DetailPenilaian::query()->updateOrCreate(
                ['penilaian_id' => $terkunci->id, 'kriteria_id' => $kriteria->id],
                [
                    'nilai_mentah' => $skorAngka,
                    'nilai_normalisasi' => null,
                    'jumlah_sampel' => null,
                    'keterangan' => "Skor kualitas dari manajer: {$skorAngka}/5. Catatan: {$catatan}",
                ]
            );

            AuditService::catat(
                'penilaian.manual_c5',
                $terkunci,
                null,
                [
                    'karyawan_id' => $terkunci->karyawan_id,
                    'kriteria' => 'C5',
                    'nilai_mentah' => $skorAngka,
                    'catatan' => $catatan,
                ],
                $manajer->id
            );

            return $detail;
        });
    }

    /**
     * Mengisi kriteria manual C6 (Kerja Sama Tim = 0,5 x sejawat + 0,5 x catatan manajer) pada penilaian draft.
     */
    public function isiC6KerjaSama(Karyawan $manajer, Penilaian $penilaian, int|float $skorManajer, string $catatanManajer): DetailPenilaian
    {
        $this->wajibManajerAktif($manajer);
        $skorManajerAngka = $this->validasiSkorSatuSampaiLima($skorManajer);
        $catatanManajer = $this->validasiCatatan($catatanManajer);

        return DB::transaction(function () use ($manajer, $penilaian, $skorManajerAngka, $catatanManajer): DetailPenilaian {
            $terkunci = $this->kunciPenilaianDraft($penilaian);
            $kriteria = $this->ambilKriteriaManual($terkunci->jabatan_id, 'C6');

            $agregatSejawat = $this->sejawat->agregatUntukPeriode($terkunci->karyawan_id, $terkunci->periode);
            $skorSejawat = $agregatSejawat['nilai'];
            $jumlahPenilai = (int) $agregatSejawat['jumlah_penilai'];
            $minPenilai = max(1, (int) config('koat.sejawat.min_penilai', 2));
            $fallbackC6 = (string) config('koat.sejawat.fallback_c6', 'manajer_saja');

            $bobotSejawat = (float) config('koat.sejawat.bobot_sejawat_c6', 0.5);
            $bobotManajer = (float) config('koat.sejawat.bobot_manajer_c6', 0.5);

            if ($skorSejawat === null) {
                if ($fallbackC6 === 'manajer_saja') {
                    $nilaiGabungan = $skorManajerAngka;
                    $keterangan = "Tanpa penilaian rekan (penilai: {$jumlahPenilai}, minimal {$minPenilai}). "
                        ."Skor catatan manajer {$skorManajerAngka}/5 ({$catatanManajer}).";
                } else {
                    $nilaiGabungan = null;
                    $keterangan = "Data penilai sejawat belum cukup ({$jumlahPenilai} penilai); "
                        ."skor catatan manajer {$skorManajerAngka}/5 ({$catatanManajer}).";
                }
            } else {
                $nilaiGabungan = round(($bobotSejawat * $skorSejawat) + ($bobotManajer * $skorManajerAngka), 4);
                $keterangan = "Gabungan 50:50 = {$nilaiGabungan} (sejawat {$skorSejawat} dari {$jumlahPenilai} penilai; "
                    ."manajer {$skorManajerAngka}/5: {$catatanManajer}).";
            }

            $detail = DetailPenilaian::query()->updateOrCreate(
                ['penilaian_id' => $terkunci->id, 'kriteria_id' => $kriteria->id],
                [
                    'nilai_mentah' => $nilaiGabungan,
                    'nilai_normalisasi' => null,
                    'jumlah_sampel' => $agregatSejawat['jumlah_penilai'],
                    'keterangan' => $keterangan,
                ]
            );

            AuditService::catat(
                'penilaian.manual_c6',
                $terkunci,
                null,
                [
                    'karyawan_id' => $terkunci->karyawan_id,
                    'kriteria' => 'C6',
                    'skor_sejawat' => $skorSejawat,
                    'jumlah_penilai_sejawat' => $agregatSejawat['jumlah_penilai'],
                    'skor_manajer' => $skorManajerAngka,
                    'nilai_mentah' => $nilaiGabungan,
                ],
                $manajer->id
            );

            return $detail;
        });
    }

    private function wajibManajerAktif(Karyawan $manajer): void
    {
        if (! $manajer->is_active || ! $manajer->punyaPeran(Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya manajer yang boleh mengisi nilai kriteria manual.'
            );
        }
    }

    private function validasiSkorSatuSampaiLima(int|float $skor): float
    {
        if ($skor < 1 || $skor > 5) {
            throw new AturanBisnisException(
                AturanBisnisException::SKOR_TIDAK_VALID,
                'Skor kriteria manual harus bernilai antara 1 sampai 5.'
            );
        }

        return round((float) $skor, 4);
    }

    private function validasiCatatan(string $catatan): string
    {
        $catatan = trim($catatan);

        if (mb_strlen($catatan) < self::MIN_PANJANG_CATATAN) {
            throw new AturanBisnisException(
                AturanBisnisException::ALASAN_WAJIB,
                'Catatan penilaian wajib diisi (minimal '.self::MIN_PANJANG_CATATAN.' karakter).'
            );
        }

        return $catatan;
    }

    private function kunciPenilaianDraft(Penilaian $penilaian): Penilaian
    {
        $terkunci = Penilaian::query()
            ->with('periode')
            ->whereKey($penilaian->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ($terkunci->status !== Penilaian::STATUS_DRAFT) {
            throw new AturanBisnisException(
                AturanBisnisException::STATUS_TIDAK_VALID,
                "Penilaian berstatus [{$terkunci->status}]; kriteria manual hanya bisa diisi saat status draft."
            );
        }

        return $terkunci;
    }

    private function ambilKriteriaManual(int $jabatanId, string $kode): Kriteria
    {
        return Kriteria::query()
            ->untukJabatan($jabatanId)
            ->aktif()
            ->where('kode', $kode)
            ->where('sumber', Kriteria::SUMBER_MANUAL)
            ->firstOrFail();
    }
}
