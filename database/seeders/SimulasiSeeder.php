<?php

namespace Database\Seeders;

use App\Models\Absensi;
use App\Models\IzinPulangAwal;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Kriteria;
use App\Models\Menu;
use App\Models\Penilaian;
use App\Models\PeriodePenilaian;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Models\Shift;
use App\Services\KlasifikasiService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Seeder data simulasi satu bulan penuh pada bulan kalender lalu untuk pengujian alur penuh DSS SAW.
 *
 * CATATAN PENTING:
 * - Hanya dijalankan manual: php artisan db:seed --class=SimulasiSeeder (R12-1).
 * - Semua angka volume di bawah adalah ASUMSI SIMULASI (R12-4), bukan data operasional nyata Koat Coffee.
 * - Tidak menulis ke tabel audit_log karena penyisipan memakai DB::table()->insert() langsung (A-BARU-3).
 */
class SimulasiSeeder extends Seeder
{
    public const LABEL_SIMULASI = ' [SIMULASI]';

    // =========================================================================
    // BLOK KONSTANTA VOLUME & PARAMETER SIMULASI (R12-4)
    // =========================================================================
    public const SEED_ACAK = 20261112; // ASUMSI SIMULASI: seed tetap untuk determinisme RNG.
    public const PASSWORD_SIMULASI = 'password'; // ASUMSI SIMULASI: kata sandi seragam akun simulasi (A-BARU-1).
    public const PIN_SIMULASI = '1234'; // ASUMSI SIMULASI: PIN kiosk seragam akun simulasi (A-BARU-1).

    public const HARI_KERJA_PENUH = 20; // ASUMSI SIMULASI: jumlah hari terjadwal bulan lalu untuk Barista 1-4 & Kasir 1 (> min_shift 8).
    public const HARI_SHIFT_PAGI_BERSAMA = 14; // ASUMSI SIMULASI: hari 1..14 di Shift Pagi agar syarat shift bersama sejawat (>= 5) terpenuhi.
    public const HARI_KERJA_BARISTA_LIMA = 5; // ASUMSI SIMULASI: Barista Lima hanya hadir 5 shift (< min_shift 8 -> NULL).

    public const TERLAMBAT_BARISTA_DUA_HARI = 7; // ASUMSI SIMULASI: Barista Dua terlambat pada 7 dari 20 hari hadir.
    public const TERLAMBAT_BARISTA_TIGA_HARI = 1; // ASUMSI SIMULASI: Barista Tiga terlambat pada 1 dari 20 hari hadir.
    public const TERLAMBAT_BARISTA_EMPAT_HARI = 3; // ASUMSI SIMULASI: Barista Empat terlambat pada 3 dari 16 hari hadir.

    public const ALPA_BARISTA_EMPAT_HARI = 3; // ASUMSI SIMULASI: Barista Empat memiliki tepat 3 jadwal berstatus alpa (R12-6).
    public const IZIN_BARISTA_EMPAT_HARI = 1; // ASUMSI SIMULASI: 1 jadwal alpa dikoreksi menjadi izin sakit pada Barista Empat (R12-6, R12-7).
    public const PULANG_AWAL_TANPA_IZIN_EMPAT = 1; // ASUMSI SIMULASI: 1 hari pulang awal tanpa izin pada Barista Empat (R12-6).
    public const PULANG_AWAL_IZIN_DISETUJUI_EMPAT = 1; // ASUMSI SIMULASI: 1 hari pulang awal dengan izin disetujui pada Barista Empat (R12-6).

    public const PESANAN_BARISTA_SATU = 23; // ASUMSI SIMULASI: 23 pesanan x 2 item = 46 item (> min_item 30).
    public const PESANAN_BARISTA_DUA = 23; // ASUMSI SIMULASI: 23 pesanan x 2 item = 46 item (> min_item 30).
    public const PESANAN_BARISTA_TIGA = 23; // ASUMSI SIMULASI: 23 pesanan x 2 item = 46 item (> min_item 30).
    public const PESANAN_BARISTA_EMPAT = 22; // ASUMSI SIMULASI: 22 pesanan x 2 item = 44 item (> min_item 30).
    public const PESANAN_BARISTA_LIMA = 5; // ASUMSI SIMULASI: 5 pesanan x 2 item = 10 item (< min_item 30 -> NULL).
    public const ITEM_PER_PESANAN_SELESAI = 2; // ASUMSI SIMULASI: jumlah item per pesanan selesai agar total item tiap barista 1-4 >= 44.

    public const VOID_SALAH_INPUT_BULAN_LALU = 3; // ASUMSI SIMULASI: tepat 3 pesanan void berkategori salah_input (R12-6).
    public const VOID_PELANGGAN_BATAL_BULAN_LALU = 1; // ASUMSI SIMULASI: tepat 1 pesanan void berkategori pelanggan_batal (R12-6).

    public const REMAKE_PERMINTAAN_PELANGGAN_DUA = 1; // ASUMSI SIMULASI: tepat 1 remake permintaan_pelanggan pada Barista Dua (R12-7).
    public const REMAKE_SALAH_BUAT_TIGA = 5; // ASUMSI SIMULASI: 5 kejadian remake salah_buat pada Barista Tiga (R12-6).
    public const REMAKE_SALAH_BUAT_EMPAT = 1; // ASUMSI SIMULASI: 1 kejadian remake salah_buat pada Barista Empat (R12-6).

    public const DURASI_ITEM_BARISTA_SATU_MIN = 52; // ASUMSI SIMULASI: rentang durasi detik/item Barista Satu (cepat).
    public const DURASI_ITEM_BARISTA_SATU_MAKS = 64; // ASUMSI SIMULASI: rentang durasi detik/item Barista Satu (cepat).
    public const DURASI_ITEM_BARISTA_DUA_MIN = 55; // ASUMSI SIMULASI: rentang durasi detik/item Barista Dua (cepat).
    public const DURASI_ITEM_BARISTA_DUA_MAKS = 67; // ASUMSI SIMULASI: rentang durasi detik/item Barista Dua (cepat).
    public const DURASI_ITEM_BARISTA_TIGA_MIN = 110; // ASUMSI SIMULASI: rentang durasi detik/item Barista Tiga (rata-rata).
    public const DURASI_ITEM_BARISTA_TIGA_MAKS = 126; // ASUMSI SIMULASI: rentang durasi detik/item Barista Tiga (rata-rata).
    public const DURASI_ITEM_BARISTA_EMPAT_MIN = 185; // ASUMSI SIMULASI: rentang durasi detik/item Barista Empat (lambat).
    public const DURASI_ITEM_BARISTA_EMPAT_MAKS = 205; // ASUMSI SIMULASI: rentang durasi detik/item Barista Empat (lambat).
    public const DURASI_ITEM_BARISTA_LIMA_MIN = 95; // ASUMSI SIMULASI: rentang durasi detik/item Barista Lima (sampel kurang).
    public const DURASI_ITEM_BARISTA_LIMA_MAKS = 115; // ASUMSI SIMULASI: rentang durasi detik/item Barista Lima (sampel kurang).

    public const SKOR_SEJAWAT_MIN = 3; // ASUMSI SIMULASI: batas bawah skor acak penilaian sejawat (A-BARU-5).
    public const SKOR_SEJAWAT_MAKS = 5; // ASUMSI SIMULASI: batas atas skor acak penilaian sejawat (A-BARU-5).
    public const UKURAN_CHUNK_INSERT = 200; // ASUMSI SIMULASI: ukuran batch penyisipan DB::table()->insert().

