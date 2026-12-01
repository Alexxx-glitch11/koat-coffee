<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Absensi;
use App\Models\DetailPenilaian;
use App\Models\IzinPulangAwal;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Kriteria;
use App\Models\PengerjaanPesanan;
use App\Models\Penilaian;
use App\Models\Pesanan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Mengubah data absensi, jadwal, antrean, dan pesanan menjadi nilai mentah kriteria OTOMATIS per karyawan
 * per periode. Kriteria manual (C5 kualitas, C6 kerja sama) bukan urusan service ini.
 *
 * Satuan: C2, C3 (kehadiran, tepat waktu) dan C4 kasir (rasio tanpa void) disimpan sebagai pecahan 0 sampai 1;
 * C1 barista dalam detik per item; C4 barista dalam remake per 100 item. Normalisasi SAW tidak bergantung pada
 * skala, jadi satuan ini hanya memengaruhi tampilan.
 *
 * Aturan yang diterapkan (keputusan kafe dan keputusan desain):
 * - Izin yang disetujui (izin penuh maupun izin pulang awal) netral: dikeluarkan dari penyebut kehadiran.
 * - Pulang awal tanpa izin yang disetujui dihitung setengah hari hadir (config koat.penilaian.kredit_...).
 * - Hanya remake "salah_buat" dan void "salah_input" yang dihitung; yang belum dikategorikan tidak dihitung dan
 *   menjadi hambatan. Remake dihitung untuk barista pada pengerjaan ASAL, bukan yang membuat ulang.
 * - Baris remake dan baris dilepas tidak ikut rata-rata durasi. Pengerjaan outlier dikecualikan (bisa dimatikan
 *   di config) dan jumlahnya selalu ditulis di keterangan.
 * - Data kurang dari batas minimum menghasilkan NULL, bukan 0: SAW mengecualikannya, tidak menghukumnya.
 * - Remake dicatat per pesanan, bukan per item, jadi laju remake per 100 item menghitung seluruh item pada
 *   pesanan yang di-remake. Bila hanya sebagian item yang salah, laju terhitung sedikit lebih tinggi.
 *
 * hambatan() mendaftar hal yang harus diselesaikan sebelum hasil boleh dianggap final.
 */
class MetrikService
{
    /**
     * Nilai otomatis semua kriteria aktif jabatan itu, dikunci dengan kode kriteria.
     *
     * @return array<string, array{nilai: ?float, sampel: int, keterangan: string}>
     */
    public function hitung(int $karyawanId, Jabatan $jabatan, Carbon $dari, Carbon $sampai): array
    {
        $kriteria = Kriteria::query()
            ->untukJabatan($jabatan->id)
            ->aktif()
            ->where('sumber', Kriteria::SUMBER_OTOMATIS)
            ->orderBy('kode')
            ->get();

        $hasil = [];

        foreach ($kriteria as $k) {
            $hasil[$k->kode] = $this->hitungSatu($jabatan->kode, $k->kode, $karyawanId, $dari, $sampai);
        }

        return $hasil;
    }

