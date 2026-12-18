<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Absensi;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pengelolaan data induk karyawan oleh admin dan manajer (R11-1, R11-2).
 *
 * Setiap metode publik memeriksa pelaku lebih dulu (Admin untuk semua jabatan; Manajer terbatas pada
 * Kasir dan Barista). Seluruh penulisan dijalankan di dalam DB::transaction dan dicatat ke audit log
 * TANPA pernah menyertakan kata sandi maupun PIN dalam bentuk apa pun.
 */
class KaryawanService
{
    public const JABATAN_KELOLA_MANAJER = [
        Jabatan::KODE_BARISTA,
        Jabatan::KODE_KASIR,
    ];

    private const JABATAN_VALID = [
        Jabatan::KODE_ADMIN,
        Jabatan::KODE_MANAJER,
        Jabatan::KODE_BARISTA,
        Jabatan::KODE_KASIR,
    ];

    public function __construct(private readonly PinService $pin)
    {
    }

    public function buat(
        Karyawan $pelaku,
        string $nama,
        string $email,
        string $kodeJabatan,
        string $sandi
    ): Karyawan {
        $this->wajibPengelolaKaryawan($pelaku);

        $nama = $this->namaValid($nama);
        $email = $this->emailValid($email);
        $jabatan = $this->muatJabatan($kodeJabatan);
        $this->wajibBolehKelolaJabatan($pelaku, $jabatan->kode);
        $this->validasiSandi($sandi);

        try {
            return DB::transaction(function () use ($pelaku, $nama, $email, $jabatan, $sandi): Karyawan {
                if (Karyawan::withTrashed()->where('email', $email)->exists()) {
                    throw new AturanBisnisException(
                        AturanBisnisException::EMAIL_SUDAH_DIPAKAI,
                        'Alamat email tersebut sudah digunakan oleh karyawan lain.'
                    );
                }

                $karyawan = new Karyawan();
                // Cast 'password' => 'hashed' pada model Karyawan akan meng-hash teks biasa secara otomatis.
                $karyawan->fill([
                    'nama' => $nama,
                    'email' => $email,
                    'password' => $sandi,
                ]);
                $karyawan->forceFill([
                    'jabatan_id' => $jabatan->id,
                    'is_active' => true,
                    'pin_hash' => null,
                    'pin_attempts' => 0,
                    'pin_locked_until' => null,
                ])->save();

                AuditService::catat(
                    'karyawan.buat',
                    $karyawan,
                    null,
                    [
                        'nama' => $karyawan->nama,
                        'email' => $karyawan->email,
                        'jabatan_kode' => $jabatan->kode,
                        'is_active' => true,
                    ],
                    $pelaku->id
                );

                return $karyawan->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new AturanBisnisException(
                AturanBisnisException::EMAIL_SUDAH_DIPAKAI,
                'Alamat email tersebut sudah digunakan oleh karyawan lain.'
            );
        }
    }

    public function ubah(
        Karyawan $pelaku,
        Karyawan $karyawan,
        string $nama,
        string $email,
        string $kodeJabatan,
        ?bool $bisaKasir = null,
        ?bool $bisaBar = null
    ): Karyawan {
        $this->wajibPengelolaKaryawan($pelaku);

        $nama = $this->namaValid($nama);
        $email = $this->emailValid($email);
        $jabatanBaru = $this->muatJabatan($kodeJabatan);
        $this->wajibBolehKelolaJabatan($pelaku, $jabatanBaru->kode);

        try {
            return DB::transaction(function () use ($pelaku, $karyawan, $nama, $email, $jabatanBaru, $bisaKasir, $bisaBar): Karyawan {
                // Kunci gabungan baris target dan semua admin aktif dalam SATU kueri berurutan ID naik
                // agar dua admin yang saling menurunkan jabatan atau menonaktifkan secara serentak tidak deadlock.
                $barisTerkunci = $this->kunciTargetDanSemuaAdminAktif($karyawan);
                /** @var ?Karyawan $terkunci */
                $terkunci = $barisTerkunci->firstWhere('id', $karyawan->getKey());

                if ($terkunci === null) {
                    throw new AturanBisnisException(
                        AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                        'Karyawan tidak ditemukan.'
                    );
                }

                if (Karyawan::withTrashed()->where('email', $email)->whereKeyNot($terkunci->getKey())->exists()) {
                    throw new AturanBisnisException(
                        AturanBisnisException::EMAIL_SUDAH_DIPAKAI,
                        'Alamat email tersebut sudah digunakan oleh karyawan lain.'
                    );
                }

                $kodeJabatanLama = (string) ($terkunci->jabatan?->kode ?? '');
                $this->wajibBolehKelolaJabatan($pelaku, $kodeJabatanLama);
                $jabatanBerubah = (int) $terkunci->jabatan_id !== (int) $jabatanBaru->id;

                if ($jabatanBerubah) {
                    // Pemeriksaan pengerjaan aktif, absensi terbuka, dan admin aktif terakhir dijalankan
                    // SESUDAH kunci baris diperoleh.
                    $this->wajibTidakAdaPengerjaanAktif($terkunci, 'mengubah jabatan karyawan');
                    $this->wajibTidakAdaAbsensiTerbuka($terkunci, 'mengubah jabatan karyawan');

                    // ASUMSI A-BARU-1: karyawan yang menjadi satu-satunya admin aktif tidak boleh diganti jabatannya ke selain admin.
                    $jumlahAdminAktif = $this->hitungAdminAktif($barisTerkunci);
                    if (
                        $terkunci->is_active
                        && $kodeJabatanLama === Jabatan::KODE_ADMIN
                        && $jabatanBaru->kode !== Jabatan::KODE_ADMIN
                        && $jumlahAdminAktif <= 1
                    ) {
                        throw new AturanBisnisException(
                            AturanBisnisException::ADMIN_AKTIF_TERAKHIR,
                            'Satu-satunya admin aktif tidak boleh diganti jabatannya ke selain admin.'
                        );
                    }
                }

                $sebelum = [
                    'nama' => $terkunci->nama,
                    'email' => $terkunci->email,
                    'jabatan_kode' => $kodeJabatanLama,
                ];

                $emailBerubah = mb_strtolower((string) $terkunci->email) !== mb_strtolower($email);

                $terkunci->fill([
                    'nama' => $nama,
                    'email' => $email,
                ]);
                $forceData = [
                    'jabatan_id' => $jabatanBaru->id,
                    'bisa_kasir' => $bisaKasir !== null ? $bisaKasir : (bool) $terkunci->bisa_kasir,
                    'bisa_bar' => $bisaBar !== null ? $bisaBar : (bool) $terkunci->bisa_bar,
                ];
                if ($emailBerubah) {
                    $forceData['google_id'] = null;
                }
                $terkunci->forceFill($forceData)->save();

                $sesudah = [
                    'nama' => $terkunci->nama,
                    'email' => $terkunci->email,
                    'jabatan_kode' => $jabatanBaru->kode,
                ];

                AuditService::catat('karyawan.ubah', $terkunci, $sebelum, $sesudah, $pelaku->id);

                return $terkunci->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new AturanBisnisException(
                AturanBisnisException::EMAIL_SUDAH_DIPAKAI,
                'Alamat email tersebut sudah digunakan oleh karyawan lain.'
            );
        }
    }

    public function aturKataSandi(Karyawan $pelaku, Karyawan $karyawan, string $sandi): Karyawan
    {
        $this->wajibPengelolaKaryawan($pelaku);
        $this->validasiSandi($sandi);

        return DB::transaction(function () use ($pelaku, $karyawan, $sandi): Karyawan {
            $terkunci = Karyawan::query()->with('jabatan')->whereKey($karyawan->getKey())->lockForUpdate()->first();

            if ($terkunci === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                    'Karyawan tidak ditemukan.'
                );
            }

            $this->wajibBolehKelolaJabatan($pelaku, (string) ($terkunci->jabatan?->kode ?? ''));

            // Isi dengan teks biasa karena cast 'password' => 'hashed' pada model Karyawan akan meng-hash-nya.
            $terkunci->forceFill([
                'password' => $sandi,
            ])->save();

            // Audit tanpa data kata sandi sama sekali.
            AuditService::catat('karyawan.atur_sandi', $terkunci, null, null, $pelaku->id);

            return $terkunci->refresh();
        });
    }

    public function aturPin(Karyawan $pelaku, Karyawan $karyawan, string $pin): void
    {
        $this->wajibPengelolaKaryawan($pelaku);
        $karyawan->loadMissing('jabatan');
        $this->wajibBolehKelolaJabatan($pelaku, (string) ($karyawan->jabatan?->kode ?? ''));

        // ASUMSI A-BARU-3: buka kunci PIN sekaligus atur PIN baru dilakukan lewat PinService::atur
        // yang sudah mengosongkan pin_attempts & pin_locked_until serta mencatat audit 'pin.atur' sendiri.
        $this->pin->atur($karyawan, $pin, $pelaku);
    }

    public function nonaktifkan(Karyawan $pelaku, Karyawan $karyawan): Karyawan
    {
        $this->wajibPengelolaKaryawan($pelaku);

        return DB::transaction(function () use ($pelaku, $karyawan): Karyawan {
            // Kunci gabungan baris target dan semua admin aktif dalam SATU kueri berurutan ID naik
            // supaya dua admin yang saling menonaktifkan atau saling menurunkan jabatan serentak tidak deadlock.
            $barisTerkunci = $this->kunciTargetDanSemuaAdminAktif($karyawan);
            /** @var ?Karyawan $terkunci */
            $terkunci = $barisTerkunci->firstWhere('id', $karyawan->getKey());

            if ($terkunci === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                    'Karyawan tidak ditemukan.'
                );
            }

            $this->wajibBolehKelolaJabatan($pelaku, (string) ($terkunci->jabatan?->kode ?? ''));

            if (! $terkunci->is_active) {
                throw new AturanBisnisException(
                    AturanBisnisException::STATUS_TIDAK_VALID,
                    'Karyawan ini sudah berstatus nonaktif.'
                );
            }

            // Pemeriksaan admin aktif terakhir, diri sendiri, pengerjaan aktif, dan absensi terbuka
            // dilakukan SESUDAH kunci baris diperoleh.
            // ASUMSI A-BARU-1: satu-satunya admin aktif tidak boleh dinonaktifkan.
            $jumlahAdminAktif = $this->hitungAdminAktif($barisTerkunci);
            if ($terkunci->punyaPeran(Jabatan::KODE_ADMIN) && $jumlahAdminAktif <= 1) {
                throw new AturanBisnisException(
                    AturanBisnisException::ADMIN_AKTIF_TERAKHIR,
                    'Satu-satunya admin aktif tidak boleh dinonaktifkan.'
                );
            }

            if ((int) $terkunci->id === (int) $pelaku->id) {
                throw new AturanBisnisException(
                    AturanBisnisException::TIDAK_BOLEH_NONAKTIFKAN_DIRI_SENDIRI,
                    'Admin tidak boleh menonaktifkan akunnya sendiri.'
                );
            }

            $this->wajibTidakAdaPengerjaanAktif($terkunci, 'menonaktifkan karyawan');
            $this->wajibTidakAdaAbsensiTerbuka($terkunci, 'menonaktifkan karyawan');

            $terkunci->forceFill(['is_active' => false])->save();

            AuditService::catat(
                'karyawan.nonaktifkan',
                $terkunci,
                ['is_active' => true],
                ['is_active' => false],
                $pelaku->id
            );

            return $terkunci->refresh();
        });
    }

    public function aktifkan(Karyawan $pelaku, Karyawan $karyawan): Karyawan
    {
        $this->wajibPengelolaKaryawan($pelaku);

        return DB::transaction(function () use ($pelaku, $karyawan): Karyawan {
            $terkunci = Karyawan::query()
                ->with('jabatan')
                ->whereKey($karyawan->getKey())
                ->lockForUpdate()
                ->first();

            if ($terkunci === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                    'Karyawan tidak ditemukan.'
                );
            }

            $this->wajibBolehKelolaJabatan($pelaku, (string) ($terkunci->jabatan?->kode ?? ''));

            if ($terkunci->is_active) {
                throw new AturanBisnisException(
                    AturanBisnisException::STATUS_TIDAK_VALID,
                    'Karyawan ini sudah berstatus aktif.'
                );
            }

            $terkunci->forceFill(['is_active' => true])->save();

            AuditService::catat(
                'karyawan.aktifkan',
                $terkunci,
                ['is_active' => false],
                ['is_active' => true],
                $pelaku->id
            );

            return $terkunci->refresh();
        });
    }

    /**
     * Mengunci gabungan baris karyawan target dan seluruh baris admin aktif dalam SATU kueri
     * lockForUpdate yang diurutkan berdasarkan ID naik (orderBy('id')).
     *
     * Mengapa: bila dua admin aktif saling menonaktifkan atau saling menurunkan jabatan pada saat
     * yang sama, penguncian terpisah ("kunci target lalu kunci semua admin") dapat menimbulkan
     * urutan kunci bersilang (A mengunci B lalu menunggu A; B mengunci A lalu menunggu B -> deadlock).
     * Dengan satu kueri gabungan berurutan ID naik, kedua transaksi selalu meminta kunci baris dalam
     * urutan ID yang persis sama sehingga dieksekusi berurutan tanpa deadlock.
     *
     * @return Collection<int, Karyawan>
     */
    private function kunciTargetDanSemuaAdminAktif(Karyawan $target): Collection
    {
        return Karyawan::query()
            ->with('jabatan')
            ->where(function ($q) use ($target): void {
                $q->whereKey($target->getKey())
                    ->orWhere(function ($sub): void {
                        $sub->where('is_active', true)
                            ->whereHas('jabatan', fn ($j) => $j->where('kode', Jabatan::KODE_ADMIN));
                    });
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  Collection<int, Karyawan>  $barisTerkunci
     */
    private function hitungAdminAktif(Collection $barisTerkunci): int
    {
        return $barisTerkunci
            ->filter(fn (Karyawan $k): bool => $k->is_active && $k->punyaPeran(Jabatan::KODE_ADMIN))
            ->count();
    }

    private function wajibTidakAdaPengerjaanAktif(Karyawan $karyawan, string $tindakan): void
    {
        if (PengerjaanPesanan::query()->where('barista_id', $karyawan->id)->aktif()->exists()) {
            throw new AturanBisnisException(
                AturanBisnisException::PEKERJAAN_MASIH_AKTIF,
                "Tidak dapat {$tindakan}: karyawan masih memiliki pengerjaan pesanan yang sedang aktif."
            );
        }
    }

    private function wajibTidakAdaAbsensiTerbuka(Karyawan $karyawan, string $tindakan): void
    {
        if (Absensi::query()->where('karyawan_id', $karyawan->id)->whereNull('waktu_pulang')->exists()) {
            throw new AturanBisnisException(
                AturanBisnisException::PEKERJAAN_MASIH_AKTIF,
                "Tidak dapat {$tindakan}: karyawan masih memiliki absensi yang belum tercatat waktu pulangnya."
            );
        }
    }

    private function wajibPengelolaKaryawan(Karyawan $pelaku): void
    {
        if (! $pelaku->is_active) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Akun pelaku tidak aktif.'
            );
        }

        if (! $pelaku->punyaPeran(Jabatan::KODE_ADMIN, Jabatan::KODE_MANAJER)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya admin atau manajer yang boleh mengelola data karyawan.'
            );
        }
    }

    private function wajibBolehKelolaJabatan(Karyawan $pelaku, string $kodeJabatan): void
    {
        if ($pelaku->punyaPeran(Jabatan::KODE_ADMIN)) {
            return;
        }

        if (! in_array($kodeJabatan, self::JABATAN_KELOLA_MANAJER, true)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Manajer hanya boleh mengelola karyawan berjabatan kasir atau barista.'
            );
        }
    }

