<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Absensi;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Absen masuk dan pulang, selalu menempel pada jadwal. Waktu selalu dari server (zona aplikasi).
 *
 * Urutan kunci baris: karyawan lalu jadwal/absensi. Urutan karyawan-dulu sama dengan klaim antrean,
 * sehingga "pulang" dan "klaim" dari karyawan yang sama saling menunggu, bukan saling menyalip.
 *
 * $ip harus berasal dari $request->ip() dengan trusted proxy yang dikonfigurasi benar, jika tidak
 * header X-Forwarded-For bisa dipalsukan untuk menembus pembatasan jaringan.
 */
class AbsensiService
{
    private const MIN_PANJANG_ALASAN = 5;

    public function masuk(Karyawan $karyawan, ?string $ip): Absensi
    {
        $this->wajibBolehAbsen($karyawan);
        $this->wajibDiJaringanKafe($ip);

        try {
            return DB::transaction(fn (): Absensi => $this->masukDalamTransaksi($karyawan, $ip));
        } catch (UniqueConstraintViolationException) {
            // Jaring pengaman: unique absensi.jadwal_kerja_id. Normalnya sudah dicegah kunci karyawan.
            throw new AturanBisnisException(
                AturanBisnisException::SUDAH_ABSEN_MASUK,
                'Anda sudah absen masuk untuk jadwal ini.'
            );
        }
    }

    public function pulang(Karyawan $karyawan, ?string $ip): Absensi
    {
        $this->wajibBolehAbsen($karyawan);
        $this->wajibDiJaringanKafe($ip);

        return DB::transaction(fn (): Absensi => $this->pulangDalamTransaksi($karyawan, $ip));
    }

    /**
     * Admin mengisi waktu pulang untuk karyawan yang lupa absen pulang. Alasan wajib, tercatat di audit.
     */
    public function koreksiPulang(Karyawan $pelaku, Absensi $absensi, Carbon $waktuPulang, string $alasan): Absensi
    {
        if (! $pelaku->is_active) {
            throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Akun pelaku tidak aktif.');
        }

        if (! $pelaku->punyaPeran(Jabatan::KODE_ADMIN)) {
            throw new AturanBisnisException(AturanBisnisException::PERAN_TIDAK_SESUAI, 'Hanya admin yang boleh mengoreksi absen pulang.');
        }

        $alasan = trim($alasan);

        if (mb_strlen($alasan) < self::MIN_PANJANG_ALASAN) {
            throw new AturanBisnisException(
                AturanBisnisException::ALASAN_WAJIB,
                'Alasan koreksi wajib diisi (minimal '.self::MIN_PANJANG_ALASAN.' karakter).'
            );
        }

        return DB::transaction(function () use ($pelaku, $absensi, $waktuPulang, $alasan): Absensi {
            // Kunci karyawan dulu (urutan yang sama dengan masuk/pulang/klaim), lalu barisnya.
            $karyawan = Karyawan::withTrashed()->whereKey($absensi->karyawan_id)->lockForUpdate()->firstOrFail();
            $terkunci = Absensi::query()->whereKey($absensi->getKey())->lockForUpdate()->firstOrFail();

            if ($terkunci->waktu_pulang !== null) {
                throw new AturanBisnisException(
                    AturanBisnisException::STATUS_TIDAK_VALID,
                    'Absensi ini sudah punya waktu pulang; hanya yang belum pulang yang bisa dikoreksi.'
                );
            }

            if ($waktuPulang->lessThan($terkunci->waktu_masuk) || $waktuPulang->greaterThan(now())) {
                throw new AturanBisnisException(
                    AturanBisnisException::WAKTU_TIDAK_VALID,
                    'Waktu pulang tidak boleh sebelum waktu masuk atau di masa depan.'
                );
            }

            $this->wajibTidakAdaPekerjaanAktif($karyawan);

            $terkunci->load('jadwalKerja.shift');
            $pulangAwal = $this->apakahPulangAwal($terkunci->jadwalKerja, $waktuPulang);

            $terkunci->forceFill(['waktu_pulang' => $waktuPulang, 'pulang_awal' => $pulangAwal])->save();

            AuditService::catat(
                'absensi.koreksi_pulang',
                $terkunci,
                ['waktu_pulang' => null],
                [
                    'waktu_pulang' => $waktuPulang->toDateTimeString(),
                    'pulang_awal' => $pulangAwal,
                    'alasan' => $alasan,
                    'karyawan_id' => $terkunci->karyawan_id,
                ],
                $pelaku->id
            );

            return $terkunci;
        });
    }

