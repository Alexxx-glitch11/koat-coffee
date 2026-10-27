<?php

namespace App\Http\Controllers;

use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Services\KlasifikasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Tinjauan dan penetapan kategori remake & void oleh manajer atau admin.
 *
 * Seluruh aturan bisnis (termasuk larangan mengkategorikan kejadian milik sendiri dan kewajiban alasan
 * saat mengubah kategori yang sudah ditetapkan) ditegakkan oleh KlasifikasiService.
 */
class KlasifikasiController extends Controller
{
    public function __construct(private readonly KlasifikasiService $klasifikasi)
    {
    }

    public function index(Request $request): View
    {
        $dariInput = (string) $request->query('dari', '');
        $sampaiInput = (string) $request->query('sampai', '');

        $dari = preg_match('/^\d{4}-\d{2}-\d{2}\z/', $dariInput) === 1
            ? Carbon::parse($dariInput)->startOfDay()
            : now()->startOfMonth();

        $sampai = preg_match('/^\d{4}-\d{2}-\d{2}\z/', $sampaiInput) === 1
            ? Carbon::parse($sampaiInput)->endOfDay()
            : now()->endOfMonth();

        $remakeBelum = $this->klasifikasi->remakeBelumDikategorikan($dari, $sampai)
            ->load(['pesanan', 'barista', 'remakeDari.barista']);

        $voidBelum = $this->klasifikasi->voidBelumDikategorikan($dari, $sampai)
            ->load(['kasir', 'voidOleh']);

        $remakeSudah = PengerjaanPesanan::with(['pesanan', 'barista', 'remakeDari.barista'])
            ->whereNotNull('remake_dari_id')
            ->whereNotNull('kategori_remake')
            ->whereBetween('waktu_mulai', [$dari, $sampai])
            ->orderByDesc('waktu_mulai')
            ->limit(30)
            ->get();

        $voidSudah = Pesanan::with(['kasir', 'voidOleh'])
            ->where('status', Pesanan::STATUS_VOID)
            ->whereNotNull('void_kategori')
            ->whereBetween('void_at', [$dari, $sampai])
            ->orderByDesc('void_at')
            ->limit(30)
            ->get();

        return view('kategori.index', [
            'dari' => $dari,
            'sampai' => $sampai,
            'remakeBelum' => $remakeBelum,
            'voidBelum' => $voidBelum,
            'remakeSudah' => $remakeSudah,
            'voidSudah' => $voidSudah,
            'opsiRemake' => [
                KlasifikasiService::REMAKE_SALAH_BUAT => 'Salah buat (dihitung kesalahan)',
                KlasifikasiService::REMAKE_PERMINTAAN_PELANGGAN => 'Permintaan pelanggan (netral)',
                KlasifikasiService::REMAKE_BAHAN_BERMASALAH => 'Bahan bermasalah (netral)',
            ],
            'opsiVoid' => [
                KlasifikasiService::VOID_SALAH_INPUT => 'Salah input (dihitung kesalahan)',
                KlasifikasiService::VOID_PELANGGAN_BATAL => 'Pelanggan batal (netral)',
                KlasifikasiService::VOID_LAINNYA => 'Lainnya (netral)',
            ],
        ]);
    }

    public function kategorikanRemake(Request $request, PengerjaanPesanan $pengerjaan): RedirectResponse
    {
        $data = $request->validate([
            'kategori' => ['required', 'string', 'max:40'],
            'alasan_ubah' => ['nullable', 'string', 'max:500'],
        ], [
            'kategori.required' => 'Pilih kategori remake.',
        ]);

        $this->klasifikasi->kategorikanRemake(
            $request->user(),
            $pengerjaan,
            $data['kategori'],
            $data['alasan_ubah'] ?? null
        );

        return redirect()->back()->with('sukses', 'Kategori remake berhasil disimpan.');
    }

    public function kategorikanVoid(Request $request, Pesanan $pesanan): RedirectResponse
    {
        $data = $request->validate([
            'kategori' => ['required', 'string', 'max:40'],
            'alasan_ubah' => ['nullable', 'string', 'max:500'],
        ], [
            'kategori.required' => 'Pilih kategori void.',
        ]);

        $this->klasifikasi->kategorikanVoid(
            $request->user(),
            $pesanan,
            $data['kategori'],
            $data['alasan_ubah'] ?? null
        );

        return redirect()->back()->with('sukses', 'Kategori void berhasil disimpan.');
    }
}
