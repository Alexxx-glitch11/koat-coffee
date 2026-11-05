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
 * Aturan inti (F-20, F-21, F-22, F-23, A-10):
 * - Tidak boleh menilai diri sendiri.
 * - Rentang tanggal putaran dihitung di server dari PeriodePenilaian (A-10): putaran 1 = 14 hari
 *   pertama periode (dipotong ke tanggal_selesai), putaran 2 = hari sisanya sampai tanggal_selesai.
 * - Penilai dan dinilai wajib berbagi minimal koat.sejawat.min_hari_shift_bersama (5) hari shift yang sama
 *   dalam rentang putaran dari server (keduanya berstatus 'hadir' pada tanggal dan shift_id yang sama).
 * - Skor tiap butir pertanyaan bulat 1 sampai 5 (F-23 SEMENTARA); rata-rata disimpan di skor_rata.
 * - Tanpa komentar bebas demi menjaga anonimitas di tim kecil.
 * - Agregat periode: rata-rata per penilai unik, minimal min_penilai (2, F-21) agar dipakai; bila >= 5 penilai,
 *   1 nilai tertinggi dan 1 nilai terendah dibuang (trimmed mean).
 * - Kepada karyawan yang dinilai, rata-rata hanya ditampilkan bila penilai >= min_penilai_tampil (3, F-22 SEMENTARA);
 *   kepada manajer ditampilkan angka beserta jumlah penilai dan label "anonimitas terbatas" bila < min_penilai_tampil.
 */
class PenilaianSejawatService
{
    /**
     * Menghitung rentang tanggal [dari, sampai] untuk satu putaran dari PeriodePenilaian di server (A-10).
     * Putaran 1 = 14 hari pertama periode (dipotong ke tanggal_selesai); putaran 2 = sisanya sampai tanggal_selesai.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function rentangPutaran(PeriodePenilaian $periode, int $putaranKe): array
    {
        if (! in_array($putaranKe, [1, 2], true)) {
            throw new AturanBisnisException(
                AturanBisnisException::PUTARAN_TIDAK_VALID,
                'Nomor putaran penilaian sejawat hanya boleh 1 atau 2.'
            );
        }

        $mulaiPeriode = Carbon::parse($periode->tanggal_mulai)->startOfDay();
        $selesaiPeriode = Carbon::parse($periode->tanggal_selesai)->startOfDay();

        if ($putaranKe === 1) {
            $dari = $mulaiPeriode->copy();
            $akhir14Hari = $mulaiPeriode->copy()->addDays(13);
            $sampai = $akhir14Hari->greaterThan($selesaiPeriode) ? $selesaiPeriode->copy() : $akhir14Hari;

            return [$dari, $sampai];
        }

        $dari = $mulaiPeriode->copy()->addDays(14);
        $sampai = $selesaiPeriode->copy();

        if ($dari->greaterThan($sampai)) {
            throw new AturanBisnisException(
                AturanBisnisException::PUTARAN_TIDAK_VALID,
                'Periode penilaian ini tidak memiliki rentang hari untuk putaran ke-2.'
            );
        }

        return [$dari, $sampai];
    }

    /**
     * Menentukan nomor putaran terakhir (1 atau 2) yang sudah dimulai pada hari ini untuk pilihan bawaan UI.
     */
    public function putaranTerakhirDimulai(PeriodePenilaian $periode): int
    {
        $mulai2 = Carbon::parse($periode->tanggal_mulai)->startOfDay()->addDays(14);
        $selesai = Carbon::parse($periode->tanggal_selesai)->startOfDay();

        if ($mulai2->lessThanOrEqualTo($selesai) && now()->startOfDay()->greaterThanOrEqualTo($mulai2)) {
            return 2;
        }

        return 1;
    }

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
     * Mengirim penilaian sejawat untuk satu putaran. Rentang tanggal putaran ditetapkan di server
     * dari PeriodePenilaian (R13A-3, A-10).
     *
     * @param  array<string, int|string>  $skorPertanyaan  kode pertanyaan => skor bulat 1..5
     */
    public function kirim(
        Karyawan $penilai,
        Karyawan $dinilai,
        PeriodePenilaian $periode,
        int $putaranKe,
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

        if (in_array($periode->status, [PeriodePenilaian::STATUS_SELESAI, 'final'], true)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERIODE_TERTUTUP,
                'Periode penilaian sudah ditutup/final dan tidak lagi menerima penilaian sejawat.'
            );
        }

