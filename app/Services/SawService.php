<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\DetailPenilaian;
use App\Models\HasilDss;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Kriteria;
use App\Models\Penilaian;
use App\Models\PeriodePenilaian;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Perhitungan Simple Additive Weighting (SAW) per (periode_penilaian, jabatan).
 *
 * Keputusan D1, D7, D10 & aturan T2 (docs/RENCANA_LANJUTAN.md):
 * - Mode resmi (MODE_PATOKAN / Opsi B): normalisasi linier terhadap patokan terbaik dan terburuk tetap
 *   di config/koat.php (dibatasi 0..1), sehingga bermakna walau kelompok hanya 1 orang (kasir) dan
 *   bisa dibandingkan antarbulan.
 * - Mode relatif (MODE_RELATIF / Opsi A): SAW klasik (x/maks untuk benefit, min/x untuk cost) dengan
 *   penanganan aman saat nilai cost = 0 agar tidak pernah membagi dengan nol. Disertakan juga di
 *   snapshot sebagai informasi urutan untuk kelompok >= 3 orang.
 * - Nilai mentah NULL ("data tidak cukup") TIDAK dihitung 0: karyawan dikecualikan dari peringkat dan
 *   alasannya dilaporkan.
 * - Skor sama berbagi angka peringkat yang sama.
 * - Memakai penilaian.jabatan_id (snapshot saat penilaian dibuat), bukan jabatan karyawan saat ini.
 * - Semua penulisan (detail_penilaian & hasil_dss) dalam satu transaksi DB.
 */
class SawService
{
    public const MODE_PATOKAN = 'patokan';
    public const MODE_RELATIF = 'relatif';

    private const TOLERANSI_BOBOT = 0.0001;
    private const EPSILON_SKOR_SERI = 0.000001;
    private const MIN_PANJANG_ALASAN = 5;

    public function __construct(private readonly MetrikService $metrik)
    {
    }

