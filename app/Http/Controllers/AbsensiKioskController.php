<?php

namespace App\Http\Controllers;

use App\Exceptions\AturanBisnisException;
use App\Http\Requests\AbsenKioskRequest;
use App\Models\Absensi;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Services\AbsensiService;
use App\Services\PinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Kiosk absensi (masuk dan pulang) pada perangkat bersama di kafe.
 *
 * Sesuai AGENTS.md bagian 1 & 5:
 * - Pengguna memilih nama lalu memasukkan PIN (bukan login/logout sesi).
 * - Verifikasi PIN dijalankan DI LUAR transaksi bisnis lewat PinService::verifikasi()
 *   supaya hitungan percobaan gagal tetap tersimpan bila gagal.
 */
class AbsensiKioskController extends Controller
{
    public function __construct(
        private readonly AbsensiService $absensi,
        private readonly PinService $pin,
    ) {
    }

    public function index(): View
    {
        $karyawan = Karyawan::query()
            ->where('is_active', true)
            ->whereHas('jabatan', fn ($q) => $q->whereIn('kode', [
                Jabatan::KODE_BARISTA,
                Jabatan::KODE_KASIR,
            ]))
            ->orderBy('nama')
            ->get(['id', 'nama']);

        $sekarang = now();

        // F-E1: Hanya menampilkan jadwal milik karyawan aktif pada layar publik kiosk
        $jadwalHariIni = JadwalKerja::with(['karyawan', 'shift', 'absensi'])
            ->whereHas('karyawan', fn ($q) => $q->where('is_active', true))
            ->whereBetween('tanggal', [$sekarang->copy()->subDay()->toDateString(), $sekarang->toDateString()])
            ->orderByDesc('tanggal')
            ->orderBy('id')
            ->get();

        $absensiTerbuka = Absensi::with(['karyawan', 'jadwalKerja.shift'])
            ->terbuka()
            ->orderByDesc('waktu_masuk')
            ->get();

        return view('absen.index', [
            'karyawan' => $karyawan,
            'jadwalHariIni' => $jadwalHariIni,
            'absensiTerbuka' => $absensiTerbuka,
        ]);
    }

    public function masuk(AbsenKioskRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $karyawan = $this->muatKaryawan((int) $data['karyawan_id']);

        if (! $this->pin->verifikasi($karyawan, $data['pin'])) {
            throw new AturanBisnisException(AturanBisnisException::PIN_SALAH, 'PIN salah.');
        }

        $catatan = $this->absensi->masuk($karyawan->fresh(), $request->ip());
        $infoTerlambat = $catatan->terlambat
            ? " (terlambat {$catatan->keterlambatan_menit} menit)"
            : ' (tepat waktu)';

        return redirect()->route('absen.index')->with(
            'sukses',
            "Absen masuk berhasil untuk {$karyawan->nama}{$infoTerlambat}."
        );
    }

    public function pulang(AbsenKioskRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $karyawan = $this->muatKaryawan((int) $data['karyawan_id']);

        if (! $this->pin->verifikasi($karyawan, $data['pin'])) {
            throw new AturanBisnisException(AturanBisnisException::PIN_SALAH, 'PIN salah.');
        }

        $catatan = $this->absensi->pulang($karyawan->fresh(), $request->ip());
        $jamPulang = $catatan->waktu_pulang?->format('H:i');
        $infoJam = $jamPulang !== null ? " pukul {$jamPulang}" : '';
        $infoPulang = $catatan->pulang_awal ? ' (tercatat pulang awal)' : '';

        return redirect()->route('absen.index')->with(
            'sukses',
            "Absen pulang berhasil untuk {$karyawan->nama}{$infoJam}{$infoPulang}."
        );
    }

    private function muatKaryawan(int $id): Karyawan
    {
        $karyawan = Karyawan::with('jabatan')->find($id);

        if ($karyawan === null) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Karyawan tidak ditemukan atau tidak aktif.'
            );
        }

        return $karyawan;
    }
}
