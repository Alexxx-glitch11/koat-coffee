<?php

namespace App\Http\Controllers;

use App\Http\Requests\AturPinKaryawanRequest;
use App\Http\Requests\AturSandiKaryawanRequest;
use App\Http\Requests\BuatKaryawanRequest;
use App\Http\Requests\UbahKaryawanRequest;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Services\KaryawanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pengelolaan data induk karyawan oleh admin atau manajer (R11-4).
 *
 * Controller tipis: validasi bentuk input melalui Form Request, teruskan ke KaryawanService
 * dengan pelaku eksplisit $request->user(), dan biarkan AturanBisnisException dipetakan
 * oleh PemetaanGalat.
 */
class AdminKaryawanController extends Controller
{
    public function __construct(private readonly KaryawanService $karyawan)
    {
    }

    public function index(Request $request): View
    {
        $daftarKaryawan = Karyawan::with('jabatan')
            ->orderByDesc('is_active')
            ->orderBy('nama')
            ->get();

        $adalahAdmin = (bool) $request->user()?->punyaPeran(Jabatan::KODE_ADMIN);

        $daftarJabatan = $adalahAdmin
            ? Jabatan::orderBy('id')->get()
            : Jabatan::whereIn('kode', KaryawanService::JABATAN_KELOLA_MANAJER)->orderBy('id')->get();

        return view('admin.karyawan.index', [
            'daftarKaryawan' => $daftarKaryawan,
            'daftarJabatan' => $daftarJabatan,
            'adalahAdmin' => $adalahAdmin,
        ]);
    }

    public function buat(BuatKaryawanRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $karyawan = $this->karyawan->buat(
            $request->user(),
            $data['nama'],
            $data['email'],
            $data['jabatan_kode'],
            $data['password']
        );

        return redirect()->route('admin.karyawan.index')->with(
            'sukses',
            "Karyawan {$karyawan->nama} berhasil ditambahkan."
        );
    }

    public function ubah(UbahKaryawanRequest $request, Karyawan $karyawan): RedirectResponse
    {
        $data = $request->validated();

        $hasil = $this->karyawan->ubah(
            $request->user(),
            $karyawan,
            $data['nama'],
            $data['email'],
            $data['jabatan_kode'],
            $request->boolean('bisa_kasir'),
            $request->boolean('bisa_bar')
        );

        return redirect()->route('admin.karyawan.index')->with(
            'sukses',
            "Data karyawan {$hasil->nama} berhasil diperbarui."
        );
    }

    public function sandi(AturSandiKaryawanRequest $request, Karyawan $karyawan): RedirectResponse
    {
        $data = $request->validated();

        $hasil = $this->karyawan->aturKataSandi(
            $request->user(),
            $karyawan,
            $data['password']
        );

        return redirect()->route('admin.karyawan.index')->with(
            'sukses',
            "Kata sandi {$hasil->nama} berhasil diperbarui."
        );
    }

    public function pin(AturPinKaryawanRequest $request, Karyawan $karyawan): RedirectResponse
    {
        $data = $request->validated();

        $this->karyawan->aturPin(
            $request->user(),
            $karyawan,
            $data['pin']
        );

        return redirect()->route('admin.karyawan.index')->with(
            'sukses',
            "PIN {$karyawan->nama} berhasil diatur."
        );
    }

    public function nonaktifkan(Request $request, Karyawan $karyawan): RedirectResponse
    {
        $hasil = $this->karyawan->nonaktifkan($request->user(), $karyawan);

        return redirect()->route('admin.karyawan.index')->with(
            'sukses',
            "Karyawan {$hasil->nama} berhasil dinonaktifkan."
        );
    }

    public function aktifkan(Request $request, Karyawan $karyawan): RedirectResponse
    {
        $hasil = $this->karyawan->aktifkan($request->user(), $karyawan);

        return redirect()->route('admin.karyawan.index')->with(
            'sukses',
            "Karyawan {$hasil->nama} berhasil diaktifkan kembali."
        );
    }
}
