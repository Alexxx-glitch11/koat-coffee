<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Absensi;
use App\Models\IzinPulangAwal;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Izin pulang awal: karyawan mengajukan, admin atau manajer memutuskan.
 *
 * Aturan inti:
 * - Hanya untuk jadwal yang sudah absen masuk. Tidak masuk sama sekali adalah izin penuh, urusan JadwalService.
 * - Boleh diajukan sebelum pulang, atau retroaktif setelah pulang awal, paling lama koat.izin.maks_retroaktif_hari
 *   hari setelah tanggal jadwal. Setelah pulang tepat waktu tidak ada yang perlu diizinkan.
 * - Satu jadwal hanya boleh punya satu pengajuan aktif (menunggu atau disetujui); yang ditolak boleh diajukan ulang.
 * - Penyetuju tidak boleh memutuskan izinnya sendiri.
 * - Izin yang disetujui bersifat netral terhadap skor; itu diterapkan MetrikService, bukan di sini. absensi.pulang_awal
 *   tetap mencatat fakta apa adanya.
 *
 * Privasi: audit log hanya memuat kategori, tidak pernah keterangan bebas, supaya tidak ada detail kesehatan di sana.
 *
 * Kolom disetujui_oleh dan waktu_disetujui menyimpan pengambil keputusan dan waktunya untuk persetujuan maupun penolakan.
 *
 * Urutan kunci baris: karyawan (pemilik izin) lalu jadwal atau izin, sama dengan service lain.
 */
class IzinPulangAwalService
{
    private const MIN_PANJANG_ALASAN = 5;
    private const MAKS_PANJANG_KETERANGAN = 200;