    private function masukDalamTransaksi(Karyawan $karyawan, ?string $ip): Absensi
    {
        $terkunci = Karyawan::query()->with('jabatan')->whereKey($karyawan->getKey())->lockForUpdate()->first();

        if ($terkunci === null) {
            throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Karyawan tidak ditemukan.');
        }

        $this->wajibBolehAbsen($terkunci);

        $sekarang = now();

        // Hari ini dan kemarin: shift yang melewati tengah malam tercatat pada tanggal mulainya.
        $daftar = JadwalKerja::query()
            ->with('shift')
            ->where('karyawan_id', $terkunci->id)
            ->whereBetween('tanggal', [$sekarang->copy()->subDay()->toDateString(), $sekarang->toDateString()])
            ->orderBy('tanggal')
            ->lockForUpdate()
            ->get();

        if ($daftar->isEmpty()) {
            throw new AturanBisnisException(AturanBisnisException::TIDAK_ADA_JADWAL, 'Anda tidak punya jadwal hari ini.');
        }

        $sebelum = max(0, (int) config('koat.absensi.jendela_masuk_sebelum_menit'));
        $jadwal = null;
        $mulai = null;

        foreach ($daftar as $calon) {
            [$mulaiCalon, $selesaiCalon] = $this->jendelaShift($calon);

            if ($sekarang->greaterThanOrEqualTo($mulaiCalon->copy()->subMinutes($sebelum))
                && $sekarang->lessThanOrEqualTo($selesaiCalon)) {
                $jadwal = $calon;
                $mulai = $mulaiCalon;
                break;
            }
        }

        if ($jadwal === null) {
            throw new AturanBisnisException(
                AturanBisnisException::DI_LUAR_JENDELA_ABSEN,
                'Belum waktunya absen masuk, atau shift Anda sudah berakhir.'
            );
        }

        if ($jadwal->status === JadwalKerja::STATUS_HADIR || Absensi::query()->where('jadwal_kerja_id', $jadwal->id)->exists()) {
            throw new AturanBisnisException(AturanBisnisException::SUDAH_ABSEN_MASUK, 'Anda sudah absen masuk untuk jadwal ini.');
        }

        if ($jadwal->status !== JadwalKerja::STATUS_DIJADWALKAN) {
            throw new AturanBisnisException(
                AturanBisnisException::STATUS_TIDAK_VALID,
                "Jadwal ini berstatus [{$jadwal->status}], tidak bisa absen masuk."
            );
        }

        // terlambat = lewat batas toleransi. keterlambatan_menit dihitung dari jam mulai, dibulatkan ke atas,
        // dan 0 bila tidak terlambat, sehingga dua kolom ini selalu konsisten (terlambat <=> menit > 0).
        $batasTepat = $mulai->copy()->addMinutes((int) $jadwal->shift->toleransi_terlambat_menit);
        $terlambat = $sekarang->greaterThan($batasTepat);
        $menit = $terlambat
            ? max(1, (int) ceil(($sekarang->getTimestamp() - $mulai->getTimestamp()) / 60))
            : 0;

        $absensi = Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $terkunci->id,
            'waktu_masuk' => $sekarang,
            'terlambat' => $terlambat,
            'keterlambatan_menit' => $menit,
            'metode' => Absensi::METODE_TOMBOL_WIFI,
            'ip_address' => $ip,
        ]);

        $jadwal->forceFill(['status' => JadwalKerja::STATUS_HADIR])->save();

        AuditService::catat(
            'absensi.masuk',
            $absensi,
            null,
            [
                'jadwal_kerja_id' => $jadwal->id,
                'terlambat' => $terlambat,
                'keterlambatan_menit' => $menit,
                'metode' => Absensi::METODE_TOMBOL_WIFI,
                'ip_address' => $ip,
            ],
            $terkunci->id
        );

        return $absensi;
    }

    private function pulangDalamTransaksi(Karyawan $karyawan, ?string $ip): Absensi
    {
        $terkunci = Karyawan::query()->with('jabatan')->whereKey($karyawan->getKey())->lockForUpdate()->first();

        if ($terkunci === null) {
            throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Karyawan tidak ditemukan.');
        }

        $this->wajibBolehAbsen($terkunci);

        $absensi = Absensi::query()
            ->terbuka()
            ->where('karyawan_id', $terkunci->id)
            ->orderByDesc('waktu_masuk')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        if ($absensi === null) {
            $sudahPulang = Absensi::query()
                ->where('karyawan_id', $terkunci->id)
                ->whereNotNull('waktu_pulang')
                ->where('waktu_pulang', '>=', now()->subHours((int) config('koat.antrean.maks_jam_sejak_masuk')))
                ->exists();

            throw $sudahPulang
                ? new AturanBisnisException(AturanBisnisException::SUDAH_ABSEN_PULANG, 'Anda sudah absen pulang.')
                : new AturanBisnisException(AturanBisnisException::BELUM_ABSEN_MASUK, 'Anda belum absen masuk.');
        }

        $this->wajibTidakAdaPekerjaanAktif($terkunci);

        $absensi->load('jadwalKerja.shift');

        $sekarang = now();
        $pulangAwal = $this->apakahPulangAwal($absensi->jadwalKerja, $sekarang);

        $absensi->forceFill(['waktu_pulang' => $sekarang, 'pulang_awal' => $pulangAwal])->save();

        AuditService::catat(
            'absensi.pulang',
            $absensi,
            ['waktu_pulang' => null],
            [
                'waktu_pulang' => $sekarang->toDateTimeString(),
                'pulang_awal' => $pulangAwal,
                'ip_address' => $ip,
            ],
            $terkunci->id
        );

        return $absensi;
    }

    /**
     * @return array{0: Carbon, 1: Carbon} [mulai, selesai] dalam zona aplikasi; selesai jatuh di hari
     *                                     berikutnya bila jam selesai tidak lebih besar dari jam mulai.
     */
    private function jendelaShift(JadwalKerja $jadwal): array
    {
        $tanggal = $jadwal->tanggal->toDateString();
        $mulai = Carbon::parse($tanggal.' '.$jadwal->shift->jam_mulai);
        $selesai = Carbon::parse($tanggal.' '.$jadwal->shift->jam_selesai);

        if ($selesai->lessThanOrEqualTo($mulai)) {
            $selesai = $selesai->copy()->addDay();
        }

        return [$mulai, $selesai];
    }

    private function apakahPulangAwal(JadwalKerja $jadwal, Carbon $waktuPulang): bool
    {
        [, $selesai] = $this->jendelaShift($jadwal);
        $toleransi = max(0, (int) config('koat.absensi.pulang_awal_toleransi_menit'));

        return $waktuPulang->lessThan($selesai->copy()->subMinutes($toleransi));
    }

    private function wajibBolehAbsen(Karyawan $karyawan): void
    {
        if (! $karyawan->is_active) {
            throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Akun tidak aktif.');
        }

        if (! $karyawan->punyaPeran(Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR, Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya barista, kasir, dan manajer yang melakukan absensi.'
            );
        }
    }

    private function wajibDiJaringanKafe(?string $ip): void
    {
        $daftar = array_values(array_filter((array) config('koat.absensi.ip_diizinkan')));

        if ($daftar === []) {
            return;
        }

        if ($ip === null || ! IpUtils::checkIp($ip, $daftar)) {
            throw new AturanBisnisException(
                AturanBisnisException::JARINGAN_TIDAK_DIIZINKAN,
                'Absen hanya bisa dilakukan dari jaringan kafe.'
            );
        }
    }

    private function wajibTidakAdaPekerjaanAktif(Karyawan $karyawan): void
    {
        if (PengerjaanPesanan::query()->where('barista_id', $karyawan->id)->aktif()->exists()) {
            throw new AturanBisnisException(
                AturanBisnisException::PEKERJAAN_MASIH_AKTIF,
                'Selesaikan atau lepas pesanan yang sedang dikerjakan sebelum absen pulang.'
            );
        }
    }
}