<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Shift;
use App\Services\PinService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class AbsensiJadwalUiTest extends TestCase
{
    use MembuatData;

    private string $pinUji = '4827';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::create(2026, 10, 15, 8, 5, 0, 'Asia/Jakarta'));
    }

    private function buatShiftPagi(): Shift
    {
        return Shift::firstOrCreate(
            ['nama' => 'Pagi'],
            ['jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00', 'toleransi_terlambat_menit' => 15]
        );
    }

    private function buatShiftSiang(): Shift
    {
        return Shift::firstOrCreate(
            ['nama' => 'Siang'],
            ['jam_mulai' => '16:00:00', 'jam_selesai' => '00:00:00', 'toleransi_terlambat_menit' => 15]
        );
    }

    private function buatKaryawanDenganPin(string $kodeJabatan): Karyawan
    {
        $k = $this->buatKaryawan($kodeJabatan);
        app(PinService::class)->atur($k, $this->pinUji);

        return $k->fresh();
    }

    public function test_kiosk_absen_tampil_dan_hanya_menampilkan_barista_dan_kasir(): void
    {
        $barista = $this->buatKaryawanDenganPin('barista');
        $admin = $this->buatKaryawanDenganPin('admin');
        $manajer = $this->buatKaryawanDenganPin('manajer');

        $this->get('/absen')
            ->assertOk()
            ->assertSee($barista->nama)
            ->assertDontSee($admin->nama)
            ->assertDontSee($manajer->nama);
    }

    public function test_kiosk_absen_masuk_dan_pulang_berhasil_dengan_pin_benar(): void
    {
        $barista = $this->buatKaryawanDenganPin('barista');
        $shift = $this->buatShiftPagi();

        JadwalKerja::create([
            'karyawan_id' => $barista->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
        ]);

        $this->post('/absen/masuk', [
            'karyawan_id' => $barista->id,
            'pin' => $this->pinUji,
        ])->assertRedirect('/absen')->assertSessionHas('sukses');

        $absensi = Absensi::where('karyawan_id', $barista->id)->firstOrFail();
        $this->assertFalse($absensi->terlambat);
        $this->assertNull($absensi->waktu_pulang);

        $this->travelTo(Carbon::create(2026, 10, 15, 16, 5, 0, 'Asia/Jakarta'));

        $this->post('/absen/pulang', [
            'karyawan_id' => $barista->id,
            'pin' => $this->pinUji,
        ])->assertRedirect('/absen')->assertSessionHas('sukses');

        $absensi->refresh();
        $this->assertNotNull($absensi->waktu_pulang);
        $this->assertFalse($absensi->pulang_awal);

        $this->get('/absen')
            ->assertOk()
            ->assertSee('Masuk 08:05')
            ->assertSee('Pulang 16:05');
    }

    public function test_kiosk_absen_pin_salah_ditolak_dan_menaikkan_percobaan(): void
    {
        $barista = $this->buatKaryawanDenganPin('barista');
        $shift = $this->buatShiftPagi();

        JadwalKerja::create([
            'karyawan_id' => $barista->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
        ]);

        $this->from('/absen')->post('/absen/masuk', [
            'karyawan_id' => $barista->id,
            'pin' => '0000',
        ])->assertRedirect('/absen')->assertSessionHas('galat_kode', 'pin_salah');

        $this->assertSame(0, Absensi::count());
        $this->assertSame(1, $barista->fresh()->pin_attempts);
    }

    public function test_kiosk_absen_tanpa_jadwal_ditolak(): void
    {
        $barista = $this->buatKaryawanDenganPin('barista');

        $this->from('/absen')->post('/absen/masuk', [
            'karyawan_id' => $barista->id,
            'pin' => $this->pinUji,
        ])->assertRedirect('/absen')->assertSessionHas('galat_kode', 'tidak_ada_jadwal');
    }

    public function test_halaman_jadwal_admin_menolak_tamu_dan_bukan_admin(): void
    {
        $this->get('/admin/jadwal')->assertRedirect('/login');

        foreach (['barista', 'kasir', 'manajer'] as $peran) {
            $u = $this->buatKaryawan($peran);
            $this->actingAs($u)->get('/admin/jadwal')->assertForbidden();
        }
    }

    public function test_admin_bisa_menambah_dan_mengubah_shift_dengan_audit(): void
    {
        $admin = $this->buatKaryawan('admin');

        $this->actingAs($admin)->post('/admin/jadwal/shift', [
            'nama' => 'Pagi',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '16:00:00',
            'toleransi_terlambat_menit' => 15,
        ])->assertRedirect('/admin/jadwal')->assertSessionHas('sukses');

        $shift = Shift::where('nama', 'Pagi')->firstOrFail();

        $this->actingAs($admin)->post("/admin/jadwal/shift/{$shift->id}", [
            'nama' => 'Pagi',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '16:00:00',
            'toleransi_terlambat_menit' => 10,
        ])->assertRedirect('/admin/jadwal')->assertSessionHas('sukses');

        $this->assertSame(10, $shift->fresh()->toleransi_terlambat_menit);
        $this->assertSame(1, AuditLog::where('aksi', 'shift.buat')->count());
        $this->assertSame(1, AuditLog::where('aksi', 'shift.ubah')->count());
    }

    public function test_admin_mengelola_jadwal_buat_ganti_shift_izin_koreksi_alpa_dan_hapus(): void
    {
        $admin = $this->buatKaryawan('admin');
        $barista = $this->buatKaryawan('barista');
        $pagi = $this->buatShiftPagi();
        $siang = $this->buatShiftSiang();

        // 1. Buat jadwal
        $this->actingAs($admin)->from('/admin/jadwal')->post('/admin/jadwal/buat', [
            'karyawan_id' => $barista->id,
            'shift_id' => $pagi->id,
            'tanggal' => now()->toDateString(),
        ])->assertRedirect('/admin/jadwal')->assertSessionHas('sukses');

        $jadwal = JadwalKerja::firstOrFail();
        $this->assertSame($pagi->id, $jadwal->shift_id);

        // 2. Ganti shift
        $this->actingAs($admin)->from('/admin/jadwal')->post("/admin/jadwal/{$jadwal->id}/ganti-shift", [
            'shift_id' => $siang->id,
            'alasan' => 'Tukar jadwal dengan rekan',
        ])->assertRedirect('/admin/jadwal')->assertSessionHas('sukses');
        $this->assertSame($siang->id, $jadwal->fresh()->shift_id);

        // 3. Tandai izin
        $this->actingAs($admin)->from('/admin/jadwal')->post("/admin/jadwal/{$jadwal->id}/izin", [
            'kategori' => 'keluarga',
        ])->assertRedirect('/admin/jadwal')->assertSessionHas('sukses');
        $this->assertSame(JadwalKerja::STATUS_IZIN, $jadwal->fresh()->status);

        // 4. Koreksi alpa menjadi izin pada jadwal kemarin
        $jadwalAlpa = new JadwalKerja();
        $jadwalAlpa->fill([
            'karyawan_id' => $barista->id,
            'shift_id' => $pagi->id,
            'tanggal' => now()->subDay()->toDateString(),
        ]);
        $jadwalAlpa->forceFill(['status' => JadwalKerja::STATUS_ALPA])->save();

        $this->actingAs($admin)->from('/admin/jadwal')->post("/admin/jadwal/{$jadwalAlpa->id}/koreksi-alpa", [
            'kategori' => 'sakit',
            'alasan' => 'Kabar izin baru masuk pagi ini',
        ])->assertRedirect('/admin/jadwal')->assertSessionHas('sukses');
        $this->assertSame(JadwalKerja::STATUS_IZIN, $jadwalAlpa->fresh()->status);

        // 5. Hapus jadwal besok
        $jadwalBesok = JadwalKerja::create([
            'karyawan_id' => $barista->id,
            'shift_id' => $pagi->id,
            'tanggal' => now()->addDay()->toDateString(),
        ]);

        $this->actingAs($admin)->from('/admin/jadwal')->post("/admin/jadwal/{$jadwalBesok->id}/hapus", [
            'alasan' => 'Kafe tutup perawatan',
        ])->assertRedirect('/admin/jadwal')->assertSessionHas('sukses');
        $this->assertNull(JadwalKerja::find($jadwalBesok->id));
    }

    public function test_admin_mengoreksi_absen_pulang(): void
    {
        $admin = $this->buatKaryawan('admin');
        $barista = $this->buatKaryawan('barista');
        $pagi = $this->buatShiftPagi();

        $jadwal = JadwalKerja::create([
            'karyawan_id' => $barista->id,
            'shift_id' => $pagi->id,
            'tanggal' => now()->toDateString(),
        ]);

        $absensi = Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $barista->id,
            'waktu_masuk' => Carbon::create(2026, 10, 15, 8, 0, 0, 'Asia/Jakarta'),
        ]);

        $this->travelTo(Carbon::create(2026, 10, 15, 17, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($admin)->from('/admin/jadwal')->post("/admin/jadwal/absensi/{$absensi->id}/koreksi-pulang", [
            'waktu_pulang' => '2026-10-15 16:05:00',
            'alasan' => 'Barista lupa menekan tombol pulang',
        ])->assertRedirect('/admin/jadwal')->assertSessionHas('sukses');

        $absensi->refresh();
        $this->assertNotNull($absensi->waktu_pulang);
        $this->assertFalse($absensi->pulang_awal);
        $this->assertSame(1, AuditLog::where('aksi', 'absensi.koreksi_pulang')->count());
    }

    public function test_jadwal_ganda_ditolak_dengan_kode_konflik(): void
    {
        $admin = $this->buatKaryawan('admin');
        $barista = $this->buatKaryawan('barista');
        $pagi = $this->buatShiftPagi();

        $this->actingAs($admin)->post('/admin/jadwal/buat', [
            'karyawan_id' => $barista->id,
            'shift_id' => $pagi->id,
            'tanggal' => now()->toDateString(),
        ]);

        $this->actingAs($admin)->from('/admin/jadwal')->post('/admin/jadwal/buat', [
            'karyawan_id' => $barista->id,
            'shift_id' => $pagi->id,
            'tanggal' => now()->toDateString(),
        ])->assertRedirect('/admin/jadwal')->assertSessionHas('galat_kode', 'jadwal_sudah_ada');
    }
}
