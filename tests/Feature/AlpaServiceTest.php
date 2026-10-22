<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Shift;
use App\Services\AbsensiService;
use App\Services\AlpaService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class AlpaServiceTest extends TestCase
{
    use MembuatData;

    private AlpaService $alpa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpa = app(AlpaService::class);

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
        string $selesai = '13:00:00'
    ): JadwalKerja {
        $shift = Shift::create([
            'nama' => "Uji {$mulai}-{$selesai}",
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'toleransi_terlambat_menit' => 15,
        ]);

        $jadwal = new JadwalKerja();
        $jadwal->fill([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
        ])->save();

        return $jadwal;
    }

    public function test_jadwal_yang_shiftnya_selesai_tanpa_absen_ditandai_alpa_dan_diaudit(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $jadwal = $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->pada('2026-10-15', 13, 0, 1);

        $this->assertSame(1, $this->alpa->tandaiYangTerlewat());
        $this->assertSame(JadwalKerja::STATUS_ALPA, $jadwal->fresh()->status);

        $log = AuditLog::where('aksi', 'jadwal.alpa')->firstOrFail();
        $this->assertNull($log->karyawan_id); // aksi sistem, tanpa pelaku
        $this->assertSame(JadwalKerja::class, $log->model_type);
        $this->assertSame($jadwal->id, $log->model_id);
        $this->assertSame(JadwalKerja::STATUS_DIJADWALKAN, $log->data_sebelum['status']);
        $this->assertSame(JadwalKerja::STATUS_ALPA, $log->data_sesudah['status']);
        $this->assertSame($karyawan->id, $log->data_sesudah['karyawan_id']);
        $this->assertSame('2026-10-15', $log->data_sesudah['tanggal']);
    }

    public function test_tepat_di_jam_selesai_belum_alpa_karena_absen_masuk_masih_boleh(): void
    {
        $jadwal = $this->jadwalUntuk($this->buatKaryawan('barista'), '2026-10-15');

        $this->pada('2026-10-15', 13, 0, 0);

        $this->assertSame(0, $this->alpa->tandaiYangTerlewat());
        $this->assertSame(JadwalKerja::STATUS_DIJADWALKAN, $jadwal->fresh()->status);
    }

    public function test_jadwal_yang_sudah_absen_izin_atau_belum_tiba_tidak_disentuh(): void
    {
        $hadir = $this->buatKaryawan('barista');
        $izin = $this->buatKaryawan('kasir');
        $besok = $this->buatKaryawan('manajer');

        $jadwalHadir = $this->jadwalUntuk($hadir, '2026-10-15');
        $jadwalIzin = $this->jadwalUntuk($izin, '2026-10-15');
        $jadwalBesok = $this->jadwalUntuk($besok, '2026-10-16');

        app(AbsensiService::class)->masuk($hadir, null);
        $jadwalIzin->forceFill(['status' => JadwalKerja::STATUS_IZIN])->save();

        $this->pada('2026-10-15', 20, 0);

        $this->assertSame(0, $this->alpa->tandaiYangTerlewat());
        $this->assertSame(JadwalKerja::STATUS_HADIR, $jadwalHadir->fresh()->status);
        $this->assertSame(JadwalKerja::STATUS_IZIN, $jadwalIzin->fresh()->status);
        $this->assertSame(JadwalKerja::STATUS_DIJADWALKAN, $jadwalBesok->fresh()->status);
    }

    public function test_hari_yang_terlewat_tetap_diproses_pada_jalan_berikutnya(): void
    {
        $a = $this->jadwalUntuk($this->buatKaryawan('barista'), '2026-10-14');
        $b = $this->jadwalUntuk($this->buatKaryawan('kasir'), '2026-10-15');

        $this->pada('2026-10-16', 3, 30);

        $this->assertSame(2, $this->alpa->tandaiYangTerlewat());
        $this->assertSame(JadwalKerja::STATUS_ALPA, $a->fresh()->status);
        $this->assertSame(JadwalKerja::STATUS_ALPA, $b->fresh()->status);
    }

    public function test_shift_lewat_tengah_malam_baru_alpa_setelah_jam_selesai_hari_berikutnya(): void
    {
        $jadwal = $this->jadwalUntuk($this->buatKaryawan('barista'), '2026-10-14', '18:00:00', '02:00:00');

        $this->pada('2026-10-15', 1, 59, 59);
        $this->assertSame(0, $this->alpa->tandaiYangTerlewat());
        $this->assertSame(JadwalKerja::STATUS_DIJADWALKAN, $jadwal->fresh()->status);

        $this->pada('2026-10-15', 2, 0, 1);
        $this->assertSame(1, $this->alpa->tandaiYangTerlewat());
        $this->assertSame(JadwalKerja::STATUS_ALPA, $jadwal->fresh()->status);
    }

    public function test_dijalankan_dua_kali_tidak_menandai_atau_mengaudit_ulang(): void
    {
        $this->jadwalUntuk($this->buatKaryawan('barista'), '2026-10-15');

        $this->pada('2026-10-15', 14, 0);

        $this->assertSame(1, $this->alpa->tandaiYangTerlewat());
        $this->assertSame(0, $this->alpa->tandaiYangTerlewat());
        $this->assertSame(1, AuditLog::where('aksi', 'jadwal.alpa')->count());
    }

    public function test_karyawan_yang_sudah_dihapus_lunak_tetap_diproses_tanpa_error(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $jadwal = $this->jadwalUntuk($karyawan, '2026-10-15');
        $karyawan->delete();

        $this->pada('2026-10-15', 14, 0);

        $this->assertSame(1, $this->alpa->tandaiYangTerlewat());
        $this->assertSame(JadwalKerja::STATUS_ALPA, $jadwal->fresh()->status);
    }

    public function test_jadwal_yang_sudah_ditandai_alpa_tidak_bisa_dipakai_absen_masuk(): void
    {
        $karyawan = $this->buatKaryawan('barista');
        $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->pada('2026-10-15', 13, 30);
        $this->alpa->tandaiYangTerlewat();

        $this->harapkanAturanBisnis(
            \App\Exceptions\AturanBisnisException::DI_LUAR_JENDELA_ABSEN,
            fn () => app(AbsensiService::class)->masuk($karyawan, null)
        );
    }

    public function test_perintah_artisan_melaporkan_jumlah_yang_ditandai(): void
    {
        $this->jadwalUntuk($this->buatKaryawan('barista'), '2026-10-15');

        $this->pada('2026-10-15', 14, 0);

        $this->artisan('koat:tandai-alpa')
            ->expectsOutput('Jadwal ditandai alpa: 1')
            ->assertExitCode(0);

        $this->artisan('koat:tandai-alpa')
            ->expectsOutput('Jadwal ditandai alpa: 0')
            ->assertExitCode(0);
    }
}