    /**
     * Hal yang harus beres sebelum hasil periode ini boleh dianggap final.
     *
     * @return array<int, array{kode: string, pesan: string, jumlah: int, ids: array<int, int>}>
     */
    public function hambatan(Carbon $dari, Carbon $sampai): array
    {
        $awal = $dari->copy()->startOfDay();
        $akhir = $sampai->copy()->endOfDay();
        $tanggalDari = $dari->toDateString();
        $tanggalSampai = $sampai->toDateString();
        $daftar = [];

        $jadwalBelumDitandai = JadwalKerja::query()
            ->where('status', JadwalKerja::STATUS_DIJADWALKAN)
            ->whereBetween('tanggal', [$tanggalDari, $tanggalSampai])
            ->where('tanggal', '<', now()->toDateString())
            ->pluck('id');

        if ($jadwalBelumDitandai->isNotEmpty()) {
            $daftar[] = $this->catatHambatan(
                'jadwal_belum_ditandai',
                'Ada jadwal yang tanggalnya sudah lewat tetapi belum ditandai hadir, alpa, atau izin (jalankan koat:tandai-alpa).',
                $jadwalBelumDitandai
            );
        }

        $izinMenunggu = IzinPulangAwal::query()
            ->where('status', IzinPulangAwal::STATUS_MENUNGGU)
            ->whereHas('jadwalKerja', fn ($q) => $q->whereBetween('tanggal', [$tanggalDari, $tanggalSampai]))
            ->pluck('id');

        if ($izinMenunggu->isNotEmpty()) {
            $daftar[] = $this->catatHambatan(
                'izin_belum_diputuskan',
                'Ada pengajuan izin pulang awal yang belum disetujui atau ditolak.',
                $izinMenunggu
            );
        }

        $remakeBelum = DB::table('pengerjaan_pesanan as r')
            ->join('pengerjaan_pesanan as a', 'a.id', '=', 'r.remake_dari_id')
            ->whereNull('r.kategori_remake')
            ->whereBetween('a.waktu_mulai', [$awal, $akhir])
            ->pluck('r.id');

        if ($remakeBelum->isNotEmpty()) {
            $daftar[] = $this->catatHambatan(
                'remake_belum_dikategorikan',
                'Ada kejadian remake yang belum dikategorikan manajer.',
                $remakeBelum
            );
        }

        $voidBelum = Pesanan::query()
            ->where('status', Pesanan::STATUS_VOID)
            ->whereNull('void_kategori')
            ->whereBetween('created_at', [$awal, $akhir])
            ->pluck('id');

        if ($voidBelum->isNotEmpty()) {
            $daftar[] = $this->catatHambatan(
                'void_belum_dikategorikan',
                'Ada pesanan void yang belum dikategorikan manajer.',
                $voidBelum
            );
        }

        // Koreksi alpa dan izin pulang awal retroaktif masih boleh dilakukan beberapa hari setelah periode.
        $maksHari = max(0, (int) config('koat.izin.maks_retroaktif_hari'));
        $batasFinal = $akhir->copy()->addDays($maksHari);

        if (now()->lessThanOrEqualTo($batasFinal)) {
            $daftar[] = [
                'kode' => 'periode_belum_final',
                'pesan' => 'Koreksi retroaktif masih diperbolehkan sampai '.$batasFinal->toDateString().'; tunggu sampai setelah itu.',
                'jumlah' => 0,
                'ids' => [],
            ];
        }

        return $daftar;
    }

