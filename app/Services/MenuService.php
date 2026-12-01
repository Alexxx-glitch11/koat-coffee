<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Menu;
use Illuminate\Support\Facades\DB;

/**
 * Pengelolaan data induk menu oleh admin (R11-3, D-17: hanya admin).
 *
 * Setiap penulisan dijalankan di dalam DB::transaction dan mencatat audit sebelum serta sesudah.
 * Mengubah harga menu hanya memperbarui baris pada tabel menu; detail_pesanan lama tetap
 * menyimpan harga_satuan dan subtotal pada saat pesanan dibuat.
 */
class MenuService
{
    public const MAKS_HARGA = 99999999;

    public function buat(
        Karyawan $pelaku,
        string $nama,
        string $kategori,
        mixed $harga,
        string $stasiun = Menu::STASIUN_BAR
    ): Menu {
        $this->wajibAdmin($pelaku);

        $namaBersih = $this->namaValid($nama);
        $kategoriInput = $this->kategoriValid($kategori);
        $hargaBulat = $this->hargaValid($harga);
        $stasiunFinal = $stasiun === Menu::STASIUN_KITCHEN ? Menu::STASIUN_KITCHEN : Menu::STASIUN_BAR;

        return DB::transaction(function () use ($pelaku, $namaBersih, $kategoriInput, $hargaBulat, $stasiunFinal): Menu {
            $kategoriFinal = $this->normalisasiKategori($kategoriInput);

            $menu = Menu::create([
                'nama' => $namaBersih,
                'kategori' => $kategoriFinal,
                'stasiun' => $stasiunFinal,
                'harga' => $hargaBulat,
                'tersedia' => true,
            ]);

            AuditService::catat(
                'menu.buat',
                $menu,
                null,
                [
                    'nama' => $menu->nama,
                    'kategori' => $menu->kategori,
                    'harga' => $hargaBulat,
                    'tersedia' => true,
                ],
                $pelaku->id
            );

            return $menu->refresh();
        });
    }