    /**
     * Menghitung SAW untuk satu periode dan satu jabatan, lalu menulis hasilnya ke detail_penilaian dan hasil_dss.
     *
     * @return array{
     *     hasil: Collection<int, HasilDss>,
     *     dikecualikan: array<int, array{karyawan_id: int, nama: string, alasan: array<int, string>}>,
     *     tampilkan_peringkat: bool
     * }
     */
    public function hitungJabatan(
        Karyawan $pelaku,
        PeriodePenilaian $periode,
        Jabatan $jabatan,
        ?string $alasanHitungUlang = null,
        string $mode = self::MODE_PATOKAN,
    ): array {
        $this->wajibManajerAktif($pelaku);

        if (! in_array($mode, [self::MODE_PATOKAN, self::MODE_RELATIF], true)) {
            throw new AturanBisnisException(
                AturanBisnisException::STATUS_TIDAK_VALID,
                "Mode normalisasi SAW [{$mode}] tidak dikenal."
            );
        }

        return DB::transaction(function () use ($pelaku, $periode, $jabatan, $alasanHitungUlang, $mode): array {
            $periodeTerkunci = PeriodePenilaian::query()->whereKey($periode->getKey())->lockForUpdate()->firstOrFail();

            $alasanBersih = $alasanHitungUlang === null ? '' : trim($alasanHitungUlang);
            if ($periodeTerkunci->status === PeriodePenilaian::STATUS_SELESAI) {
                if (mb_strlen($alasanBersih) < self::MIN_PANJANG_ALASAN) {
                    throw new AturanBisnisException(
                        AturanBisnisException::PERIODE_SUDAH_FINAL,
                        'Periode penilaian sudah selesai/final; hitung ulang wajib menyertakan alasan minimal '
                        .self::MIN_PANJANG_ALASAN.' karakter.'
                    );
                }
            }

            $kriteriaAktif = $this->ambilDanValidasiKriteria($jabatan);
            if ($mode === self::MODE_PATOKAN) {
                $this->validasiPatokanJabatan($jabatan->kode, $kriteriaAktif);
            }

            // Kunci semua penilaian untuk (periode, jabatan snapshot) ini.
            $daftarPenilaian = Penilaian::query()
                ->with(['karyawan', 'detail'])
                ->where('periode_penilaian_id', $periodeTerkunci->id)
                ->where('jabatan_id', $jabatan->id)
                ->orderBy('karyawan_id')
                ->lockForUpdate()
                ->get();

            $lolos = [];
            $dikecualikan = [];

            foreach ($daftarPenilaian as $penilaian) {
                $detailPerKriteria = $penilaian->detail->keyBy('kriteria_id');
                $alasanKosong = [];
                $nilaiMentahPerKode = [];
                $modelDetailPerKode = [];

                foreach ($kriteriaAktif as $k) {
                    /** @var ?DetailPenilaian $barisDetail */
                    $barisDetail = $detailPerKriteria->get($k->id);

                    if ($barisDetail === null) {
                        $alasanKosong[] = "{$k->kode} ({$k->nama}): belum dihitung atau belum diisi.";
                        continue;
                    }

                    if ($barisDetail->nilai_mentah === null) {
                        $ket = $barisDetail->keterangan ?: 'data tidak mencapai syarat minimum';
                        $alasanKosong[] = "{$k->kode} ({$k->nama}): nilai NULL ({$ket}).";
                        continue;
                    }

                    $nilaiMentahPerKode[$k->kode] = (float) $barisDetail->nilai_mentah;
                    $modelDetailPerKode[$k->kode] = $barisDetail;
                }

                if ($alasanKosong !== []) {
                    // Pastikan nilai_normalisasi dikosongkan bila karyawan dikecualikan.
                    DetailPenilaian::query()
                        ->where('penilaian_id', $penilaian->id)
                        ->update(['nilai_normalisasi' => null]);

                    $dikecualikan[] = [
                        'karyawan_id' => $penilaian->karyawan_id,
                        'nama' => $penilaian->karyawan?->nama ?? '#'.$penilaian->karyawan_id,
                        'alasan' => $alasanKosong,
                    ];
                    continue;
                }

                $lolos[$penilaian->karyawan_id] = [
                    'penilaian' => $penilaian,
                    'mentah' => $nilaiMentahPerKode,
                    'detail' => $modelDetailPerKode,
                ];
            }

            // Hapus hasil_dss lama pada (periode, jabatan) ini yang tidak lagi ada di $lolos.
            $queryHapus = HasilDss::query()
                ->where('periode_penilaian_id', $periodeTerkunci->id)
                ->where('jabatan_id', $jabatan->id);

            if ($lolos !== []) {
                $queryHapus->whereNotIn('karyawan_id', array_keys($lolos));
            }
            $queryHapus->delete();

            if ($lolos === []) {
                AuditService::catat(
                    'saw.hitung',
                    $periodeTerkunci,
                    null,
                    [
                        'jabatan_kode' => $jabatan->kode,
                        'mode' => $mode,
                        'jumlah_lolos' => 0,
                        'jumlah_dikecualikan' => count($dikecualikan),
                        'alasan_hitung_ulang' => $alasanBersih !== '' ? $alasanBersih : null,
                    ],
                    $pelaku->id
                );

                return [
                    'hasil' => collect(),
                    'dikecualikan' => $dikecualikan,
                    'tampilkan_peringkat' => false,
                ];
            }

            // Matriks mentah: [karyawan_id => [kode => float]]
            $matriksMentah = array_map(fn (array $item): array => $item['mentah'], $lolos);

            $normPatokan = $this->hitungNormalisasiPatokan($jabatan->kode, $kriteriaAktif, $matriksMentah);
            $normRelatif = $this->hitungNormalisasiRelatif($kriteriaAktif, $matriksMentah);

            $normDipakai = $mode === self::MODE_PATOKAN ? $normPatokan : $normRelatif;

            $snapshotBobot = [];
            foreach ($kriteriaAktif as $k) {
                $snapshotBobot[$k->kode] = round((float) $k->bobot, 4);
            }

            $barisSkor = [];
            foreach ($lolos as $karyawanId => $item) {
                $skor = 0.0;
                $snapshotNilai = [];

                foreach ($kriteriaAktif as $k) {
                    $kode = $k->kode;
                    $r = round($normDipakai[$karyawanId][$kode], 6);
                    $rRelatif = round($normRelatif[$karyawanId][$kode], 6);
                    $rPatokan = round($normPatokan[$karyawanId][$kode], 6);
                    $bobot = (float) $k->bobot;

                    $skor += $bobot * $r;

                    /** @var DetailPenilaian $modelDetail */
                    $modelDetail = $item['detail'][$kode];
                    $modelDetail->update(['nilai_normalisasi' => $r]);

                    $snapshotNilai[$kode] = [
                        'nama' => $k->nama,
                        'tipe' => $k->tipe,
                        'nilai_mentah' => round($item['mentah'][$kode], 4),
                        'nilai_normalisasi' => $r,
                        'normalisasi_patokan' => $rPatokan,
                        'normalisasi_relatif' => $rRelatif,
                        'terbobot' => round($bobot * $r, 6),
                    ];
                }

                $barisSkor[] = [
                    'karyawan_id' => $karyawanId,
                    'skor_akhir' => round($skor, 6),
                    'snapshot_nilai' => $snapshotNilai,
                ];
            }

            // Urutkan dari skor tertinggi; jika seri, urut karyawan_id naik agar deterministik.
            usort($barisSkor, function (array $a, array $b): int {
                if (abs($a['skor_akhir'] - $b['skor_akhir']) > self::EPSILON_SKOR_SERI) {
                    return $b['skor_akhir'] <=> $a['skor_akhir'];
                }

                return $a['karyawan_id'] <=> $b['karyawan_id'];
            });

            // Berikan peringkat: skor sama berbagi peringkat yang sama (competition ranking: 1, 1, 3).
            $hasilTersimpan = collect();
            $rankingSekarang = 1;

            foreach ($barisSkor as $idx => $b) {
                if ($idx > 0 && abs($barisSkor[$idx - 1]['skor_akhir'] - $b['skor_akhir']) > self::EPSILON_SKOR_SERI) {
                    $rankingSekarang = $idx + 1;
                }

                [$predikat, $rekomendasi] = $this->tentukanPredikatDanRekomendasi($b['skor_akhir']);

                $barisHasil = HasilDss::query()->updateOrCreate(
                    [
                        'periode_penilaian_id' => $periodeTerkunci->id,
                        'karyawan_id' => $b['karyawan_id'],
                    ],
                    [
                        'jabatan_id' => $jabatan->id,
                        'snapshot_bobot' => $snapshotBobot,
                        'snapshot_nilai' => $b['snapshot_nilai'],
                        'skor_akhir' => $b['skor_akhir'],
                        'ranking' => $rankingSekarang,
                        'predikat' => $predikat,
                        'rekomendasi' => $rekomendasi,
                    ]
                );

                $hasilTersimpan->push($barisHasil);
            }

            // Pastikan updated_at pada hasil_dss selalu maju pada setiap eksekusi SAW (termasuk saat
            // updateOrCreate tidak mendeteksi perubahan kolom), agar perbandingan kesegaran terhadap
            // detail_penilaian pada finalisasiPeriode (SAW_USANG) selalu akurat.
            if ($hasilTersimpan->isNotEmpty()) {
                $waktuSekarang = now();
                HasilDss::query()
                    ->whereIn('id', $hasilTersimpan->pluck('id'))
                    ->update(['updated_at' => $waktuSekarang]);
                foreach ($hasilTersimpan as $itemHasil) {
                    $itemHasil->updated_at = $waktuSekarang;
                }
            }

            $minKelompok = max(1, (int) config('koat.saw.min_kelompok_peringkat', 3));

            AuditService::catat(
                'saw.hitung',
                $periodeTerkunci,
                null,
                [
                    'jabatan_kode' => $jabatan->kode,
                    'mode' => $mode,
                    'jumlah_lolos' => $hasilTersimpan->count(),
                    'jumlah_dikecualikan' => count($dikecualikan),
                    'alasan_hitung_ulang' => $alasanBersih !== '' ? $alasanBersih : null,
                ],
                $pelaku->id
            );

            return [
                'hasil' => $hasilTersimpan,
                'dikecualikan' => $dikecualikan,
                'tampilkan_peringkat' => $hasilTersimpan->count() >= $minKelompok,
            ];
        });
    }