    /**
     * Menulis nilai otomatis ke detail_penilaian untuk penilaian berstatus draft. Idempoten: dijalankan ulang
     * menimpa nilai sebelumnya dan mengosongkan nilai_normalisasi (SAW harus menghitung ulang). Kriteria manual
     * tidak disentuh. Hanya manajer yang boleh menjalankannya.
     *
     * @return array{hasil: array<string, array{nilai: ?float, sampel: int, keterangan: string}>, hambatan: array<int, array<string, mixed>>}
     */
    public function tulisKePenilaian(Karyawan $pelaku, Penilaian $penilaian): array
    {
        if (! $pelaku->is_active || ! $pelaku->punyaPeran(Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya manajer yang boleh menjalankan perhitungan nilai otomatis.'
            );
        }

        return DB::transaction(function () use ($pelaku, $penilaian): array {
            $terkunci = Penilaian::query()
                ->with(['periode', 'jabatan'])
                ->whereKey($penilaian->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($terkunci->status !== Penilaian::STATUS_DRAFT) {
                throw new AturanBisnisException(
                    AturanBisnisException::STATUS_TIDAK_VALID,
                    "Penilaian berstatus [{$terkunci->status}]; nilai otomatis hanya bisa dihitung untuk draft."
                );
            }

            $dari = $terkunci->periode->tanggal_mulai;
            $sampai = $terkunci->periode->tanggal_selesai;

            $hasil = $this->hitung($terkunci->karyawan_id, $terkunci->jabatan, $dari, $sampai);

            $kriteria = Kriteria::query()
                ->untukJabatan($terkunci->jabatan_id)
                ->aktif()
                ->where('sumber', Kriteria::SUMBER_OTOMATIS)
                ->get()
                ->keyBy('kode');

            foreach ($hasil as $kode => $h) {
                DetailPenilaian::query()->updateOrCreate(
                    ['penilaian_id' => $terkunci->id, 'kriteria_id' => $kriteria[$kode]->id],
                    [
                        'nilai_mentah' => $h['nilai'],
                        'nilai_normalisasi' => null,
                        'jumlah_sampel' => $h['sampel'],
                        'keterangan' => $h['keterangan'],
                    ]
                );
            }

            $hambatan = $this->hambatan($dari, $sampai);

            AuditService::catat(
                'penilaian.metrik',
                $terkunci,
                null,
                ['kriteria' => array_keys($hasil), 'jumlah_hambatan' => count($hambatan)],
                $pelaku->id
            );

            return ['hasil' => $hasil, 'hambatan' => $hambatan];
        });
    }

    /**
     * @return array{nilai: ?float, sampel: int, keterangan: string}
     */
    private function hitungSatu(string $kodeJabatan, string $kodeKriteria, int $karyawanId, Carbon $dari, Carbon $sampai): array
    {
        return match ([$kodeJabatan, $kodeKriteria]) {
            [Jabatan::KODE_BARISTA, 'C1'] => $this->durasiPerItem($karyawanId, $dari, $sampai),
            [Jabatan::KODE_BARISTA, 'C2'], [Jabatan::KODE_KASIR, 'C2'] => $this->kehadiran($karyawanId, $dari, $sampai),
            [Jabatan::KODE_BARISTA, 'C3'], [Jabatan::KODE_KASIR, 'C3'] => $this->tepatWaktu($karyawanId, $dari, $sampai),
            [Jabatan::KODE_BARISTA, 'C4'] => $this->lajuRemake($karyawanId, $dari, $sampai),
            [Jabatan::KODE_KASIR, 'C4'] => $this->rasioTanpaVoid($karyawanId, $dari, $sampai),
            default => throw new LogicException("Kriteria otomatis {$kodeJabatan}/{$kodeKriteria} belum punya perhitungan di MetrikService."),
        };
    }

    private function kehadiran(int $karyawanId, Carbon $dari, Carbon $sampai): array
    {
        $jadwal = JadwalKerja::query()
            ->where('karyawan_id', $karyawanId)
            ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->whereIn('status', [JadwalKerja::STATUS_HADIR, JadwalKerja::STATUS_ALPA, JadwalKerja::STATUS_IZIN])
            ->get(['id', 'status']);

        $idHadir = $jadwal->where('status', JadwalKerja::STATUS_HADIR)->pluck('id');
        $hadir = $idHadir->count();
        $alpa = $jadwal->where('status', JadwalKerja::STATUS_ALPA)->count();
        $izin = $jadwal->where('status', JadwalKerja::STATUS_IZIN)->count();
        $efektif = $hadir + $alpa;

        $pulangAwalTanpaIzin = 0;
        $tanpaAbsenPulang = 0;

        if ($idHadir->isNotEmpty()) {
            $pulangAwalTanpaIzin = Absensi::query()
                ->whereIn('jadwal_kerja_id', $idHadir)
                ->where('pulang_awal', true)
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('izin_pulang_awal')
                        ->whereColumn('izin_pulang_awal.jadwal_kerja_id', 'absensi.jadwal_kerja_id')
                        ->where('izin_pulang_awal.status', IzinPulangAwal::STATUS_DISETUJUI);
                })
                ->count();

            $tanpaAbsenPulang = Absensi::query()
                ->whereIn('jadwal_kerja_id', $idHadir)
                ->whereNull('waktu_pulang')
                ->count();
        }

