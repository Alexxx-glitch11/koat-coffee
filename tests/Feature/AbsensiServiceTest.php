<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Models\Shift;
use App\Exceptions\AturanBisnisException;
use App\Services\AbsensiService;
use App\Services\AntreanService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class AbsensiServiceTest extends TestCase
{
    use MembuatData;

    private AbsensiService $absensi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->absensi = app(AbsensiService::class);

        // Nilai dipatok di sini supaya uji tidak terpengaruh isi .env.
        config([
            'koat.absensi.jendela_masuk_sebelum_menit' => 30,
            'koat.absensi.pulang_awal_toleransi_menit' => 0,
            'koat.absensi.ip_diizinkan' => [],
        ]);

        $this->pada('2026-10-15', 6, 45);
    }

    private function pada(string $tanggal, int $jam, int $menit, int $detik = 0): void
    {
        $this->travelTo(Carbon::parse(sprintf('%s %02d:%02d:%02d', $tanggal, $jam, $menit, $detik), 'Asia/Jakarta'));
    }

    private function jadwalUntuk(
        Karyawan $karyawan,
        string $tanggal,
        string $mulai = '07:00:00',
        string $selesai = '13:00:00',
        int $toleransi = 15
    ): JadwalKerja {
        $shift = Shift::create([
            'nama' => "Uji {$mulai}-{$selesai}",
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'toleransi_terlambat_menit' => $toleransi,
        ]);

        $jadwal = new JadwalKerja();
        $jadwal->fill([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
        ])->save();

        return $jadwal;
    }

    private function pekerjaanAktif(Karyawan $barista, string $kode = 'AKTIF-1'): PengerjaanPesanan
    {
        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => $kode, 'sumber' => 'kasir', 'total' => 0]);
        $pesanan->forceFill(['status' => Pesanan::STATUS_DIPROSES, 'dikonfirmasi_at' => now()->subMinutes(10)])->save();

        $pengerjaan = new PengerjaanPesanan();
        $pengerjaan->forceFill([
            'pesanan_id' => $pesanan->id,
            'barista_id' => $barista->id,
            'waktu_mulai' => now()->subMinutes(2),
            'status' => PengerjaanPesanan::STATUS_DIKERJAKAN,
        ])->save();

        return $pengerjaan;
    }

    // ------------------------------------------------------------ absen masuk

    public function test_masuk_tepat_waktu_tercatat_lengkap(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $jadwal = $this->jadwalUntuk($karyawan, '2026-10-15');

        $absensi = $this->absensi->masuk($karyawan, '192.168.1.20');

        $this->assertFalse($absensi->terlambat);
        $this->assertSame(0, $absensi->keterlambatan_menit);
        $this->assertSame(Absensi::METODE_TOMBOL_WIFI, $absensi->metode);
        $this->assertSame('192.168.1.20', $absensi->ip_address);
        $this->assertTrue($absensi->waktu_masuk->equalTo(now()));
        $this->assertNull($absensi->waktu_pulang);
        $this->assertSame(JadwalKerja::STATUS_HADIR, $jadwal->fresh()->status);

        $log = AuditLog::where('aksi', 'absensi.masuk')->firstOrFail();
        $this->assertSame($karyawan->id, $log->karyawan_id);
        $this->assertSame(Absensi::class, $log->model_type);
        $this->assertSame($absensi->id, $log->model_id);
    }

    public function test_masuk_tepat_di_batas_toleransi_belum_dianggap_terlambat(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15'); // mulai 07:00, toleransi 15 menit

        $this->pada('2026-10-15', 7, 15, 0);
        $absensi = $this->absensi->masuk($karyawan, null);

        $this->assertFalse($absensi->terlambat);
        $this->assertSame(0, $absensi->keterlambatan_menit);
    }

    public function test_masuk_sedetik_lewat_toleransi_terlambat_dibulatkan_ke_atas(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->pada('2026-10-15', 7, 15, 30);
        $absensi = $this->absensi->masuk($karyawan, null);

        $this->assertTrue($absensi->terlambat);
        $this->assertSame(16, $absensi->keterlambatan_menit); // 15,5 menit sejak jam mulai, dibulatkan ke atas
    }

    public function test_masuk_terlambat_menit_dihitung_dari_jam_mulai(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->pada('2026-10-15', 7, 20, 0);
        $absensi = $this->absensi->masuk($karyawan, null);

        $this->assertTrue($absensi->terlambat);
        $this->assertSame(20, $absensi->keterlambatan_menit);
    }

    public function test_masuk_tanpa_pembatasan_ip_menerima_ip_kosong(): void
    {
        $karyawan = $this->buatKaryawan('kasir');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $absensi = $this->absensi->masuk($karyawan, null);

        $this->assertNull($absensi->ip_address);
    }

    public function test_masuk_ditolak_sebelum_jendela_dibuka(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->pada('2026-10-15', 6, 29, 59);

        $this->harapkanAturanBisnis(
            AturanBisnisException::DI_LUAR_JENDELA_ABSEN,
            fn () => $this->absensi->masuk($karyawan, null)
        );
        $this->assertSame(0, Absensi::count());
    }

    public function test_masuk_diterima_tepat_saat_jendela_dibuka(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->pada('2026-10-15', 6, 30, 0);

        $this->assertFalse($this->absensi->masuk($karyawan, null)->terlambat);
    }

    public function test_masuk_diterima_tepat_saat_shift_berakhir_dan_terlambat(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->pada('2026-10-15', 13, 0, 0);
        $absensi = $this->absensi->masuk($karyawan, null);

        $this->assertTrue($absensi->terlambat);
        $this->assertSame(360, $absensi->keterlambatan_menit);
    }

    public function test_masuk_ditolak_setelah_shift_berakhir(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->pada('2026-10-15', 13, 0, 1);

        $this->harapkanAturanBisnis(
            AturanBisnisException::DI_LUAR_JENDELA_ABSEN,
            fn () => $this->absensi->masuk($karyawan, null)
        );
    }

    public function test_masuk_tanpa_jadwal_ditolak(): void
    {
        $karyawan = $this->buatKaryawan('barista');

        $this->harapkanAturanBisnis(
            AturanBisnisException::TIDAK_ADA_JADWAL,
            fn () => $this->absensi->masuk($karyawan, null)
        );
    }

    public function test_jadwal_besok_tidak_bisa_dipakai_absen_hari_ini(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-16');

        $this->harapkanAturanBisnis(
            AturanBisnisException::TIDAK_ADA_JADWAL,
            fn () => $this->absensi->masuk($karyawan, null)
        );
    }

    public function test_masuk_dua_kali_untuk_jadwal_yang_sama_ditolak(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->absensi->masuk($karyawan, null);

        $this->harapkanAturanBisnis(
            AturanBisnisException::SUDAH_ABSEN_MASUK,
            fn () => $this->absensi->masuk($karyawan, null)
        );
        $this->assertSame(1, Absensi::count());
    }

    public function test_jadwal_berstatus_izin_tidak_bisa_absen_masuk(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $jadwal = $this->jadwalUntuk($karyawan, '2026-10-15');
        $jadwal->forceFill(['status' => JadwalKerja::STATUS_IZIN])->save();

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->absensi->masuk($karyawan, null)
        );
    }

    public function test_admin_dan_akun_nonaktif_tidak_bisa_absen(): void
    {
        $admin = $this->buatKaryawan('admin');
        $nonaktif = $this->buatKaryawan('barista', ['is_active' => false]);
        $this->jadwalUntuk($admin, '2026-10-15');
        $this->jadwalUntuk($nonaktif, '2026-10-15');

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->absensi->masuk($admin, null)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->absensi->masuk($nonaktif, null)
        );
    }

    public function test_absen_dibatasi_ke_jaringan_kafe_bila_daftar_ip_diisi(): void
    {
        config(['koat.absensi.ip_diizinkan' => ['192.168.1.0/24']]);

        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->harapkanAturanBisnis(
            AturanBisnisException::JARINGAN_TIDAK_DIIZINKAN,
            fn () => $this->absensi->masuk($karyawan, '10.0.0.5')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::JARINGAN_TIDAK_DIIZINKAN,
            fn () => $this->absensi->masuk($karyawan, null)
        );
        $this->assertSame(0, Absensi::count());

        $absensi = $this->absensi->masuk($karyawan, '192.168.1.77');
        $this->assertSame('192.168.1.77', $absensi->ip_address);

        $this->pada('2026-10-15', 12, 0);
        $this->harapkanAturanBisnis(
            AturanBisnisException::JARINGAN_TIDAK_DIIZINKAN,
            fn () => $this->absensi->pulang($karyawan, '10.0.0.5')
        );
        $this->assertNull(Absensi::firstOrFail()->waktu_pulang);
    }

    // ------------------------------------------------------------ shift lewat tengah malam

    public function test_shift_lewat_tengah_malam_masuk_dan_pulang_pada_tanggal_mulai(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-14', '18:00:00', '02:00:00');

        $this->pada('2026-10-14', 18, 10);
        $masuk = $this->absensi->masuk($karyawan, null);
        $this->assertFalse($masuk->terlambat);

        $this->pada('2026-10-15', 2, 5);
        $pulang = $this->absensi->pulang($karyawan, null);

        $this->assertFalse($pulang->pulang_awal);
        $this->assertTrue($pulang->waktu_pulang->equalTo(now()));
    }

    public function test_shift_lewat_tengah_malam_masuk_setelah_tengah_malam_memakai_jadwal_kemarin(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-14', '18:00:00', '02:00:00');

        $this->pada('2026-10-15', 1, 0);
        $absensi = $this->absensi->masuk($karyawan, null);

        $this->assertTrue($absensi->terlambat);
        $this->assertSame(420, $absensi->keterlambatan_menit); // 7 jam sejak 18:00
    }

    public function test_shift_lewat_tengah_malam_ditolak_setelah_jam_selesai_hari_berikutnya(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-14', '18:00:00', '02:00:00');

        $this->pada('2026-10-15', 2, 1);

        $this->harapkanAturanBisnis(
            AturanBisnisException::DI_LUAR_JENDELA_ABSEN,
            fn () => $this->absensi->masuk($karyawan, null)
        );
    }

    // ------------------------------------------------------------ absen pulang

    public function test_pulang_tepat_jam_selesai_bukan_pulang_awal(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');
        $this->absensi->masuk($karyawan, null);

        $this->pada('2026-10-15', 13, 0, 0);
        $pulang = $this->absensi->pulang($karyawan, '192.168.1.20');

        $this->assertFalse($pulang->pulang_awal);
        $this->assertTrue($pulang->waktu_pulang->equalTo(now()));

        $log = AuditLog::where('aksi', 'absensi.pulang')->firstOrFail();
        $this->assertSame($karyawan->id, $log->karyawan_id);
        $this->assertSame($pulang->id, $log->model_id);
        $this->assertFalse($log->data_sesudah['pulang_awal']);
    }

    public function test_pulang_sedetik_sebelum_jam_selesai_ditandai_pulang_awal(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');
        $this->absensi->masuk($karyawan, null);

        $this->pada('2026-10-15', 12, 59, 59);

        $this->assertTrue($this->absensi->pulang($karyawan, null)->pulang_awal);
    }

    public function test_toleransi_pulang_awal_bisa_diatur(): void
    {
        config(['koat.absensi.pulang_awal_toleransi_menit' => 10]);

        $a = $this->buatKaryawan('barista');
        $b = $this->buatKaryawan('kasir');
        $this->jadwalUntuk($a, '2026-10-15');
        $this->jadwalUntuk($b, '2026-10-15');
        $this->absensi->masuk($a, null);
        $this->absensi->masuk($b, null);

        $this->pada('2026-10-15', 12, 50, 0);
        $this->assertFalse($this->absensi->pulang($a, null)->pulang_awal);

        $this->pada('2026-10-15', 12, 49, 59);
        $this->assertTrue($this->absensi->pulang($b, null)->pulang_awal);
    }

    public function test_pulang_tanpa_absen_masuk_ditolak(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->harapkanAturanBisnis(
            AturanBisnisException::BELUM_ABSEN_MASUK,
            fn () => $this->absensi->pulang($karyawan, null)
        );
    }

    public function test_pulang_dua_kali_ditolak_dengan_kode_sudah_pulang(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');
        $this->absensi->masuk($karyawan, null);

        $this->pada('2026-10-15', 13, 0);
        $this->absensi->pulang($karyawan, null);

        $this->harapkanAturanBisnis(
            AturanBisnisException::SUDAH_ABSEN_PULANG,
            fn () => $this->absensi->pulang($karyawan, null)
        );
    }

    public function test_pulang_ditolak_selama_masih_mengerjakan_pesanan(): void
    {
        $barista = $this->buatKaryawan('barista');
        $this->jadwalUntuk($barista, '2026-10-15');
        $this->absensi->masuk($barista, null);

        $this->pada('2026-10-15', 13, 0);
        $pengerjaan = $this->pekerjaanAktif($barista);

        $this->harapkanAturanBisnis(
            AturanBisnisException::PEKERJAAN_MASIH_AKTIF,
            fn () => $this->absensi->pulang($barista, null)
        );
        $this->assertNull(Absensi::firstOrFail()->waktu_pulang);

        $pengerjaan->forceFill([
            'status' => PengerjaanPesanan::STATUS_SELESAI,
            'waktu_selesai' => now(),
            'durasi_detik' => 120,
        ])->save();

        $this->assertNotNull($this->absensi->pulang($barista, null)->waktu_pulang);
    }

    public function test_lupa_absen_pulang_kemarin_tidak_menghalangi_masuk_hari_ini(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-14');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->pada('2026-10-14', 6, 50);
        $this->absensi->masuk($karyawan, null);

        $this->pada('2026-10-15', 6, 45);
        $hariIni = $this->absensi->masuk($karyawan, null);

        $this->assertSame(2, Absensi::count());
        $this->assertSame(1, Absensi::whereNull('waktu_pulang')->where('id', '!=', $hariIni->id)->count());
    }

    // ------------------------------------------------------------ keterkaitan dengan antrean

    public function test_barista_hanya_bisa_klaim_selama_absensinya_terbuka(): void
    {
        $barista = $this->buatKaryawan('barista');
        $this->jadwalUntuk($barista, '2026-10-15');
        $antrean = app(AntreanService::class);

        $this->assertNotContains($barista->id, $antrean->baristaYangBolehKlaim()->pluck('id')->all());

        $this->absensi->masuk($barista, null);
        $this->assertContains($barista->id, $antrean->baristaYangBolehKlaim()->pluck('id')->all());

        $this->pada('2026-10-15', 13, 0);
        $this->absensi->pulang($barista, null);
        $this->assertNotContains($barista->id, $antrean->baristaYangBolehKlaim()->pluck('id')->all());
    }

    // ------------------------------------------------------------ koreksi pulang oleh admin

    /**
     * Karyawan masuk kemarin dan lupa absen pulang; sekarang sudah hari berikutnya.
     */
    private function lupaPulangKemarin(): Absensi
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-14');

        $this->pada('2026-10-14', 6, 50);
        $absensi = $this->absensi->masuk($karyawan, null);

        $this->pada('2026-10-15', 6, 45);

        return $absensi;
    }

    public function test_admin_mengoreksi_pulang_dengan_alasan_dan_tercatat_di_audit(): void
    {
        $absensi = $this->lupaPulangKemarin();
        $admin = $this->buatKaryawan('admin');
        $waktu = Carbon::parse('2026-10-14 13:00:00', 'Asia/Jakarta');

        $hasil = $this->absensi->koreksiPulang($admin, $absensi, $waktu, 'Lupa absen pulang, dikonfirmasi manajer');

        $this->assertTrue($hasil->waktu_pulang->equalTo($waktu));
        $this->assertFalse($hasil->pulang_awal);

        $log = AuditLog::where('aksi', 'absensi.koreksi_pulang')->firstOrFail();
        $this->assertSame($admin->id, $log->karyawan_id);
        $this->assertSame($absensi->id, $log->model_id);
        $this->assertSame('Lupa absen pulang, dikonfirmasi manajer', $log->data_sesudah['alasan']);
        $this->assertSame($absensi->karyawan_id, $log->data_sesudah['karyawan_id']);
    }

    public function test_koreksi_pulang_sebelum_jam_selesai_ditandai_pulang_awal(): void
    {
        $absensi = $this->lupaPulangKemarin();
        $admin = $this->buatKaryawan('admin');

        $hasil = $this->absensi->koreksiPulang(
            $admin,
            $absensi,
            Carbon::parse('2026-10-14 11:00:00', 'Asia/Jakarta'),
            'Pulang lebih awal, kata rekan sekerja'
        );

        $this->assertTrue($hasil->pulang_awal);
    }

    public function test_koreksi_pulang_hanya_untuk_admin(): void
    {
        $absensi = $this->lupaPulangKemarin();
        $manajer = $this->buatKaryawan('manajer');

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->absensi->koreksiPulang(
                $manajer,
                $absensi,
                Carbon::parse('2026-10-14 13:00:00', 'Asia/Jakarta'),
                'Lupa absen pulang kemarin'
            )
        );
        $this->assertNull($absensi->fresh()->waktu_pulang);
    }

    public function test_koreksi_pulang_menolak_alasan_pendek(): void
    {
        $absensi = $this->lupaPulangKemarin();
        $admin = $this->buatKaryawan('admin');

        $this->harapkanAturanBisnis(
            AturanBisnisException::ALASAN_WAJIB,
            fn () => $this->absensi->koreksiPulang(
                $admin,
                $absensi,
                Carbon::parse('2026-10-14 13:00:00', 'Asia/Jakarta'),
                '  lupa '
            )
        );
    }

    public function test_koreksi_pulang_menolak_absensi_yang_sudah_punya_waktu_pulang(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');
        $absensi = $this->absensi->masuk($karyawan, null);

        $this->pada('2026-10-15', 13, 0);
        $this->absensi->pulang($karyawan, null);

        $admin = $this->buatKaryawan('admin');

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->absensi->koreksiPulang(
                $admin,
                $absensi,
                Carbon::parse('2026-10-15 12:00:00', 'Asia/Jakarta'),
                'Salah catat waktu pulang'
            )
        );
    }

    public function test_koreksi_pulang_menolak_waktu_sebelum_masuk_dan_di_masa_depan(): void
    {
        $absensi = $this->lupaPulangKemarin();
        $admin = $this->buatKaryawan('admin');

        $this->harapkanAturanBisnis(
            AturanBisnisException::WAKTU_TIDAK_VALID,
            fn () => $this->absensi->koreksiPulang(
                $admin,
                $absensi,
                Carbon::parse('2026-10-14 06:00:00', 'Asia/Jakarta'),
                'Waktu pulang sebelum masuk'
            )
        );

        $this->harapkanAturanBisnis(
            AturanBisnisException::WAKTU_TIDAK_VALID,
            fn () => $this->absensi->koreksiPulang(
                $admin,
                $absensi,
                now()->addMinute(),
                'Waktu pulang di masa depan'
            )
        );
        $this->assertNull($absensi->fresh()->waktu_pulang);
    }

    public function test_koreksi_pulang_ditolak_bila_karyawan_masih_mengerjakan_pesanan(): void
    {
        $barista = $this->buatKaryawan('barista');
        $this->jadwalUntuk($barista, '2026-10-15');
        $absensi = $this->absensi->masuk($barista, null);

        $this->pada('2026-10-15', 9, 0);
        $this->pekerjaanAktif($barista);
        $admin = $this->buatKaryawan('admin');

        $this->harapkanAturanBisnis(
            AturanBisnisException::PEKERJAAN_MASIH_AKTIF,
            fn () => $this->absensi->koreksiPulang(
                $admin,
                $absensi,
                Carbon::parse('2026-10-15 08:00:00', 'Asia/Jakarta'),
                'Koreksi saat masih bekerja'
            )
        );
        $this->assertNull($absensi->fresh()->waktu_pulang);
    }
}