    public function ajukan(Karyawan $karyawan, JadwalKerja $jadwal, string $kategori, ?string $keterangan = null): IzinPulangAwal
    {
        $this->wajibBolehMengajukan($karyawan);
        $this->wajibKategoriValid($kategori);
        $keterangan = $this->bersihkanKeterangan($keterangan);

        if ($jadwal->karyawan_id !== $karyawan->id) {
            throw new AturanBisnisException(
                AturanBisnisException::BUKAN_PEMILIK_JADWAL,
                'Jadwal ini bukan milik Anda.'
            );
        }

        return DB::transaction(function () use ($karyawan, $jadwal, $kategori, $keterangan): IzinPulangAwal {
            $terkunci = Karyawan::query()->with('jabatan')->whereKey($karyawan->getKey())->lockForUpdate()->first();

            if ($terkunci === null) {
                throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Karyawan tidak ditemukan.');
            }

            $this->wajibBolehMengajukan($terkunci);

            $jadwalTerkunci = JadwalKerja::query()->whereKey($jadwal->getKey())->lockForUpdate()->firstOrFail();

            $absensi = Absensi::query()->where('jadwal_kerja_id', $jadwalTerkunci->id)->first();

            if ($absensi === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::IZIN_TIDAK_BISA_DIAJUKAN,
                    'Izin pulang awal hanya untuk jadwal yang sudah absen masuk. Bila Anda tidak masuk, hubungi admin.'
                );
            }

            $batasTanggal = now()->subDays(max(0, (int) config('koat.izin.maks_retroaktif_hari')))->toDateString();

            if ($jadwalTerkunci->tanggal->toDateString() < $batasTanggal) {
                throw new AturanBisnisException(
                    AturanBisnisException::BATAS_RETROAKTIF_LEWAT,
                    'Pengajuan izin pulang awal sudah melewati batas hari yang diizinkan.'
                );
            }

            $retroaktif = $absensi->waktu_pulang !== null;

            if ($retroaktif && ! $absensi->pulang_awal) {
                throw new AturanBisnisException(
                    AturanBisnisException::IZIN_TIDAK_BISA_DIAJUKAN,
                    'Anda tidak pulang lebih awal pada jadwal ini, jadi tidak perlu izin.'
                );
            }

            $sudahAktif = IzinPulangAwal::query()
                ->where('jadwal_kerja_id', $jadwalTerkunci->id)
                ->whereIn('status', [IzinPulangAwal::STATUS_MENUNGGU, IzinPulangAwal::STATUS_DISETUJUI])
                ->exists();

            if ($sudahAktif) {
                throw new AturanBisnisException(
                    AturanBisnisException::IZIN_SUDAH_ADA,
                    'Jadwal ini sudah punya pengajuan izin pulang awal yang aktif.'
                );
            }

            $izin = new IzinPulangAwal();
            $izin->fill([
                'karyawan_id' => $terkunci->id,
                'jadwal_kerja_id' => $jadwalTerkunci->id,
                'kategori_alasan' => $kategori,
                'keterangan' => $keterangan,
            ]);
            $izin->forceFill(['status' => IzinPulangAwal::STATUS_MENUNGGU, 'retroaktif' => $retroaktif])->save();

            AuditService::catat(
                'izin.ajukan',
                $izin,
                null,
                [
                    'jadwal_kerja_id' => $jadwalTerkunci->id,
                    'kategori_alasan' => $kategori,
                    'retroaktif' => $retroaktif,
                ],
                $terkunci->id
            );

            return $izin;
        });
    }

    public function setujui(Karyawan $pelaku, IzinPulangAwal $izin): IzinPulangAwal
    {
        return $this->putuskan($pelaku, $izin, IzinPulangAwal::STATUS_DISETUJUI, null);
    }

    public function tolak(Karyawan $pelaku, IzinPulangAwal $izin, string $alasan): IzinPulangAwal
    {
        $alasan = trim($alasan);

        if (mb_strlen($alasan) < self::MIN_PANJANG_ALASAN) {
            throw new AturanBisnisException(
                AturanBisnisException::ALASAN_WAJIB,
                'Alasan penolakan wajib diisi (minimal '.self::MIN_PANJANG_ALASAN.' karakter).'
            );
        }

        return $this->putuskan($pelaku, $izin, IzinPulangAwal::STATUS_DITOLAK, $alasan);
    }

    /**
     * Ringkasan satu bulan untuk ditinjau manajer: berapa izin pulang awal yang disetujui pada jadwal
     * di bulan itu, dan apakah jumlahnya mencapai batas "terlalu sering".
     *
     * @return array{jumlah: int, batas: int, terlalu_sering: bool}
     */
    public function ringkasanBulanan(Karyawan $karyawan, Carbon $bulan): array
    {
        $awal = $bulan->copy()->startOfMonth()->toDateString();
        $akhir = $bulan->copy()->endOfMonth()->toDateString();

        $jumlah = IzinPulangAwal::query()
            ->where('karyawan_id', $karyawan->id)
            ->where('status', IzinPulangAwal::STATUS_DISETUJUI)
            ->whereHas('jadwalKerja', fn ($q) => $q->whereBetween('tanggal', [$awal, $akhir]))
            ->count();

        $batas = max(1, (int) config('koat.izin.batas_sering_per_bulan'));

        return ['jumlah' => $jumlah, 'batas' => $batas, 'terlalu_sering' => $jumlah >= $batas];
    }

    private function putuskan(Karyawan $pelaku, IzinPulangAwal $izin, string $status, ?string $alasan): IzinPulangAwal
    {
        if (! $pelaku->is_active) {
            throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Akun pelaku tidak aktif.');
        }

        if (! $pelaku->punyaPeran(Jabatan::KODE_ADMIN, Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya admin atau manajer yang boleh memutuskan izin pulang awal.'
            );
        }

        if ($pelaku->id === $izin->karyawan_id) {
            throw new AturanBisnisException(
                AturanBisnisException::PERSETUJUAN_DIRI_SENDIRI,
                'Izin tidak boleh diputuskan oleh orang yang mengajukannya.'
            );
        }

        return DB::transaction(function () use ($pelaku, $izin, $status, $alasan): IzinPulangAwal {
            Karyawan::withTrashed()->whereKey($izin->karyawan_id)->lockForUpdate()->firstOrFail();
            $terkunci = IzinPulangAwal::query()->whereKey($izin->getKey())->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== IzinPulangAwal::STATUS_MENUNGGU) {
                throw new AturanBisnisException(
                    AturanBisnisException::IZIN_SUDAH_DIPROSES,
                    "Izin ini sudah berstatus [{$terkunci->status}] dan tidak bisa diputuskan lagi."
                );
            }

            $terkunci->forceFill([
                'status' => $status,
                'disetujui_oleh' => $pelaku->id,
                'waktu_disetujui' => now(),
            ])->save();

            $sesudah = [
                'status' => $status,
                'karyawan_id' => $terkunci->karyawan_id,
                'jadwal_kerja_id' => $terkunci->jadwal_kerja_id,
                'retroaktif' => $terkunci->retroaktif,
            ];

            if ($alasan !== null) {
                $sesudah['alasan'] = $alasan;
            }

            AuditService::catat(
                $status === IzinPulangAwal::STATUS_DISETUJUI ? 'izin.setujui' : 'izin.tolak',
                $terkunci,
                ['status' => IzinPulangAwal::STATUS_MENUNGGU],
                $sesudah,
                $pelaku->id
            );

            return $terkunci;
        });
    }

    private function wajibBolehMengajukan(Karyawan $karyawan): void
    {
        if (! $karyawan->is_active) {
            throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Akun tidak aktif.');
        }

        if (! $karyawan->punyaPeran(Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR, Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya barista, kasir, dan manajer yang mengajukan izin pulang awal.'
            );
        }
    }

    private function wajibKategoriValid(string $kategori): void
    {
        $valid = [
            IzinPulangAwal::ALASAN_SAKIT,
            IzinPulangAwal::ALASAN_KELUARGA,
            IzinPulangAwal::ALASAN_LAINNYA,
        ];

        if (! in_array($kategori, $valid, true)) {
            throw new AturanBisnisException(
                AturanBisnisException::KATEGORI_TIDAK_VALID,
                'Kategori izin harus salah satu dari: '.implode(', ', $valid).'.'
            );
        }
    }

    private function bersihkanKeterangan(?string $keterangan): ?string
    {
        $keterangan = $keterangan === null ? null : trim($keterangan);

        if ($keterangan === null || $keterangan === '') {
            return null;
        }

        if (mb_strlen($keterangan) > self::MAKS_PANJANG_KETERANGAN) {
            throw new AturanBisnisException(
                AturanBisnisException::KETERANGAN_TERLALU_PANJANG,
                'Keterangan maksimal '.self::MAKS_PANJANG_KETERANGAN.' karakter. Cukup pilih kategori; tidak perlu detail kesehatan.'
            );
        }

        return $keterangan;
    }
}