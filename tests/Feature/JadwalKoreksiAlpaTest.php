<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\IzinPulangAwal;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Shift;
use App\Services\AbsensiService;
use App\Services\AlpaService;
use App\Services\JadwalService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class JadwalKoreksiAlpaTest extends TestCase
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
            'koat.izin.maks_retroaktif_hari' => 2,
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
            ['nama' => 'Uji Koreksi'],
            ['jam_mulai' => '07:00:00', 'jam_selesai' => '13:00:00', 'toleransi_terlambat_menit' => 15]
        );

        $jadwal = new JadwalKerja();
        $jadwal->fill(['karyawan_id' => $karyawan->id, 'shift_id' => $shift->id, 'tanggal' => $tanggal])->save();

        return $jadwal;
    }

    /** Karyawan tidak masuk pada 15 Oktober; scheduler menandainya alpa pada pukul 14:00. */
    private function jadwalAlpa(string $kode = 'barista'): JadwalKerja
    {
        $karyawan = $this->buatKaryawan($kode);
        $jadwal = $this->jadwalUntuk($karyawan, '2026-10-15');

        $this->pada('2026-10-15', 14, 0);
        app(AlpaService::class)->tandaiYangTerlewat();

        return $jadwal->fresh();
    }

    public function test_admin_mengoreksi_alpa_menjadi_izin_dan_tercatat_di_audit(): void
    {
        $jadwal = $this->jadwalAlpa();
        $this->assertSame(JadwalKerja::STATUS_ALPA, $jadwal->status);

        $hasil = $this->jadwal->koreksiAlpaMenjadiIzin(
            $this->admin,
            $jadwal,
            IzinPulangAwal::ALASAN_SAKIT,
            'Melapor sakit mendadak keesokan harinya'
        );

        $this->assertSame(JadwalKerja::STATUS_IZIN, $hasil->fresh()->status);

        $log = AuditLog::where('aksi', 'jadwal.alpa_dikoreksi')->firstOrFail();
        $this->assertSame($this->admin->id, $log->karyawan_id);
        $this->assertSame($jadwal->id, $log->model_id);
        $this->assertSame(JadwalKerja::STATUS_ALPA, $log->data_sebelum['status']);
        $this->assertSame(JadwalKerja::STATUS_IZIN, $log->data_sesudah['status']);
        $this->assertSame('sakit', $log->data_sesudah['kategori_alasan']);
        $this->assertSame('Melapor sakit mendadak keesokan harinya', $log->data_sesudah['alasan']);
        $this->assertSame($jadwal->karyawan_id, $log->data_sesudah['karyawan_id']);
    }

    public function test_riwayat_alpa_tetap_ada_di_audit_dan_scheduler_tidak_menimpa_koreksi(): void
    {
        $jadwal = $this->jadwalAlpa();

        $this->jadwal->koreksiAlpaMenjadiIzin($this->admin, $jadwal, IzinPulangAwal::ALASAN_KELUARGA, 'Ada keluarga yang meninggal');

        $this->assertSame(1, AuditLog::where('aksi', 'jadwal.alpa')->count());
        $this->assertSame(0, app(AlpaService::class)->tandaiYangTerlewat());
        $this->assertSame(JadwalKerja::STATUS_IZIN, $jadwal->fresh()->status);
    }

    public function test_hanya_admin_aktif_yang_boleh_mengoreksi(): void
    {
        $jadwal = $this->jadwalAlpa();

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->jadwal->koreksiAlpaMenjadiIzin(
                $this->buatKaryawan('manajer'),
                $jadwal,
                IzinPulangAwal::ALASAN_SAKIT,
                'Manajer bukan pihak yang berwenang'
            )
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->jadwal->koreksiAlpaMenjadiIzin(
                $this->buatKaryawan('admin', ['is_active' => false]),
                $jadwal,
                IzinPulangAwal::ALASAN_SAKIT,
                'Admin yang sudah dinonaktifkan'
            )
        );
        $this->assertSame(JadwalKerja::STATUS_ALPA, $jadwal->fresh()->status);
    }

    public function test_koreksi_menolak_kategori_di_luar_daftar_dan_alasan_pendek(): void
    {
        $jadwal = $this->jadwalAlpa();

        $this->harapkanAturanBisnis(
            AturanBisnisException::KATEGORI_TIDAK_VALID,
            fn () => $this->jadwal->koreksiAlpaMenjadiIzin($this->admin, $jadwal, 'demam', 'Alasan yang cukup panjang')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::ALASAN_WAJIB,
            fn () => $this->jadwal->koreksiAlpaMenjadiIzin($this->admin, $jadwal, IzinPulangAwal::ALASAN_SAKIT, ' tes ')
        );
        $this->assertSame(JadwalKerja::STATUS_ALPA, $jadwal->fresh()->status);
    }

    public function test_hanya_jadwal_berstatus_alpa_yang_bisa_dikoreksi(): void
    {
        $hadir = $this->buatKaryawan('barista');
        $izin = $this->buatKaryawan('kasir');
        $besok = $this->buatKaryawan('manajer');

        $jadwalHadir = $this->jadwalUntuk($hadir, '2026-10-15');
        $jadwalIzin = $this->jadwalUntuk($izin, '2026-10-15');
        $jadwalBesok = $this->jadwalUntuk($besok, '2026-10-16');

        app(AbsensiService::class)->masuk($hadir, null);
        $this->jadwal->tandaiIzin($this->admin, $jadwalIzin, IzinPulangAwal::ALASAN_KELUARGA);

        $this->pada('2026-10-15', 14, 0);
        app(AlpaService::class)->tandaiYangTerlewat();

        foreach ([$jadwalHadir, $jadwalIzin, $jadwalBesok] as $bukanAlpa) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::JADWAL_TIDAK_BISA_DIUBAH,
                fn () => $this->jadwal->koreksiAlpaMenjadiIzin(
                    $this->admin,
                    $bukanAlpa,
                    IzinPulangAwal::ALASAN_SAKIT,
                    'Mencoba mengoreksi jadwal bukan alpa'
                )
            );
        }

        $this->assertSame(JadwalKerja::STATUS_HADIR, $jadwalHadir->fresh()->status);
        $this->assertSame(JadwalKerja::STATUS_IZIN, $jadwalIzin->fresh()->status);
        $this->assertSame(JadwalKerja::STATUS_DIJADWALKAN, $jadwalBesok->fresh()->status);
        $this->assertSame(0, AuditLog::where('aksi', 'jadwal.alpa_dikoreksi')->count());
    }

    public function test_koreksi_dibatasi_dua_hari_setelah_tanggal_jadwal(): void
    {
        $jadwal = $this->jadwalAlpa();

        $this->pada('2026-10-18', 9, 0);
        $this->harapkanAturanBisnis(
            AturanBisnisException::BATAS_RETROAKTIF_LEWAT,
            fn () => $this->jadwal->koreksiAlpaMenjadiIzin(
                $this->admin,
                $jadwal,
                IzinPulangAwal::ALASAN_SAKIT,
                'Dilaporkan terlambat tiga hari'
            )
        );
        $this->assertSame(JadwalKerja::STATUS_ALPA, $jadwal->fresh()->status);

        $this->pada('2026-10-17', 9, 0);
        $hasil = $this->jadwal->koreksiAlpaMenjadiIzin(
            $this->admin,
            $jadwal,
            IzinPulangAwal::ALASAN_SAKIT,
            'Dilaporkan tepat di batas dua hari'
        );

        $this->assertSame(JadwalKerja::STATUS_IZIN, $hasil->fresh()->status);
    }
}