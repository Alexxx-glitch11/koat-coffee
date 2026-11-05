<?php

namespace App\Http\Controllers;

use App\Models\CatatanKejadian;
use App\Models\HasilDss;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Kriteria;
use App\Models\Penilaian;
use App\Models\PeriodePenilaian;
use App\Services\AuditService;
use App\Services\KriteriaManualService;
use App\Services\MetrikService;
use App\Services\PenilaianSejawatService;
use App\Services\SawService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Pengelolaan periode penilaian, perhitungan nilai otomatis (MetrikService), input C5/C6 & catatan kejadian
 * (KriteriaManualService), perhitungan SAW & finalisasi (SawService), serta laporan cetak untuk manajer.
 */
class PenilaianController extends Controller
{
    public function __construct(
        private readonly MetrikService $metrik,
        private readonly KriteriaManualService $manual,
        private readonly PenilaianSejawatService $sejawat,
        private readonly SawService $saw,
    ) {
    }

    public function index(Request $request): View
    {
        $daftarPeriode = PeriodePenilaian::orderByDesc('tanggal_mulai')->orderByDesc('id')->get();

        $periodeId = (int) $request->query('periode_id', 0);
        $periodeAktif = $periodeId > 0
            ? $daftarPeriode->firstWhere('id', $periodeId)
            : $daftarPeriode->first();

        $jabatanDinilai = Jabatan::whereIn('kode', [Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR])
            ->orderBy('kode')
            ->get();

        $kriteriaPerJabatan = Kriteria::whereIn('jabatan_id', $jabatanDinilai->pluck('id'))
            ->aktif()
            ->orderBy('kode')
            ->get()
            ->groupBy('jabatan_id');

        $daftarPenilaian = collect();
        $hambatan = [];
        $agregatSejawat = [];
        $hasilPerJabatan = collect();

        if ($periodeAktif !== null) {
            $daftarPenilaian = Penilaian::with(['karyawan', 'jabatan', 'detail.kriteria'])
                ->where('periode_penilaian_id', $periodeAktif->id)
                ->orderBy('jabatan_id')
                ->orderBy('karyawan_id')
                ->get();

            $hambatan = $this->metrik->hambatan($periodeAktif->tanggal_mulai, $periodeAktif->tanggal_selesai);

            foreach ($daftarPenilaian as $p) {
                $agregatSejawat[$p->karyawan_id] = $this->sejawat->agregatUntukPeriode($p->karyawan_id, $periodeAktif);
            }

            $hasilPerJabatan = HasilDss::with(['karyawan', 'jabatan'])
                ->where('periode_penilaian_id', $periodeAktif->id)
                ->orderBy('jabatan_id')
                ->orderBy('ranking')
                ->orderBy('karyawan_id')
                ->get()
                ->groupBy('jabatan_id');
        }

        $stafOperasional = Karyawan::with('jabatan')
            ->where('is_active', true)
            ->whereHas('jabatan', fn ($q) => $q->whereIn('kode', [Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR]))
            ->orderBy('nama')
            ->get();

        $catatanTerbaru = CatatanKejadian::with(['karyawan', 'pencatat'])
            ->orderByDesc('tanggal_kejadian')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return view('penilaian.index', [
            'daftarPeriode' => $daftarPeriode,
            'periodeAktif' => $periodeAktif,
            'jabatanDinilai' => $jabatanDinilai,
            'kriteriaPerJabatan' => $kriteriaPerJabatan,
            'daftarPenilaian' => $daftarPenilaian,
            'hambatan' => $hambatan,
            'agregatSejawat' => $agregatSejawat,
            'hasilPerJabatan' => $hasilPerJabatan,
            'stafOperasional' => $stafOperasional,
            'catatanTerbaru' => $catatanTerbaru,
            'minKelompokPeringkat' => (int) config('koat.saw.min_kelompok_peringkat', 3),
        ]);
    }

