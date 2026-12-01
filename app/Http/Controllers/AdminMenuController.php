<?php

namespace App\Http\Controllers;

use App\Http\Requests\AturTersediaMenuRequest;
use App\Http\Requests\SimpanMenuRequest;
use App\Models\Menu;
use App\Services\MenuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pengelolaan data induk menu oleh admin (R11-4, D-17).
 *
 * Controller tipis: validasi bentuk input melalui Form Request, teruskan ke MenuService
 * dengan pelaku eksplisit $request->user(), dan biarkan AturanBisnisException dipetakan
 * oleh PemetaanGalat.
 */
class AdminMenuController extends Controller
{
    public function __construct(private readonly MenuService $menu)
    {
    }

    public function index(): View
    {
        $daftarMenu = Menu::orderBy('kategori')
            ->orderBy('nama')
            ->get();

        return view('admin.menu.index', [
            'daftarMenu' => $daftarMenu,
        ]);
    }

    public function buat(SimpanMenuRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $menu = $this->menu->buat(
            $request->user(),
            $data['nama'],
            $data['kategori'],
            $data['harga'],
            $data['stasiun'] ?? Menu::STASIUN_BAR
        );

        return redirect()->route('admin.menu.index')->with(
            'sukses',
            "Menu {$menu->nama} berhasil ditambahkan."
        );
    }

    public function ubah(SimpanMenuRequest $request, Menu $menu): RedirectResponse
    {
        $data = $request->validated();

        $hasil = $this->menu->ubah(
            $request->user(),
            $menu,
            $data['nama'],
            $data['kategori'],
            $data['harga'],
            $data['stasiun'] ?? null
        );

        return redirect()->route('admin.menu.index')->with(
            'sukses',
            "Menu {$hasil->nama} berhasil diperbarui."
        );
    }

    public function tersedia(AturTersediaMenuRequest $request, Menu $menu): RedirectResponse
    {
        $data = $request->validated();

        $hasil = $this->menu->aturTersedia(
            $request->user(),
            $menu,
            (bool) $data['tersedia']
        );

        return redirect()->route('admin.menu.index')->with(
            'sukses',
            "Status ketersediaan menu {$hasil->nama} berhasil diperbarui."
        );
    }

    public function hapus(Request $request, Menu $menu): RedirectResponse
    {
        $nama = $menu->nama;

        $this->menu->hapus($request->user(), $menu);

        return redirect()->route('admin.menu.index')->with(
            'sukses',
            "Menu {$nama} berhasil dihapus."
        );
    }
}