    private function namaValid(string $nama): string
    {
        $nama = trim($nama);

        if ($nama === '' || mb_strlen($nama) > 255) {
            throw new AturanBisnisException(
                AturanBisnisException::NAMA_TIDAK_VALID,
                'Nama karyawan wajib diisi dan maksimal 255 karakter.'
            );
        }

        return $nama;
    }

    private function emailValid(string $email): string
    {
        $email = trim($email);

        if ($email === '' || mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new AturanBisnisException(
                AturanBisnisException::EMAIL_TIDAK_VALID,
                'Format alamat email tidak valid.'
            );
        }

        return $email;
    }

    private function muatJabatan(string $kodeJabatan): Jabatan
    {
        $kodeJabatan = trim($kodeJabatan);

        if (! in_array($kodeJabatan, self::JABATAN_VALID, true)) {
            throw new AturanBisnisException(
                AturanBisnisException::JABATAN_TIDAK_VALID,
                'Jabatan harus salah satu dari: '.implode(', ', self::JABATAN_VALID).'.'
            );
        }

        $jabatan = Jabatan::query()->where('kode', $kodeJabatan)->first();

        if ($jabatan === null) {
            throw new AturanBisnisException(
                AturanBisnisException::JABATAN_TIDAK_VALID,
                "Data referensi jabatan [{$kodeJabatan}] belum tersedia."
            );
        }

        return $jabatan;
    }

    private function validasiSandi(string $sandi): void
    {
        // ASUMSI A-BARU-2: panjang kata sandi minimal 8 karakter (R11-1) dan maksimal 72 karakter (batas bcrypt).
        $min = max(1, (int) config('koat.karyawan.sandi_min', 8));
        $maks = max($min, (int) config('koat.karyawan.sandi_maks', 72));
        $panjangKarakter = mb_strlen($sandi);
        $panjangByte = strlen($sandi);

        if ($panjangKarakter < $min || $panjangKarakter > $maks || $panjangByte > $maks) {
            throw new AturanBisnisException(
                AturanBisnisException::SANDI_TIDAK_VALID,
                "Kata sandi harus terdiri dari {$min} sampai {$maks} karakter."
            );
        }
    }
}