    /**
     * Mengubah bobot kriteria aktif untuk satu jabatan oleh manajer. Total bobot aktif wajib = 1,00.
     * Hasil periode lama di hasil_dss tidak ikut berubah karena memakai snapshot_bobot.
     *
     * @param  array<string, float|int|string>  $bobotPerKode  kode kriteria => bobot (0..1)
     * @return Collection<int, Kriteria>
     */
    public function perbaruiBobotJabatan(Karyawan $manajer, Jabatan $jabatan, array $bobotPerKode, string $alasan): Collection
    {
        $this->wajibManajerAktif($manajer);

        $alasan = trim($alasan);
        if (mb_strlen($alasan) < self::MIN_PANJANG_ALASAN) {
            throw new AturanBisnisException(
                AturanBisnisException::ALASAN_WAJIB,
                'Alasan perubahan bobot wajib diisi (minimal '.self::MIN_PANJANG_ALASAN.' karakter).'
            );
        }

        return DB::transaction(function () use ($manajer, $jabatan, $bobotPerKode, $alasan): Collection {
            $kriteriaAktif = Kriteria::query()
                ->untukJabatan($jabatan->id)
                ->aktif()
                ->orderBy('kode')
                ->lockForUpdate()
                ->get();

            if ($kriteriaAktif->isEmpty()) {
                throw new AturanBisnisException(
                    AturanBisnisException::BOBOT_TIDAK_VALID,
                    'Tidak ada kriteria aktif untuk jabatan ini.'
                );
            }

            $total = 0.0;
            $nilaiBaru = [];
            $sebelum = [];

            foreach ($kriteriaAktif as $k) {
                $sebelum[$k->kode] = (float) $k->bobot;

                if (! array_key_exists($k->kode, $bobotPerKode) || ! is_numeric($bobotPerKode[$k->kode])) {
                    throw new AturanBisnisException(
                        AturanBisnisException::BOBOT_TIDAK_VALID,
                        "Bobot untuk kriteria aktif [{$k->kode}] wajib diisi berupa angka."
                    );
                }

                $b = round((float) $bobotPerKode[$k->kode], 4);
                if ($b < 0.0 || $b > 1.0) {
                    throw new AturanBisnisException(
                        AturanBisnisException::BOBOT_TIDAK_VALID,
                        "Bobot kriteria [{$k->kode}] harus berada di antara 0 dan 1."
                    );
                }

                $nilaiBaru[$k->kode] = $b;
                $total += $b;
            }

            if (abs($total - 1.0) > self::TOLERANSI_BOBOT) {
                throw new AturanBisnisException(
                    AturanBisnisException::BOBOT_TIDAK_VALID,
                    'Jumlah bobot seluruh kriteria aktif untuk satu jabatan harus tepat 1,00 (saat ini '
                    .number_format($total, 4, ',', '.').').'
                );
            }

            foreach ($kriteriaAktif as $k) {
                $k->update(['bobot' => $nilaiBaru[$k->kode]]);
            }

            AuditService::catat(
                'kriteria.ubah_bobot',
                $jabatan,
                $sebelum,
                ['bobot' => $nilaiBaru, 'alasan' => $alasan],
                $manajer->id
            );

            return $kriteriaAktif->fresh();
        });
    }