    /**
     * Menambahkan akhiran ' [SIMULASI]' tepat satu kali (tidak pernah menggandakan label).
     */
    public static function berlabelSimulasi(string $nama): string
    {
        $bersih = rtrim($nama);

        if (str_ends_with($bersih, self::LABEL_SIMULASI)) {
            return $bersih;
        }

        return $bersih.self::LABEL_SIMULASI;
    }

    public function run(): void
    {
        // 1. Penjaga (a): tolak bila APP_ENV=production (R12-2).
        if (app()->isProduction()) {
            throw new RuntimeException(
                'SimulasiSeeder ditolak: seeder simulasi tidak boleh dijalankan pada lingkungan production.'
            );
        }

        // 2. Penjaga (b): periksa nama database aktual dari koneksi aktif, BUKAN dari config() (R12-2).
        $namaDatabase = (string) DB::connection()->getDatabaseName();
        if (! str_ends_with($namaDatabase, '_coba') && ! str_ends_with($namaDatabase, '_simulasi')) {
            throw new RuntimeException(
                "SimulasiSeeder ditolak: nama database aktif [{$namaDatabase}] harus berakhiran '_coba' atau '_simulasi'."
            );
        }

        // 3. Penjaga (c): tolak bila sudah ada karyawan berlabel [SIMULASI] termasuk soft-deleted (R12-2).
        if (Karyawan::withTrashed()->where('nama', 'like', '%'.self::LABEL_SIMULASI)->exists()) {
            throw new RuntimeException(
                'SimulasiSeeder ditolak: data berlabel [SIMULASI] sudah ada di dalam database ini.'
            );
        }

        // 4. Penjaga (d): tolak bila hari ini belum melewati masa pengajuan izin retroaktif bulan lalu (A-BARU-4).
        $sekarang = Carbon::now();
        $awalBulanLalu = $sekarang->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay();
        $akhirBulanLalu = $sekarang->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay();
        $maksRetroaktifHari = (int) config('koat.izin.maks_retroaktif_hari', 2);
        $batasFinalBulanLalu = $akhirBulanLalu->copy()->endOfDay()->addDays($maksRetroaktifHari);
        $tanggalPalingCepat = $akhirBulanLalu->copy()->startOfDay()->addDays($maksRetroaktifHari + 1)->toDateString();

        if ($sekarang->lessThanOrEqualTo($batasFinalBulanLalu)) {
            throw new RuntimeException(
                "SimulasiSeeder ditolak: masa pengajuan izin retroaktif bulan lalu ({$maksRetroaktifHari} hari sejak "
                ."{$akhirBulanLalu->toDateString()}) belum berakhir. Seeder paling cepat dapat dijalankan pada tanggal {$tanggalPalingCepat}."
            );
        }

        // 5. Penjaga (e): pastikan data referensi dasar dari ReferensiSeeder sudah tersedia.
        $kodeJabatanWajib = [
            Jabatan::KODE_ADMIN,
            Jabatan::KODE_MANAJER,
            Jabatan::KODE_BARISTA,
            Jabatan::KODE_KASIR,
        ];
        $petaJabatan = Jabatan::query()->whereIn('kode', $kodeJabatanWajib)->pluck('id', 'kode');
        $jabatanKurang = array_diff($kodeJabatanWajib, $petaJabatan->keys()->all());
        $petaShift = Shift::query()->whereIn('nama', ['Pagi', 'Siang'])->get()->keyBy('nama');
        $jumlahKriteriaAktif = Kriteria::query()->where('is_active', true)->count();

        if ($jabatanKurang !== [] || $petaShift->count() < 2 || $jumlahKriteriaAktif === 0) {
            throw new RuntimeException(
                'SimulasiSeeder ditolak: data referensi dasar (Jabatan, Shift Pagi/Siang, atau Kriteria) belum tersedia. '
                .'Jalankan ReferensiSeeder terlebih dahulu.'
            );
        }

        mt_srand(self::SEED_ACAK);

        DB::transaction(function () use ($awalBulanLalu, $akhirBulanLalu, $sekarang, $petaJabatan, $petaShift): void {
            $waktuAcuan = $awalBulanLalu->copy()->format('Y-m-d H:i:s');

            // -----------------------------------------------------------------
            // A. KARYAWAN SIMULASI (R12-3, R12-6, A-BARU-1)
            // -----------------------------------------------------------------
            $passwordHash = Hash::make(self::PASSWORD_SIMULASI);
            $pinHash = Hash::make(self::PIN_SIMULASI);

            $definisiStaf = [
                'admin' => ['nama' => 'Admin Simulasi', 'email' => 'admin@simulasi.test', 'jabatan' => Jabatan::KODE_ADMIN],
                'manajer' => ['nama' => 'Manajer Simulasi', 'email' => 'manajer@simulasi.test', 'jabatan' => Jabatan::KODE_MANAJER],
                'barista1' => ['nama' => 'Barista Satu', 'email' => 'barista1@simulasi.test', 'jabatan' => Jabatan::KODE_BARISTA],
                'barista2' => ['nama' => 'Barista Dua', 'email' => 'barista2@simulasi.test', 'jabatan' => Jabatan::KODE_BARISTA],
                'barista3' => ['nama' => 'Barista Tiga', 'email' => 'barista3@simulasi.test', 'jabatan' => Jabatan::KODE_BARISTA],
                'barista4' => ['nama' => 'Barista Empat', 'email' => 'barista4@simulasi.test', 'jabatan' => Jabatan::KODE_BARISTA],
                'barista5' => ['nama' => 'Barista Lima', 'email' => 'barista5@simulasi.test', 'jabatan' => Jabatan::KODE_BARISTA],
                'kasir1' => ['nama' => 'Kasir Satu', 'email' => 'kasir1@simulasi.test', 'jabatan' => Jabatan::KODE_KASIR],
            ];

            $barisKaryawan = [];
            foreach ($definisiStaf as $info) {
                $barisKaryawan[] = [
                    'jabatan_id' => (int) $petaJabatan[$info['jabatan']],
                    'nama' => self::berlabelSimulasi($info['nama']),
                    'email' => $info['email'],
                    'password' => $passwordHash,
                    'pin_hash' => $pinHash,
                    'pin_attempts' => 0,
                    'pin_locked_until' => null,
                    'is_active' => true,
                    'remember_token' => null,
                    'created_at' => $waktuAcuan,
                    'updated_at' => $waktuAcuan,
                    'deleted_at' => null,
                ];
            }
            $this->insertChunked('karyawan', $barisKaryawan);

            $idPerEmail = DB::table('karyawan')
                ->whereIn('email', array_column($definisiStaf, 'email'))
                ->pluck('id', 'email');

            $idStaf = [];
            foreach ($definisiStaf as $kunci => $info) {
                $idStaf[$kunci] = (int) $idPerEmail[$info['email']];
            }

            // -----------------------------------------------------------------
            // B. 13 MENU SIMULASI (R12-3)
            // -----------------------------------------------------------------
            $daftarMenuMentah = [
                ['nama' => 'Espresso Koat', 'kategori' => 'kopi', 'harga' => 18000],
                ['nama' => 'Americano Dingin', 'kategori' => 'kopi', 'harga' => 22000],
                ['nama' => 'Kopi Susu Koat Gula Aren', 'kategori' => 'kopi', 'harga' => 25000],
                ['nama' => 'Cappuccino Klasik', 'kategori' => 'kopi', 'harga' => 27000],
                ['nama' => 'Caffe Latte', 'kategori' => 'kopi', 'harga' => 27000],
                ['nama' => 'Caramel Macchiato', 'kategori' => 'kopi', 'harga' => 30000],
                ['nama' => 'V60 Manual Brew', 'kategori' => 'kopi', 'harga' => 28000],
                ['nama' => 'Matcha Latte Koat', 'kategori' => 'non_kopi', 'harga' => 26000],
                ['nama' => 'Cokelat Klasik Dingin', 'kategori' => 'non_kopi', 'harga' => 25000],
                ['nama' => 'Red Velvet Latte', 'kategori' => 'non_kopi', 'harga' => 26000],
                ['nama' => 'Lemon Tea Segar', 'kategori' => 'non_kopi', 'harga' => 20000],
                ['nama' => 'Croissant Mentega', 'kategori' => 'makanan', 'harga' => 22000],
                ['nama' => 'Kentang Goreng Koat', 'kategori' => 'makanan', 'harga' => 24000],
            ];

            $barisMenu = [];
            foreach ($daftarMenuMentah as $m) {
                $barisMenu[] = [
                    'nama' => self::berlabelSimulasi($m['nama']),
                    'kategori' => $m['kategori'],
                    'harga' => $m['harga'],
                    'tersedia' => true,
                    'created_at' => $waktuAcuan,
                    'updated_at' => $waktuAcuan,
                    'deleted_at' => null,
                ];
            }
            $this->insertChunked('menu', $barisMenu);

            $menuSimulasi = Menu::query()
                ->where('nama', 'like', '%'.self::LABEL_SIMULASI)
                ->orderBy('id')
                ->get(['id', 'harga'])
                ->map(fn ($m) => ['id' => (int) $m->id, 'harga' => (float) $m->harga])
                ->values()
                ->all();

            // -----------------------------------------------------------------
            // C. JADWAL KERJA, ABSENSI, DAN IZIN PULANG AWAL BULAN LALU (R12-5..R12-7)
            // -----------------------------------------------------------------
            $shiftPagiId = (int) $petaShift['Pagi']->id;
            $shiftSiangId = (int) $petaShift['Siang']->id;

            $barisJadwal = [];
            $rencanaAbsensi = [];
            $rencanaIzinPulangAwal = [];
            $petaHadirBulanLalu = [];

            // 1) Kasir Satu: hadir tepat waktu pada hari 1..20 di Shift Pagi (08:00 - 16:00).
            for ($hari = 1; $hari <= self::HARI_KERJA_PENUH; $hari++) {
                $tgl = $awalBulanLalu->copy()->addDays($hari - 1);
                $tglStr = $tgl->toDateString();
                $masuk = $tgl->copy()->setTime(7, 52, 0);
                $pulang = $tgl->copy()->setTime(16, 5, 0);

                $barisJadwal[] = [
                    'karyawan_id' => $idStaf['kasir1'],
                    'shift_id' => $shiftPagiId,
                    'tanggal' => $tglStr,
                    'status' => JadwalKerja::STATUS_HADIR,
                    'created_at' => $masuk->format('Y-m-d H:i:s'),
                    'updated_at' => $pulang->format('Y-m-d H:i:s'),
                ];

                $rencanaAbsensi[] = [
                    'karyawan_id' => $idStaf['kasir1'],
                    'tanggal' => $tglStr,
                    'waktu_masuk' => $masuk->format('Y-m-d H:i:s'),
                    'waktu_pulang' => $pulang->format('Y-m-d H:i:s'),
                    'terlambat' => false,
                    'keterlambatan_menit' => 0,
                    'pulang_awal' => false,
                    'metode' => Absensi::METODE_TOMBOL_WIFI,
                    'ip_address' => '192.168.1.10',
                ];

                $petaHadirBulanLalu['kasir1'][$hari] = ['tanggal' => $tglStr, 'masuk' => $masuk, 'pulang' => $pulang];
            }

            // 2) Barista Satu, Dua, Tiga: hadir pada hari 1..20 (hari 1..14 Shift Pagi 08:00-16:00, hari 15..20 Shift Siang 16:00-00:00).
            $konfigTigaBarista = [
                'barista1' => ['hari_terlambat' => 0, 'menit_terlambat' => 0],
                'barista2' => ['hari_terlambat' => self::TERLAMBAT_BARISTA_DUA_HARI, 'menit_terlambat' => 25],
                'barista3' => ['hari_terlambat' => self::TERLAMBAT_BARISTA_TIGA_HARI, 'menit_terlambat' => 20],
            ];

            foreach ($konfigTigaBarista as $kunciBarista => $cfg) {
                for ($hari = 1; $hari <= self::HARI_KERJA_PENUH; $hari++) {
                    $tgl = $awalBulanLalu->copy()->addDays($hari - 1);
                    $tglStr = $tgl->toDateString();
                    $pakaiPagi = $hari <= self::HARI_SHIFT_PAGI_BERSAMA;
                    $shiftId = $pakaiPagi ? $shiftPagiId : $shiftSiangId;
                    $jamMulaiShift = $pakaiPagi ? 8 : 16;

                    $isTerlambat = $hari <= $cfg['hari_terlambat'];
                    $menitLambat = $isTerlambat ? (int) $cfg['menit_terlambat'] : 0;

                    $masuk = $isTerlambat
                        ? $tgl->copy()->setTime($jamMulaiShift, $menitLambat, 0)
                        : $tgl->copy()->setTime($jamMulaiShift - 1, 50 + ($hari % 7), 0);
                    $pulang = $pakaiPagi
                        ? $tgl->copy()->setTime(16, 4 + ($hari % 6), 0)
                        : $tgl->copy()->addDay()->setTime(0, 4 + ($hari % 6), 0);

                    $barisJadwal[] = [
                        'karyawan_id' => $idStaf[$kunciBarista],
                        'shift_id' => $shiftId,
                        'tanggal' => $tglStr,
                        'status' => JadwalKerja::STATUS_HADIR,
                        'created_at' => $masuk->format('Y-m-d H:i:s'),
                        'updated_at' => $pulang->format('Y-m-d H:i:s'),
                    ];

                    $rencanaAbsensi[] = [
                        'karyawan_id' => $idStaf[$kunciBarista],
                        'tanggal' => $tglStr,
                        'waktu_masuk' => $masuk->format('Y-m-d H:i:s'),
                        'waktu_pulang' => $pulang->format('Y-m-d H:i:s'),
                        'terlambat' => $isTerlambat,
                        'keterlambatan_menit' => $menitLambat,
                        'pulang_awal' => false,
                        'metode' => Absensi::METODE_TOMBOL_WIFI,
                        'ip_address' => '192.168.1.11',
                    ];

                    $petaHadirBulanLalu[$kunciBarista][$hari] = ['tanggal' => $tglStr, 'masuk' => $masuk, 'pulang' => $pulang];
                }
            }

            // 3) Barista Empat: 20 hari terjadwal:
            //    - Hari 1..16: hadir (1..14 Shift Pagi 08:00-16:00, 15..16 Shift Siang 16:00-00:00; terlambat hari 1..3;
            //      hari 15 pulang awal tanpa izin; hari 16 pulang awal dengan izin disetujui).
            //    - Hari 17..19: tepat 3 alpa (Shift Siang, tanpa baris absensi).
            //    - Hari 20: tepat 1 izin (alpa dikoreksi menjadi izin sakit, tanpa baris absensi).
            $jumlahHadirEmpat = self::HARI_KERJA_PENUH - self::ALPA_BARISTA_EMPAT_HARI - self::IZIN_BARISTA_EMPAT_HARI; // 16

            for ($hari = 1; $hari <= self::HARI_KERJA_PENUH; $hari++) {
                $tgl = $awalBulanLalu->copy()->addDays($hari - 1);
                $tglStr = $tgl->toDateString();
                $pakaiPagi = $hari <= self::HARI_SHIFT_PAGI_BERSAMA;
                $shiftId = $pakaiPagi ? $shiftPagiId : $shiftSiangId;
                $jamMulaiShift = $pakaiPagi ? 8 : 16;

                if ($hari <= $jumlahHadirEmpat) {
                    $isTerlambat = $hari <= self::TERLAMBAT_BARISTA_EMPAT_HARI;
                    $menitLambat = $isTerlambat ? 22 : 0;
                    $masuk = $isTerlambat
                        ? $tgl->copy()->setTime($jamMulaiShift, $menitLambat, 0)
                        : $tgl->copy()->setTime($jamMulaiShift - 1, 53, 0);

                    $isPulangAwalTanpaIzin = ($hari === $jumlahHadirEmpat - 1);
                    $isPulangAwalDenganIzin = ($hari === $jumlahHadirEmpat);
                    $isPulangAwal = $isPulangAwalTanpaIzin || $isPulangAwalDenganIzin;

                    if ($isPulangAwal) {
                        $pulang = $pakaiPagi
                            ? $tgl->copy()->setTime(15, 0, 0)
                            : $tgl->copy()->setTime(23, 0, 0);
                    } else {
                        $pulang = $pakaiPagi
                            ? $tgl->copy()->setTime(16, 5, 0)
                            : $tgl->copy()->addDay()->setTime(0, 5, 0);
                    }

                    $barisJadwal[] = [
                        'karyawan_id' => $idStaf['barista4'],
                        'shift_id' => $shiftId,
                        'tanggal' => $tglStr,
                        'status' => JadwalKerja::STATUS_HADIR,
                        'created_at' => $masuk->format('Y-m-d H:i:s'),
                        'updated_at' => $pulang->format('Y-m-d H:i:s'),
                    ];

                    $rencanaAbsensi[] = [
                        'karyawan_id' => $idStaf['barista4'],
                        'tanggal' => $tglStr,
                        'waktu_masuk' => $masuk->format('Y-m-d H:i:s'),
                        'waktu_pulang' => $pulang->format('Y-m-d H:i:s'),
                        'terlambat' => $isTerlambat,
                        'keterlambatan_menit' => $menitLambat,
                        'pulang_awal' => $isPulangAwal,
                        'metode' => Absensi::METODE_TOMBOL_WIFI,
                        'ip_address' => '192.168.1.12',
                    ];

                    if ($isPulangAwalDenganIzin) {
                        $waktuSetuju = $pulang->copy()->subMinutes(15)->format('Y-m-d H:i:s');
                        $rencanaIzinPulangAwal[] = [
                            'karyawan_id' => $idStaf['barista4'],
                            'tanggal' => $tglStr,
                            'kategori_alasan' => IzinPulangAwal::ALASAN_SAKIT,
                            'keterangan' => 'Izin pulang lebih awal karena sakit kepala dan perlu istirahat.',
                            'status' => IzinPulangAwal::STATUS_DISETUJUI,
                            'disetujui_oleh' => $idStaf['manajer'],
                            'waktu_disetujui' => $waktuSetuju,
                            'retroaktif' => false,
                            'created_at' => $waktuSetuju,
                            'updated_at' => $waktuSetuju,
                        ];
                    }

                    $petaHadirBulanLalu['barista4'][$hari] = ['tanggal' => $tglStr, 'masuk' => $masuk, 'pulang' => $pulang];
                } elseif ($hari <= $jumlahHadirEmpat + self::ALPA_BARISTA_EMPAT_HARI) {
                    $waktuCatat = $tgl->copy()->setTime(23, 30, 0)->format('Y-m-d H:i:s');
                    $barisJadwal[] = [
                        'karyawan_id' => $idStaf['barista4'],
                        'shift_id' => $shiftId,
                        'tanggal' => $tglStr,
                        'status' => JadwalKerja::STATUS_ALPA,
                        'created_at' => $waktuCatat,
                        'updated_at' => $waktuCatat,
                    ];
                } else {
                    $waktuCatat = $tgl->copy()->setTime(23, 30, 0)->format('Y-m-d H:i:s');
                    $barisJadwal[] = [
                        'karyawan_id' => $idStaf['barista4'],
                        'shift_id' => $shiftId,
                        'tanggal' => $tglStr,
                        'status' => JadwalKerja::STATUS_IZIN,
                        'created_at' => $waktuCatat,
                        'updated_at' => $waktuCatat,
                    ];
                }
            }

            // 4) Barista Lima: hanya hadir 5 shift pada hari 1..5 di Shift Pagi (< min_shift 8).
            for ($hari = 1; $hari <= self::HARI_KERJA_BARISTA_LIMA; $hari++) {
                $tgl = $awalBulanLalu->copy()->addDays($hari - 1);
                $tglStr = $tgl->toDateString();
                $masuk = $tgl->copy()->setTime(7, 55, 0);
                $pulang = $tgl->copy()->setTime(16, 3, 0);

                $barisJadwal[] = [
                    'karyawan_id' => $idStaf['barista5'],
                    'shift_id' => $shiftPagiId,
                    'tanggal' => $tglStr,
                    'status' => JadwalKerja::STATUS_HADIR,
                    'created_at' => $masuk->format('Y-m-d H:i:s'),
                    'updated_at' => $pulang->format('Y-m-d H:i:s'),
                ];

                $rencanaAbsensi[] = [
                    'karyawan_id' => $idStaf['barista5'],
                    'tanggal' => $tglStr,
                    'waktu_masuk' => $masuk->format('Y-m-d H:i:s'),
                    'waktu_pulang' => $pulang->format('Y-m-d H:i:s'),
                    'terlambat' => false,
                    'keterlambatan_menit' => 0,
                    'pulang_awal' => false,
                    'metode' => Absensi::METODE_TOMBOL_WIFI,
                    'ip_address' => '192.168.1.15',
                ];

                $petaHadirBulanLalu['barista5'][$hari] = ['tanggal' => $tglStr, 'masuk' => $masuk, 'pulang' => $pulang];
            }

            // 5) Jadwal hadir minimal bulan berjalan pada tanggal 1 untuk Kasir Satu & Barista Satu.
            $tglBulanIni = $sekarang->copy()->startOfMonth()->startOfDay();
            $tglBulanIniStr = $tglBulanIni->toDateString();
            $masukIni = $tglBulanIni->copy()->setTime(7, 54, 0);
            $pulangIni = $tglBulanIni->copy()->setTime(16, 4, 0);

            foreach (['kasir1', 'barista1'] as $kunciHadirIni) {
                $barisJadwal[] = [
                    'karyawan_id' => $idStaf[$kunciHadirIni],
                    'shift_id' => $shiftPagiId,
                    'tanggal' => $tglBulanIniStr,
                    'status' => JadwalKerja::STATUS_HADIR,
                    'created_at' => $masukIni->format('Y-m-d H:i:s'),
                    'updated_at' => $pulangIni->format('Y-m-d H:i:s'),
                ];

                $rencanaAbsensi[] = [
                    'karyawan_id' => $idStaf[$kunciHadirIni],
                    'tanggal' => $tglBulanIniStr,
                    'waktu_masuk' => $masukIni->format('Y-m-d H:i:s'),
                    'waktu_pulang' => $pulangIni->format('Y-m-d H:i:s'),
                    'terlambat' => false,
                    'keterlambatan_menit' => 0,
                    'pulang_awal' => false,
                    'metode' => Absensi::METODE_TOMBOL_WIFI,
                    'ip_address' => '192.168.1.20',
                ];
            }

            $this->insertChunked('jadwal_kerja', $barisJadwal);

            $petaJadwalId = [];
            $semuaJadwal = DB::table('jadwal_kerja')
                ->whereIn('karyawan_id', array_values($idStaf))
                ->get(['id', 'karyawan_id', 'tanggal']);
            foreach ($semuaJadwal as $j) {
                $petaJadwalId[$j->karyawan_id.'|'.$j->tanggal] = (int) $j->id;
            }

            $barisAbsensi = [];
            foreach ($rencanaAbsensi as $ra) {
                $jadwalId = $petaJadwalId[$ra['karyawan_id'].'|'.$ra['tanggal']];
                $barisAbsensi[] = [
                    'jadwal_kerja_id' => $jadwalId,
                    'karyawan_id' => $ra['karyawan_id'],
                    'waktu_masuk' => $ra['waktu_masuk'],
                    'waktu_pulang' => $ra['waktu_pulang'],
                    'terlambat' => $ra['terlambat'],
                    'keterlambatan_menit' => $ra['keterlambatan_menit'],
                    'pulang_awal' => $ra['pulang_awal'],
                    'metode' => $ra['metode'],
                    'ip_address' => $ra['ip_address'],
                    'created_at' => $ra['waktu_masuk'],
                    'updated_at' => $ra['waktu_pulang'],
                ];
            }
            $this->insertChunked('absensi', $barisAbsensi);

            $barisIzinPulangAwal = [];
            foreach ($rencanaIzinPulangAwal as $ri) {
                $jadwalId = $petaJadwalId[$ri['karyawan_id'].'|'.$ri['tanggal']];
                $barisIzinPulangAwal[] = [
                    'karyawan_id' => $ri['karyawan_id'],
                    'jadwal_kerja_id' => $jadwalId,
                    'kategori_alasan' => $ri['kategori_alasan'],
                    'keterangan' => $ri['keterangan'],
                    'status' => $ri['status'],
                    'disetujui_oleh' => $ri['disetujui_oleh'],
                    'waktu_disetujui' => $ri['waktu_disetujui'],
                    'retroaktif' => $ri['retroaktif'],
                    'created_at' => $ri['created_at'],
                    'updated_at' => $ri['updated_at'],
                ];
            }
            $this->insertChunked('izin_pulang_awal', $barisIzinPulangAwal);

            // -----------------------------------------------------------------
            // D. PESANAN, DETAIL PESANAN, DAN PENGERJAAN PESANAN
            //    (R12-5, R12-6, R12-7)
            //    PENTING: kolom virtual barista_aktif dan pesanan_aktif TIDAK
            //    PERNAH disertakan pada INSERT pengerjaan_pesanan.
            // -----------------------------------------------------------------
            $rencanaPesananBarista = [
                [
                    'kunci' => 'barista1',
                    'jumlah_pesanan' => self::PESANAN_BARISTA_SATU,
                    'maks_hari' => self::HARI_SHIFT_PAGI_BERSAMA,
                    'durasi_min' => self::DURASI_ITEM_BARISTA_SATU_MIN,
                    'durasi_maks' => self::DURASI_ITEM_BARISTA_SATU_MAKS,
                    'remake' => [],
                ],
                [
                    'kunci' => 'barista2',
                    'jumlah_pesanan' => self::PESANAN_BARISTA_DUA,
                    'maks_hari' => self::HARI_SHIFT_PAGI_BERSAMA,
                    'durasi_min' => self::DURASI_ITEM_BARISTA_DUA_MIN,
                    'durasi_maks' => self::DURASI_ITEM_BARISTA_DUA_MAKS,
                    'remake' => [
                        1 => [
                            'kategori' => KlasifikasiService::REMAKE_PERMINTAAN_PELANGGAN,
                            'alasan' => 'Pelanggan meminta penyesuaian tingkat kemanisan setelah mencicipi.',
                        ],
                    ],
                ],
                [
                    'kunci' => 'barista3',
                    'jumlah_pesanan' => self::PESANAN_BARISTA_TIGA,
                    'maks_hari' => self::HARI_SHIFT_PAGI_BERSAMA,
                    'durasi_min' => self::DURASI_ITEM_BARISTA_TIGA_MIN,
                    'durasi_maks' => self::DURASI_ITEM_BARISTA_TIGA_MAKS,
                    'remake' => [
                        1 => ['kategori' => KlasifikasiService::REMAKE_SALAH_BUAT, 'alasan' => 'Salah takaran sirup gula aren pada minuman.'],
                        2 => ['kategori' => KlasifikasiService::REMAKE_SALAH_BUAT, 'alasan' => 'Tertukar susu full cream dengan oat milk pesanan pelanggan.'],
                        3 => ['kategori' => KlasifikasiService::REMAKE_SALAH_BUAT, 'alasan' => 'Pesanan panas dibuat menjadi dingin (salah baca struk).'],
                        4 => ['kategori' => KlasifikasiService::REMAKE_SALAH_BUAT, 'alasan' => 'Espresso terlalu gosong dan pahit, perlu diekstrak ulang.'],
                        5 => ['kategori' => KlasifikasiService::REMAKE_SALAH_BUAT, 'alasan' => 'Salah varian minuman (matcha dibuat red velvet).'],
                    ],
                ],
                [
                    'kunci' => 'barista4',
                    'jumlah_pesanan' => self::PESANAN_BARISTA_EMPAT,
                    'maks_hari' => self::HARI_SHIFT_PAGI_BERSAMA,
                    'durasi_min' => self::DURASI_ITEM_BARISTA_EMPAT_MIN,
                    'durasi_maks' => self::DURASI_ITEM_BARISTA_EMPAT_MAKS,
                    'remake' => [
                        1 => ['kategori' => KlasifikasiService::REMAKE_SALAH_BUAT, 'alasan' => 'Takaran susu terlalu banyak sehingga rasa kopi hilang.'],
                    ],
                ],
                [
                    'kunci' => 'barista5',
                    'jumlah_pesanan' => self::PESANAN_BARISTA_LIMA,
                    'maks_hari' => self::HARI_KERJA_BARISTA_LIMA,
                    'durasi_min' => self::DURASI_ITEM_BARISTA_LIMA_MIN,
                    'durasi_maks' => self::DURASI_ITEM_BARISTA_LIMA_MAKS,
                    'remake' => [],
                ],
            ];

            $nomorUrutPesanan = 1;
            $barisPesanan = [];
            $rencanaDetailPerKode = [];
            $rencanaPengerjaanAsalPerKode = [];
            $rencanaPengerjaanRemakePerKode = [];
            $slotPerHari = [];
            $jumlahMenu = count($menuSimulasi);

            foreach ($rencanaPesananBarista as $kelompok) {
                $kunciBarista = $kelompok['kunci'];
                $baristaId = $idStaf[$kunciBarista];

                for ($indeks = 1; $indeks <= $kelompok['jumlah_pesanan']; $indeks++) {
                    $hariKe = (($indeks - 1) % $kelompok['maks_hari']) + 1;
                    $infoHadir = $petaHadirBulanLalu[$kunciBarista][$hariKe];
                    $slot = $slotPerHari[$hariKe] ?? 0;
                    $slotPerHari[$hariKe] = $slot + 1;

                    $tglHari = Carbon::parse($infoHadir['tanggal']);
                    $waktuBuatPesanan = $tglHari->copy()->setTime(9, 0, 0)->addMinutes($slot * 20);
                    $waktuKonfirmasi = $waktuBuatPesanan->copy()->addSeconds(30);
                    $waktuMulaiKerja = $waktuKonfirmasi->copy()->addSeconds(30);

                    $durasiItem1 = mt_rand($kelompok['durasi_min'], $kelompok['durasi_maks']);
                    $durasiItem2 = mt_rand($kelompok['durasi_min'], $kelompok['durasi_maks']);
                    $durasiTotalDetik = $durasiItem1 + $durasiItem2;
                    $waktuSelesaiKerja = $waktuMulaiKerja->copy()->addSeconds($durasiTotalDetik);

                    $menu1 = $menuSimulasi[($nomorUrutPesanan - 1) % $jumlahMenu];
                    $menu2 = $menuSimulasi[$nomorUrutPesanan % $jumlahMenu];
                    $totalHarga = $menu1['harga'] + $menu2['harga'];

                    $infoRemake = $kelompok['remake'][$indeks] ?? null;
                    $waktuRemake = $infoRemake !== null
                        ? $waktuSelesaiKerja->copy()->addMinutes(2)
                        : null;

                    $kodePesanan = sprintf('SIM-%s-%03d', $awalBulanLalu->format('Ym'), $nomorUrutPesanan);
                    $nomorUrutPesanan++;

                    $barisPesanan[] = [
                        'kode' => $kodePesanan,
                        'kasir_id' => $idStaf['kasir1'],
                        'sumber' => Pesanan::SUMBER_KASIR,
                        'kode_eksternal' => null,
                        'nomor_meja' => (($indeks - 1) % 12) + 1,
                        'status' => Pesanan::STATUS_SELESAI,
                        'total' => $totalHarga,
                        'dikonfirmasi_at' => $waktuKonfirmasi->format('Y-m-d H:i:s'),
                        'dikonfirmasi_oleh' => $idStaf['kasir1'],
                        'void_at' => null,
                        'void_oleh' => null,
                        'void_alasan' => null,
                        'void_kategori' => null,
                        'remake_at' => $waktuRemake?->format('Y-m-d H:i:s'),
                        'remake_oleh' => $infoRemake !== null ? $idStaf['kasir1'] : null,
                        'remake_alasan' => $infoRemake['alasan'] ?? null,
                        'created_at' => $waktuBuatPesanan->format('Y-m-d H:i:s'),
                        'updated_at' => ($waktuRemake ?? $waktuSelesaiKerja)->format('Y-m-d H:i:s'),
                    ];

                    $rencanaDetailPerKode[$kodePesanan] = [
                        [
                            'menu_id' => $menu1['id'],
                            'jumlah' => 1,
                            'harga_satuan' => $menu1['harga'],
                            'subtotal' => $menu1['harga'],
                            'catatan' => null,
                            'created_at' => $waktuBuatPesanan->format('Y-m-d H:i:s'),
                            'updated_at' => $waktuBuatPesanan->format('Y-m-d H:i:s'),
                        ],
                        [
                            'menu_id' => $menu2['id'],
                            'jumlah' => 1,
                            'harga_satuan' => $menu2['harga'],
                            'subtotal' => $menu2['harga'],
                            'catatan' => null,
                            'created_at' => $waktuBuatPesanan->format('Y-m-d H:i:s'),
                            'updated_at' => $waktuBuatPesanan->format('Y-m-d H:i:s'),
                        ],
                    ];

                    $rencanaPengerjaanAsalPerKode[$kodePesanan] = [
                        'barista_id' => $baristaId,
                        'waktu_mulai' => $waktuMulaiKerja->format('Y-m-d H:i:s'),
                        'waktu_selesai' => $waktuSelesaiKerja->format('Y-m-d H:i:s'),
                        'status' => PengerjaanPesanan::STATUS_SELESAI,
                        'durasi_detik' => $durasiTotalDetik,
                        'is_outlier' => false,
                        'catatan_outlier' => null,
                        'remake_dari_id' => null,
                        'alasan_remake' => null,
                        'kategori_remake' => null,
                        'created_at' => $waktuMulaiKerja->format('Y-m-d H:i:s'),
                        'updated_at' => $waktuSelesaiKerja->format('Y-m-d H:i:s'),
                    ];

                    if ($infoRemake !== null && $waktuRemake !== null) {
                        $durasiRemake = 110;
                        $waktuSelesaiRemake = $waktuRemake->copy()->addSeconds($durasiRemake);
                        $rencanaPengerjaanRemakePerKode[$kodePesanan] = [
                            'barista_id' => $baristaId,
                            'waktu_mulai' => $waktuRemake->format('Y-m-d H:i:s'),
                            'waktu_selesai' => $waktuSelesaiRemake->format('Y-m-d H:i:s'),
                            'status' => PengerjaanPesanan::STATUS_SELESAI,
                            'durasi_detik' => $durasiRemake,
                            'is_outlier' => false,
                            'catatan_outlier' => null,
                            'alasan_remake' => $infoRemake['alasan'],
                            'kategori_remake' => $infoRemake['kategori'],
                            'created_at' => $waktuRemake->format('Y-m-d H:i:s'),
                            'updated_at' => $waktuSelesaiRemake->format('Y-m-d H:i:s'),
                        ];
                    }
                }
            }

            // 4 pesanan void oleh Kasir Satu pada bulan lalu (3 salah_input, 1 pelanggan_batal) -> total 100 pesanan.
            $daftarVoidBulanLalu = [];
            for ($v = 1; $v <= self::VOID_SALAH_INPUT_BULAN_LALU; $v++) {
                $daftarVoidBulanLalu[] = [
                    'hari' => $v,
                    'kategori' => KlasifikasiService::VOID_SALAH_INPUT,
                    'alasan' => "Kasir salah menekan item menu pada pesanan #{$v}.",
                ];
            }
            for ($v = 1; $v <= self::VOID_PELANGGAN_BATAL_BULAN_LALU; $v++) {
                $daftarVoidBulanLalu[] = [
                    'hari' => self::VOID_SALAH_INPUT_BULAN_LALU + $v,
                    'kategori' => KlasifikasiService::VOID_PELANGGAN_BATAL,
                    'alasan' => 'Pelanggan membatalkan pesanan karena terburu-buru.',
                ];
            }

            foreach ($daftarVoidBulanLalu as $idxVoid => $infoVoid) {
                $hariKe = $infoVoid['hari'];
                $tglHari = Carbon::parse($petaHadirBulanLalu['kasir1'][$hariKe]['tanggal']);
                $waktuBuatVoid = $tglHari->copy()->setTime(13, 15 + ($idxVoid * 10), 0);
                $waktuVoid = $waktuBuatVoid->copy()->addMinutes(3);
                $menuVoid = $menuSimulasi[$idxVoid % $jumlahMenu];

                $kodePesanan = sprintf('SIM-%s-%03d', $awalBulanLalu->format('Ym'), $nomorUrutPesanan);
                $nomorUrutPesanan++;

                $barisPesanan[] = [
                    'kode' => $kodePesanan,
                    'kasir_id' => $idStaf['kasir1'],
                    'sumber' => Pesanan::SUMBER_KASIR,
                    'kode_eksternal' => null,
                    'nomor_meja' => 10 + $idxVoid,
                    'status' => Pesanan::STATUS_VOID,
                    'total' => $menuVoid['harga'],
                    'dikonfirmasi_at' => $waktuBuatVoid->format('Y-m-d H:i:s'),
                    'dikonfirmasi_oleh' => $idStaf['kasir1'],
                    'void_at' => $waktuVoid->format('Y-m-d H:i:s'),
                    'void_oleh' => $idStaf['kasir1'],
                    'void_alasan' => $infoVoid['alasan'],
                    'void_kategori' => $infoVoid['kategori'],
                    'remake_at' => null,
                    'remake_oleh' => null,
                    'remake_alasan' => null,
                    'created_at' => $waktuBuatVoid->format('Y-m-d H:i:s'),
                    'updated_at' => $waktuVoid->format('Y-m-d H:i:s'),
                ];

                $rencanaDetailPerKode[$kodePesanan] = [
                    [
                        'menu_id' => $menuVoid['id'],
                        'jumlah' => 1,
                        'harga_satuan' => $menuVoid['harga'],
                        'subtotal' => $menuVoid['harga'],
                        'catatan' => null,
                        'created_at' => $waktuBuatVoid->format('Y-m-d H:i:s'),
                        'updated_at' => $waktuBuatVoid->format('Y-m-d H:i:s'),
                    ],
                ];
            }

            // Kasus batas bulan berjalan: 1 pesanan selesai dengan remake NULL + 1 pesanan void dengan void_kategori NULL (R12-7).
            $waktuPesananIni1 = $tglBulanIni->copy()->setTime(9, 0, 0);
            $waktuKonfIni1 = $waktuPesananIni1->copy()->addSeconds(30);
            $waktuMulaiIni1 = $waktuKonfIni1->copy()->addSeconds(30);
            $waktuSelesaiIni1 = $waktuMulaiIni1->copy()->addSeconds(90);
            $waktuRemakeIni1 = $waktuSelesaiIni1->copy()->addMinutes(3);
            $waktuSelesaiRemakeIni1 = $waktuRemakeIni1->copy()->addSeconds(85);
            $menuIni1 = $menuSimulasi[0];
            $kodeIni1 = sprintf('SIM-%s-001', $tglBulanIni->format('Ym'));

            $barisPesanan[] = [
                'kode' => $kodeIni1,
                'kasir_id' => $idStaf['kasir1'],
                'sumber' => Pesanan::SUMBER_KASIR,
                'kode_eksternal' => null,
                'nomor_meja' => 1,
                'status' => Pesanan::STATUS_SELESAI,
                'total' => $menuIni1['harga'],
                'dikonfirmasi_at' => $waktuKonfIni1->format('Y-m-d H:i:s'),
                'dikonfirmasi_oleh' => $idStaf['kasir1'],
                'void_at' => null,
                'void_oleh' => null,
                'void_alasan' => null,
                'void_kategori' => null,
                'remake_at' => $waktuRemakeIni1->format('Y-m-d H:i:s'),
                'remake_oleh' => $idStaf['kasir1'],
                'remake_alasan' => 'Minuman perlu dibuat ulang karena keluhan suhu dari pelanggan.',
                'created_at' => $waktuPesananIni1->format('Y-m-d H:i:s'),
                'updated_at' => $waktuSelesaiRemakeIni1->format('Y-m-d H:i:s'),
            ];

            $rencanaDetailPerKode[$kodeIni1] = [
                [
                    'menu_id' => $menuIni1['id'],
                    'jumlah' => 1,
                    'harga_satuan' => $menuIni1['harga'],
                    'subtotal' => $menuIni1['harga'],
                    'catatan' => null,
                    'created_at' => $waktuPesananIni1->format('Y-m-d H:i:s'),
                    'updated_at' => $waktuPesananIni1->format('Y-m-d H:i:s'),
                ],
            ];

            $rencanaPengerjaanAsalPerKode[$kodeIni1] = [
                'barista_id' => $idStaf['barista1'],
                'waktu_mulai' => $waktuMulaiIni1->format('Y-m-d H:i:s'),
                'waktu_selesai' => $waktuSelesaiIni1->format('Y-m-d H:i:s'),
                'status' => PengerjaanPesanan::STATUS_SELESAI,
                'durasi_detik' => 90,
                'is_outlier' => false,
                'catatan_outlier' => null,
                'remake_dari_id' => null,
                'alasan_remake' => null,
                'kategori_remake' => null,
                'created_at' => $waktuMulaiIni1->format('Y-m-d H:i:s'),
                'updated_at' => $waktuSelesaiIni1->format('Y-m-d H:i:s'),
            ];

            $rencanaPengerjaanRemakePerKode[$kodeIni1] = [
                'barista_id' => $idStaf['barista1'],
                'waktu_mulai' => $waktuRemakeIni1->format('Y-m-d H:i:s'),
                'waktu_selesai' => $waktuSelesaiRemakeIni1->format('Y-m-d H:i:s'),
                'status' => PengerjaanPesanan::STATUS_SELESAI,
                'durasi_detik' => 85,
                'is_outlier' => false,
                'catatan_outlier' => null,
                'alasan_remake' => 'Minuman perlu dibuat ulang karena keluhan suhu dari pelanggan.',
                'kategori_remake' => null, // Belum dikategorikan (R12-7)
                'created_at' => $waktuRemakeIni1->format('Y-m-d H:i:s'),
                'updated_at' => $waktuSelesaiRemakeIni1->format('Y-m-d H:i:s'),
            ];

            $waktuPesananIni2 = $tglBulanIni->copy()->setTime(10, 0, 0);
            $waktuVoidIni2 = $waktuPesananIni2->copy()->addMinutes(2);
            $menuIni2 = $menuSimulasi[1];
            $kodeIni2 = sprintf('SIM-%s-002', $tglBulanIni->format('Ym'));

            $barisPesanan[] = [
                'kode' => $kodeIni2,
                'kasir_id' => $idStaf['kasir1'],
                'sumber' => Pesanan::SUMBER_KASIR,
                'kode_eksternal' => null,
                'nomor_meja' => 2,
                'status' => Pesanan::STATUS_VOID,
                'total' => $menuIni2['harga'],
                'dikonfirmasi_at' => $waktuPesananIni2->format('Y-m-d H:i:s'),
                'dikonfirmasi_oleh' => $idStaf['kasir1'],
                'void_at' => $waktuVoidIni2->format('Y-m-d H:i:s'),
                'void_oleh' => $idStaf['kasir1'],
                'void_alasan' => 'Pesanan dibatalkan sebelum diproses bar, menunggu klasifikasi manajer.',
                'void_kategori' => null, // Belum dikategorikan (R12-7)
                'remake_at' => null,
                'remake_oleh' => null,
                'remake_alasan' => null,
                'created_at' => $waktuPesananIni2->format('Y-m-d H:i:s'),
                'updated_at' => $waktuVoidIni2->format('Y-m-d H:i:s'),
            ];

            $rencanaDetailPerKode[$kodeIni2] = [
                [
                    'menu_id' => $menuIni2['id'],
                    'jumlah' => 1,
                    'harga_satuan' => $menuIni2['harga'],
                    'subtotal' => $menuIni2['harga'],
                    'catatan' => null,
                    'created_at' => $waktuPesananIni2->format('Y-m-d H:i:s'),
                    'updated_at' => $waktuPesananIni2->format('Y-m-d H:i:s'),
                ],
            ];

            $this->insertChunked('pesanan', $barisPesanan);

            $petaPesananId = DB::table('pesanan')
                ->where('kode', 'like', 'SIM-%')
                ->pluck('id', 'kode');

            $barisDetailPesanan = [];
            foreach ($rencanaDetailPerKode as $kode => $daftarItem) {
                $pesananId = (int) $petaPesananId[$kode];
                foreach ($daftarItem as $item) {
                    $barisDetailPesanan[] = [
                        'pesanan_id' => $pesananId,
                        'menu_id' => $item['menu_id'],
                        'jumlah' => $item['jumlah'],
                        'harga_satuan' => $item['harga_satuan'],
                        'subtotal' => $item['subtotal'],
                        'catatan' => $item['catatan'],
                        'created_at' => $item['created_at'],
                        'updated_at' => $item['updated_at'],
                    ];
                }
            }
            $this->insertChunked('detail_pesanan', $barisDetailPesanan);

            // Pengerjaan asal (kolom eksplisit TANPA barista_aktif dan pesanan_aktif).
            $barisPengerjaanAsal = [];
            foreach ($rencanaPengerjaanAsalPerKode as $kode => $pa) {
                $pesananId = (int) $petaPesananId[$kode];
                $barisPengerjaanAsal[] = [
                    'pesanan_id' => $pesananId,
                    'barista_id' => $pa['barista_id'],
                    'waktu_mulai' => $pa['waktu_mulai'],
                    'waktu_selesai' => $pa['waktu_selesai'],
                    'status' => $pa['status'],
                    'durasi_detik' => $pa['durasi_detik'],
                    'is_outlier' => $pa['is_outlier'],
                    'catatan_outlier' => $pa['catatan_outlier'],
                    'remake_dari_id' => null,
                    'alasan_remake' => null,
                    'kategori_remake' => null,
                    'created_at' => $pa['created_at'],
                    'updated_at' => $pa['updated_at'],
                ];
            }
            $this->insertChunked('pengerjaan_pesanan', $barisPengerjaanAsal);

            $petaPengerjaanAsalId = DB::table('pengerjaan_pesanan')
                ->whereNull('remake_dari_id')
                ->pluck('id', 'pesanan_id');

            $barisPengerjaanRemake = [];
            foreach ($rencanaPengerjaanRemakePerKode as $kode => $pr) {
                $pesananId = (int) $petaPesananId[$kode];
                $pengerjaanAsalId = (int) $petaPengerjaanAsalId[$pesananId];
                $barisPengerjaanRemake[] = [
                    'pesanan_id' => $pesananId,
                    'barista_id' => $pr['barista_id'],
                    'waktu_mulai' => $pr['waktu_mulai'],
                    'waktu_selesai' => $pr['waktu_selesai'],
                    'status' => $pr['status'],
                    'durasi_detik' => $pr['durasi_detik'],
                    'is_outlier' => $pr['is_outlier'],
                    'catatan_outlier' => $pr['catatan_outlier'],
                    'remake_dari_id' => $pengerjaanAsalId,
                    'alasan_remake' => $pr['alasan_remake'],
                    'kategori_remake' => $pr['kategori_remake'],
                    'created_at' => $pr['created_at'],
                    'updated_at' => $pr['updated_at'],
                ];
            }
            $this->insertChunked('pengerjaan_pesanan', $barisPengerjaanRemake);

            // -----------------------------------------------------------------
            // E. PERIODE PENILAIAN BULAN LALU & PENILAIAN DRAFT (A-BARU-2)
            //    TANPA nilai metrik otomatis dan TANPA nilai manual.
            // -----------------------------------------------------------------
            $namaBulanId = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
            ];
            $labelPeriode = sprintf(
                'Periode %s %d%s',
                $namaBulanId[(int) $awalBulanLalu->month] ?? $awalBulanLalu->format('F'),
                (int) $awalBulanLalu->year,
                self::LABEL_SIMULASI
            );

            $periodeBulanLaluId = (int) DB::table('periode_penilaian')->insertGetId([
                'nama' => $labelPeriode,
                'tanggal_mulai' => $awalBulanLalu->toDateString(),
                'tanggal_selesai' => $akhirBulanLalu->toDateString(),
                'status' => PeriodePenilaian::STATUS_AKTIF,
                'created_at' => $waktuAcuan,
                'updated_at' => $waktuAcuan,
            ]);

            $kunciStafDinilai = ['barista1', 'barista2', 'barista3', 'barista4', 'barista5', 'kasir1'];
            $barisPenilaianDraft = [];
            foreach ($kunciStafDinilai as $kunci) {
                $jabatanKode = $definisiStaf[$kunci]['jabatan'];
                $barisPenilaianDraft[] = [
                    'periode_penilaian_id' => $periodeBulanLaluId,
                    'karyawan_id' => $idStaf[$kunci],
                    'penilai_id' => $idStaf['manajer'],
                    'jabatan_id' => (int) $petaJabatan[$jabatanKode],
                    'status' => Penilaian::STATUS_DRAFT,
                    'created_at' => $waktuAcuan,
                    'updated_at' => $waktuAcuan,
                ];
            }
            $this->insertChunked('penilaian', $barisPenilaianDraft);

            // -----------------------------------------------------------------
            // F. PENILAIAN SEJAWAT BULAN LALU (R12-7, A-BARU-5)
            // -----------------------------------------------------------------
            $mulaiPutaran1 = $awalBulanLalu->toDateString();
            $selesaiPutaran1 = $awalBulanLalu->copy()->addDays(13)->toDateString();
            $waktuIsiSejawat = $awalBulanLalu->copy()->addDays(13)->setTime(16, 15, 0)->format('Y-m-d H:i:s');
            $kodePertanyaan = array_keys((array) config('koat.sejawat.pertanyaan', [
                'membantu_rekan' => 'Membantu rekan',
                'serah_terima_rapi' => 'Serah terima rapi',
                'komunikatif' => 'Komunikatif',
                'suasana_kerja' => 'Suasana kerja',
            ]));

            $pasanganSejawat = [
                // Barista Satu dinilai oleh 3 rekan (>= min_penilai_tampil)
                ['penilai' => 'barista2', 'dinilai' => 'barista1'],
                ['penilai' => 'barista3', 'dinilai' => 'barista1'],
                ['penilai' => 'barista4', 'dinilai' => 'barista1'],
                // Barista Dua dinilai oleh 1 rekan saja (< min_penilai)
                ['penilai' => 'barista1', 'dinilai' => 'barista2'],
                // Barista Tiga dinilai oleh 3 rekan
                ['penilai' => 'barista1', 'dinilai' => 'barista3'],
                ['penilai' => 'barista2', 'dinilai' => 'barista3'],
                ['penilai' => 'barista4', 'dinilai' => 'barista3'],
                // Barista Empat dinilai oleh 3 rekan
                ['penilai' => 'barista1', 'dinilai' => 'barista4'],
                ['penilai' => 'barista2', 'dinilai' => 'barista4'],
                ['penilai' => 'barista3', 'dinilai' => 'barista4'],
                // Kasir Satu dinilai oleh 3 rekan
                ['penilai' => 'barista1', 'dinilai' => 'kasir1'],
                ['penilai' => 'barista2', 'dinilai' => 'kasir1'],
                ['penilai' => 'barista3', 'dinilai' => 'kasir1'],
            ];

            $barisSejawat = [];
            foreach ($pasanganSejawat as $ps) {
                $skorPertanyaan = [];
                foreach ($kodePertanyaan as $kp) {
                    $skorPertanyaan[$kp] = mt_rand(self::SKOR_SEJAWAT_MIN, self::SKOR_SEJAWAT_MAKS);
                }
                $rata = round(array_sum($skorPertanyaan) / count($skorPertanyaan), 4);
                $skorBulat = (int) round($rata);

                $barisSejawat[] = [
                    'periode_penilaian_id' => $periodeBulanLaluId,
                    'putaran_ke' => 1,
                    'tanggal_mulai_putaran' => $mulaiPutaran1,
                    'tanggal_selesai_putaran' => $selesaiPutaran1,
                    'penilai_id' => $idStaf[$ps['penilai']],
                    'dinilai_id' => $idStaf[$ps['dinilai']],
                    'skor' => $skorBulat,
                    'skor_pertanyaan' => json_encode($skorPertanyaan, JSON_THROW_ON_ERROR),
                    'skor_rata' => $rata,
                    'komentar' => 'Penilaian sejawat simulasi putaran pertama.',
                    'created_at' => $waktuIsiSejawat,
                    'updated_at' => $waktuIsiSejawat,
                ];
            }
            $this->insertChunked('penilaian_sejawat', $barisSejawat);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $baris
     */
    private function insertChunked(string $tabel, array $baris): void
    {
        if ($baris === []) {
            return;
        }

        foreach (array_chunk($baris, self::UKURAN_CHUNK_INSERT) as $potongan) {
            DB::table($tabel)->insert($potongan);
        }
    }
}
