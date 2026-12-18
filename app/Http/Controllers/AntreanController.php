<?php

namespace App\Http\Controllers;

use App\Exceptions\AturanBisnisException;
use App\Http\Requests\KlaimAntreanRequest;
use App\Http\Requests\LepasAntreanRequest;
use App\Http\Requests\SelesaiAntreanRequest;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Menu;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Services\AntreanService;
use App\Services\PinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Layar kiosk antrean bar.
 *
 * Layar ini dipakai bersama tanpa login/logout per barista. Setiap aksi barista (klaim, selesai,
 * dan lepas di mode kiosk) wajib menyertakan nama (karyawan_id) dan PIN yang diverifikasi lewat
 * PinService di luar transaksi pengubah status (F-30, F-31, F-39).
 */
class AntreanController extends Controller
{
    public function __construct(
        private readonly AntreanService $antrean,
        private readonly PinService $pin,
    ) {
    }

    public function index(): View
    {
        // Urutan FIFO identik dengan AntreanService::klaimDalamTransaksi: dikonfirmasi_at, lalu id.
        // Pesanan multi-batch tetap tampil di antrean menunggu selama masih ada batch yang belum diklaim.
        $antreanFifo = Pesanan::with(['detail.menu' => fn ($q) => $q->withTrashed()])
            ->where(function ($q): void {
                $q->where('status', Pesanan::STATUS_ANTRE)
                    ->orWhere(function ($m): void {
                        $m->where('status', Pesanan::STATUS_DIPROSES)
                            ->where('total_batch', '>', 1);
                    });
            })
            ->where(function ($q): void {
                $q->whereHas('detail.menu', fn ($m) => $m->withTrashed()->where('stasiun', Menu::STASIUN_BAR))
                    ->orWhereDoesntHave('detail');
            })
            ->orderBy('dikonfirmasi_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (Pesanan $p): bool => $this->antrean->batchTersedia($p) !== null)
            ->values();

        $batchBerikutPerPesanan = $antreanFifo->mapWithKeys(fn (Pesanan $p): array => [
            $p->id => $this->antrean->batchTersedia($p),
        ]);

        $sedangDikerjakan = PengerjaanPesanan::with(['pesanan.detail.menu' => fn ($q) => $q->withTrashed(), 'barista'])
            ->aktif()
            ->orderBy('waktu_mulai')
            ->orderBy('id')
            ->get();

        return view('antrean.index', [
            'antreanFifo' => $antreanFifo,
            'batchBerikutPerPesanan' => $batchBerikutPerPesanan,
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

    public function selesai(SelesaiAntreanRequest $request, PengerjaanPesanan $pengerjaan): RedirectResponse
    {
        $data = $request->validated();

        $barista = Karyawan::with('jabatan')->find((int) $data['karyawan_id']);

        if ($barista === null || ! $barista->is_active) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Karyawan tidak ditemukan atau tidak aktif.'
            );
        }

        if ((int) $barista->id !== (int) $pengerjaan->barista_id) {
            throw new AturanBisnisException(
                AturanBisnisException::BUKAN_PEMILIK_PENGERJAAN,
                'Hanya pemilik pengerjaan yang boleh menyelesaikan pesanan ini.'
            );
        }

        if (! $this->pin->verifikasi($barista, $data['pin'])) {
            throw new AturanBisnisException(AturanBisnisException::PIN_SALAH, 'PIN salah.');
        }

        $hasil = $this->antrean->selesai($barista->fresh(), $pengerjaan);
        $kodePesanan = $hasil->pesanan?->kode ?? '#'.$hasil->pesanan_id;

        return redirect()->route('antrean.index')->with(
            'sukses',
            "Pesanan {$kodePesanan} selesai ({$hasil->durasi_detik} detik)."
        );
    }

    public function lepas(LepasAntreanRequest $request, PengerjaanPesanan $pengerjaan): RedirectResponse
    {
        $data = $request->validated();
        $penggunaLogin = $request->user();
        $adalahPenyelia = $penggunaLogin instanceof Karyawan
            && $penggunaLogin->punyaPeran(Jabatan::KODE_MANAJER, Jabatan::KODE_ADMIN);

        // Jalur (b): manajer atau admin yang sedang login boleh melepas pengerjaan sesuai AntreanService::lepas().
        // Jalur (a): di luar itu, wajib karyawan_id + PIN dari formulir dan harus pemilik pengerjaan (F-31).
        if ($adalahPenyelia && empty($data['karyawan_id']) && empty($data['pin'])) {
            $pelaku = Karyawan::with('jabatan')->find($penggunaLogin->id);

            if ($pelaku === null || ! $pelaku->is_active) {
                throw new AturanBisnisException(
                    AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                    'Karyawan tidak ditemukan atau tidak aktif.'
                );
            }
        } else {
            $pelaku = Karyawan::with('jabatan')->find((int) ($data['karyawan_id'] ?? 0));

            if ($pelaku === null || ! $pelaku->is_active) {
                throw new AturanBisnisException(
                    AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                    'Karyawan tidak ditemukan atau tidak aktif.'
                );
            }

            if ((int) $pelaku->id !== (int) $pengerjaan->barista_id) {
                throw new AturanBisnisException(
                    AturanBisnisException::BUKAN_PEMILIK_PENGERJAAN,
                    'Hanya pemilik pengerjaan yang boleh melepas pesanan ini melalui PIN kiosk.'
                );
            }

            $pin = (string) ($data['pin'] ?? '');
            if ($pin === '') {
                throw new AturanBisnisException(AturanBisnisException::PIN_TIDAK_VALID, 'PIN wajib diisi.');
            }

            if (! $this->pin->verifikasi($pelaku, $pin)) {
                throw new AturanBisnisException(AturanBisnisException::PIN_SALAH, 'PIN salah.');
            }

            $pelaku = $pelaku->fresh();
        }

        $hasil = $this->antrean->lepas($pelaku, $pengerjaan, $data['alasan']);
        $kodePesanan = $hasil->pesanan?->kode ?? '#'.$hasil->pesanan_id;

        return redirect()->route('antrean.index')->with(
            'sukses',
            "Pesanan {$kodePesanan} dilepas dan dikembalikan ke antrean."
        );
    }
}