    /**
     * Memfinalisasi periode penilaian: hanya boleh bila MetrikService::hambatan() kosong dan
     * semua kriteria manual pada setiap penilaian di periode itu sudah terisi.
     */
    public function finalisasiPeriode(Karyawan $manajer, PeriodePenilaian $periode): PeriodePenilaian
    {
        $this->wajibManajerAktif($manajer);

        return DB::transaction(function () use ($manajer, $periode): PeriodePenilaian {
            $terkunci = PeriodePenilaian::query()->whereKey($periode->getKey())->lockForUpdate()->firstOrFail();

            if ($terkunci->status === PeriodePenilaian::STATUS_SELESAI) {
                throw new AturanBisnisException(
                    AturanBisnisException::PERIODE_SUDAH_FINAL,
                    'Periode penilaian ini sudah berstatus selesai.'
                );
            }

            $hambatan = $this->metrik->hambatan($terkunci->tanggal_mulai, $terkunci->tanggal_selesai);
            if ($hambatan !== []) {
                throw new AturanBisnisException(
                    AturanBisnisException::HAMBATAN_BELUM_SELESAI,
                    'Periode belum bisa difinalisasi karena masih ada '.count($hambatan).' hambatan: '.$hambatan[0]['pesan'],
                    ['hambatan' => $hambatan]
                );
            }

            $daftarPenilaian = Penilaian::query()
                ->with('detail')
                ->where('periode_penilaian_id', $terkunci->id)
                ->lockForUpdate()
                ->get();

            $fallbackC6 = (string) config('koat.sejawat.fallback_c6', 'manajer_saja');
            $kriteriaAktifPerJabatan = [];
            foreach ($daftarPenilaian->pluck('jabatan_id')->unique() as $jabId) {
                $kriteriaAktifPerJabatan[$jabId] = Kriteria::query()
                    ->untukJabatan((int) $jabId)
                    ->aktif()
                    ->orderBy('kode')
                    ->get();
            }

            // Urutan pemeriksaan R13B-5 & R13C-1:
            // (c) NILAI_MANUAL_KOSONG -> TIDAK_ADA_YANG_DIPERINGKAT (F-C1) -> (a) SAW_BELUM_DIJALANKAN -> (b) SAW_USANG.
            $jabatanWajibSaw = [];

            foreach ($daftarPenilaian as $p) {
                $kriteriaJabatan = $kriteriaAktifPerJabatan[$p->jabatan_id] ?? collect();
                $kriteriaOtomatis = $kriteriaJabatan->where('sumber', Kriteria::SUMBER_OTOMATIS);
                $kriteriaManual = $kriteriaJabatan->where('sumber', Kriteria::SUMBER_MANUAL);
                $detailPerKriteria = $p->detail->keyBy('kriteria_id');

                // Penilaian dianggap ikut peringkat bila semua kriteria aktif otomatis punya baris
                // detail_penilaian dengan nilai_mentah bukan NULL (lolos F-11).
                $ikutPeringkat = true;
                foreach ($kriteriaOtomatis as $ko) {
                    $barisOtomatis = $detailPerKriteria->get($ko->id);
                    if ($barisOtomatis === null || $barisOtomatis->nilai_mentah === null) {
                        $ikutPeringkat = false;
                        break;
                    }
                }

                if (! $ikutPeringkat) {
                    continue;
                }

                $semuaManualTerisi = true;
                foreach ($kriteriaManual as $km) {
                    /** @var ?DetailPenilaian $barisManual */
                    $barisManual = $detailPerKriteria->get($km->id);

                    if ($barisManual === null) {
                        throw new AturanBisnisException(
                            AturanBisnisException::NILAI_MANUAL_KOSONG,
                            "Kriteria manual [{$km->kode} - {$km->nama}] belum diisi untuk penilaian karyawan #{$p->karyawan_id}."
                        );
                    }

                    if ($barisManual->nilai_mentah === null) {
                        // Pengecualian F-40: baris C6 yang ada dengan nilai NULL saat fallback_c6 = 'kosong' tidak memblokir.
                        if ($km->kode === 'C6' && $fallbackC6 === 'kosong') {
                            $semuaManualTerisi = false;
                            continue;
                        }

                        throw new AturanBisnisException(
                            AturanBisnisException::NILAI_MANUAL_KOSONG,
                            "Kriteria manual [{$km->kode} - {$km->nama}] masih bernilai kosong (NULL) untuk penilaian karyawan #{$p->karyawan_id}."
                        );
                    }
                }

                if ($semuaManualTerisi && $kriteriaJabatan->isNotEmpty()) {
                    $jabatanWajibSaw[$p->jabatan_id][] = $p;
                }
            }

            if ($jabatanWajibSaw === []) {
                throw new AturanBisnisException(
                    AturanBisnisException::TIDAK_ADA_YANG_DIPERINGKAT,
                    'Periode penilaian tidak dapat difinalisasi karena belum ada satu pun penilaian karyawan yang memenuhi syarat untuk diperingkat.'
                );
            }

            // (a) SAW_BELUM_DIJALANKAN: untuk setiap jabatan yang punya sedikitnya satu penilaian yang lolos semua kriteria aktif.
            $hasilPerJabatan = [];
            foreach ($jabatanWajibSaw as $jabId => $penilaianLolosJabatan) {
                $hasilJabatan = HasilDss::query()
                    ->where('periode_penilaian_id', $terkunci->id)
                    ->where('jabatan_id', $jabId)
                    ->get();

                if ($hasilJabatan->isEmpty()) {
                    throw new AturanBisnisException(
                        AturanBisnisException::SAW_BELUM_DIJALANKAN,
                        "Perhitungan SAW belum dijalankan untuk jabatan #{$jabId} pada periode ini."
                    );
                }

                $hasilPerKaryawan = $hasilJabatan->keyBy('karyawan_id');
                foreach ($penilaianLolosJabatan as $pLolos) {
                    if (! $hasilPerKaryawan->has($pLolos->karyawan_id)) {
                        throw new AturanBisnisException(
                            AturanBisnisException::SAW_BELUM_DIJALANKAN,
                            "Perhitungan SAW belum mencakup karyawan #{$pLolos->karyawan_id} pada jabatan #{$jabId}."
                        );
                    }
                }

                $hasilPerJabatan[$jabId] = $hasilJabatan;
            }

            // (b) SAW_USANG: hasil_dss lebih lama daripada perubahan terakhir detail_penilaian pada periode dan jabatan itu.
            foreach ($jabatanWajibSaw as $jabId => $penilaianLolosJabatan) {
                $hasilJabatan = $hasilPerJabatan[$jabId];
                $semuaPenilaianJabatanIds = $daftarPenilaian
                    ->where('jabatan_id', $jabId)
                    ->pluck('id');

                $detailTerbaru = DetailPenilaian::query()
                    ->whereIn('penilaian_id', $semuaPenilaianJabatanIds)
                    ->orderByDesc('updated_at')
                    ->first();

                $hasilTerlama = $hasilJabatan->sortBy('updated_at')->first();

                if (
                    $detailTerbaru !== null
                    && $hasilTerlama !== null
                    && $detailTerbaru->updated_at !== null
                    && $hasilTerlama->updated_at !== null
                    && $hasilTerlama->updated_at->lt($detailTerbaru->updated_at)
                ) {
                    throw new AturanBisnisException(
                        AturanBisnisException::SAW_USANG,
                        "Hasil SAW untuk jabatan #{$jabId} sudah usang karena ada perubahan nilai kriteria setelah perhitungan SAW terakhir."
                    );
                }
            }

            foreach ($daftarPenilaian as $p) {
                $p->forceFill(['status' => Penilaian::STATUS_FINAL])->save();
            }

            $statusLama = $terkunci->status;
            $terkunci->forceFill(['status' => PeriodePenilaian::STATUS_SELESAI])->save();

            AuditService::catat(
                'periode.finalisasi',
                $terkunci,
                ['status' => $statusLama],
                ['status' => PeriodePenilaian::STATUS_SELESAI, 'jumlah_penilaian' => $daftarPenilaian->count()],
                $manajer->id
            );

            return $terkunci;
        });
    }

