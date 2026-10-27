<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PenilaianSejawat;
use App\Models\PeriodePenilaian;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Penilaian sejawat (peer review) per putaran 2 mingguan untuk komponen C6 (Kerja Sama Tim).
 *
 * Aturan inti (RENCANA_LANJUTAN bagian 2 & T1):
 * - Tidak boleh menilai diri sendiri.
 * - Penilai dan dinilai wajib berbagi minimal koat.sejawat.min_hari_shift_bersama (5) hari shift yang sama
 *   dalam rentang putaran (ASUMSI: keduanya berstatus 'hadir' pada tanggal dan shift_id yang sama).
 * - Skor tiap butir pertanyaan bulat 1 sampai 5; rata-rata antar pertanyaan disimpan di skor_rata.
 * - Tanpa komentar bebas demi menjaga anonimitas di tim kecil (D11).
 * - Agregat periode: rata-rata per penilai unik, minimal 3 penilai agar dipakai; bila >= 5 penilai,
 *   1 nilai tertinggi dan 1 nilai terendah dibuang (trimmed mean).
 * - Karyawan hanya boleh melihat rata-rata miliknya sendiri dan hanya bila penilai >= 3; admin bisa mengaudit.
 */
class PenilaianSejawatService
{
    /**
     * Menghitung berapa hari dalam rentang [$dari, $sampai] kedua karyawan sama-sama berstatus HADIR
     * pada tanggal dan shift_id yang sama (definisi ASUMSI pada T1).
     */
    public function hitungHariShiftBersama(int $penilaiId, int $dinilaiId, Carbon $dari, Carbon $sampai): int
    {
        if ($penilaiId === $dinilaiId) {
            return 0;
        }

        $tanggalDari = $dari->toDateString();
        $tanggalSampai = $sampai->toDateString();

        return (int) DB::table('jadwal_kerja as j1')
            ->join('jadwal_kerja as j2', function ($join) {
                $join->on('j1.tanggal', '=', 'j2.tanggal')
                    ->on('j1.shift_id', '=', 'j2.shift_id');
            })
            ->where('j1.karyawan_id', $penilaiId)
            ->where('j2.karyawan_id', $dinilaiId)
            ->where('j1.status', JadwalKerja::STATUS_HADIR)
            ->where('j2.status', JadwalKerja::STATUS_HADIR)
            ->whereBetween('j1.tanggal', [$tanggalDari, $tanggalSampai])
            ->count(DB::raw('DISTINCT j1.tanggal'));
    }

