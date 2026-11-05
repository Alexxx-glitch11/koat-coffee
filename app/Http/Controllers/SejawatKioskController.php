<?php

namespace App\Http\Controllers;

use App\Exceptions\AturanBisnisException;
use App\Http\Requests\KirimSejawatRequest;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\PeriodePenilaian;
use App\Services\PenilaianSejawatService;
use App\Services\PinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Form penilaian sejawat (bisa dipakai dari perangkat kafe dengan PIN maupun saat login)
 * serta halaman audit rincian sejawat khusus admin.
 */
class SejawatKioskController extends Controller
{
    public function __construct(
        private readonly PenilaianSejawatService $sejawat,
        private readonly PinService $pin,
    ) {
    }

    public function index(): View
    {
        $daftarPeriode = PeriodePenilaian::whereIn('status', [PeriodePenilaian::STATUS_DRAFT, PeriodePenilaian::STATUS_AKTIF])
            ->orderByDesc('tanggal_mulai')
            ->get();

        $periodeBawaan = $daftarPeriode->first();
        $putaranBawaan = $periodeBawaan !== null
            ? $this->sejawat->putaranTerakhirDimulai($periodeBawaan)
            : 1;

        $staf = Karyawan::with('jabatan')
            ->where('is_active', true)
            ->whereHas('jabatan', fn ($q) => $q->whereIn('kode', [
                Jabatan::KODE_BARISTA,
                Jabatan::KODE_KASIR,
                Jabatan::KODE_MANAJER,
            ]))
            ->orderBy('nama')
            ->get();

        return view('sejawat.index', [
            'daftarPeriode' => $daftarPeriode,
            'putaranBawaan' => $putaranBawaan,
            'staf' => $staf,
            'pertanyaan' => (array) config('koat.sejawat.pertanyaan'),
        ]);
    }

    public function kirim(KirimSejawatRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $periode = PeriodePenilaian::findOrFail((int) $data['periode_penilaian_id']);
        $penilai = Karyawan::with('jabatan')->findOrFail((int) $data['penilai_id']);
        $dinilai = Karyawan::with('jabatan')->findOrFail((int) $data['dinilai_id']);

        $penggunaLogin = $request->user();
        if ($penggunaLogin instanceof Karyawan && $penggunaLogin->id === $penilai->id && empty($data['pin'])) {
            $penilaiSegar = $penilai;
        } else {
            $pin = (string) ($data['pin'] ?? '');
            if ($pin === '') {
                throw new AturanBisnisException(AturanBisnisException::PIN_TIDAK_VALID, 'PIN wajib diisi.');
            }
            if (! $this->pin->verifikasi($penilai, $pin)) {
                throw new AturanBisnisException(AturanBisnisException::PIN_SALAH, 'PIN salah.');
            }
            $penilaiSegar = $penilai->fresh();
        }

        $this->sejawat->kirim(
            $penilaiSegar,
            $dinilai,
            $periode,
            (int) $data['putaran_ke'],
            $data['skor']
        );

        return redirect()->route('sejawat.index')->with('sukses', "Penilaian sejawat untuk {$dinilai->nama} berhasil dikirim.");
    }

    public function auditAdmin(Request $request): View
    {
        $daftarPeriode = PeriodePenilaian::orderByDesc('tanggal_mulai')->get();
        $periodeId = (int) $request->query('periode_id', 0);
        $periodeAktif = $periodeId > 0
            ? $daftarPeriode->firstWhere('id', $periodeId)
            : $daftarPeriode->first();

        $barisAudit = $periodeAktif !== null
            ? $this->sejawat->auditUntukAdmin($request->user(), $periodeAktif)
            : collect();

        return view('sejawat.audit', [
            'daftarPeriode' => $daftarPeriode,
            'periodeAktif' => $periodeAktif,
            'barisAudit' => $barisAudit,
        ]);
    }
}