    /**
     * Membuat periode penilaian bulanan beserta baris Penilaian draft untuk semua barista dan kasir aktif.
     */
    public function buatPeriode(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'tanggal_mulai' => ['required', 'date_format:Y-m-d'],
            'tanggal_selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:tanggal_mulai'],
        ], [
            'nama.required' => 'Nama periode wajib diisi.',
            'tanggal_mulai.required' => 'Tanggal mulai wajib diisi.',
            'tanggal_selesai.required' => 'Tanggal selesai wajib diisi.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);

        $pelaku = $request->user();

        $periode = DB::transaction(function () use ($data, $pelaku): PeriodePenilaian {
            $p = new PeriodePenilaian([
                'nama' => $data['nama'],
                'tanggal_mulai' => $data['tanggal_mulai'],
                'tanggal_selesai' => $data['tanggal_selesai'],
            ]);
            $p->forceFill(['status' => PeriodePenilaian::STATUS_AKTIF])->save();

            $staf = Karyawan::query()
                ->where('is_active', true)
                ->whereHas('jabatan', fn ($q) => $q->whereIn('kode', [Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR]))
                ->get();

            foreach ($staf as $k) {
                Penilaian::firstOrCreate(
                    ['periode_penilaian_id' => $p->id, 'karyawan_id' => $k->id],
                    ['penilai_id' => $pelaku->id, 'jabatan_id' => $k->jabatan_id]
                );
            }

            AuditService::catat(
                'periode.buat',
                $p,
                null,
                [
                    'nama' => $p->nama,
                    'tanggal_mulai' => $data['tanggal_mulai'],
                    'tanggal_selesai' => $data['tanggal_selesai'],
                    'jumlah_penilaian_draft' => $staf->count(),
                ],
                $pelaku->id
            );

            return $p;
        });

        return redirect()->route('penilaian.index', ['periode_id' => $periode->id])
            ->with('sukses', "Periode {$periode->nama} beserta draft penilaian berhasil disiapkan.");
    }

    /**
     * Menjalankan MetrikService::tulisKePenilaian untuk semua penilaian draft di periode ini.
     */
    public function hitungOtomatis(Request $request, PeriodePenilaian $periode): RedirectResponse
    {
        $pelaku = $request->user();

        $daftar = Penilaian::where('periode_penilaian_id', $periode->id)
            ->where('status', Penilaian::STATUS_DRAFT)
            ->get();

        foreach ($daftar as $p) {
            $this->metrik->tulisKePenilaian($pelaku, $p);
        }

        return redirect()->route('penilaian.index', ['periode_id' => $periode->id])
            ->with('sukses', "Nilai kriteria otomatis untuk {$daftar->count()} penilaian draft berhasil dihitung.");
    }

    public function simpanManual(Request $request, Penilaian $penilaian): RedirectResponse
    {
        $data = $request->validate([
            'skor_c5' => ['required', 'numeric', 'min:1', 'max:5'],
            'catatan_c5' => ['required', 'string', 'max:500'],
            'skor_manajer_c6' => ['required', 'numeric', 'min:1', 'max:5'],
            'catatan_c6' => ['required', 'string', 'max:500'],
        ], [
            'skor_c5.required' => 'Skor C5 (Kualitas Kerja) wajib diisi.',
            'catatan_c5.required' => 'Catatan C5 wajib diisi.',
            'skor_manajer_c6.required' => 'Skor catatan manajer C6 wajib diisi.',
            'catatan_c6.required' => 'Catatan C6 wajib diisi.',
        ]);

        $pelaku = $request->user();
        $this->manual->isiC5Kualitas($pelaku, $penilaian, (float) $data['skor_c5'], $data['catatan_c5']);
        $this->manual->isiC6KerjaSama($pelaku, $penilaian, (float) $data['skor_manajer_c6'], $data['catatan_c6']);

        return redirect()->route('penilaian.index', ['periode_id' => $penilaian->periode_penilaian_id])
            ->with('sukses', 'Nilai kriteria manual C5 dan C6 berhasil disimpan.');
    }

    public function catatKejadian(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'karyawan_id' => ['required', 'integer'],
            'tipe' => ['required', 'string', 'max:20'],
            'skor' => ['required', 'integer', 'min:1', 'max:5'],
            'deskripsi' => ['required', 'string', 'max:500'],
            'tanggal_kejadian' => ['required', 'date_format:Y-m-d'],
        ]);

        $karyawan = Karyawan::with('jabatan')->findOrFail((int) $data['karyawan_id']);

        $this->manual->catatKejadian(
            $request->user(),
            $karyawan,
            $data['tipe'],
            (int) $data['skor'],
            $data['deskripsi'],
            Carbon::parse($data['tanggal_kejadian'])
        );

        return redirect()->back()->with('sukses', "Catatan kejadian untuk {$karyawan->nama} berhasil disimpan.");
    }

    public function ubahBobot(Request $request, Jabatan $jabatan): RedirectResponse
    {
        $data = $request->validate([
            'bobot' => ['required', 'array'],
            'alasan' => ['required', 'string', 'max:500'],
        ]);

        $this->saw->perbaruiBobotJabatan($request->user(), $jabatan, $data['bobot'], $data['alasan']);

        return redirect()->back()->with('sukses', "Bobot kriteria untuk jabatan {$jabatan->nama} berhasil diperbarui.");
    }

    public function jalankanSaw(Request $request, PeriodePenilaian $periode): RedirectResponse
    {
        $alasan = $request->input('alasan_hitung_ulang');
        $pelaku = $request->user();

        $jabatanDinilai = Jabatan::whereIn('kode', [Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR])->get();
        $totalLolos = 0;
        $totalKecuali = 0;

        foreach ($jabatanDinilai as $j) {
            $out = $this->saw->hitungJabatan($pelaku, $periode, $j, is_string($alasan) ? $alasan : null);
            $totalLolos += $out['hasil']->count();
            $totalKecuali += count($out['dikecualikan']);
        }

        return redirect()->route('penilaian.index', ['periode_id' => $periode->id])
            ->with('sukses', "Perhitungan SAW selesai: {$totalLolos} karyawan dinilai, {$totalKecuali} dikecualikan karena data belum lengkap.");
    }

    public function finalisasi(Request $request, PeriodePenilaian $periode): RedirectResponse
    {
        $this->saw->finalisasiPeriode($request->user(), $periode);

        return redirect()->route('penilaian.index', ['periode_id' => $periode->id])
            ->with('sukses', "Periode {$periode->nama} berhasil difinalisasi.");
    }

    public function laporan(PeriodePenilaian $periode): View
    {
        $jabatanDinilai = Jabatan::whereIn('kode', [Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR])
            ->orderBy('kode')
            ->get()
            ->keyBy('id');

        $hasilPerJabatan = HasilDss::with(['karyawan', 'jabatan'])
            ->where('periode_penilaian_id', $periode->id)
            ->orderBy('jabatan_id')
            ->orderBy('ranking')
            ->orderBy('karyawan_id')
            ->get()
            ->groupBy('jabatan_id');

        $daftarPenilaian = Penilaian::with(['detail.kriteria'])
            ->where('periode_penilaian_id', $periode->id)
            ->get();

        $keteranganC6PerKaryawan = [];
        foreach ($daftarPenilaian as $p) {
            $detailC6 = $p->detail->first(fn ($d) => $d->kriteria?->kode === 'C6');
            $keteranganC6PerKaryawan[$p->karyawan_id] = $detailC6?->keterangan;
        }

        return view('penilaian.laporan', [
            'periode' => $periode,
            'jabatanDinilai' => $jabatanDinilai,
            'hasilPerJabatan' => $hasilPerJabatan,
            'keteranganC6PerKaryawan' => $keteranganC6PerKaryawan,
            'minKelompokPeringkat' => (int) config('koat.saw.min_kelompok_peringkat', 3),
        ]);
    }
}