    public function ubah(
        Karyawan $pelaku,
        Menu $menu,
        string $nama,
        string $kategori,
        mixed $harga,
        ?string $stasiun = null
    ): Menu {
        $this->wajibAdmin($pelaku);

        $namaBersih = $this->namaValid($nama);
        $kategoriInput = $this->kategoriValid($kategori);
        $hargaBulat = $this->hargaValid($harga);

        return DB::transaction(function () use ($pelaku, $menu, $namaBersih, $kategoriInput, $hargaBulat, $stasiun): Menu {
            $terkunci = Menu::query()->whereKey($menu->getKey())->lockForUpdate()->first();

            if ($terkunci === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::MENU_TIDAK_DITEMUKAN,
                    'Menu tidak ditemukan.'
                );
            }

            $kategoriFinal = $this->normalisasiKategori($kategoriInput);
            $stasiunFinal = $stasiun !== null
                ? ($stasiun === Menu::STASIUN_KITCHEN ? Menu::STASIUN_KITCHEN : Menu::STASIUN_BAR)
                : ($terkunci->stasiun ?? Menu::STASIUN_BAR);

            $sebelum = [
                'nama' => $terkunci->nama,
                'kategori' => $terkunci->kategori,
                'harga' => (int) round((float) $terkunci->harga),
            ];

            $terkunci->fill([
                'nama' => $namaBersih,
                'kategori' => $kategoriFinal,
                'harga' => $hargaBulat,
            ])->save();

            $sesudah = [
                'nama' => $terkunci->nama,
                'kategori' => $terkunci->kategori,
                'harga' => $hargaBulat,
            ];

            AuditService::catat('menu.ubah', $terkunci, $sebelum, $sesudah, $pelaku->id);

            return $terkunci->refresh();
        });
    }

    public function aturTersedia(Karyawan $pelaku, Menu $menu, bool $tersedia): Menu
    {
        $this->wajibAdmin($pelaku);

        return DB::transaction(function () use ($pelaku, $menu, $tersedia): Menu {
            $terkunci = Menu::query()->whereKey($menu->getKey())->lockForUpdate()->first();

            if ($terkunci === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::MENU_TIDAK_DITEMUKAN,
                    'Menu tidak ditemukan.'
                );
            }

            $sebelum = [
                'nama' => $terkunci->nama,
                'tersedia' => (bool) $terkunci->tersedia,
            ];

            $terkunci->forceFill([
                'tersedia' => $tersedia,
            ])->save();

            $sesudah = [
                'nama' => $terkunci->nama,
                'tersedia' => $tersedia,
            ];

            AuditService::catat('menu.tersedia', $terkunci, $sebelum, $sesudah, $pelaku->id);

            return $terkunci->refresh();
        });
    }

    public function hapus(Karyawan $pelaku, Menu $menu): void
    {
        $this->wajibAdmin($pelaku);

        DB::transaction(function () use ($pelaku, $menu): void {
            $terkunci = Menu::query()->whereKey($menu->getKey())->lockForUpdate()->first();

            if ($terkunci === null) {
                throw new AturanBisnisException(
                    AturanBisnisException::MENU_TIDAK_DITEMUKAN,
                    'Menu tidak ditemukan.'
                );
            }

            $sebelum = [
                'nama' => $terkunci->nama,
                'kategori' => $terkunci->kategori,
                'harga' => (int) round((float) $terkunci->harga),
                'tersedia' => (bool) $terkunci->tersedia,
                'deleted_at' => null,
            ];

            $terkunci->delete();

            $sesudah = [
                'nama' => $terkunci->nama,
                'deleted_at' => $terkunci->deleted_at?->toDateTimeString(),
            ];

            AuditService::catat('menu.hapus', $terkunci, $sebelum, $sesudah, $pelaku->id);
        });
    }

    private function wajibAdmin(Karyawan $pelaku): void
    {
        if (! $pelaku->is_active) {
            throw new AturanBisnisException(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                'Akun pelaku tidak aktif.'
            );
        }

        // Butir TERBUKA D-17: default yang dipakai adalah admin saja yang mengelola menu.
        if (! $pelaku->punyaPeran(Jabatan::KODE_ADMIN)) {
            throw new AturanBisnisException(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                'Hanya admin yang boleh mengelola menu.'
            );
        }
    }

    private function namaValid(string $nama): string
    {
        $nama = trim($nama);

        if ($nama === '' || mb_strlen($nama) > 255) {
            throw new AturanBisnisException(
                AturanBisnisException::NAMA_TIDAK_VALID,
                'Nama menu wajib diisi dan maksimal 255 karakter.'
            );
        }

        return $nama;
    }

    private function kategoriValid(string $kategori): string
    {
        $kategori = trim($kategori);

        if ($kategori === '' || mb_strlen($kategori) > 255) {
            throw new AturanBisnisException(
                AturanBisnisException::KATEGORI_TIDAK_VALID,
                'Kategori menu wajib diisi dan maksimal 255 karakter.'
            );
        }

        return $kategori;
    }

    /**
     * ASUMSI A-BARU-4: saat menyimpan menu, kategori yang cocok dengan kategori yang sudah ada
     * (tanpa membedakan huruf besar dan kecil, setelah trim) memakai ejaan yang sudah ada supaya
     * layar /kasir tidak memecah satu kategori menjadi dua kelompok. Kategori baru disimpan
     * apa adanya setelah trim.
     */
    private function normalisasiKategori(string $kategoriBersih): string
    {
        $targetKecil = mb_strtolower($kategoriBersih);

        $daftarKategori = Menu::query()
            ->orderBy('id')
            ->pluck('kategori');

        foreach ($daftarKategori as $kategoriAda) {
            if (is_string($kategoriAda) && mb_strtolower(trim($kategoriAda)) === $targetKecil) {
                return trim($kategoriAda);
            }
        }

        return $kategoriBersih;
    }

    /**
     * Harga wajib bilangan bulat > 0 dan <= 99999999 (batas kolom decimal(10,2)).
     * Desimal ("12.5" atau 12.5), nol, negatif, dan teks ditolak.
     */
    private function hargaValid(mixed $harga): int
    {
        if (is_string($harga)) {
            $harga = trim($harga);

            if ($harga === '' || preg_match('/^\d+\z/', $harga) !== 1) {
                throw new AturanBisnisException(
                    AturanBisnisException::HARGA_TIDAK_VALID,
                    'Harga menu harus berupa bilangan bulat lebih dari 0 dan maksimal '.self::MAKS_HARGA.'.'
                );
            }

            if (strlen(ltrim($harga, '0')) > 8) {
                throw new AturanBisnisException(
                    AturanBisnisException::HARGA_TIDAK_VALID,
                    'Harga menu harus berupa bilangan bulat lebih dari 0 dan maksimal '.self::MAKS_HARGA.'.'
                );
            }

            $harga = (int) $harga;
        }

        if (! is_int($harga) || $harga < 1 || $harga > self::MAKS_HARGA) {
            throw new AturanBisnisException(
                AturanBisnisException::HARGA_TIDAK_VALID,
                'Harga menu harus berupa bilangan bulat lebih dari 0 dan maksimal '.self::MAKS_HARGA.'.'
            );
        }

        return $harga;
    }
}
