<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\Pesanan;
use Illuminate\View\View;

/**
 * Layar pantau khusus stasiun Kitchen (untuk tablet/HP di dapur bila tersedia).
 * Hanya menampilkan pesanan hari ini yang belum void/selesai atau sedang diproses dan berisi item kitchen.
 */
class KitchenController extends Controller
{
    public function index(): View
    {
        $pesananKitchen = Pesanan::with(['detail.menu', 'kasir'])
            ->where('created_at', '>=', now()->startOfDay())
            ->whereIn('status', [Pesanan::STATUS_ANTRE, Pesanan::STATUS_DIPROSES])
            ->whereHas('detail.menu', fn ($q) => $q->withTrashed()->where('stasiun', Menu::STASIUN_KITCHEN))
            ->orderBy('dikonfirmasi_at')
            ->orderBy('id')
            ->get();

        return view('kitchen.index', [
            'pesananKitchen' => $pesananKitchen,
            'pollingDetik' => (int) config('koat.antrean.polling_detik', 10),
        ]);
    }
}