        $kredit = (float) config('koat.penilaian.kredit_pulang_awal_tanpa_izin');
        $minimum = (int) config('koat.penilaian.min_shift');
        $nilai = $efektif < $minimum
            ? null
            : ($hadir - $pulangAwalTanpaIzin * (1 - $kredit)) / $efektif;

        $keterangan = "Hadir {$hadir}, alpa {$alpa}; izin {$izin} hari dikecualikan; "
            ."pulang awal tanpa izin {$pulangAwalTanpaIzin} hari dihitung {$kredit}; "
            ."tanpa absen pulang {$tanpaAbsenPulang} hari. Minimal {$minimum} hari terjadwal.";

        return $this->hasil($nilai, $efektif, $keterangan);
    }

    private function tepatWaktu(int $karyawanId, Carbon $dari, Carbon $sampai): array
    {
        $idHadir = JadwalKerja::query()
            ->where('karyawan_id', $karyawanId)
            ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->where('status', JadwalKerja::STATUS_HADIR)
            ->pluck('id');

        $total = 0;
        $tepat = 0;

        if ($idHadir->isNotEmpty()) {
            $total = Absensi::query()->whereIn('jadwal_kerja_id', $idHadir)->count();
            $tepat = Absensi::query()->whereIn('jadwal_kerja_id', $idHadir)->where('terlambat', false)->count();
        }

        $minimum = (int) config('koat.penilaian.min_shift');
        $nilai = $total < $minimum ? null : $tepat / $total;

        return $this->hasil($nilai, $total, "Tepat waktu {$tepat} dari {$total} hari hadir. Minimal {$minimum} hari hadir.");
    }

    private function durasiPerItem(int $karyawanId, Carbon $dari, Carbon $sampai): array
    {
        $baris = PengerjaanPesanan::query()
            ->where('barista_id', $karyawanId)
            ->where('status', PengerjaanPesanan::STATUS_SELESAI)
            ->whereNull('remake_dari_id')
            ->whereNotNull('durasi_detik')
            ->whereBetween('waktu_mulai', [$dari->copy()->startOfDay(), $sampai->copy()->endOfDay()])
            ->get(['id', 'pesanan_id', 'durasi_detik', 'is_outlier', 'jumlah_item_batch']);

        $outlier = $baris->where('is_outlier', true)->count();
        $dipakai = (bool) config('koat.penilaian.kecualikan_outlier')
            ? $baris->where('is_outlier', false)
            : $baris;

        $itemPerPesanan = $this->itemPerPesanan($dipakai->pluck('pesanan_id')->unique()->all());

        $totalDurasi = 0;
        $totalItem = 0;

        foreach ($dipakai as $b) {
            $item = $b->jumlah_item_batch !== null
                ? (int) $b->jumlah_item_batch
                : (int) ($itemPerPesanan[$b->pesanan_id] ?? 0);

            if ($item === 0) {
                continue;
            }

            $totalDurasi += $b->durasi_detik;
            $totalItem += $item;
        }

        $minimum = (int) config('koat.penilaian.min_item');
        $nilai = $totalItem < $minimum ? null : $totalDurasi / $totalItem;
        $sikap = (bool) config('koat.penilaian.kecualikan_outlier') ? 'dikecualikan' : 'ikut dihitung';

        return $this->hasil(
            $nilai,
            $totalItem,
            "Rata-rata detik per item dari {$totalItem} item; {$outlier} pengerjaan outlier {$sikap}; "
            ."remake dan pengerjaan dilepas tidak dihitung. Minimal {$minimum} item."
        );
    }

    private function lajuRemake(int $karyawanId, Carbon $dari, Carbon $sampai): array
    {
        $awal = $dari->copy()->startOfDay();
        $akhir = $sampai->copy()->endOfDay();

        $dikerjakan = PengerjaanPesanan::query()
            ->where('barista_id', $karyawanId)
            ->where('status', PengerjaanPesanan::STATUS_SELESAI)
            ->whereNull('remake_dari_id')
            ->whereBetween('waktu_mulai', [$awal, $akhir])
            ->pluck('pesanan_id');

        $itemDikerjakan = array_sum($this->itemPerPesanan($dikerjakan->unique()->all()));

        $remake = DB::table('pengerjaan_pesanan as r')
            ->join('pengerjaan_pesanan as a', 'a.id', '=', 'r.remake_dari_id')
            ->where('a.barista_id', $karyawanId)
            ->where('r.kategori_remake', KlasifikasiService::REMAKE_SALAH_BUAT)
            ->whereBetween('a.waktu_mulai', [$awal, $akhir])
            ->pluck('r.pesanan_id');

        $itemPerPesanan = $this->itemPerPesanan($remake->unique()->all());
        $itemRemake = 0;

        foreach ($remake as $idPesanan) {
            $itemRemake += (int) ($itemPerPesanan[$idPesanan] ?? 0);
        }

        $minimum = (int) config('koat.penilaian.min_item');
        $nilai = $itemDikerjakan < $minimum ? null : ($itemRemake / $itemDikerjakan) * 100;

        return $this->hasil(
            $nilai,
            $itemDikerjakan,
            "{$remake->count()} kejadian remake salah buat ({$itemRemake} item) dari {$itemDikerjakan} item dikerjakan; "
            ."remake yang belum dikategorikan atau bukan salah buat tidak dihitung. Minimal {$minimum} item."
        );
    }

    private function rasioTanpaVoid(int $kasirId, Carbon $dari, Carbon $sampai): array
    {
        $awal = $dari->copy()->startOfDay();
        $akhir = $sampai->copy()->endOfDay();

        $total = Pesanan::query()
            ->where('kasir_id', $kasirId)
            ->whereBetween('created_at', [$awal, $akhir])
            ->count();

        $voidSalahInput = Pesanan::query()
            ->where('kasir_id', $kasirId)
            ->whereBetween('created_at', [$awal, $akhir])
            ->where('status', Pesanan::STATUS_VOID)
            ->where('void_kategori', KlasifikasiService::VOID_SALAH_INPUT)
            ->count();

        $minimum = (int) config('koat.penilaian.min_item');
        $nilai = $total < $minimum ? null : 1 - ($voidSalahInput / $total);

        return $this->hasil(
            $nilai,
            $total,
            "{$voidSalahInput} void salah input dari {$total} pesanan; void yang belum dikategorikan atau bukan salah input "
            ."tidak dihitung. Minimal {$minimum} pesanan."
        );
    }

    /**
     * @param  array<int, int>  $idPesanan
     * @return array<int, int> id pesanan => total jumlah item
     */
    private function itemPerPesanan(array $idPesanan): array
    {
        if ($idPesanan === []) {
            return [];
        }

        return DB::table('detail_pesanan')
            ->join('menu', 'menu.id', '=', 'detail_pesanan.menu_id')
            ->whereIn('detail_pesanan.pesanan_id', $idPesanan)
            ->where('menu.stasiun', \App\Models\Menu::STASIUN_BAR)
            ->groupBy('detail_pesanan.pesanan_id')
            ->selectRaw('detail_pesanan.pesanan_id, SUM(detail_pesanan.jumlah) as total')
            ->pluck('total', 'pesanan_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * @return array{nilai: ?float, sampel: int, keterangan: string}
     */
    private function hasil(?float $nilai, int $sampel, string $keterangan): array
    {
        return ['nilai' => $nilai, 'sampel' => $sampel, 'keterangan' => $keterangan];
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return array{kode: string, pesan: string, jumlah: int, ids: array<int, int>}
     */
    private function catatHambatan(string $kode, string $pesan, Collection $ids): array
    {
        return ['kode' => $kode, 'pesan' => $pesan, 'jumlah' => $ids->count(), 'ids' => $ids->values()->all()];
    }
}