<?php

namespace App\Http\Controllers;

use App\Http\Requests\GantiOperatorKasirRequest;
use App\Http\Requests\SimpanPesananRequest;
use App\Http\Requests\VoidPesananRequest;
use App\Models\Menu;
use App\Models\Pesanan;
use App\Services\KasirOperatorService;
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
    public function __construct(
        private readonly PesananService $pesanan,
        private readonly KasirOperatorService $operator,
    ) {
    }

    public function index(Request $request): View
    {
        $menu = Menu::where('tersedia', true)->orderBy('kategori')->orderBy('nama')->get();

        $hariIni = Pesanan::with(['detail.menu', 'kasir'])
            ->where('created_at', '>=', now()->startOfDay())
            ->orderByDesc('id')
            ->get();

        $operatorAktif = $this->operator->operatorAktif($request);

        return view('kasir.index', [
            'menuPerKategori' => $menu->groupBy('kategori'),
            'pesananHariIni' => $hariIni,
            'operatorAktif' => $operatorAktif,
            'daftarOperator' => $this->operator->daftarOperator(),
            'operatorSedangDiBar' => $this->operator->sedangMengerjakanBar($operatorAktif),
        ]);
    }

    public function gantiOperator(GantiOperatorKasirRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $operatorBaru = $this->operator->gantiOperator($request, (int) $data['karyawan_id'], (string) $data['pin']);

        return redirect()->route('kasir.index')
            ->with('sukses', "Operator kasir aktif diganti ke {$operatorBaru->nama}.");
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
        $operatorAktif = $this->operator->operatorAktif($request);

        $pesanan = $this->pesanan->buatDariKasir($operatorAktif, $items, $nomorMeja, $namaPembeli);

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
        $operatorAktif = $this->operator->operatorAktif($request);
        $this->pesanan->void($pesanan, $operatorAktif, $request->validated('alasan'));

        return redirect()->route('kasir.index')->with('sukses', "Pesanan {$pesanan->kode} dibatalkan (void).");
    }
}
