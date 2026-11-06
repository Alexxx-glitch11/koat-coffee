<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Models\Shift;
use App\Services\PinService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

/**
 * R13A-1 jalur (b): admin yang login boleh melepas pengerjaan tanpa PIN kiosk karena AntreanService::lepas()
 * mengizinkan manajer dan admin; pelaku di audit harus admin (sesi login), bukan pemilik pengerjaan.
 */
class AntreanLepasAdminTest extends TestCase
{
    use MembuatData;

    private string $pinPemilik = '4827';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::create(2026, 10, 15, 10, 0, 0, 'Asia/Jakarta'));
    }

    private function buatBaristaHadir(): Karyawan
    {
        $barista = $this->buatKaryawan('barista');
        app(PinService::class)->atur($barista, $this->pinPemilik);

        $shift = Shift::firstOrCreate(
            ['nama' => 'Pagi'],
            ['jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00', 'toleransi_terlambat_menit' => 15]
        );

        $jadwal = new JadwalKerja();
        $jadwal->fill([
            'karyawan_id' => $barista->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
        ])->save();

        Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $barista->id,
            'waktu_masuk' => now()->subHour(),
        ]);

        return $barista->fresh();
    }

    public function test_admin_login_melepas_tanpa_pin_berhasil_dan_audit_mencatat_admin(): void
    {
        $pemilik = $this->buatBaristaHadir();
        $admin = $this->buatKaryawan('admin');

        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => 'PSN-ADM-01', 'sumber' => 'kasir', 'total' => 25000]);
        $pesanan->forceFill(['status' => Pesanan::STATUS_ANTRE, 'dikonfirmasi_at' => now()->subMinutes(5)])->save();

        $this->post('/antrean/klaim', [
            'karyawan_id' => $pemilik->id,
            'pin' => $this->pinPemilik,
        ])->assertRedirect('/antrean');

        $kerja = PengerjaanPesanan::where('pesanan_id', $pesanan->id)->firstOrFail();

        $this->actingAs($admin)->post("/antrean/pengerjaan/{$kerja->id}/lepas", [
            'alasan' => 'Pergantian barista mendadak oleh admin',
        ])->assertRedirect('/antrean')->assertSessionHas('sukses');

        $this->assertSame(PengerjaanPesanan::STATUS_DILEPAS, $kerja->fresh()->status);
        $audit = AuditLog::where('aksi', 'antrean.lepas')->firstOrFail();
        $this->assertSame($admin->id, $audit->karyawan_id);
    }
}
