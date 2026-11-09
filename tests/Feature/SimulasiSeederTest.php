<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\DetailPenilaian;
use App\Models\HasilDss;
use App\Models\IzinPulangAwal;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Menu;
use App\Models\Penilaian;
use App\Models\PenilaianSejawat;
use App\Models\PeriodePenilaian;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Services\KlasifikasiService;
use App\Services\KriteriaManualService;
use App\Services\MetrikService;
use App\Services\SawService;
use Database\Seeders\ReferensiSeeder;
use Database\Seeders\SimulasiSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Pengujian menyeluruh SimulasiSeeder pada dua database sementara (koat_uji_simulasi dan koat_uji_kedua_simulasi).
 *
 * Sesuai instruksi T12:
 * - Satu database sementara bersama (koat_uji_simulasi) di-migrate dan di-seed satu kali untuk seluruh tes struktural
 *   dan fakta agar waktu eksekusi php artisan test tetap singkat.
 * - Database sementara kedua (koat_uji_kedua_simulasi) dipakai khusus untuk tes penjaga tabel referensi kosong,
 *   masa retroaktif (A-BARU-4), penolakan dua kali jalan, dan perbandingan determinisme (R12-4).
 * - Seluruh database sementara koat_uji_% dihapus bersih pada tearDownAfterClass.
 */
class SimulasiSeederTest extends BaseTestCase
{
    private const DB_UTAMA = 'koat_uji_simulasi';
    private const DB_KEDUA = 'koat_uji_kedua_simulasi';

    private static bool $dbUtamaSiap = false;
    private static bool $dbKeduaSiap = false;
    private static string $dbAsli = 'koat_cafe_v13_test';

