<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Mengelola operator kasir aktif pada sesi perangkat kasir bersama (rolling Kasir <-> Barista).
 *
 * Akun browser dapat tetap login menggunakan akun kasir/barista utama, sementara operator yang
 * tercatat di pesanan, void, dan remake dapat berganti cepat menggunakan PIN masing-masing
 * tanpa harus logout/login ulang.
 */
class KasirOperatorService
{
    public const SESSION_KEY = 'kasir_operator_id';

    public function __construct(private readonly PinService $pin)
    {
    }

    /**
     * Daftar staf aktif yang berhak bertugas di kasir (Kasir + Barista berizin bisa_kasir).
     *
     * @return Collection<int, Karyawan>
     */
    public function daftarOperator(): Collection
    {
        return Karyawan::query()
            ->with('jabatan')
            ->where('is_active', true)
            ->where(function ($q): void {
                $q->whereHas('jabatan', fn ($j) => $j->where('kode', Jabatan::KODE_KASIR))
                    ->orWhere(function ($r): void {
                        $r->where('bisa_kasir', true)
                            ->whereHas('jabatan', fn ($j) => $j->where('kode', Jabatan::KODE_BARISTA));
                    });
            })
            ->orderBy('nama')
            ->get();
    }

    /**
     * Mengambil operator kasir aktif pada sesi ini (fallback ke pengguna login bila belum diganti
     * atau bila operator di sesi tidak lagi aktif/berhak).
     */
    public function operatorAktif(Request $request): Karyawan
    {
        $idSesi = $request->session()->get(self::SESSION_KEY);

        if ($idSesi !== null) {
            $kandidat = Karyawan::with('jabatan')->find((int) $idSesi);
            if ($kandidat !== null && $kandidat->bisaAksesKasir()) {
                return $kandidat;
            }

            $request->session()->forget(self::SESSION_KEY);
        }

        /** @var Karyawan $user */
        $user = $request->user();

        return $user->loadMissing('jabatan');
    }

    /**
     * Mengganti operator kasir aktif dengan verifikasi PIN.
     */
    public function gantiOperator(Request $request, int $karyawanId, string $pin): Karyawan
    {
        $k = Karyawan::with('jabatan')->find($karyawanId);

        if ($k === null || ! $k->is_active) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Karyawan tidak ditemukan atau tidak aktif.'
            );
        }

        // Periksa hak akses kasir sebelum memverifikasi PIN agar staf tidak berhak tidak membakar jatah percobaan PIN.
        if (! $k->bisaAksesKasir()) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya kasir atau barista dengan izin kasir yang boleh menjadi operator kasir.'
            );
        }

        if (! $this->pin->verifikasi($k, $pin)) {
            throw new AturanBisnisException(AturanBisnisException::PIN_SALAH, 'PIN salah.');
        }

        $sebelumnyaId = $request->session()->get(self::SESSION_KEY, $request->user()?->id);
        $request->session()->put(self::SESSION_KEY, $k->id);

        AuditService::catat(
            'kasir.ganti_operator',
            $k,
            ['operator_sebelumnya_id' => $sebelumnyaId !== null ? (int) $sebelumnyaId : null],
            ['operator_aktif_id' => $k->id],
            $k->id
        );

        return $k->refresh()->loadMissing('jabatan');
    }

    public function sedangMengerjakanBar(Karyawan $operator): bool
    {
        return PengerjaanPesanan::query()
            ->where('barista_id', $operator->id)
            ->aktif()
            ->exists();
    }
}