    /**
     * Mengirim penilaian sejawat untuk satu putaran.
     *
     * @param  array<string, int|string>  $skorPertanyaan  kode pertanyaan => skor bulat 1..5
     */
    public function kirim(
        Karyawan $penilai,
        Karyawan $dinilai,
        PeriodePenilaian $periode,
        int $putaranKe,
        Carbon $dariPutaran,
        Carbon $sampaiPutaran,
        array $skorPertanyaan,
    ): PenilaianSejawat {
        if (! $penilai->is_active || ! $dinilai->is_active) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Penilai dan rekan yang dinilai harus berstatus aktif.'
            );
        }

        $peranStaf = [Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR, Jabatan::KODE_MANAJER];
        if (! $penilai->punyaPeran(...$peranStaf) || ! $dinilai->punyaPeran(...$peranStaf)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Penilaian sejawat hanya untuk staf operasional kafe.'
            );
        }

        if ($penilai->id === $dinilai->id) {
            throw new AturanBisnisException(
                AturanBisnisException::MENILAI_DIRI_SENDIRI,
                'Tidak boleh menilai diri sendiri.'
            );
        }

        if ($putaranKe < 1 || $putaranKe > 10 || $sampaiPutaran->lessThan($dariPutaran)) {
            throw new AturanBisnisException(
                AturanBisnisException::TANGGAL_TIDAK_VALID,
                'Nomor putaran atau rentang tanggal putaran tidak valid.'
            );
        }

        $skorBersih = $this->validasiSkorPertanyaan($skorPertanyaan);
        $skorRata = round(array_sum($skorBersih) / count($skorBersih), 4);
        $skorBulat = (int) round($skorRata);

        try {
            return DB::transaction(function () use (
                $penilai,
                $dinilai,
                $periode,
                $putaranKe,
                $dariPutaran,
                $sampaiPutaran,
                $skorBersih,
                $skorRata,
                $skorBulat,
            ): PenilaianSejawat {
                // Urutan kunci baris karyawan deterministik menurut id terkecil -> terbesar agar
                // dua penilaian silang (A menilai B bersamaan dengan B menilai A) tidak deadlock.
                $ids = [$penilai->id, $dinilai->id];
                sort($ids);
                $terkunci = Karyawan::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                $penilaiSegar = $terkunci->get($penilai->id);
                $dinilaiSegar = $terkunci->get($dinilai->id);

                if ($penilaiSegar === null || ! $penilaiSegar->is_active || $dinilaiSegar === null || ! $dinilaiSegar->is_active) {
                    throw new AturanBisnisException(
                        AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                        'Penilai atau rekan yang dinilai sudah tidak aktif.'
                    );
                }

                $minHari = max(1, (int) config('koat.sejawat.min_hari_shift_bersama', 5));
                $hariBersama = $this->hitungHariShiftBersama($penilai->id, $dinilai->id, $dariPutaran, $sampaiPutaran);

                if ($hariBersama < $minHari) {
                    throw new AturanBisnisException(
                        AturanBisnisException::SHIFT_BERSAMA_TIDAK_CUKUP,
                        "Syarat minimal berbagi {$minHari} hari shift yang sama belum terpenuhi (baru {$hariBersama} hari).",
                        ['hari_bersama' => $hariBersama, 'min_hari' => $minHari]
                    );
                }

                $sudahAda = PenilaianSejawat::query()
                    ->where('periode_penilaian_id', $periode->id)
                    ->where('putaran_ke', $putaranKe)
                    ->where('penilai_id', $penilai->id)
                    ->where('dinilai_id', $dinilai->id)
                    ->lockForUpdate()
                    ->exists();

                if ($sudahAda) {
                    throw new AturanBisnisException(
                        AturanBisnisException::PENILAIAN_SEJAWAT_SUDAH_ADA,
                        'Anda sudah mengirim penilaian sejawat untuk rekan ini pada putaran tersebut.'
                    );
                }

                // D11: komentar dikosongkan (null) supaya tidak ada teks bebas yang membocorkan identitas penilai.
                $catatan = PenilaianSejawat::create([
                    'periode_penilaian_id' => $periode->id,
                    'putaran_ke' => $putaranKe,
                    'tanggal_mulai_putaran' => $dariPutaran->toDateString(),
                    'tanggal_selesai_putaran' => $sampaiPutaran->toDateString(),
                    'penilai_id' => $penilai->id,
                    'dinilai_id' => $dinilai->id,
                    'skor' => $skorBulat,
                    'skor_pertanyaan' => $skorBersih,
                    'skor_rata' => $skorRata,
                    'komentar' => null,
                ]);

                AuditService::catat(
                    'sejawat.kirim',
                    $catatan,
                    null,
                    [
                        'periode_penilaian_id' => $periode->id,
                        'putaran_ke' => $putaranKe,
                        'dinilai_id' => $dinilai->id,
                        'hari_shift_bersama' => $hariBersama,
                        'skor_rata' => $skorRata,
                    ],
                    $penilai->id
                );

                return $catatan;
            });
        } catch (UniqueConstraintViolationException) {
            // Jaring pengaman indeks uq_sejawat_periode_putaran_penilai_dinilai.
            throw new AturanBisnisException(
                AturanBisnisException::PENILAIAN_SEJAWAT_SUDAH_ADA,
                'Penilaian sejawat ganda terdeteksi.'
            );
        }
    }

    /**
     * Menghitung skor sejawat agregat untuk satu karyawan pada satu periode penilaian.
     *
     * Bila seorang penilai menilai di lebih dari satu putaran pada periode yang sama, skornya
     * dirata-ratakan per penilai lebih dulu sehingga satu orang tetap dihitung satu penilai.
     *
     * @return array{nilai: ?float, jumlah_penilai: int, dibuang_ekstrem: bool, keterangan: string}
     */
    public function agregatUntukPeriode(int $dinilaiId, PeriodePenilaian $periode): array
    {
        $baris = PenilaianSejawat::query()
            ->where('periode_penilaian_id', $periode->id)
            ->where('dinilai_id', $dinilaiId)
            ->orderBy('id')
            ->get(['penilai_id', 'skor', 'skor_rata']);

        // Rata-rata per penilai unik:
        $skorPerPenilai = $baris
            ->groupBy('penilai_id')
            ->map(function (Collection $grup): float {
                $nilai = $grup->map(fn (PenilaianSejawat $b): float => $b->skor_rata !== null ? (float) $b->skor_rata : (float) $b->skor);

                return $nilai->avg();
            })
            ->values()
            ->all();

        $jumlahPenilai = count($skorPerPenilai);
        $minPenilai = max(1, (int) config('koat.sejawat.min_penilai', 3));
        $batasBuang = max(3, (int) config('koat.sejawat.batas_penilai_buang_ekstrem', 5));

        if ($jumlahPenilai < $minPenilai) {
            return [
                'nilai' => null,
                'jumlah_penilai' => $jumlahPenilai,
                'dibuang_ekstrem' => false,
                'keterangan' => "Penilai sejawat baru {$jumlahPenilai} orang (minimal {$minPenilai} penilai agar hasil dipakai).",
            ];
        }

        $dibuang = false;
        $dipakai = $skorPerPenilai;

        if ($jumlahPenilai >= $batasBuang) {
            sort($dipakai, SORT_NUMERIC);
            // Buang satu terendah dan satu tertinggi.
            array_shift($dipakai);
            array_pop($dipakai);
            $dibuang = true;
        }

        $rata = round(array_sum($dipakai) / count($dipakai), 4);
        $infoBuang = $dibuang
            ? '1 skor tertinggi dan 1 skor terendah dibuang'
            : 'tanpa pembuangan skor ekstrem';

        return [
            'nilai' => $rata,
            'jumlah_penilai' => $jumlahPenilai,
            'dibuang_ekstrem' => $dibuang,
            'keterangan' => "Rata-rata sejawat {$rata} dari {$jumlahPenilai} penilai ({$infoBuang}).",
        ];
    }

    /**
     * Anonimitas D11: karyawan hanya boleh melihat ringkasan dirinya sendiri (atau dilihat manajer),
     * dan hanya berupa rata-rata agregat bila penilai >= 3, tanpa rincian siapa menilai berapa.
     *
     * @return array{nilai: ?float, jumlah_penilai: int, keterangan: string}
     */
    public function lihatUntukKaryawan(Karyawan $peminta, Karyawan $target, PeriodePenilaian $periode): array
    {
        if (! $peminta->is_active) {
            throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Akun tidak aktif.');
        }

        $diriSendiri = $peminta->id === $target->id;
        $manajer = $peminta->punyaPeran(Jabatan::KODE_MANAJER);

        if (! $diriSendiri && ! $manajer) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Anda hanya boleh melihat ringkasan penilaian sejawat milik Anda sendiri.'
            );
        }

        $agregat = $this->agregatUntukPeriode($target->id, $periode);

        return [
            'nilai' => $agregat['nilai'],
            'jumlah_penilai' => $agregat['jumlah_penilai'],
            'keterangan' => $agregat['keterangan'],
        ];
    }

    /**
     * Audit oleh admin (D11): hanya admin aktif yang berwenang melihat rincian siapa menilai siapa.
     *
     * @return Collection<int, PenilaianSejawat>
     */
    public function auditUntukAdmin(Karyawan $admin, PeriodePenilaian $periode): Collection
    {
        if (! $admin->is_active || ! $admin->punyaPeran(Jabatan::KODE_ADMIN)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya admin yang berwenang mengaudit rincian penilaian sejawat.'
            );
        }

        return PenilaianSejawat::with(['penilai', 'dinilai'])
            ->where('periode_penilaian_id', $periode->id)
            ->orderBy('putaran_ke')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, int|string>  $skorPertanyaan
     * @return array<string, int>
     */
    private function validasiSkorPertanyaan(array $skorPertanyaan): array
    {
        $daftarPertanyaan = (array) config('koat.sejawat.pertanyaan');
        $kunciWajib = array_keys($daftarPertanyaan);

        if ($kunciWajib === [] || count($skorPertanyaan) !== count($kunciWajib)) {
            throw new AturanBisnisException(
                AturanBisnisException::SKOR_TIDAK_VALID,
                'Semua butir pertanyaan penilaian sejawat wajib diisi.'
            );
        }

        $bersih = [];

        foreach ($kunciWajib as $kunci) {
            if (! array_key_exists($kunci, $skorPertanyaan)) {
                throw new AturanBisnisException(
                    AturanBisnisException::SKOR_TIDAK_VALID,
                    "Pertanyaan [{$kunci}] wajib diisi."
                );
            }

            $mentah = $skorPertanyaan[$kunci];
            if (is_string($mentah) && ctype_digit($mentah)) {
                $mentah = (int) $mentah;
            }

            if (! is_int($mentah) || $mentah < 1 || $mentah > 5) {
                throw new AturanBisnisException(
                    AturanBisnisException::SKOR_TIDAK_VALID,
                    'Skor setiap pertanyaan harus bilangan bulat 1 sampai 5.'
                );
            }

            $bersih[$kunci] = $mentah;
        }

        return $bersih;
    }
}