        [$dariPutaran, $sampaiPutaran] = $this->rentangPutaran($periode, $putaranKe);

        if (now()->startOfDay()->lessThan($dariPutaran->copy()->startOfDay())) {
            throw new AturanBisnisException(
                AturanBisnisException::PUTARAN_BELUM_DIMULAI,
                "Putaran ke-{$putaranKe} belum dimulai (mulai {$dariPutaran->toDateString()})."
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

                $periodeSegar = PeriodePenilaian::query()->whereKey($periode->getKey())->first();
                if ($periodeSegar === null || in_array($periodeSegar->status, [PeriodePenilaian::STATUS_SELESAI, 'final'], true)) {
                    throw new AturanBisnisException(
                        AturanBisnisException::PERIODE_TERTUTUP,
                        'Periode penilaian sudah ditutup/final dan tidak lagi menerima penilaian sejawat.'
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
     * @return array{nilai: ?float, jumlah_penilai: int, dibuang_ekstrem: bool, anonimitas_terbatas: bool, keterangan: string}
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
        $minPenilai = max(1, (int) config('koat.sejawat.min_penilai', 2));
        $minPenilaiTampil = max(1, (int) config('koat.sejawat.min_penilai_tampil', 3));
        $batasBuang = max(3, (int) config('koat.sejawat.batas_penilai_buang_ekstrem', 5));

        if ($jumlahPenilai < $minPenilai) {
            return [
                'nilai' => null,
                'jumlah_penilai' => $jumlahPenilai,
                'dibuang_ekstrem' => false,
                'anonimitas_terbatas' => false,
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
        $anonimitasTerbatas = $jumlahPenilai < $minPenilaiTampil;
        $infoBuang = $dibuang
            ? '1 skor tertinggi dan 1 skor terendah dibuang'
            : 'tanpa pembuangan skor ekstrem';
        $labelAnonim = $anonimitasTerbatas ? '; anonimitas terbatas' : '';

        return [
            'nilai' => $rata,
            'jumlah_penilai' => $jumlahPenilai,
            'dibuang_ekstrem' => $dibuang,
            'anonimitas_terbatas' => $anonimitasTerbatas,
            'keterangan' => "Rata-rata sejawat {$rata} dari {$jumlahPenilai} penilai ({$infoBuang}{$labelAnonim}).",
        ];
    }

    /**
     * Perlindungan tampilan penilaian sejawat (F-21, F-22 SEMENTARA):
     * - Kepada karyawan yang dinilai: rata-rata rekan ditampilkan hanya bila jumlah penilai >= min_penilai_tampil;
     *   selain itu dikembalikan teks "Penilaian rekan belum cukup untuk ditampilkan" tanpa angka.
     * - Kepada manajer: angka beserta jumlah penilai; bila penilai < min_penilai_tampil diberi label "anonimitas terbatas".
     *
     * @return array{nilai: ?float, jumlah_penilai: ?int, anonimitas_terbatas: bool, keterangan: string}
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
        $minPenilaiTampil = max(1, (int) config('koat.sejawat.min_penilai_tampil', 3));

        if (! $manajer) {
            if ($agregat['nilai'] === null || $agregat['jumlah_penilai'] < $minPenilaiTampil) {
                return [
                    'nilai' => null,
                    'jumlah_penilai' => null,
                    'anonimitas_terbatas' => false,
                    'keterangan' => 'Penilaian rekan belum cukup untuk ditampilkan',
                ];
            }

            return [
                'nilai' => $agregat['nilai'],
                'jumlah_penilai' => $agregat['jumlah_penilai'],
                'anonimitas_terbatas' => false,
                'keterangan' => $agregat['keterangan'],
            ];
        }

        return [
            'nilai' => $agregat['nilai'],
            'jumlah_penilai' => $agregat['jumlah_penilai'],
            'anonimitas_terbatas' => $agregat['anonimitas_terbatas'],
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
