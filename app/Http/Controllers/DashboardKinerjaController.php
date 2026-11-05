<?php

namespace App\Http\Controllers;

use App\Models\HasilDss;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Penilaian;
use App\Models\PeriodePenilaian;
use App\Services\PenilaianSejawatService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard kinerja:
 * - Karyawan (barista, kasir) HANYA melihat skor, rincian kriteria, dan ringkasan sejawat miliknya sendiri
 *   (keputusan final bagian 2 & AGENTS.md bagian 10).
 * - Manajer melihat seluruh hasil per jabatan; peringkat hanya ditampilkan untuk kelompok >= 3 orang (D10).
 */
class DashboardKinerjaController extends Controller
{
    public function __construct(private readonly PenilaianSejawatService $sejawat)
    {
    }

    public function __invoke(Request $request): View
    {
        /** @var Karyawan $pengguna */
        $pengguna = $request->user();

        $daftarPeriode = PeriodePenilaian::orderByDesc('tanggal_mulai')->orderByDesc('id')->get();
        $periodeId = (int) $request->query('periode_id', 0);
        $periodeAktif = $periodeId > 0
            ? $daftarPeriode->firstWhere('id', $periodeId)
            : $daftarPeriode->first();

        $adalahManajer = $pengguna->punyaPeran(Jabatan::KODE_MANAJER);
        $minKelompokPeringkat = (int) config('koat.saw.min_kelompok_peringkat', 3);

        $hasilSendiri = null;
        $penilaianSendiri = null;
        $sejawatSendiri = null;
        $hasilPerJabatan = collect();
        $daftarPenilaian = collect();
        $sejawatPerKaryawan = [];
        $keteranganC6PerKaryawan = [];
        $jabatanMap = Jabatan::whereIn('kode', [Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR])
            ->get()
            ->keyBy('id');

        if ($periodeAktif !== null) {
            if ($adalahManajer) {
                $hasilPerJabatan = HasilDss::with(['karyawan', 'jabatan'])
                    ->where('periode_penilaian_id', $periodeAktif->id)
                    ->orderBy('jabatan_id')
                    ->orderBy('ranking')
                    ->orderBy('karyawan_id')
                    ->get()
                    ->groupBy('jabatan_id');

                $daftarPenilaian = Penilaian::with(['karyawan', 'jabatan', 'detail.kriteria'])
                    ->where('periode_penilaian_id', $periodeAktif->id)
                    ->orderBy('jabatan_id')
                    ->orderBy('karyawan_id')
                    ->get();

                foreach ($daftarPenilaian as $p) {
                    $sejawatPerKaryawan[$p->karyawan_id] = $this->sejawat->agregatUntukPeriode($p->karyawan_id, $periodeAktif);
                    $detailC6 = $p->detail->first(fn ($d) => $d->kriteria?->kode === 'C6');
                    $keteranganC6PerKaryawan[$p->karyawan_id] = $detailC6?->keterangan;
                }
            } else {
                $hasilSendiri = HasilDss::with(['jabatan'])
                    ->where('periode_penilaian_id', $periodeAktif->id)
                    ->where('karyawan_id', $pengguna->id)
                    ->first();

                $penilaianSendiri = Penilaian::with(['detail.kriteria'])
                    ->where('periode_penilaian_id', $periodeAktif->id)
                    ->where('karyawan_id', $pengguna->id)
                    ->first();

                if ($pengguna->punyaPeran(Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR)) {
                    $sejawatSendiri = $this->sejawat->lihatUntukKaryawan($pengguna, $pengguna, $periodeAktif);
                }
            }
        }

        return view('kinerja.index', [
            'daftarPeriode' => $daftarPeriode,
            'periodeAktif' => $periodeAktif,
            'adalahManajer' => $adalahManajer,
            'minKelompokPeringkat' => $minKelompokPeringkat,
            'jabatanMap' => $jabatanMap,
            'hasilPerJabatan' => $hasilPerJabatan,
            'daftarPenilaian' => $daftarPenilaian,
            'sejawatPerKaryawan' => $sejawatPerKaryawan,
            'keteranganC6PerKaryawan' => $keteranganC6PerKaryawan,
            'hasilSendiri' => $hasilSendiri,
            'penilaianSendiri' => $penilaianSendiri,
            'sejawatSendiri' => $sejawatSendiri,
        ]);
    }
}
