<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Jabatan;
use App\Models\Karyawan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Layanan untuk pemasangan awal sistem (pembuatan admin pertama) dan pemulihan
 * kata sandi karyawan melalui terminal PC kasir.
 */
class PemasanganService
{
    /**
     * Membuat akun admin pertama pada instalasi baru.
     *
     * Menolak jika baris jabatan admin belum dipasang (perlu ReferensiSeeder) atau
     * sudah ada karyawan aktif berjabatan admin di database.
     */
    public function buatAdminPertama(string $nama, string $email, string $sandi): Karyawan
    {
        $nama = trim($nama);
        if ($nama === '' || mb_strlen($nama) > 255) {
            throw new AturanBisnisException(
                AturanBisnisException::NAMA_TIDAK_VALID,
                'Nama admin wajib diisi dan maksimal 255 karakter.'
            );
        }

        $email = trim($email);
        if ($email === '' || mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new AturanBisnisException(
                AturanBisnisException::EMAIL_TIDAK_VALID,
                'Format alamat email tidak valid.'
            );
        }

        $this->validasiSandi($sandi);

        return DB::transaction(function () use ($nama, $email, $sandi): Karyawan {
            // Kunci baris jabatan admin untuk memastikan data referensi ada dan mencegah balapan pemasangan.
                $jabatanAdmin = Jabatan::query()->where('kode', Jabatan::KODE_ADMIN)->lockForUpdate()->first();
                if ($jabatanAdmin === null) {
                    throw new AturanBisnisException(
                        AturanBisnisException::REFERENSI_BELUM_ADA,
                        'Data referensi jabatan admin belum tersedia. Jalankan: php artisan db:seed --class=ReferensiSeeder --force'
                    );
                }

                // Tolak bila sudah ada karyawan aktif berjabatan admin (perintah ini hanya untuk pemasangan awal).
                // Kunci baris admin aktif untuk mencegah pembuatan admin ganda secara paralel.
                $adaAdminAktif = Karyawan::query()
                    ->where('jabatan_id', $jabatanAdmin->id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->exists();

                if ($adaAdminAktif) {
                    throw new AturanBisnisException(
                        AturanBisnisException::ADMIN_SUDAH_ADA,
                        'Perintah ini hanya untuk pemasangan awal, gunakan layar Karyawan.'
                    );
                }

                // Email harus unik termasuk pada baris yang terhapus lunak.
                if (Karyawan::withTrashed()->where('email', $email)->exists()) {
                    throw new AturanBisnisException(
                        AturanBisnisException::EMAIL_SUDAH_DIPAKAI,
                        'Alamat email tersebut sudah digunakan oleh karyawan lain.'
                    );
                }

                $karyawan = new Karyawan();
                // Cast 'password' => 'hashed' pada model Karyawan yang meng-hash secara otomatis.
                $karyawan->fill([
                    'nama' => $nama,
                    'email' => $email,
                    'password' => $sandi,
                ]);
                $karyawan->forceFill([
                    'jabatan_id' => $jabatanAdmin->id,
                    'is_active' => true,
                    'pin_hash' => null,
                    'pin_attempts' => 0,
                    'pin_locked_until' => null,
                ])->save();

                // Audit dengan pelaku NULL (aksi sistem).
                AuditService::catat(
                    'karyawan.buat_admin_pertama',
                    $karyawan,
                    null,
                    [
                        'nama' => $karyawan->nama,
                        'email' => $karyawan->email,
                        'jabatan_kode' => Jabatan::KODE_ADMIN,
                    ],
                    null
                );

                return $karyawan->refresh();
            });
    }

    /**
     * Mengatur ulang kata sandi karyawan melalui terminal PC kasir.
     *
     * Karyawan dicari berdasarkan email (baris terhapus lunak dianggap tidak ada).
     * Tidak mengubah is_active, jabatan, maupun PIN.
     */
    public function aturSandiTerminal(string $email, string $sandi): Karyawan
    {
        $email = trim($email);
        $this->validasiSandi($sandi);

        return DB::transaction(function () use ($email, $sandi): Karyawan {
            /** @var ?Karyawan $karyawan */
            $karyawan = Karyawan::query()->where('email', $email)->lockForUpdate()->first();
            if ($karyawan === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::KARYAWAN_TIDAK_DITEMUKAN,
                    "Karyawan dengan email [{$email}] tidak ditemukan."
                );
            }

            // Cast 'password' => 'hashed' pada model Karyawan yang meng-hash teks sandi secara otomatis.
            $karyawan->forceFill([
                'password' => $sandi,
            ])->save();

            // Audit dengan pelaku NULL, tanpa data kata sandi sama sekali.
            AuditService::catat(
                'karyawan.atur_sandi_terminal',
                $karyawan,
                null,
                null,
                null
            );

            return $karyawan->refresh();
        });
    }

    private function validasiSandi(string $sandi): void
    {
        // ASUMSI A-BARU-2: batas panjang kata sandi mengikuti config koat.karyawan.sandi_min dan sandi_maks.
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
