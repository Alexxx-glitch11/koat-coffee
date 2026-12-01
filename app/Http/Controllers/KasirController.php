<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimpanPesananRequest;
use App\Http\Requests\VoidPesananRequest;
use App\Models\Menu;
use App\Models\Pesanan;
use App\Services\PesananService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tipis: validasi bentuk input, panggil PesananService, lalu tampilkan hasil. AturanBisnisException
 * dipetakan di satu tempat (PemetaanGalat), jadi tidak ada try/catch di sini.
 */
class KasirController extends Controller
{
    public function __construct(private readonly PesananService $pesanan)
    {
    }

    public function index(): View
    {
        $menu = Menu::where('tersedia', true)->orderBy('kategori')->orderBy('nama')->get();

        $hariIni = Pesanan::with(['detail.menu'])
            ->where('created_at', '>=', now()->startOfDay())
            ->orderByDesc('id')
            ->get();

        return view('kasir.index', [
            'menuPerKategori' => $menu->groupBy('kategori'),
            'pesananHariIni' => $hariIni,
        ]);
    }

    public function simpan(SimpanPesananRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // Baris berjumlah 0 hanya berarti "tidak dipesan"; harga tidak pernah diterima dari klien.
        $items = collect($data['items'])
            ->filter(fn (array $baris): bool => (int) ($baris['jumlah'] ?? 0) > 0)
            ->map(fn (array $baris): array => [
                'menu_id' => $baris['menu_id'],
                'jumlah' => $baris['jumlah'],
                'catatan' => $baris['catatan'] ?? null,
            ])
            ->values()
            ->all();

        $nomorMeja = isset($data['nomor_meja']) ? (int) $data['nomor_meja'] : null;
        $namaPembeli = $data['nama_pembeli'] ?? null;

        $pesanan = $this->pesanan->buatDariKasir($request->user(), $items, $nomorMeja, $namaPembeli);

        return redirect()->route('kasir.index')
            ->with('sukses', "Pesanan {$pesanan->kode} tersimpan dan masuk antrean. Total Rp ".number_format((float) $pesanan->total, 0, ',', '.').'.')
            ->with('pesanan_terakhir_id', $pesanan->id);
    }

    public function struk(Request $request, Pesanan $pesanan): View
    {
        $pesanan->load(['detail.menu', 'kasir']);

        return view('kasir.struk', [
            'pesanan' => $pesanan,
            'bagian' => $request->query('bagian') === 'dapur' ? 'dapur' : 'pembeli',
        ]);
    }

    public function void(VoidPesananRequest $request, Pesanan $pesanan): RedirectResponse
    {
        $this->pesanan->void($pesanan, $request->user(), $request->validated('alasan'));

        return redirect()->route('kasir.index')->with('sukses', "Pesanan {$pesanan->kode} dibatalkan (void).");
    }
}