    /**
     * Normalisasi Opsi B (patokan tetap terbaik & terburuk dari config/koat.php, skala linier dibatasi 0..1).
     *
     * @param  Collection<int, Kriteria>  $kriteriaAktif
     * @param  array<int, array<string, float>>  $matriksMentah
     * @return array<int, array<string, float>>
     */
    public function hitungNormalisasiPatokan(string $kodeJabatan, Collection $kriteriaAktif, array $matriksMentah): array
    {
        $patokanTervalidasi = $this->validasiPatokanJabatan($kodeJabatan, $kriteriaAktif);
        $hasil = [];

        foreach ($kriteriaAktif as $k) {
            $kode = $k->kode;
            $terbaik = $patokanTervalidasi[$kode]['terbaik'];
            $terburuk = $patokanTervalidasi[$kode]['terburuk'];

            foreach ($matriksMentah as $idAlternatif => $nilaiPerKode) {
                $x = (float) $nilaiPerKode[$kode];

                if ($k->tipe === Kriteria::TIPE_BENEFIT) {
                    $r = ($x - $terburuk) / ($terbaik - $terburuk);
                } else {
                    // Kriteria cost: makin kecil makin baik (terbaik < terburuk).
                    // Saat x = 0 dan terbaik = 0, ($terburuk - 0) / ($terburuk - 0) = 1.0 (aman dari bagi nol).
                    $r = ($terburuk - $x) / ($terburuk - $terbaik);
                }

                $hasil[$idAlternatif][$kode] = max(0.0, min(1.0, $r));
            }
        }

        return $hasil;
    }

