<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\IzinPulangAwal;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Shift;
use App\Services\AbsensiService;
use App\Services\JadwalService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class JadwalServiceTest extends TestCase
{
    use MembuatData;

    private JadwalService $jadwal;
    private Karyawan $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->jadwal = app(JadwalService::class);
        $this->admin = $this->buatKaryawan('admin');

        config([
            'koat.absensi.jendela_masuk_sebelum_menit' => 30,
            'koat.absensi.pulang_awal_toleransi_menit' => 0,
            'koat.absensi.ip_diizinkan' => [],
        ]);

        $this->travelTo(Carbon::create(2026, 10, 15, 6, 45, 0, 'Asia/Jakarta'));
    }

    private function shift(string $nama = 'Pagi', string $mulai = '07:00:00', string $selesai = '13:00:00'): Shift
    {
        return Shift::create([
            'nama' => $nama,
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'toleransi_terlambat_menit' => 15,
        ]);
    }

    private function hariIni(): Carbon
    {
        return Carbon::parse('2026-10-15', 'Asia/Jakarta');
    }

    // ------------------------------------------------------------ buat

    public function test_admin_membuat_jadwal_dan_tercatat_di_audit(): void
    {
        $barista = $this->buatKaryawan('barista');
        $shift = $this->shift();

        $jadwal = $this->jadwal->buat($this->admin, $barista, $shift, $this->hariIni());

        $this->assertSame(JadwalKerja::STATUS_DIJADWALKAN, $jadwal->fresh()->status);
        $this->assertSame($barista->id, $jadwal->karyawan_id);
        $this->assertSame($shift->id, $jadwal->shift_id);
        $this->assertSame('2026-10-15', $jadwal->fresh()->tanggal->toDateString());

        $log = AuditLog::where('aksi', 'jadwal.buat')->firstOrFail();
        $this->assertSame($this->admin->id, $log->karyawan_id);
        $this->assertSame($jadwal->id, $log->model_id);
        $this->assertSame($barista->id, $log->data_sesudah['karyawan_id']);
        $this->assertSame('2026-10-15', $log->data_sesudah['tanggal']);
    }

    public function test_jadwal_hasil_buat_bisa_dipakai_absen_masuk(): void
    {
        $barista = $this->buatKaryawan('barista');
        $this->jadwal->buat($this->admin, $barista, $this->shift(), $this->hariIni());

        $absensi = app(AbsensiService::class)->masuk($barista, null);

        $this->assertFalse($absensi->terlambat);
    }

    public function test_hanya_admin_yang_boleh_membuat_jadwal(): void
    {
        $manajer = $this->buatKaryawan('manajer');
        $barista = $this->buatKaryawan('barista');

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->jadwal->buat($manajer, $barista, $this->shift(), $this->hariIni())
        );
        $this->assertSame(0, JadwalKerja::count());
    }

    public function test_admin_nonaktif_tidak_boleh_membuat_jadwal(): void
    {
        $nonaktif = $this->buatKaryawan('admin', ['is_active' => false]);
        $barista = $this->buatKaryawan('barista');

        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->jadwal->buat($nonaktif, $barista, $this->shift(), $this->hariIni())
        );
    }

    public function test_tidak_menjadwalkan_admin_atau_karyawan_nonaktif(): void
    {
        $shift = $this->shift();

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->jadwal->buat($this->admin, $this->buatKaryawan('admin'), $shift, $this->hariIni())
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->jadwal->buat($this->admin, $this->buatKaryawan('barista', ['is_active' => false]), $shift, $this->hariIni())
        );
    }

    public function test_jadwal_tanggal_lampau_ditolak_tetapi_hari_ini_dan_besok_boleh(): void
    {
        $barista = $this->buatKaryawan('barista');
        $shift = $this->shift();

        $this->harapkanAturanBisnis(
            AturanBisnisException::TANGGAL_TIDAK_VALID,
            fn () => $this->jadwal->buat($this->admin, $barista, $shift, Carbon::parse('2026-10-14', 'Asia/Jakarta'))
        );

        $this->jadwal->buat($this->admin, $barista, $shift, $this->hariIni());
        $this->jadwal->buat($this->admin, $barista, $shift, Carbon::parse('2026-10-16', 'Asia/Jakarta'));

        $this->assertSame(2, JadwalKerja::count());
    }

    public function test_satu_karyawan_tidak_boleh_punya_dua_jadwal_di_tanggal_yang_sama(): void
    {
        $barista = $this->buatKaryawan('barista');

        $this->jadwal->buat($this->admin, $barista, $this->shift('Pagi'), $this->hariIni());

        $this->harapkanAturanBisnis(
            AturanBisnisException::JADWAL_SUDAH_ADA,
            fn () => $this->jadwal->buat($this->admin, $barista, $this->shift('Siang', '13:00:00', '19:00:00'), $this->hariIni())
        );
        $this->assertSame(1, JadwalKerja::count());
    }

    public function test_dua_karyawan_boleh_dijadwalkan_pada_tanggal_dan_shift_yang_sama(): void
    {
        $shift = $this->shift();

        $this->jadwal->buat($this->admin, $this->buatKaryawan('barista'), $shift, $this->hariIni());
        $this->jadwal->buat($this->admin, $this->buatKaryawan('kasir'), $shift, $this->hariIni());

        $this->assertSame(2, JadwalKerja::count());
    }

    // ------------------------------------------------------------ ganti shift

    public function test_admin_mengganti_shift_dengan_alasan_dan_tercatat_di_audit(): void
    {
        $barista = $this->buatKaryawan('barista');
        $pagi = $this->shift('Pagi');
        $siang = $this->shift('Siang', '13:00:00', '19:00:00');
        $jadwal = $this->jadwal->buat($this->admin, $barista, $pagi, $this->hariIni());

        $hasil = $this->jadwal->gantiShift($this->admin, $jadwal, $siang, 'Tukar shift dengan rekan');

        $this->assertSame($siang->id, $hasil->fresh()->shift_id);

        $log = AuditLog::where('aksi', 'jadwal.ganti_shift')->firstOrFail();
        $this->assertSame($this->admin->id, $log->karyawan_id);
        $this->assertSame($pagi->id, $log->data_sebelum['shift_id']);
        $this->assertSame($siang->id, $log->data_sesudah['shift_id']);
        $this->assertSame('Tukar shift dengan rekan', $log->data_sesudah['alasan']);
    }

    public function test_ganti_shift_menolak_alasan_pendek_shift_sama_dan_bukan_admin(): void
    {
        $barista = $this->buatKaryawan('barista');
        $pagi = $this->shift('Pagi');
        $siang = $this->shift('Siang', '13:00:00', '19:00:00');
        $jadwal = $this->jadwal->buat($this->admin, $barista, $pagi, $this->hariIni());

        $this->harapkanAturanBisnis(
            AturanBisnisException::ALASAN_WAJIB,
            fn () => $this->jadwal->gantiShift($this->admin, $jadwal, $siang, ' tes ')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->jadwal->gantiShift($this->admin, $jadwal, $pagi, 'Shift yang sama persis')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->jadwal->gantiShift($this->buatKaryawan('manajer'), $jadwal, $siang, 'Bukan wewenang manajer')
        );
        $this->assertSame($pagi->id, $jadwal->fresh()->shift_id);
    }

    public function test_ganti_shift_ditolak_setelah_karyawan_absen_masuk(): void
    {
        $barista = $this->buatKaryawan('barista');
        $pagi = $this->shift('Pagi');
        $jadwal = $this->jadwal->buat($this->admin, $barista, $pagi, $this->hariIni());
        app(AbsensiService::class)->masuk($barista, null);

        $this->harapkanAturanBisnis(
            AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
            fn () => $this->jadwal->gantiShift(
                $this->admin,
                $jadwal,
                $this->shift('Siang', '13:00:00', '19:00:00'),
                'Mengubah setelah absen masuk'
            )
        );
    }

    public function test_ganti_shift_ditolak_untuk_tanggal_yang_sudah_lewat(): void
    {
        $barista = $this->buatKaryawan('barista');
        $jadwal = $this->jadwal->buat($this->admin, $barista, $this->shift('Pagi'), $this->hariIni());

        $this->travelTo(Carbon::create(2026, 10, 16, 6, 45, 0, 'Asia/Jakarta'));

        $this->harapkanAturanBisnis(
            AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
            fn () => $this->jadwal->gantiShift(
                $this->admin,
                $jadwal,
                $this->shift('Siang', '13:00:00', '19:00:00'),
                'Mengubah jadwal kemarin'
            )
        );
    }

    // ------------------------------------------------------------ hapus

    public function test_admin_menghapus_jadwal_dengan_alasan_dan_tercatat_di_audit(): void
    {
        $barista = $this->buatKaryawan('barista');
        $jadwal = $this->jadwal->buat($this->admin, $barista, $this->shift(), $this->hariIni());
        $id = $jadwal->id;

        $this->jadwal->hapus($this->admin, $jadwal, 'Salah memilih karyawan');

        $this->assertNull(JadwalKerja::find($id));

        $log = AuditLog::where('aksi', 'jadwal.hapus')->firstOrFail();
        $this->assertSame($this->admin->id, $log->karyawan_id);
        $this->assertSame($id, $log->model_id);
        $this->assertSame($barista->id, $log->data_sebelum['karyawan_id']);
        $this->assertSame('Salah memilih karyawan', $log->data_sesudah['alasan']);
    }

    public function test_hapus_ditolak_bila_sudah_ada_absensi_atau_izin_pulang_awal(): void
    {
        $barista = $this->buatKaryawan('barista');
        $kasir = $this->buatKaryawan('kasir');
        $shift = $this->shift();
        $denganAbsensi = $this->jadwal->buat($this->admin, $barista, $shift, $this->hariIni());
        $denganIzin = $this->jadwal->buat($this->admin, $kasir, $shift, $this->hariIni());

        app(AbsensiService::class)->masuk($barista, null);
        IzinPulangAwal::create([
            'karyawan_id' => $kasir->id,
            'jadwal_kerja_id' => $denganIzin->id,
            'kategori_alasan' => IzinPulangAwal::ALASAN_KELUARGA,
        ]);

        $this->harapkanAturanBisnis(
            AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
            fn () => $this->jadwal->hapus($this->admin, $denganAbsensi, 'Menghapus yang sudah absen')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
            fn () => $this->jadwal->hapus($this->admin, $denganIzin, 'Menghapus yang punya izin')
        );
        $this->assertSame(2, JadwalKerja::count());
    }

    public function test_hapus_menolak_alasan_pendek(): void
    {
        $jadwal = $this->jadwal->buat($this->admin, $this->buatKaryawan('barista'), $this->shift(), $this->hariIni());

        $this->harapkanAturanBisnis(
            AturanBisnisException::ALASAN_WAJIB,
            fn () => $this->jadwal->hapus($this->admin, $jadwal, '   ')
        );
        $this->assertSame(1, JadwalKerja::count());
    }

    // ------------------------------------------------------------ tandai izin

    public function test_admin_menandai_izin_hanya_dengan_kategori_dan_karyawan_tidak_bisa_absen(): void
    {
        $barista = $this->buatKaryawan('barista');
        $jadwal = $this->jadwal->buat($this->admin, $barista, $this->shift(), $this->hariIni());

        $hasil = $this->jadwal->tandaiIzin($this->admin, $jadwal, IzinPulangAwal::ALASAN_SAKIT);

        $this->assertSame(JadwalKerja::STATUS_IZIN, $hasil->fresh()->status);

        $log = AuditLog::where('aksi', 'jadwal.izin')->firstOrFail();
        $this->assertSame($this->admin->id, $log->karyawan_id);
        $this->assertSame(JadwalKerja::STATUS_DIJADWALKAN, $log->data_sebelum['status']);
        $this->assertSame(JadwalKerja::STATUS_IZIN, $log->data_sesudah['status']);
        $this->assertSame('sakit', $log->data_sesudah['kategori_alasan']);
        // Tidak ada keterangan bebas di audit: hanya kategori.
        $this->assertArrayNotHasKey('alasan', $log->data_sesudah);

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => app(AbsensiService::class)->masuk($barista, null)
        );
    }

    public function test_tandai_izin_menolak_kategori_di_luar_daftar(): void
    {
        $jadwal = $this->jadwal->buat($this->admin, $this->buatKaryawan('barista'), $this->shift(), $this->hariIni());

        $this->harapkanAturanBisnis(
            AturanBisnisException::KATEGORI_TIDAK_VALID,
            fn () => $this->jadwal->tandaiIzin($this->admin, $jadwal, 'demam tinggi dan batuk')
        );
        $this->assertSame(JadwalKerja::STATUS_DIJADWALKAN, $jadwal->fresh()->status);
    }

    public function test_tandai_izin_ditolak_bila_bukan_admin_sudah_hadir_atau_sudah_izin(): void
    {
        $barista = $this->buatKaryawan('barista');
        $kasir = $this->buatKaryawan('kasir');
        $shift = $this->shift();
        $jadwalHadir = $this->jadwal->buat($this->admin, $barista, $shift, $this->hariIni());
        $jadwalIzin = $this->jadwal->buat($this->admin, $kasir, $shift, $this->hariIni());

        app(AbsensiService::class)->masuk($barista, null);
        $this->jadwal->tandaiIzin($this->admin, $jadwalIzin, IzinPulangAwal::ALASAN_KELUARGA);

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->jadwal->tandaiIzin($this->buatKaryawan('manajer'), $jadwalHadir, IzinPulangAwal::ALASAN_SAKIT)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
            fn () => $this->jadwal->tandaiIzin($this->admin, $jadwalHadir, IzinPulangAwal::ALASAN_SAKIT)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
            fn () => $this->jadwal->tandaiIzin($this->admin, $jadwalIzin, IzinPulangAwal::ALASAN_SAKIT)
        );
    }
}