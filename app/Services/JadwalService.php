<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Absensi;
use App\Models\IzinPulangAwal;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Shift;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Penyusunan jadwal oleh admin. Setiap perubahan tercatat di audit log dengan pelaku.
 *
 * Aturan inti: jadwal yang sudah punya absensi, sudah berstatus selain "dijadwalkan", atau sudah lewat
 * tanggalnya tidak boleh diubah atau dibuat mundur. Tanpa aturan ini, riwayat kehadiran bisa direkayasa
 * setelah kejadian, dan nilai kehadiran di penilaian tidak lagi bisa dipercaya.
 *
 * Urutan kunci baris: karyawan lalu jadwal, sama dengan AbsensiService::masuk, supaya tidak saling
 * menunggu secara silang.
 */
class JadwalService
{
    private const MIN_PANJANG_ALASAN = 5;

    public function buat(Karyawan $pelaku, Karyawan $karyawan, Shift $shift, Carbon $tanggal): JadwalKerja
    {
        $this->wajibAdmin($pelaku);

        if (! $karyawan->is_active) {
            throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Karyawan yang dijadwalkan tidak aktif.');
        }

        if (! $karyawan->punyaPeran(Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR, Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya barista, kasir, dan manajer yang dijadwalkan.'
            );
        }

        if ($tanggal->toDateString() < now()->toDateString()) {
            throw new AturanBisnisException(
                AturanBisnisException::TANGGAL_TIDAK_VALID,
                'Jadwal tidak boleh dibuat untuk tanggal yang sudah lewat.'
            );
        }

        try {
            return DB::transaction(function () use ($pelaku, $karyawan, $shift, $tanggal): JadwalKerja {
                $sudahAda = JadwalKerja::query()
                    ->where('karyawan_id', $karyawan->id)
                    ->whereDate('tanggal', $tanggal->toDateString())
                    ->exists();

                if ($sudahAda) {
                    throw new AturanBisnisException(
                        AturanBisnisException::JADWAL_SUDAH_ADA,
                        'Karyawan ini sudah punya jadwal pada tanggal tersebut.'
                    );
                }

                $jadwal = new JadwalKerja();
                $jadwal->fill([
                    'karyawan_id' => $karyawan->id,
                    'shift_id' => $shift->id,
                    'tanggal' => $tanggal->toDateString(),
                ])->save();

                AuditService::catat(
                    'jadwal.buat',
                    $jadwal,
                    null,
                    [
                        'karyawan_id' => $karyawan->id,
                        'shift_id' => $shift->id,
                        'tanggal' => $tanggal->toDateString(),
                    ],
                    $pelaku->id
                );

                return $jadwal;
            });
        } catch (UniqueConstraintViolationException) {
            // Jaring pengaman: unique (karyawan_id, tanggal) bila dua admin menyimpan bersamaan.
            throw new AturanBisnisException(
                AturanBisnisException::JADWAL_SUDAH_ADA,
                'Karyawan ini sudah punya jadwal pada tanggal tersebut.'
            );
        }
    }

    public function gantiShift(Karyawan $pelaku, JadwalKerja $jadwal, Shift $shiftBaru, string $alasan): JadwalKerja
    {
        $this->wajibAdmin($pelaku);
        $alasan = $this->alasanValid($alasan);

        return DB::transaction(function () use ($pelaku, $jadwal, $shiftBaru, $alasan): JadwalKerja {
            $terkunci = $this->kunciJadwal($jadwal);
            $this->wajibBisaDiubah($terkunci);

            if ($terkunci->shift_id === $shiftBaru->id) {
                throw new AturanBisnisException(
                    AturanBisnisException::STATUS_TIDAK_VALID,
                    'Jadwal ini sudah memakai shift tersebut.'
                );
            }

            $shiftLama = $terkunci->shift_id;
            $terkunci->forceFill(['shift_id' => $shiftBaru->id])->save();

            AuditService::catat(
                'jadwal.ganti_shift',
                $terkunci,
                ['shift_id' => $shiftLama],
                [
                    'shift_id' => $shiftBaru->id,
                    'alasan' => $alasan,
                    'karyawan_id' => $terkunci->karyawan_id,
                    'tanggal' => $terkunci->tanggal->toDateString(),
                ],
                $pelaku->id
            );

            return $terkunci;
        });
    }

    public function hapus(Karyawan $pelaku, JadwalKerja $jadwal, string $alasan): void
    {
        $this->wajibAdmin($pelaku);
        $alasan = $this->alasanValid($alasan);

        DB::transaction(function () use ($pelaku, $jadwal, $alasan): void {
            $terkunci = $this->kunciJadwal($jadwal);
            $this->wajibBisaDiubah($terkunci);

            if (IzinPulangAwal::query()->where('jadwal_kerja_id', $terkunci->id)->exists()) {
                throw new AturanBisnisException(
                    AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
                    'Jadwal ini punya pengajuan izin pulang awal, tidak bisa dihapus.'
                );
            }

            $sebelum = [
                'karyawan_id' => $terkunci->karyawan_id,
                'shift_id' => $terkunci->shift_id,
                'tanggal' => $terkunci->tanggal->toDateString(),
            ];

            $terkunci->delete();

            AuditService::catat('jadwal.hapus', $terkunci, $sebelum, ['alasan' => $alasan], $pelaku->id);
        });
    }

