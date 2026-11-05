<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\IzinPulangAwal;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class IzinPrivasiTest extends TestCase
{
    use MembuatData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::create(2026, 10, 15, 11, 0, 0, 'Asia/Jakarta'));
    }

    private function buatJadwalHadir(Karyawan $karyawan, string $tanggal): JadwalKerja
    {
        $shift = Shift::firstOrCreate(
            ['nama' => 'Pagi'],
            ['jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00', 'toleransi_terlambat_menit' => 15]
        );

        $jadwal = JadwalKerja::create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
        ]);

        Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $karyawan->id,
            'waktu_masuk' => Carbon::parse($tanggal.' 08:00:00', 'Asia/Jakarta'),
        ]);

        return $jadwal;
    }

    public function test_tamu_tidak_melihat_daftar_izin_kategori_keterangan_atau_penyetuju_dan_karyawan_hanya_melihat_miliknya(): void
    {
        $karyawanA = $this->buatKaryawan('kasir', ['nama' => 'Kasir Satu Alpha']);
        $karyawanB = $this->buatKaryawan('barista', ['nama' => 'Barista Dua Beta']);
        $manajer = $this->buatKaryawan('manajer', ['nama' => 'Manajer Penyetuju']);

        $jadwalA = $this->buatJadwalHadir($karyawanA, '2026-10-15');
        $jadwalB = $this->buatJadwalHadir($karyawanB, '2026-10-14');

        $izinA = new IzinPulangAwal([
            'karyawan_id' => $karyawanA->id,
            'jadwal_kerja_id' => $jadwalA->id,
            'kategori_alasan' => IzinPulangAwal::ALASAN_KELUARGA,
            'keterangan' => 'KET-MILIK-A-456',
        ]);
        $izinA->forceFill([
            'status' => IzinPulangAwal::STATUS_DISETUJUI,
            'disetujui_oleh' => $manajer->id,
            'waktu_disetujui' => now(),
            'retroaktif' => false,
        ])->save();

        $izinB = new IzinPulangAwal([
            'karyawan_id' => $karyawanB->id,
            'jadwal_kerja_id' => $jadwalB->id,
            'kategori_alasan' => IzinPulangAwal::ALASAN_SAKIT,
            'keterangan' => 'RAHASIA-123',
        ]);
        $izinB->forceFill([
            'status' => IzinPulangAwal::STATUS_DISETUJUI,
            'disetujui_oleh' => $manajer->id,
            'waktu_disetujui' => now(),
            'retroaktif' => false,
        ])->save();

        // 1. Tamu tanpa login hanya menerima form & pilihan jadwal; tidak memuat daftar pengajuan,
        //    kategori pengajuan, keterangan RAHASIA-123, atau nama penyetuju.
        $responsTamu = $this->get('/izin')->assertOk();
        $responsTamu->assertDontSee('Daftar Pengajuan Izin Pulang Awal');
        $responsTamu->assertDontSee('Kategori:');
        $responsTamu->assertDontSee('RAHASIA-123');
        $responsTamu->assertDontSee('KET-MILIK-A-456');
        $responsTamu->assertDontSee('Manajer Penyetuju');

        // 2. Karyawan A yang login hanya melihat pengajuan miliknya sendiri, tidak melihat izin Karyawan B.
        $responsA = $this->actingAs($karyawanA)->get('/izin')->assertOk();
        $responsA->assertSee('KET-MILIK-A-456');
        $responsA->assertDontSee('RAHASIA-123');

        // 3. Manajer melihat seluruh pengajuan beserta keterangannya.
        $responsManajer = $this->actingAs($manajer)->get('/izin')->assertOk();
        $responsManajer->assertSee('KET-MILIK-A-456');
        $responsManajer->assertSee('RAHASIA-123');
        $responsManajer->assertSee('Manajer Penyetuju');
    }
}