    protected function setUp(): void
    {
        parent::setUp();

        $namaAktif = (string) DB::connection()->getDatabaseName();
        if (str_ends_with($namaAktif, '_test')) {
            self::$dbAsli = $namaAktif;
        }

        if (! str_ends_with(self::$dbAsli, '_test')) {
            throw new RuntimeException(
                'Pengaman: database dasar pengujian harus berakhiran _test, ditemukan [' . self::$dbAsli . '].'
            );
        }

        // Tetapkan waktu deterministik pada tanggal 15 bulan berjalan (melewati masa retroaktif 2 hari bulan lalu).
        $this->travelTo(Carbon::create(2026, 11, 15, 10, 0, 0, 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        try {
            $this->app['env'] = 'testing';
            $this->alihkanDatabase(self::$dbAsli);
        } finally {
            parent::tearDown();
        }
    }

    public static function tearDownAfterClass(): void
    {
        try {
            $pdo = new \PDO('mysql:host=127.0.0.1;port=3306', 'root', '');
            $pdo->exec('DROP DATABASE IF EXISTS `' . self::DB_UTAMA . '`');
            $pdo->exec('DROP DATABASE IF EXISTS `' . self::DB_KEDUA . '`');
        } catch (\Throwable) {
            // Abaikan bila koneksi sudah tertutup.
        } finally {
            self::$dbUtamaSiap = false;
            self::$dbKeduaSiap = false;
            parent::tearDownAfterClass();
        }
    }

    private function alihkanDatabase(string $namaDatabase): void
    {
        config(['database.connections.mysql.database' => $namaDatabase]);
        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    private function siapkanDatabaseUtamaBilaBelum(): void
    {
        if (! self::$dbUtamaSiap) {
            DB::statement('DROP DATABASE IF EXISTS `' . self::DB_UTAMA . '`');
            DB::statement('CREATE DATABASE `' . self::DB_UTAMA . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $this->alihkanDatabase(self::DB_UTAMA);
            Artisan::call('migrate', ['--force' => true]);
            $this->seed(ReferensiSeeder::class);
            $this->seed(SimulasiSeeder::class);
            self::$dbUtamaSiap = true;

            return;
        }

        $this->alihkanDatabase(self::DB_UTAMA);
    }

    private function siapkanDatabaseKeduaKosong(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . self::DB_KEDUA . '`');
        DB::statement('CREATE DATABASE `' . self::DB_KEDUA . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->alihkanDatabase(self::DB_KEDUA);
        Artisan::call('migrate', ['--force' => true]);
        self::$dbKeduaSiap = false;
    }

    public function test_penjaga_menolak_lingkungan_production(): void
    {
        $this->siapkanDatabaseUtamaBilaBelum();
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('production');

        $this->app->make(SimulasiSeeder::class)->run();
    }

    public function test_penjaga_menolak_nama_database_tanpa_akhiran_coba_atau_simulasi(): void
    {
        // Tetap di koat_cafe_v13_test (berakhiran _test, bukan _coba atau _simulasi).
        $this->alihkanDatabase(self::$dbAsli);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("harus berakhiran '_coba' atau '_simulasi'");

        $this->app->make(SimulasiSeeder::class)->run();
    }

    public function test_penjaga_referensi_kosong_dan_masa_retroaktif_serta_penolakan_dua_kali_jalan(): void
    {
        $this->siapkanDatabaseKeduaKosong();

        // 1. Tabel referensi kosong -> ditolak sebelum menulis apa pun.
        try {
            $this->app->make(SimulasiSeeder::class)->run();
            $this->fail('SimulasiSeeder seharusnya menolak jalan saat tabel referensi kosong.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ReferensiSeeder', $e->getMessage());
        }
        $this->assertSame(0, Karyawan::withTrashed()->count());

        // Isi tabel referensi dasar.
        $this->seed(ReferensiSeeder::class);

        // 2. Hari ini masih dalam masa pengajuan izin retroaktif bulan lalu (A-BARU-4):
        //    Akhir bulan lalu = 2026-10-31, maks_retroaktif_hari = 2 -> tanggal 2026-11-01 dan 2026-11-02 ditolak,
        //    paling cepat tanggal 2026-11-03.
        $this->travelTo(Carbon::create(2026, 11, 2, 14, 0, 0, 'Asia/Jakarta'));
        try {
            $this->app->make(SimulasiSeeder::class)->run();
            $this->fail('SimulasiSeeder seharusnya menolak jalan saat masa retroaktif bulan lalu belum lewat.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('2026-11-03', $e->getMessage());
        }
        $this->assertSame(0, Karyawan::withTrashed()->count());

        // 3. Kembalikan ke tanggal 15 November 2026 -> jalan pertama berhasil.
        $this->travelTo(Carbon::create(2026, 11, 15, 10, 0, 0, 'Asia/Jakarta'));
        $this->seed(SimulasiSeeder::class);
        self::$dbKeduaSiap = true;
        $this->assertSame(8, Karyawan::withTrashed()->count());

        // 4. Jalan kedua kali pada database yang sama -> ditolak karena data [SIMULASI] sudah ada.
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('sudah ada');
        $this->app->make(SimulasiSeeder::class)->run();
    }

    public function test_semua_delapan_karyawan_dan_tiga_belas_menu_berakhiran_label_simulasi_tanpa_duplikasi(): void
    {
        $this->siapkanDatabaseUtamaBilaBelum();

        $daftarKaryawan = Karyawan::withTrashed()->orderBy('id')->get();
        $daftarMenu = Menu::withTrashed()->orderBy('id')->get();

        $this->assertCount(8, $daftarKaryawan);
        $this->assertCount(13, $daftarMenu);

        foreach ($daftarKaryawan as $k) {
            $this->assertStringEndsWith(' [SIMULASI]', $k->nama);
            $this->assertStringEndsNotWith(' [SIMULASI] [SIMULASI]', $k->nama);
            $this->assertStringEndsWith('@simulasi.test', $k->email);
            $this->assertTrue(Hash::check('password', $k->password));
            $this->assertTrue(Hash::check('1234', (string) $k->pin_hash));
        }

        foreach ($daftarMenu as $m) {
            $this->assertStringEndsWith(' [SIMULASI]', $m->nama);
            $this->assertStringEndsNotWith(' [SIMULASI] [SIMULASI]', $m->nama);
        }

        // Helper berlabelSimulasi tidak pernah menggandakan label bila dipanggil ulang.
        $this->assertSame(
            'Kopi Uji [SIMULASI]',
            SimulasiSeeder::berlabelSimulasi(SimulasiSeeder::berlabelSimulasi('Kopi Uji'))
        );

        // A-BARU-1: Admin Simulasi dan Manajer Simulasi tersedia.
        $this->assertTrue(Karyawan::where('email', 'admin@simulasi.test')->where('nama', 'Admin Simulasi [SIMULASI]')->exists());
        $this->assertTrue(Karyawan::where('email', 'manajer@simulasi.test')->where('nama', 'Manajer Simulasi [SIMULASI]')->exists());

        // A-BARU-2: 1 PeriodePenilaian aktif bulan lalu + 6 Penilaian draft tanpa detail_penilaian / hasil_dss.
        $this->assertSame(1, PeriodePenilaian::count());
        $periode = PeriodePenilaian::firstOrFail();
        $this->assertSame(PeriodePenilaian::STATUS_AKTIF, $periode->status);
        $this->assertSame('2026-10-01', $periode->tanggal_mulai->toDateString());
        $this->assertSame('2026-10-31', $periode->tanggal_selesai->toDateString());
        $this->assertSame(6, Penilaian::where('periode_penilaian_id', $periode->id)->where('status', Penilaian::STATUS_DRAFT)->count());
        $this->assertSame(0, DetailPenilaian::count());
        $this->assertSame(0, HasilDss::count());

        // A-BARU-3: seeder tidak menulis ke audit_log.
        $this->assertSame(0, DB::table('audit_log')->count());
    }

    public function test_konsistensi_dunia_pengerjaan_pesanan_di_dalam_jadwal_hadir_dan_rentang_absensi(): void
    {
        $this->siapkanDatabaseUtamaBilaBelum();

        $semuaPengerjaan = PengerjaanPesanan::query()->orderBy('id')->get();
        $this->assertGreaterThan(100, $semuaPengerjaan->count());

        foreach ($semuaPengerjaan as $pengerjaan) {
            $this->assertNotNull($pengerjaan->waktu_mulai);
            $this->assertNotNull($pengerjaan->waktu_selesai);
            $this->assertTrue($pengerjaan->waktu_mulai->lt($pengerjaan->waktu_selesai));

            $tanggalKerja = $pengerjaan->waktu_mulai->toDateString();

            $jadwal = JadwalKerja::query()
                ->where('karyawan_id', $pengerjaan->barista_id)
                ->whereDate('tanggal', $tanggalKerja)
                ->first();

            $this->assertNotNull(
                $jadwal,
                "Pengerjaan #{$pengerjaan->id} tidak memiliki jadwal kerja untuk barista #{$pengerjaan->barista_id} pada {$tanggalKerja}."
            );
            $this->assertSame(JadwalKerja::STATUS_HADIR, $jadwal->status);

            $absensi = Absensi::query()->where('jadwal_kerja_id', $jadwal->id)->first();
            $this->assertNotNull($absensi, "Jadwal hadir #{$jadwal->id} tidak memiliki baris absensi.");
            $this->assertNotNull($absensi->waktu_pulang);

            $this->assertTrue(
                $pengerjaan->waktu_mulai->greaterThanOrEqualTo($absensi->waktu_masuk),
                "waktu_mulai pengerjaan #{$pengerjaan->id} mendahului waktu_masuk absensi."
            );
            $this->assertTrue(
                $pengerjaan->waktu_selesai->lessThanOrEqualTo($absensi->waktu_pulang),
                "waktu_selesai pengerjaan #{$pengerjaan->id} melewati waktu_pulang absensi."
            );
        }
    }

    public function test_syarat_shift_bersama_penilaian_sejawat_terpenuhi_untuk_setiap_pasangan(): void
    {
        $this->siapkanDatabaseUtamaBilaBelum();

        $minHariBersama = (int) config('koat.sejawat.min_hari_shift_bersama', 5);
        $minPenilai = (int) config('koat.sejawat.min_penilai', 2);
        $minPenilaiTampil = (int) config('koat.sejawat.min_penilai_tampil', 3);

        $daftarSejawat = PenilaianSejawat::query()->get();
        $this->assertNotEmpty($daftarSejawat);

        foreach ($daftarSejawat as $baris) {
            $hariBersama = (int) DB::table('jadwal_kerja as j1')
                ->join('jadwal_kerja as j2', function ($join) {
                    $join->on('j1.tanggal', '=', 'j2.tanggal')
                        ->on('j1.shift_id', '=', 'j2.shift_id');
                })
                ->where('j1.karyawan_id', $baris->penilai_id)
                ->where('j2.karyawan_id', $baris->dinilai_id)
                ->where('j1.status', JadwalKerja::STATUS_HADIR)
                ->where('j2.status', JadwalKerja::STATUS_HADIR)
                ->whereBetween('j1.tanggal', [
                    $baris->tanggal_mulai_putaran->toDateString(),
                    $baris->tanggal_selesai_putaran->toDateString(),
                ])
                ->count();

            $this->assertGreaterThanOrEqual(
                $minHariBersama,
                $hariBersama,
                "Pasangan sejawat ({$baris->penilai_id}, {$baris->dinilai_id}) hanya punya {$hariBersama} hari hadir bersama."
            );
        }

        // Dua skenario jumlah penilai (R12-7):
        $barista1 = Karyawan::where('email', 'barista1@simulasi.test')->firstOrFail();
        $barista2 = Karyawan::where('email', 'barista2@simulasi.test')->firstOrFail();

        $penilaiBarista1 = PenilaianSejawat::where('dinilai_id', $barista1->id)->distinct('penilai_id')->count('penilai_id');
        $penilaiBarista2 = PenilaianSejawat::where('dinilai_id', $barista2->id)->distinct('penilai_id')->count('penilai_id');

        $this->assertGreaterThanOrEqual($minPenilaiTampil, $penilaiBarista1);
        $this->assertLessThan($minPenilai, $penilaiBarista2);
    }

    public function test_sifat_tokoh_dan_kasus_batas_memiliki_jumlah_eksak(): void
    {
        $this->siapkanDatabaseUtamaBilaBelum();

        $awalLalu = '2026-10-01';
        $akhirLalu = '2026-10-31';
        $awalIni = '2026-11-01';
        $akhirIni = '2026-11-30';

        // Tidak ada jadwal berstatus 'dijadwalkan' pada bulan lalu (R12-5).
        $this->assertSame(
            0,
            JadwalKerja::whereBetween('tanggal', [$awalLalu, $akhirLalu])
                ->where('status', JadwalKerja::STATUS_DIJADWALKAN)
                ->count()
        );

        // Barista Empat: tepat 3 alpa, 1 izin, 1 pulang awal tanpa izin, 1 pulang awal dengan izin disetujui (R12-6, R12-7).
        $barista4 = Karyawan::where('email', 'barista4@simulasi.test')->firstOrFail();
        $this->assertSame(
            3,
            JadwalKerja::where('karyawan_id', $barista4->id)
                ->whereBetween('tanggal', [$awalLalu, $akhirLalu])
                ->where('status', JadwalKerja::STATUS_ALPA)
                ->count()
        );
        $this->assertSame(
            1,
            JadwalKerja::where('karyawan_id', $barista4->id)
                ->whereBetween('tanggal', [$awalLalu, $akhirLalu])
                ->where('status', JadwalKerja::STATUS_IZIN)
                ->count()
        );

        $idJadwalHadirEmpat = JadwalKerja::where('karyawan_id', $barista4->id)
            ->whereBetween('tanggal', [$awalLalu, $akhirLalu])
            ->where('status', JadwalKerja::STATUS_HADIR)
            ->pluck('id');

        $pulangAwalTanpaIzin = Absensi::whereIn('jadwal_kerja_id', $idJadwalHadirEmpat)
            ->where('pulang_awal', true)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('izin_pulang_awal')
                    ->whereColumn('izin_pulang_awal.jadwal_kerja_id', 'absensi.jadwal_kerja_id')
                    ->where('izin_pulang_awal.status', IzinPulangAwal::STATUS_DISETUJUI);
            })
            ->count();

        $pulangAwalDenganIzin = Absensi::whereIn('jadwal_kerja_id', $idJadwalHadirEmpat)
            ->where('pulang_awal', true)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('izin_pulang_awal')
                    ->whereColumn('izin_pulang_awal.jadwal_kerja_id', 'absensi.jadwal_kerja_id')
                    ->where('izin_pulang_awal.status', IzinPulangAwal::STATUS_DISETUJUI);
            })
            ->count();

        $this->assertSame(1, $pulangAwalTanpaIzin);
        $this->assertSame(1, $pulangAwalDenganIzin);

        // Barista Lima: tepat 5 shift hadir (< min_shift 8) dan < min_item (30) item.
        $barista5 = Karyawan::where('email', 'barista5@simulasi.test')->firstOrFail();
        $this->assertSame(
            5,
            JadwalKerja::where('karyawan_id', $barista5->id)
                ->whereBetween('tanggal', [$awalLalu, $akhirLalu])
                ->count()
        );

        // Kasir Satu: 100 pesanan bulan lalu, tepat 3 void salah_input dan 1 void pelanggan_batal.
        $kasir1 = Karyawan::where('email', 'kasir1@simulasi.test')->firstOrFail();
        $this->assertSame(
            100,
            Pesanan::where('kasir_id', $kasir1->id)
                ->whereBetween('created_at', [$awalLalu . ' 00:00:00', $akhirLalu . ' 23:59:59'])
                ->count()
        );
        $this->assertSame(
            3,
            Pesanan::where('kasir_id', $kasir1->id)
                ->whereBetween('created_at', [$awalLalu . ' 00:00:00', $akhirLalu . ' 23:59:59'])
                ->where('status', Pesanan::STATUS_VOID)
                ->where('void_kategori', KlasifikasiService::VOID_SALAH_INPUT)
                ->count()
        );
        $this->assertSame(
            1,
            Pesanan::where('kasir_id', $kasir1->id)
                ->whereBetween('created_at', [$awalLalu . ' 00:00:00', $akhirLalu . ' 23:59:59'])
                ->where('status', Pesanan::STATUS_VOID)
                ->where('void_kategori', KlasifikasiService::VOID_PELANGGAN_BATAL)
                ->count()
        );

        // Remake bulan lalu: tepat 1 permintaan_pelanggan; Barista Tiga punya 5 remake salah_buat.
        $this->assertSame(
            1,
            PengerjaanPesanan::whereNotNull('remake_dari_id')
                ->whereBetween('waktu_mulai', [$awalLalu . ' 00:00:00', $akhirLalu . ' 23:59:59'])
                ->where('kategori_remake', KlasifikasiService::REMAKE_PERMINTAAN_PELANGGAN)
                ->count()
        );

        $barista3 = Karyawan::where('email', 'barista3@simulasi.test')->firstOrFail();
        $remakeSalahBuatTiga = DB::table('pengerjaan_pesanan as r')
            ->join('pengerjaan_pesanan as a', 'a.id', '=', 'r.remake_dari_id')
            ->where('a.barista_id', $barista3->id)
            ->where('r.kategori_remake', KlasifikasiService::REMAKE_SALAH_BUAT)
            ->whereBetween('a.waktu_mulai', [$awalLalu . ' 00:00:00', $akhirLalu . ' 23:59:59'])
            ->count();
        $this->assertSame(5, $remakeSalahBuatTiga);

        // Bulan berjalan: tepat 1 remake dengan kategori_remake NULL dan tepat 1 void dengan void_kategori NULL (R12-7).
        $this->assertSame(
            1,
            PengerjaanPesanan::whereNotNull('remake_dari_id')
                ->whereBetween('waktu_mulai', [$awalIni . ' 00:00:00', $akhirIni . ' 23:59:59'])
                ->whereNull('kategori_remake')
                ->count()
        );
        $this->assertSame(
            1,
            Pesanan::whereBetween('created_at', [$awalIni . ' 00:00:00', $akhirIni . ' 23:59:59'])
                ->where('status', Pesanan::STATUS_VOID)
                ->whereNull('void_kategori')
                ->count()
        );
    }

    public function test_hambatan_metrik_kosong_pada_bulan_lalu_dan_hanya_tiga_kode_pada_bulan_berjalan(): void
    {
        $this->siapkanDatabaseUtamaBilaBelum();

        $metrik = $this->app->make(MetrikService::class);

        $hambatanLalu = $metrik->hambatan(
            Carbon::parse('2026-10-01'),
            Carbon::parse('2026-10-31')
        );
        $this->assertSame([], $hambatanLalu);

        $hambatanIni = $metrik->hambatan(
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-30')
        );
        $kodeHambatanIni = array_column($hambatanIni, 'kode');

        $this->assertSame(
            ['remake_belum_dikategorikan', 'void_belum_dikategorikan', 'periode_belum_final'],
            $kodeHambatanIni
        );
    }

    public function test_alur_penuh_manajer_dan_determinisme_dua_kali_jalan(): void
    {
        $this->siapkanDatabaseUtamaBilaBelum();

        if (! self::$dbKeduaSiap) {
            $this->siapkanDatabaseKeduaKosong();
            $this->seed(ReferensiSeeder::class);
            $this->seed(SimulasiSeeder::class);
            self::$dbKeduaSiap = true;
        }

        $ringkasanUtama = $this->jalankanAlurManajerPadaDatabase(self::DB_UTAMA);
        $ringkasanKedua = $this->jalankanAlurManajerPadaDatabase(self::DB_KEDUA);

        // Determinisme (R12-4): dua kali jalan pada database kosong menghasilkan nilai_mentah dan skor_akhir yang sama persis.
        $this->assertSame($ringkasanUtama['nilai_mentah'], $ringkasanKedua['nilai_mentah']);
        $this->assertSame($ringkasanUtama['skor_patokan'], $ringkasanKedua['skor_patokan']);
        $this->assertSame($ringkasanUtama['peringkat_patokan'], $ringkasanKedua['peringkat_patokan']);

        // Barista Lima menghasilkan nilai_mentah NULL pada kriteria otomatis C1..C4 dan dikecualikan dari hasil_dss.
        foreach (['C1', 'C2', 'C3', 'C4'] as $kodeOtomatis) {
            $this->assertNull($ringkasanUtama['nilai_mentah']['barista5@simulasi.test'][$kodeOtomatis]);
        }
        $this->assertArrayNotHasKey('barista5@simulasi.test', $ringkasanUtama['peringkat_patokan']);
        $this->assertSame(0, $ringkasanUtama['jumlah_baris_hasil']['barista5@simulasi.test'] ?? 0);

        // Pemeriksaan struktural hasil_dss: urutan peringkat per orang sengaja TIDAK ditegaskan karena
        // angka patokan SAW masih berstatus TERBUKA (D-15, A-06) dan dapat diubah pemilik sewaktu-waktu.
        $emailEmpatBarista = [
            'barista1@simulasi.test',
            'barista2@simulasi.test',
            'barista3@simulasi.test',
            'barista4@simulasi.test',
        ];
        $peringkatEmpatBarista = [];
        foreach ($emailEmpatBarista as $emailBarista) {
            $this->assertSame(1, $ringkasanUtama['jumlah_baris_hasil'][$emailBarista] ?? 0);
            $this->assertArrayHasKey($emailBarista, $ringkasanUtama['peringkat_patokan']);
            $peringkatEmpatBarista[] = $ringkasanUtama['peringkat_patokan'][$emailBarista];
        }
        sort($peringkatEmpatBarista);
        $this->assertSame([1, 2, 3, 4], $peringkatEmpatBarista);

        // Kasir Satu memiliki tepat satu baris hasil_dss (tanpa menegaskan angka peringkatnya).
        $this->assertSame(1, $ringkasanUtama['jumlah_baris_hasil']['kasir1@simulasi.test'] ?? 0);
        $this->assertArrayHasKey('kasir1@simulasi.test', $ringkasanUtama['peringkat_patokan']);
    }

    /**
     * @return array{
     *     nilai_mentah: array<string, array<string, ?float>>,
     *     skor_patokan: array<string, float>,
     *     peringkat_patokan: array<string, int>,
     *     jumlah_baris_hasil: array<string, int>
     * }
     */
    private function jalankanAlurManajerPadaDatabase(string $namaDb): array
    {
        $this->alihkanDatabase($namaDb);

        $metrik = $this->app->make(MetrikService::class);
        $manual = $this->app->make(KriteriaManualService::class);
        $saw = $this->app->make(SawService::class);

        $manajer = Karyawan::where('email', 'manajer@simulasi.test')->firstOrFail();
        $periode = PeriodePenilaian::firstOrFail();

        $daftarPenilaian = Penilaian::where('periode_penilaian_id', $periode->id)
            ->orderBy('id')
            ->get();

        foreach ($daftarPenilaian as $penilaian) {
            $metrik->tulisKePenilaian($manajer, $penilaian);
            // A-BARU-5: nilai manual netral C5 = 3 dan C6 manajer = 3 untuk semua staf.
            $manual->isiC5Kualitas($manajer, $penilaian, 3, 'Penilaian kualitas kerja netral simulasi.');
            $manual->isiC6KerjaSama($manajer, $penilaian, 3, 'Penilaian kerja sama tim netral simulasi.');
        }

        $jabatanBarista = Jabatan::where('kode', Jabatan::KODE_BARISTA)->firstOrFail();
        $jabatanKasir = Jabatan::where('kode', Jabatan::KODE_KASIR)->firstOrFail();

        $outBarista = $saw->hitungJabatan($manajer, $periode, $jabatanBarista, null, SawService::MODE_PATOKAN);
        $outKasir = $saw->hitungJabatan($manajer, $periode, $jabatanKasir, null, SawService::MODE_PATOKAN);

        $this->assertCount(4, $outBarista['hasil']);
        $this->assertCount(1, $outBarista['dikecualikan']);
        $this->assertCount(1, $outKasir['hasil']);

        $periodeFinal = $saw->finalisasiPeriode($manajer, $periode);
        $this->assertSame(PeriodePenilaian::STATUS_SELESAI, $periodeFinal->status);

        $nilaiMentah = [];
        $penilaianSegar = Penilaian::with(['karyawan', 'detail.kriteria'])
            ->where('periode_penilaian_id', $periode->id)
            ->orderBy('id')
            ->get();

        foreach ($penilaianSegar as $p) {
            $email = $p->karyawan->email;
            $perKode = [];
            foreach ($p->detail->sortBy(fn ($d) => $d->kriteria->kode) as $d) {
                $perKode[$d->kriteria->kode] = $d->nilai_mentah !== null ? round((float) $d->nilai_mentah, 4) : null;
            }
            $nilaiMentah[$email] = $perKode;
        }

        $skorPatokan = [];
        $peringkatPatokan = [];
        $jumlahBarisHasil = [];
        $hasilSemua = HasilDss::with('karyawan')
            ->where('periode_penilaian_id', $periode->id)
            ->orderBy('jabatan_id')
            ->orderBy('ranking')
            ->get();

        foreach ($hasilSemua as $h) {
            $email = $h->karyawan->email;
            $skorPatokan[$email] = round((float) $h->skor_akhir, 6);
            $peringkatPatokan[$email] = (int) $h->ranking;
            $jumlahBarisHasil[$email] = ($jumlahBarisHasil[$email] ?? 0) + 1;
        }

        return [
            'nilai_mentah' => $nilaiMentah,
            'skor_patokan' => $skorPatokan,
            'peringkat_patokan' => $peringkatPatokan,
            'jumlah_baris_hasil' => $jumlahBarisHasil,
        ];
    }
}
