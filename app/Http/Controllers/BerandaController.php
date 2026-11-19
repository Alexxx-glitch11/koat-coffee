<?php

namespace App\Http\Controllers;

use App\Models\IzinPulangAwal;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\PeriodePenilaian;
use App\Models\Pesanan;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BerandaController extends Controller
{
    /**
     * Halaman awal setelah login dengan pintasan peran dan ringkasan operasional hari ini.
     */
    public function __invoke(Request $request): View
    {
        $pengguna = $request->user();
        $hariIni = now()->toDateString();

        $ringkasan = [];

        if ($pengguna?->punyaPeran('kasir')) {
            $pesananHariIni = Pesanan::query()
                ->whereDate('created_at', $hariIni)
                ->where('status', '!=', Pesanan::STATUS_VOID);

            $ringkasan = [
                [
                    'label' => 'Total Transaksi',
                    'nilai' => (string) (clone $pesananHariIni)->count(),
                    'ikon' => 'bag',
                ],
                [
                    'label' => 'Total Penjualan',
                    'nilai' => 'Rp '.number_format((float) (clone $pesananHariIni)->sum('total'), 0, ',', '.'),
                    'ikon' => 'wallet',
                ],
                [
                    'label' => 'Antrean Aktif',
                    'nilai' => (string) Pesanan::query()
                        ->whereIn('status', [Pesanan::STATUS_ANTRE, Pesanan::STATUS_DIPROSES])
                        ->count(),
                    'ikon' => 'users',
                ],
            ];
        } elseif ($pengguna?->punyaPeran('admin')) {
            $ringkasan = [
                [
                    'label' => 'Shift Hari Ini',
                    'nilai' => (string) JadwalKerja::query()->whereDate('tanggal', $hariIni)->count(),
                    'ikon' => 'bag',
                ],
                [
                    'label' => 'Karyawan Aktif',
                    'nilai' => (string) Karyawan::query()->where('is_active', true)->count(),
                    'ikon' => 'users',
                ],
                [
                    'label' => 'Izin Menunggu',
                    'nilai' => (string) IzinPulangAwal::query()->where('status', IzinPulangAwal::STATUS_MENUNGGU)->count(),
                    'ikon' => 'wallet',
                ],
            ];
        } elseif ($pengguna?->punyaPeran('manajer')) {
            $ringkasan = [
                [
                    'label' => 'Shift Terjadwal',
                    'nilai' => (string) JadwalKerja::query()->whereDate('tanggal', $hariIni)->count(),
                    'ikon' => 'bag',
                ],
                [
                    'label' => 'Antrean Bar',
                    'nilai' => (string) Pesanan::query()
                        ->whereIn('status', [Pesanan::STATUS_ANTRE, Pesanan::STATUS_DIPROSES])
                        ->count(),
                    'ikon' => 'users',
                ],
                [
                    'label' => 'Periode Aktif',
                    'nilai' => (string) PeriodePenilaian::query()
                        ->whereIn('status', [PeriodePenilaian::STATUS_DRAFT, PeriodePenilaian::STATUS_AKTIF])
                        ->count(),
                    'ikon' => 'wallet',
                ],
            ];
        } else {
            $ringkasan = [
                [
                    'label' => 'Antrean Bar',
                    'nilai' => (string) Pesanan::query()->where('status', Pesanan::STATUS_ANTRE)->count(),
                    'ikon' => 'bag',
                ],
                [
                    'label' => 'Sedang Dikerjakan',
                    'nilai' => (string) PengerjaanPesanan::query()->aktif()->count(),
                    'ikon' => 'users',
                ],
                [
                    'label' => 'Selesai Hari Ini',
                    'nilai' => (string) PengerjaanPesanan::query()
                        ->where('status', PengerjaanPesanan::STATUS_SELESAI)
                        ->whereDate('waktu_selesai', $hariIni)
                        ->count(),
                    'ikon' => 'wallet',
                ],
            ];
        }

        return view('beranda', [
            'ringkasan' => $ringkasan,
        ]);
    }
}