    /**
     * Memastikan patokan terbaik & terburuk untuk setiap kriteria aktif tersedia di config/koat.php
     * dan keduanya tidak bernilai sama (R13B-4, D-15).
     *
     * @param  Collection<int, Kriteria>  $kriteriaAktif
     * @return array<string, array{terbaik: float, terburuk: float}>
     */
    private function validasiPatokanJabatan(string $kodeJabatan, Collection $kriteriaAktif): array
    {
        $patokanJabatan = config("koat.saw.patokan.{$kodeJabatan}");
        $tervalidasi = [];

        foreach ($kriteriaAktif as $k) {
            $kode = $k->kode;
            $kunciConfig = "koat.saw.patokan.{$kodeJabatan}.{$kode}";
            $patokan = is_array($patokanJabatan) ? ($patokanJabatan[$kode] ?? null) : null;

            if (! is_array($patokan) || ! array_key_exists('terbaik', $patokan) || $patokan['terbaik'] === null || ! is_numeric($patokan['terbaik'])) {
                throw new AturanBisnisException(
                    AturanBisnisException::KONFIGURASI_TIDAK_VALID,
                    "Patokan SAW untuk kriteria [{$kode}] tidak ditemukan atau tidak valid pada kunci config [{$kunciConfig}.terbaik]."
                );
            }

            if (! array_key_exists('terburuk', $patokan) || $patokan['terburuk'] === null || ! is_numeric($patokan['terburuk'])) {
                throw new AturanBisnisException(
                    AturanBisnisException::KONFIGURASI_TIDAK_VALID,
                    "Patokan SAW untuk kriteria [{$kode}] tidak ditemukan atau tidak valid pada kunci config [{$kunciConfig}.terburuk]."
                );
            }

            $terbaik = (float) $patokan['terbaik'];
            $terburuk = (float) $patokan['terburuk'];

            if (abs($terbaik - $terburuk) < 1e-9) {
                throw new AturanBisnisException(
                    AturanBisnisException::KONFIGURASI_TIDAK_VALID,
                    "Patokan SAW untuk kriteria [{$kode}] pada kunci config [{$kunciConfig}] tidak valid karena nilai terbaik dan terburuk sama ({$terbaik})."
                );
            }

            $tervalidasi[$kode] = [
                'terbaik' => $terbaik,
                'terburuk' => $terburuk,
            ];
        }

        return $tervalidasi;
    }

