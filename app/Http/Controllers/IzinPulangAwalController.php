<?php

namespace App\Http\Controllers;

use App\Exceptions\AturanBisnisException;
use App\Models\IzinPulangAwal;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Services\IzinPulangAwalService;
use App\Services\PinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Pengajuan izin pulang awal (kiosk PIN atau pengguna login) serta keputusan & ringkasan bulanan
 * oleh admin atau manajer.
 */
class IzinPulangAwalController extends Controller
{
    public function __construct(
        private readonly IzinPulangAwalService $izin,
        private readonly PinService $pin,
    ) {
    }

    public function index(Request $request): View
    {
        $bulanInput = (string) $request->query('bulan', '');
        $bulan = preg_match('/^\d{4}-\d{2}\z/', $bulanInput) === 1
            ? Carbon::createFromFormat('Y-m', $bulanInput)->startOfMonth()
            : now()->startOfMonth();

        $batasTanggal = now()->subDays(max(0, (int) config('koat.izin.maks_retroaktif_hari')))->toDateString();

        // Jadwal yang sudah absen masuk dalam rentang retroaktif yang diizinkan, hanya memuat
        // kolom yang dibutuhkan untuk pilihan formulir (nama, tanggal, shift) sesuai R13A-2.
        // F-E1: Hanya memuat jadwal milik karyawan aktif (dan tidak terhapus lunak).
        $jadwalBisaAjukan = JadwalKerja::with(['karyawan:id,nama', 'shift:id,nama'])
            ->whereHas('karyawan', fn ($q) => $q->where('is_active', true))
            ->whereHas('absensi')
            ->whereDate('tanggal', '>=', $batasTanggal)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get(['id', 'karyawan_id', 'shift_id', 'tanggal']);

        $pengguna = $request->user();
        $adalahPenyelia = $pengguna instanceof Karyawan
            && $pengguna->punyaPeran(Jabatan::KODE_ADMIN, Jabatan::KODE_MANAJER);

        // R13A-2 (P3): tamu tanpa login tidak menerima daftar pengajuan izin sama sekali;
        // karyawan login hanya melihat pengajuan miliknya; admin dan manajer melihat semuanya.
        if (! $pengguna instanceof Karyawan) {
            $daftarIzin = collect();
        } elseif ($adalahPenyelia) {
            $daftarIzin = IzinPulangAwal::with(['karyawan', 'jadwalKerja.shift', 'penyetuju'])
                ->orderByDesc('id')
                ->limit(50)
                ->get();
        } else {
            $daftarIzin = IzinPulangAwal::with(['karyawan', 'jadwalKerja.shift', 'penyetuju'])
                ->where('karyawan_id', $pengguna->id)
                ->orderByDesc('id')
                ->limit(50)
                ->get();
        }

        $ringkasanBulanan = [];
        if ($adalahPenyelia) {
            $staf = Karyawan::with('jabatan')
                ->where('is_active', true)
                ->whereHas('jabatan', fn ($q) => $q->whereIn('kode', [
                    Jabatan::KODE_BARISTA,
                    Jabatan::KODE_KASIR,
                    Jabatan::KODE_MANAJER,
                ]))
                ->orderBy('nama')
                ->get();

            foreach ($staf as $k) {
                $ringkasanBulanan[] = [
                    'karyawan' => $k,
                    'ringkasan' => $this->izin->ringkasanBulanan($k, $bulan),
                ];
            }
        }

        return view('izin.index', [
            'bulan' => $bulan,
            'jadwalBisaAjukan' => $jadwalBisaAjukan,
            'daftarIzin' => $daftarIzin,
            'adalahPenyelia' => $adalahPenyelia,
            'ringkasanBulanan' => $ringkasanBulanan,
            'kategoriValid' => [
                IzinPulangAwal::ALASAN_SAKIT,
                IzinPulangAwal::ALASAN_KELUARGA,
                IzinPulangAwal::ALASAN_LAINNYA,
            ],
        ]);
    }

    /**
     * Pengajuan izin pulang awal. PIN pemilik jadwal selalu diverifikasi di luar transaksi lebih dulu
     * (F-30), baik lewat kiosk maupun saat pengguna sedang login, lalu diteruskan ke
     * IzinPulangAwalService::ajukan().
     */
    public function ajukan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'jadwal_kerja_id' => ['required', 'integer'],
            'kategori' => ['required', 'string', 'max:30'],
            'keterangan' => ['nullable', 'string', 'max:250'],
            'pin' => ['required', 'string', 'max:16'],
        ], [
            'jadwal_kerja_id.required' => 'Pilih jadwal kerja.',
            'kategori.required' => 'Pilih kategori alasan izin.',
            'pin.required' => 'PIN wajib diisi.',
        ]);

        $jadwal = JadwalKerja::with('karyawan.jabatan')->findOrFail((int) $data['jadwal_kerja_id']);

        // F-30: PIN pemilik jadwal SELALU diverifikasi di luar transaksi, juga saat pengguna sedang login.
        // Sesi login di PC kasir bersama bukan bukti bahwa pemilik jadwal sedang di depan layar.
        $pemohon = Karyawan::with('jabatan')->findOrFail($jadwal->karyawan_id);
        if (! $this->pin->verifikasi($pemohon, (string) $data['pin'])) {
            throw new AturanBisnisException(AturanBisnisException::PIN_SALAH, 'PIN salah.');
        }
        $pemohon = $pemohon->fresh();

        $this->izin->ajukan($pemohon, $jadwal, $data['kategori'], $data['keterangan'] ?? null);

        return redirect()->route('izin.index')->with('sukses', 'Pengajuan izin pulang awal berhasil dikirim.');
    }

    public function setujui(Request $request, IzinPulangAwal $izin): RedirectResponse
    {
        $this->izin->setujui($request->user(), $izin);

        return redirect()->back()->with('sukses', 'Izin pulang awal disetujui.');
    }

    public function tolak(Request $request, IzinPulangAwal $izin): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:500'],
        ], [
            'alasan.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $this->izin->tolak($request->user(), $izin, $data['alasan']);

        return redirect()->back()->with('sukses', 'Izin pulang awal ditolak.');
    }
}