    /**
     * Admin menandai jadwal sebagai izin/sakit sebelum shift dihitung alpa. Yang disimpan hanya kategori
     * (sakit, keluarga, lainnya), bukan keterangan bebas, supaya tidak ada diagnosis di audit log.
     */
    public function tandaiIzin(Karyawan $pelaku, JadwalKerja $jadwal, string $kategori): JadwalKerja
    {
        $this->wajibAdmin($pelaku);

        $this->wajibKategoriIzinValid($kategori);

        return DB::transaction(function () use ($pelaku, $jadwal, $kategori): JadwalKerja {
            $terkunci = $this->kunciJadwal($jadwal);
            $this->wajibBisaDiubah($terkunci);

            $terkunci->forceFill(['status' => JadwalKerja::STATUS_IZIN])->save();

            AuditService::catat(
                'jadwal.izin',
                $terkunci,
                ['status' => JadwalKerja::STATUS_DIJADWALKAN],
                [
                    'status' => JadwalKerja::STATUS_IZIN,
                    'kategori_alasan' => $kategori,
                    'karyawan_id' => $terkunci->karyawan_id,
                    'tanggal' => $terkunci->tanggal->toDateString(),
                ],
                $pelaku->id
            );

            return $terkunci;
        });
    }

    /**
     * Admin mengoreksi jadwal yang terlanjur ditandai alpa menjadi izin, misalnya karena sakit mendadak
     * yang baru dilaporkan kemudian. Hanya untuk jadwal berstatus alpa tanpa absensi, dan hanya dalam
     * batas koat.izin.maks_retroaktif_hari hari setelah tanggal jadwal, supaya riwayat lama tidak bisa
     * diubah seenaknya. Alasan wajib dan masuk audit bersama kategori; riwayat alpa-nya tetap ada di
     * audit log (aksi jadwal.alpa tidak dihapus).
     */
    public function koreksiAlpaMenjadiIzin(Karyawan $pelaku, JadwalKerja $jadwal, string $kategori, string $alasan): JadwalKerja
    {
        $this->wajibAdmin($pelaku);
        $this->wajibKategoriIzinValid($kategori);
        $alasan = $this->alasanValid($alasan);

        return DB::transaction(function () use ($pelaku, $jadwal, $kategori, $alasan): JadwalKerja {
            $terkunci = $this->kunciJadwal($jadwal);

            if ($terkunci->status !== JadwalKerja::STATUS_ALPA) {
                throw new AturanBisnisException(
                    AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
                    "Hanya jadwal berstatus alpa yang bisa dikoreksi menjadi izin; jadwal ini berstatus [{$terkunci->status}]."
                );
            }

            if (Absensi::query()->where('jadwal_kerja_id', $terkunci->id)->exists()) {
                throw new AturanBisnisException(
                    AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
                    'Jadwal ini punya absensi, tidak bisa dikoreksi menjadi izin.'
                );
            }

            $batasTanggal = now()->subDays(max(0, (int) config('koat.izin.maks_retroaktif_hari')))->toDateString();

            if ($terkunci->tanggal->toDateString() < $batasTanggal) {
                throw new AturanBisnisException(
                    AturanBisnisException::BATAS_RETROAKTIF_LEWAT,
                    'Koreksi alpa menjadi izin sudah melewati batas hari yang diizinkan.'
                );
            }

            $terkunci->forceFill(['status' => JadwalKerja::STATUS_IZIN])->save();

            AuditService::catat(
                'jadwal.alpa_dikoreksi',
                $terkunci,
                ['status' => JadwalKerja::STATUS_ALPA],
                [
                    'status' => JadwalKerja::STATUS_IZIN,
                    'kategori_alasan' => $kategori,
                    'alasan' => $alasan,
                    'karyawan_id' => $terkunci->karyawan_id,
                    'tanggal' => $terkunci->tanggal->toDateString(),
                ],
                $pelaku->id
            );

            return $terkunci;
        });
    }

    /**
     * Kunci karyawan dulu, baru jadwalnya (urutan yang sama dengan AbsensiService::masuk).
     */
    private function kunciJadwal(JadwalKerja $jadwal): JadwalKerja
    {
        Karyawan::withTrashed()->whereKey($jadwal->karyawan_id)->lockForUpdate()->firstOrFail();

        return JadwalKerja::query()->whereKey($jadwal->getKey())->lockForUpdate()->firstOrFail();
    }

    private function wajibBisaDiubah(JadwalKerja $jadwal): void
    {
        if ($jadwal->status !== JadwalKerja::STATUS_DIJADWALKAN) {
            throw new AturanBisnisException(
                AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
                "Jadwal berstatus [{$jadwal->status}], tidak bisa diubah."
            );
        }

        if (Absensi::query()->where('jadwal_kerja_id', $jadwal->id)->exists()) {
            throw new AturanBisnisException(
                AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
                'Jadwal ini sudah punya absensi, tidak bisa diubah.'
            );
        }

        if ($jadwal->tanggal->toDateString() < now()->toDateString()) {
            throw new AturanBisnisException(
                AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
                'Jadwal tanggal yang sudah lewat tidak bisa diubah.'
            );
        }
    }

    private function wajibAdmin(Karyawan $pelaku): void
    {
        if (! $pelaku->is_active) {
            throw new AturanBisnisException(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, 'Akun pelaku tidak aktif.');
        }

        if (! $pelaku->punyaPeran(Jabatan::KODE_ADMIN)) {
            throw new AturanBisnisException(AturanBisnisException::PERAN_TIDAK_SESUAI, 'Hanya admin yang boleh mengelola jadwal.');
        }
    }

    private function wajibKategoriIzinValid(string $kategori): void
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

    private function alasanValid(string $alasan): string
    {
        $alasan = trim($alasan);

        if (mb_strlen($alasan) < self::MIN_PANJANG_ALASAN) {
            throw new AturanBisnisException(
                AturanBisnisException::ALASAN_WAJIB,
                'Alasan wajib diisi (minimal '.self::MIN_PANJANG_ALASAN.' karakter).'
            );
        }

        return $alasan;
    }
}