    /**
     * Normalisasi Opsi A (SAW relatif klasik x/maks untuk benefit, min/x untuk cost) dengan pengaman
     * saat nilai kriteria cost bernilai 0 agar tidak pernah membagi dengan nol.
     *
     * @param  Collection<int, Kriteria>  $kriteriaAktif
     * @param  array<int, array<string, float>>  $matriksMentah
     * @return array<int, array<string, float>>
     */
    public function hitungNormalisasiRelatif(Collection $kriteriaAktif, array $matriksMentah): array
    {
        $hasil = [];

        foreach ($kriteriaAktif as $k) {
            $kode = $k->kode;
            $kolom = array_map(fn (array $baris): float => (float) $baris[$kode], $matriksMentah);
            $maks = max($kolom);
            $min = min($kolom);

            foreach ($matriksMentah as $idAlternatif => $nilaiPerKode) {
                $x = (float) $nilaiPerKode[$kode];

                if ($k->tipe === Kriteria::TIPE_BENEFIT) {
                    $r = $maks > 0.0 ? ($x / $maks) : 0.0;
                } else {
                    // Kriteria cost: bila nilai terkecil > 0, pakai rumus klasik min / x.
                    // Bila ada yang bernilai <= 0 (mis. 0 kejadian remake), nilai 0 mendapat 1.0
                    // dan nilai > 0 dinormalisasi linier 1 - (x / maks) agar tidak pernah membagi dengan nol.
                    if ($min > 0.0) {
                        $r = $min / $x;
                    } elseif ($x <= 0.0) {
                        $r = 1.0;
                    } else {
                        $r = $maks > 0.0 ? max(0.0, 1.0 - ($x / $maks)) : 1.0;
                    }
                }

                $hasil[$idAlternatif][$kode] = max(0.0, min(1.0, $r));
            }
        }

        return $hasil;
    }

