<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimpanShiftRequest;
use App\Models\Absensi;
use App\Models\IzinPulangAwal;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Shift;
use App\Services\AbsensiService;
use App\Services\AuditService;
use App\Services\JadwalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Pengelolaan master shift, jadwal kerja mingguan, tandai izin, koreksi alpa menjadi izin,
 * dan koreksi absen pulang oleh admin.
 *
 * Seluruh aturan bisnis jadwal dan absensi ditegakkan di JadwalService dan AbsensiService.
 */
class AdminJadwalController extends Controller
{
    public function __construct(
        private readonly JadwalService $jadwal,
        private readonly AbsensiService $absensi,
    ) {
    }

    public function index(Request $request): View
    {
        $mulaiInput = (string) $request->query('mulai', '');
        $mulaiMinggu = preg_match('/^\d{4}-\d{2}-\d{2}\z/', $mulaiInput) === 1
            ? Carbon::parse($mulaiInput)->startOfDay()
            : now()->startOfWeek();

        $akhirMinggu = $mulaiMinggu->copy()->addDays(6);

        $daftarShift = Shift::orderBy('jam_mulai')->get();

        $karyawanTerjadwal = Karyawan::with('jabatan')
            ->where('is_active', true)
            ->whereHas('jabatan', fn ($q) => $q->whereIn('kode', [
                Jabatan::KODE_BARISTA,
                Jabatan::KODE_KASIR,
                Jabatan::KODE_MANAJER,
            ]))
            ->orderBy('nama')
            ->get();

        $daftarJadwal = JadwalKerja::with(['karyawan.jabatan', 'shift', 'absensi'])
            ->whereBetween('tanggal', [$mulaiMinggu->toDateString(), $akhirMinggu->toDateString()])
            ->orderBy('tanggal')
            ->orderBy('shift_id')
            ->orderBy('karyawan_id')
            ->get();

        $absensiBelumPulang = Absensi::with(['karyawan', 'jadwalKerja.shift'])
            ->whereNull('waktu_pulang')
            ->orderByDesc('waktu_masuk')
            ->limit(50)
            ->get();

        return view('admin.jadwal.index', [
            'mulaiMinggu' => $mulaiMinggu,
            'akhirMinggu' => $akhirMinggu,
            'daftarShift' => $daftarShift,
            'karyawanTerjadwal' => $karyawanTerjadwal,
            'daftarJadwal' => $daftarJadwal,
            'absensiBelumPulang' => $absensiBelumPulang,
            'kategoriIzin' => [
                IzinPulangAwal::ALASAN_SAKIT,
                IzinPulangAwal::ALASAN_KELUARGA,
                IzinPulangAwal::ALASAN_LAINNYA,
            ],
        ]);
    }

    public function simpanShift(SimpanShiftRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $shift = Shift::create($data);

        AuditService::catat('shift.buat', $shift, null, $data, $request->user()->id);

        return redirect()->route('admin.jadwal.index')->with('sukses', "Shift {$shift->nama} berhasil ditambahkan.");
    }

    public function perbaruiShift(SimpanShiftRequest $request, Shift $shift): RedirectResponse
    {
        $data = $request->validated();
        $sebelum = $shift->only(['nama', 'jam_mulai', 'jam_selesai', 'toleransi_terlambat_menit']);

        $shift->update($data);

        AuditService::catat('shift.ubah', $shift, $sebelum, $data, $request->user()->id);

        return redirect()->route('admin.jadwal.index')->with('sukses', "Shift {$shift->nama} berhasil diperbarui.");
    }

    public function buatJadwal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'karyawan_id' => ['required', 'integer'],
            'shift_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
        ], [
            'karyawan_id.required' => 'Pilih karyawan.',
            'shift_id.required' => 'Pilih shift.',
            'tanggal.required' => 'Tanggal wajib diisi.',
            'tanggal.date_format' => 'Format tanggal harus YYYY-MM-DD.',
        ]);

        $karyawan = Karyawan::with('jabatan')->findOrFail((int) $data['karyawan_id']);
        $shift = Shift::findOrFail((int) $data['shift_id']);
        $tanggal = Carbon::parse($data['tanggal']);

        $this->jadwal->buat($request->user(), $karyawan, $shift, $tanggal);

        return redirect()->back()->with('sukses', "Jadwal {$karyawan->nama} pada {$tanggal->toDateString()} berhasil dibuat.");
    }

    public function gantiShift(Request $request, JadwalKerja $jadwal): RedirectResponse
    {
        $data = $request->validate([
            'shift_id' => ['required', 'integer'],
            'alasan' => ['required', 'string', 'max:500'],
        ], [
            'shift_id.required' => 'Pilih shift baru.',
            'alasan.required' => 'Alasan pergantian shift wajib diisi.',
        ]);

        $shiftBaru = Shift::findOrFail((int) $data['shift_id']);

        $this->jadwal->gantiShift($request->user(), $jadwal, $shiftBaru, $data['alasan']);

        return redirect()->back()->with('sukses', 'Shift jadwal berhasil diganti.');
    }

    public function hapusJadwal(Request $request, JadwalKerja $jadwal): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:500'],
        ], [
            'alasan.required' => 'Alasan penghapusan jadwal wajib diisi.',
        ]);

        $this->jadwal->hapus($request->user(), $jadwal, $data['alasan']);

        return redirect()->back()->with('sukses', 'Jadwal berhasil dihapus.');
    }

    public function tandaiIzin(Request $request, JadwalKerja $jadwal): RedirectResponse
    {
        $data = $request->validate([
            'kategori' => ['required', 'string', 'max:30'],
        ], [
            'kategori.required' => 'Pilih kategori izin.',
        ]);

        $this->jadwal->tandaiIzin($request->user(), $jadwal, $data['kategori']);

        return redirect()->back()->with('sukses', 'Jadwal berhasil ditandai sebagai izin.');
    }

    public function koreksiAlpa(Request $request, JadwalKerja $jadwal): RedirectResponse
    {
        $data = $request->validate([
            'kategori' => ['required', 'string', 'max:30'],
            'alasan' => ['required', 'string', 'max:500'],
        ], [
            'kategori.required' => 'Pilih kategori izin.',
            'alasan.required' => 'Alasan koreksi alpa wajib diisi.',
        ]);

        $this->jadwal->koreksiAlpaMenjadiIzin($request->user(), $jadwal, $data['kategori'], $data['alasan']);

        return redirect()->back()->with('sukses', 'Status alpa berhasil dikoreksi menjadi izin.');
    }

    public function koreksiPulang(Request $request, Absensi $absensi): RedirectResponse
    {
        $data = $request->validate([
            'waktu_pulang' => ['required', 'date'],
            'alasan' => ['required', 'string', 'max:500'],
        ], [
            'waktu_pulang.required' => 'Waktu pulang wajib diisi.',
            'waktu_pulang.date' => 'Format waktu pulang tidak valid.',
            'alasan.required' => 'Alasan koreksi pulang wajib diisi.',
        ]);

        $waktuPulang = Carbon::parse($data['waktu_pulang']);

        $this->absensi->koreksiPulang($request->user(), $absensi, $waktuPulang, $data['alasan']);

        return redirect()->back()->with('sukses', 'Waktu absen pulang berhasil dikoreksi.');
    }
}
