<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatatRemakeRequest;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Services\RemakeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Layar pencatatan remake pesanan oleh kasir atau manajer (R10-1, R10-2, R10-3).
 *
 * Tipis: validasi bentuk input, panggil RemakeService::catat apa adanya, dan biarkan
 * AturanBisnisException dipetakan oleh PemetaanGalat. Kategori remake tidak dipilih di sini (F-13).
 */
class RemakeController extends Controller
{
    public function __construct(private readonly RemakeService $remake)
    {
    }

    public function index(): View
    {
        $batasMenit = max(1, (int) config('koat.remake.batas_menit'));
        $batasWaktu = now()->subMinutes($batasMenit);

        // FILTER TAMPILAN: bukan aturan; keputusan ada di RemakeService::catat
        $pesananSelesai = Pesanan::with([
            'detail.menu',
            'pengerjaan' => fn ($q) => $q
                ->where('status', PengerjaanPesanan::STATUS_SELESAI)
                ->whereNotNull('waktu_selesai')
                ->orderByDesc('waktu_selesai')
                ->orderByDesc('id'),
        ])
            ->where('status', Pesanan::STATUS_SELESAI)
            ->whereHas('pengerjaan', fn ($q) => $q
                ->where('status', PengerjaanPesanan::STATUS_SELESAI)
                ->where('waktu_selesai', '>=', $batasWaktu)
            )
            ->get()
            ->filter(function (Pesanan $pesanan) use ($batasWaktu): bool {
                $pengerjaanTerakhir = $pesanan->pengerjaan->first();

                return $pengerjaanTerakhir !== null
                    && $pengerjaanTerakhir->waktu_selesai !== null
                    && $pengerjaanTerakhir->waktu_selesai->getTimestamp() >= $batasWaktu->getTimestamp();
            })
            ->sortByDesc(fn (Pesanan $pesanan): string => sprintf(
                '%010d_%010d',
                $pesanan->pengerjaan->first()?->waktu_selesai?->getTimestamp() ?? 0,
                (int) $pesanan->id
            ))
            ->values();

        return view('remake.index', [
            'pesananSelesai' => $pesananSelesai,
            'batasMenit' => $batasMenit,
        ]);
    }

    public function catat(CatatRemakeRequest $request, Pesanan $pesanan): RedirectResponse
    {
        $pelaku = $request->user();
        if (! $pelaku instanceof Karyawan) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        $this->remake->catat($pesanan, $pelaku, (string) $request->validated('alasan'));

        return redirect()->route('remake.index')->with(
            'sukses',
            "Pesanan {$pesanan->kode} dikembalikan ke antrean untuk dibuat ulang."
        );
    }
}