    /**
     * @return Collection<int, Kriteria>
     */
    private function ambilDanValidasiKriteria(Jabatan $jabatan): Collection
    {
        $kriteria = Kriteria::query()
            ->untukJabatan($jabatan->id)
            ->aktif()
            ->orderBy('kode')
            ->get();

        if ($kriteria->isEmpty()) {
            throw new AturanBisnisException(
                AturanBisnisException::BOBOT_TIDAK_VALID,
                "Jabatan [{$jabatan->nama}] belum memiliki kriteria penilaian aktif."
            );
        }

        $totalBobot = 0.0;

        foreach ($kriteria as $k) {
            if (! in_array($k->tipe, [Kriteria::TIPE_BENEFIT, Kriteria::TIPE_COST], true)) {
                throw new AturanBisnisException(
                    AturanBisnisException::BOBOT_TIDAK_VALID,
                    "Tipe kriteria [{$k->kode}] tidak valid."
                );
            }

            $bobot = (float) $k->bobot;
            if ($bobot < 0.0 || $bobot > 1.0) {
                throw new AturanBisnisException(
                    AturanBisnisException::BOBOT_TIDAK_VALID,
                    "Bobot kriteria [{$k->kode}] berada di luar rentang 0..1."
                );
            }

            $totalBobot += $bobot;
        }

        if (abs($totalBobot - 1.0) > self::TOLERANSI_BOBOT) {
            throw new AturanBisnisException(
                AturanBisnisException::BOBOT_TIDAK_VALID,
                "Jumlah bobot kriteria aktif jabatan [{$jabatan->nama}] harus 1,00 (saat ini "
                .number_format($totalBobot, 4, ',', '.').').'
            );
        }

        return $kriteria;
    }

    /**
     * D7: Ambang predikat dari config dan teks rekomendasi selalu berlabel saran yang wajib dikonfirmasi manajer.
     *
     * @return array{0: string, 1: string} [predikat, rekomendasi]
     */
    private function tentukanPredikatDanRekomendasi(float $skor): array
    {
        $sangatBaik = (float) config('koat.saw.ambang_predikat.sangat_baik', 0.85);
        $baik = (float) config('koat.saw.ambang_predikat.baik', 0.70);
        $cukup = (float) config('koat.saw.ambang_predikat.cukup', 0.50);

        if ($skor >= $sangatBaik) {
            return [
                'Sangat Baik',
                'Saran (perlu konfirmasi manajer): Pertahankan kinerja dan dapat dipertimbangkan untuk apresiasi periode ini.',
            ];
        }

        if ($skor >= $baik) {
            return [
                'Baik',
                'Saran (perlu konfirmasi manajer): Kinerja sudah sesuai standar kafe; tingkatkan konsistensi pada kriteria yang belum optimal.',
            ];
        }

        if ($skor >= $cukup) {
            return [
                'Cukup',
                'Saran (perlu konfirmasi manajer): Perlu pendampingan terarah pada kriteria dengan nilai terendah.',
            ];
        }

        return [
            'Perlu Pembinaan',
            'Saran (perlu konfirmasi manajer): Jadwalkan sesi evaluasi dan pembinaan bersama manajer.',
        ];
    }

    private function wajibManajerAktif(Karyawan $pelaku): void
    {
        if (! $pelaku->is_active || ! $pelaku->punyaPeran(Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya manajer aktif yang berwenang menjalankan perhitungan atau finalisasi SAW.'
            );
        }
    }
}
