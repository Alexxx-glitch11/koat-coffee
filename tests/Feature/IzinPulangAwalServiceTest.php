<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\IzinPulangAwal;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Shift;
use App\Services\AbsensiService;
use App\Services\IzinPulangAwalService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class IzinPulangAwalServiceTest extends TestCase
{
    use MembuatData;

    private IzinPulangAwalService $izin;
    private AbsensiService $absensi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->izin = app(IzinPulangAwalService::class);
        $this->absensi = app(AbsensiService::class);

        config([
            'koat.absensi.jendela_masuk_sebelum_menit' => 30,
            'koat.absensi.pulang_awal_toleransi_menit' => 0,
            'koat.absensi.ip_diizinkan' => [],
            'koat.izin.maks_retroaktif_hari' => 2,
            'koat.izin.batas_sering_per_bulan' => 3,
        ]);

        $this->pada('2026-10-15', 6, 45);
    }

    private function pada(string $tanggal, int $jam, int $menit, int $detik = 0): void
    {
        $this->travelTo(Carbon::parse(sprintf('%s %02d:%02d:%02d', $tanggal, $jam, $menit, $detik), 'Asia/Jakarta'));
    }

    private function jadwalUntuk(Karyawan $karyawan, string $tanggal): JadwalKerja
    {
        $shift = Shift::firstOrCreate(
            ['nama' => 'Uji Izin'],
            ['jam_mulai' => '07:00:00', 'jam_selesai' => '13:00:00', 'toleransi_terlambat_menit' => 15]
        );

        $jadwal = new JadwalKerja();
        $jadwal->fill(['karyawan_id' => $karyawan->id, 'shift_id' => $shift->id, 'tanggal' => $tanggal])->save();

        return $jadwal;
    }

    /** Karyawan yang sudah absen masuk pada jadwal hari ini (06:45). */
    private function hadirHariIni(string $kode = 'barista'): array
    {
        $karyawan = $this->buatKaryawan($kode);
        $jadwal = $this->jadwalUntuk($karyawan, '2026-10-15');
        $this->absensi->masuk($karyawan, null);

        return [$karyawan, $jadwal];
    }

    // ------------------------------------------------------------ ajukan

    public function test_pengajuan_sebelum_pulang_tercatat_menunggu_dan_tidak_retroaktif(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();

        $izin = $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_SAKIT, '  Perlu pulang  ');

        $this->assertSame(IzinPulangAwal::STATUS_MENUNGGU, $izin->fresh()->status);
        $this->assertFalse($izin->fresh()->retroaktif);
        $this->assertSame('Perlu pulang', $izin->fresh()->keterangan);
        $this->assertSame($karyawan->id, $izin->karyawan_id);
        $this->assertSame($jadwal->id, $izin->jadwal_kerja_id);
        $this->assertNull($izin->fresh()->disetujui_oleh);

        $log = AuditLog::where('aksi', 'izin.ajukan')->firstOrFail();
        $this->assertSame($karyawan->id, $log->karyawan_id);
        $this->assertSame($izin->id, $log->model_id);
        $this->assertSame('sakit', $log->data_sesudah['kategori_alasan']);
        $this->assertFalse($log->data_sesudah['retroaktif']);
        // Keterangan bebas tidak pernah masuk audit.
        $this->assertArrayNotHasKey('keterangan', $log->data_sesudah);
    }

    public function test_keterangan_kosong_disimpan_sebagai_null(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();

        $izin = $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_KELUARGA, '   ');

        $this->assertNull($izin->fresh()->keterangan);
    }

    public function test_pengajuan_setelah_pulang_awal_ditandai_retroaktif(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();

        $this->pada('2026-10-15', 11, 0);
        $this->absensi->pulang($karyawan, null);

        $this->pada('2026-10-15', 11, 30);
        $izin = $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_KELUARGA);

        $this->assertTrue($izin->fresh()->retroaktif);
    }

    public function test_pengajuan_ditolak_bila_pulang_tepat_waktu(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();

        $this->pada('2026-10-15', 13, 0);
        $this->absensi->pulang($karyawan, null);

        $this->harapkanAturanBisnis(
            AturanBisnisException::IZIN_TIDAK_BISA_DIAJUKAN,
            fn () => $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_LAINNYA)
        );
        $this->assertSame(0, IzinPulangAwal::count());
    }

    public function test_pengajuan_ditolak_bila_belum_pernah_absen_masuk(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $jadwal = $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->harapkanAturanBisnis(
            AturanBisnisException::IZIN_TIDAK_BISA_DIAJUKAN,
            fn () => $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_SAKIT)
        );
    }

    public function test_pengajuan_ditolak_untuk_jadwal_milik_orang_lain(): void
    {
        [, $jadwalOrangLain] = $this->hadirHariIni('barista');
        $penyerobot = $this->buatKaryawan('kasir');

        $this->harapkanAturanBisnis(
            AturanBisnisException::BUKAN_PEMILIK_JADWAL,
            fn () => $this->izin->ajukan($penyerobot, $jadwalOrangLain, IzinPulangAwal::ALASAN_SAKIT)
        );
    }

    public function test_pengajuan_menolak_kategori_dan_keterangan_yang_tidak_valid(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();

        $this->harapkanAturanBisnis(
            AturanBisnisException::KATEGORI_TIDAK_VALID,
            fn () => $this->izin->ajukan($karyawan, $jadwal, 'demam dan batuk')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KETERANGAN_TERLALU_PANJANG,
            fn () => $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_SAKIT, str_repeat('a', 201))
        );

        $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_SAKIT, str_repeat('a', 200));
        $this->assertSame(1, IzinPulangAwal::count());
    }

    public function test_admin_dan_akun_nonaktif_tidak_bisa_mengajukan(): void
    {
        [, $jadwal] = $this->hadirHariIni();
        $admin = $this->buatKaryawan('admin');
        $nonaktif = $this->buatKaryawan('barista', ['is_active' => false]);

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->izin->ajukan($admin, $jadwal, IzinPulangAwal::ALASAN_SAKIT)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->izin->ajukan($nonaktif, $jadwal, IzinPulangAwal::ALASAN_SAKIT)
        );
    }

    public function test_batas_retroaktif_dua_hari_setelah_tanggal_jadwal(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();

        $this->pada('2026-10-15', 11, 0);
        $this->absensi->pulang($karyawan, null);

        $this->pada('2026-10-18', 9, 0);
        $this->harapkanAturanBisnis(
            AturanBisnisException::BATAS_RETROAKTIF_LEWAT,
            fn () => $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_KELUARGA)
        );

        $this->pada('2026-10-17', 9, 0);
        $izin = $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_KELUARGA);

        $this->assertTrue($izin->fresh()->retroaktif);
    }

    public function test_satu_jadwal_hanya_boleh_punya_satu_pengajuan_aktif_dan_yang_ditolak_boleh_diajukan_ulang(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();
        $manajer = $this->buatKaryawan('manajer');

        $pertama = $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_SAKIT);

        $this->harapkanAturanBisnis(
            AturanBisnisException::IZIN_SUDAH_ADA,
            fn () => $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_KELUARGA)
        );

        $this->izin->tolak($manajer, $pertama, 'Belum ada alasan yang jelas');

        $kedua = $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_KELUARGA);
        $this->assertNotSame($pertama->id, $kedua->id);
        $this->assertSame(2, IzinPulangAwal::count());

        $this->izin->setujui($manajer, $kedua);

        $this->harapkanAturanBisnis(
            AturanBisnisException::IZIN_SUDAH_ADA,
            fn () => $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_LAINNYA)
        );
    }

    // ------------------------------------------------------------ setujui dan tolak

    public function test_admin_atau_manajer_menyetujui_izin_dan_tercatat_di_audit(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();
        $admin = $this->buatKaryawan('admin');
        $manajer = $this->buatKaryawan('manajer');
        $izinA = $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_SAKIT);

        $this->pada('2026-10-15', 10, 0);
        $hasil = $this->izin->setujui($admin, $izinA);

        $this->assertSame(IzinPulangAwal::STATUS_DISETUJUI, $hasil->fresh()->status);
        $this->assertSame($admin->id, $hasil->fresh()->disetujui_oleh);
        $this->assertTrue($hasil->fresh()->waktu_disetujui->equalTo(now()));

        $log = AuditLog::where('aksi', 'izin.setujui')->firstOrFail();
        $this->assertSame($admin->id, $log->karyawan_id);
        $this->assertSame(IzinPulangAwal::STATUS_MENUNGGU, $log->data_sebelum['status']);
        $this->assertSame(IzinPulangAwal::STATUS_DISETUJUI, $log->data_sesudah['status']);
        $this->assertSame($karyawan->id, $log->data_sesudah['karyawan_id']);

        // Manajer juga boleh memutuskan.
        $kasir = $this->buatKaryawan('kasir');
        $jadwalKasir = $this->jadwalUntuk($kasir, '2026-10-15');
        $this->pada('2026-10-15', 9, 0);
        $this->absensi->masuk($kasir, null);
        $izinB = $this->izin->ajukan($kasir, $jadwalKasir, IzinPulangAwal::ALASAN_KELUARGA);

        $this->assertSame(IzinPulangAwal::STATUS_DISETUJUI, $this->izin->setujui($manajer, $izinB)->fresh()->status);
    }

    public function test_penolakan_wajib_beralasan_dan_alasan_masuk_audit(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();
        $manajer = $this->buatKaryawan('manajer');
        $izin = $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_LAINNYA);

        $this->harapkanAturanBisnis(
            AturanBisnisException::ALASAN_WAJIB,
            fn () => $this->izin->tolak($manajer, $izin, ' ok ')
        );
        $this->assertSame(IzinPulangAwal::STATUS_MENUNGGU, $izin->fresh()->status);

        $hasil = $this->izin->tolak($manajer, $izin, 'Sedang ramai, tidak ada pengganti');

        $this->assertSame(IzinPulangAwal::STATUS_DITOLAK, $hasil->fresh()->status);
        $this->assertSame($manajer->id, $hasil->fresh()->disetujui_oleh);

        $log = AuditLog::where('aksi', 'izin.tolak')->firstOrFail();
        $this->assertSame('Sedang ramai, tidak ada pengganti', $log->data_sesudah['alasan']);
    }

    public function test_yang_tidak_boleh_memutuskan_izin(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();
        $izin = $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_SAKIT);

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->izin->setujui($this->buatKaryawan('barista'), $izin)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->izin->setujui($this->buatKaryawan('kasir'), $izin)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->izin->setujui($this->buatKaryawan('admin', ['is_active' => false]), $izin)
        );
        $this->assertSame(IzinPulangAwal::STATUS_MENUNGGU, $izin->fresh()->status);
    }

    public function test_manajer_tidak_bisa_mengajukan_dan_tidak_boleh_memutuskan_izinnya_sendiri(): void
    {
        [, $jadwal] = $this->hadirHariIni('barista');
        $manajer = $this->buatKaryawan('manajer');

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->izin->ajukan($manajer, $jadwal, IzinPulangAwal::ALASAN_SAKIT)
        );

        $izinManajer = IzinPulangAwal::create([
            'karyawan_id' => $manajer->id,
            'jadwal_kerja_id' => $jadwal->id,
            'kategori_alasan' => IzinPulangAwal::ALASAN_SAKIT,
            'status' => IzinPulangAwal::STATUS_MENUNGGU,
            'retroaktif' => false,
        ]);

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERSETUJUAN_DIRI_SENDIRI,
            fn () => $this->izin->setujui($manajer, $izinManajer)
        );

        // Admin boleh memutuskan izin yang sudah ada.
        $admin = $this->buatKaryawan('admin');
        $this->assertSame(IzinPulangAwal::STATUS_DISETUJUI, $this->izin->setujui($admin, $izinManajer)->fresh()->status);
    }

    public function test_izin_yang_sudah_diputuskan_tidak_bisa_diputuskan_lagi(): void
    {
        [$karyawan, $jadwal] = $this->hadirHariIni();
        $manajer = $this->buatKaryawan('manajer');
        $izin = $this->izin->ajukan($karyawan, $jadwal, IzinPulangAwal::ALASAN_SAKIT);

        $this->izin->setujui($manajer, $izin);

        $this->harapkanAturanBisnis(
            AturanBisnisException::IZIN_SUDAH_DIPROSES,
            fn () => $this->izin->setujui($manajer, $izin)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::IZIN_SUDAH_DIPROSES,
            fn () => $this->izin->tolak($manajer, $izin, 'Berubah pikiran setelah disetujui')
        );
        $this->assertSame(IzinPulangAwal::STATUS_DISETUJUI, $izin->fresh()->status);
    }

    // ------------------------------------------------------------ ringkasan bulanan

    public function test_ringkasan_bulanan_hanya_menghitung_yang_disetujui_pada_bulan_itu(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $lain = $this->buatKaryawan('kasir');

        $buat = function (Karyawan $k, string $tanggal, string $status) {
            $jadwal = $this->jadwalUntuk($k, $tanggal);
            $izin = new IzinPulangAwal();
            $izin->fill([
                'karyawan_id' => $k->id,
                'jadwal_kerja_id' => $jadwal->id,
                'kategori_alasan' => IzinPulangAwal::ALASAN_KELUARGA,
            ]);
            $izin->forceFill(['status' => $status])->save();
        };

        $buat($karyawan, '2026-10-01', IzinPulangAwal::STATUS_DISETUJUI);
        $buat($karyawan, '2026-10-02', IzinPulangAwal::STATUS_DISETUJUI);
        $buat($karyawan, '2026-10-03', IzinPulangAwal::STATUS_MENUNGGU);
        $buat($karyawan, '2026-10-04', IzinPulangAwal::STATUS_DITOLAK);
        $buat($karyawan, '2026-09-30', IzinPulangAwal::STATUS_DISETUJUI); // bulan lain
        $buat($lain, '2026-10-01', IzinPulangAwal::STATUS_DISETUJUI);     // orang lain

        $bulan = Carbon::parse('2026-10-15', 'Asia/Jakarta');
        $ringkas = $this->izin->ringkasanBulanan($karyawan, $bulan);

        $this->assertSame(2, $ringkas['jumlah']);
        $this->assertSame(3, $ringkas['batas']);
        $this->assertFalse($ringkas['terlalu_sering']);

        $buat($karyawan, '2026-10-05', IzinPulangAwal::STATUS_DISETUJUI);

        $ringkas = $this->izin->ringkasanBulanan($karyawan, $bulan);
        $this->assertSame(3, $ringkas['jumlah']);
        $this->assertTrue($ringkas['terlalu_sering']);

        $this->assertSame(1, $this->izin->ringkasanBulanan($karyawan, Carbon::parse('2026-09-10', 'Asia/Jakarta'))['jumlah']);
        $this->assertSame(1, $this->izin->ringkasanBulanan($lain, $bulan)['jumlah']);
    }
}