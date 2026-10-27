<?php

namespace App\Http\Controllers;

use App\Exceptions\AturanBisnisException;
use App\Http\Requests\KlaimAntreanRequest;
use App\Http\Requests\LepasAntreanRequest;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Services\AntreanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Layar kiosk antrean bar.
 *
 * Sesuai AGENTS.md bagian 1 dan AntreanService: layar ini dipakai bersama tanpa login/logout
 * per barista. Nama barista dipilih dari daftar yang absensinya terbuka, lalu klaim memakai PIN.
 * Selesai tidak meminta PIN lagi (keputusan final bagian 2).
 */
class AntreanController extends Controller
{
    public function __construct(private readonly AntreanService $antrean)
    {
    }

    public function index(): View
    {
        // Urutan FIFO identik dengan AntreanService::klaimDalamTransaksi: dikonfirmasi_at, lalu id.
        $antreanFifo = Pesanan::with(['detail.menu'])
            ->where('status', Pesanan::STATUS_ANTRE)
            ->orderBy('dikonfirmasi_at')
            ->orderBy('id')
            ->get();

        $sedangDikerjakan = PengerjaanPesanan::with(['pesanan.detail.menu', 'barista'])
            ->aktif()
            ->orderBy('waktu_mulai')
            ->orderBy('id')
            ->get();

        return view('antrean.index', [
            'antreanFifo' => $antreanFifo,
            'sedangDikerjakan' => $sedangDikerjakan,
            'baristaSiap' => $this->antrean->baristaYangBolehKlaim(),
            'pollingDetik' => (int) config('koat.antrean.polling_detik', 10),
        ]);
    }

    public function klaim(KlaimAntreanRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $barista = Karyawan::with('jabatan')->find((int) $data['karyawan_id']);

        if ($barista === null) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Karyawan tidak ditemukan atau tidak aktif.'
            );
        }

        $pengerjaan = $this->antrean->klaimBerikutnya($barista, $data['pin']);
        $kodePesanan = $pengerjaan->pesanan?->kode ?? '#'.$pengerjaan->pesanan_id;

        return redirect()->route('antrean.index')->with(
            'sukses',
            "Pesanan {$kodePesanan} diambil oleh {$barista->nama}."
        );
    }

    public function selesai(PengerjaanPesanan $pengerjaan): RedirectResponse
    {
        // Pemilik pengerjaan dimuat segar pada permintaan ini (PIN hanya diminta saat klaim).
        $barista = Karyawan::with('jabatan')->find($pengerjaan->barista_id);

        if ($barista === null) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Karyawan tidak ditemukan atau tidak aktif.'
            );
        }

        $hasil = $this->antrean->selesai($barista, $pengerjaan);
        $kodePesanan = $hasil->pesanan?->kode ?? '#'.$hasil->pesanan_id;

        return redirect()->route('antrean.index')->with(
            'sukses',
            "Pesanan {$kodePesanan} selesai ({$hasil->durasi_detik} detik)."
        );
    }

    public function lepas(LepasAntreanRequest $request, PengerjaanPesanan $pengerjaan): RedirectResponse
    {
        // Bila manajer atau admin sedang login, mereka tercatat sebagai pelaku; di mode kiosk murni,
        // pemilik pengerjaan yang melepas pesanannya sendiri.
        $penggunaLogin = $request->user();

        if ($penggunaLogin instanceof Karyawan && $penggunaLogin->punyaPeran(Jabatan::KODE_MANAJER, Jabatan::KODE_ADMIN)) {
            $pelaku = Karyawan::with('jabatan')->find($penggunaLogin->id);
        } else {
            $pelaku = Karyawan::with('jabatan')->find($pengerjaan->barista_id);
        }

        if ($pelaku === null) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Karyawan tidak ditemukan atau tidak aktif.'
            );
        }

        $hasil = $this->antrean->lepas($pelaku, $pengerjaan, $request->validated('alasan'));
        $kodePesanan = $hasil->pesanan?->kode ?? '#'.$hasil->pesanan_id;

        return redirect()->route('antrean.index')->with(
            'sukses',
            "Pesanan {$kodePesanan} dilepas dan dikembalikan ke antrean."
        );
    }
}
