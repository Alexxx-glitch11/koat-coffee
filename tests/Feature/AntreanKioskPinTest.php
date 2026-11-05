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

class AntreanKioskPinTest extends TestCase
{
    use MembuatData;

    private string $pinPemilik = '4827';
    private string $pinLain = '9135';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::create(2026, 10, 15, 10, 0, 0, 'Asia/Jakarta'));
    }

    private function buatBaristaHadir(string $pin): Karyawan
    {
        $barista = $this->buatKaryawan('barista');
        app(PinService::class)->atur($barista, $pin);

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

    private function siapkanPengerjaanAktif(Karyawan $pemilik, string $kode = 'PSN-PIN-01'): PengerjaanPesanan
    {
        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => $kode, 'sumber' => 'kasir', 'total' => 25000]);
        $pesanan->forceFill(['status' => Pesanan::STATUS_ANTRE, 'dikonfirmasi_at' => now()->subMinutes(5)])->save();

        $this->post('/antrean/klaim', [
            'karyawan_id' => $pemilik->id,
            'pin' => $this->pinPemilik,
        ])->assertRedirect('/antrean');

        return PengerjaanPesanan::where('pesanan_id', $pesanan->id)->firstOrFail();
    }

    public function test_selesai_tanpa_pin_ditolak_dan_status_serta_audit_tidak_berubah(): void
    {
        $pemilik = $this->buatBaristaHadir($this->pinPemilik);
        $kerja = $this->siapkanPengerjaanAktif($pemilik);

        $this->from('/antrean')->post("/antrean/pengerjaan/{$kerja->id}/selesai", [
            'karyawan_id' => $pemilik->id,
        ])->assertRedirect('/antrean')->assertSessionHasErrors('pin');

        $this->assertSame(PengerjaanPesanan::STATUS_DIKERJAKAN, $kerja->fresh()->status);
        $this->assertSame(0, AuditLog::where('aksi', 'antrean.selesai')->count());
    }

    public function test_selesai_dengan_pin_barista_lain_ditolak_bukan_pemilik(): void
    {
        $pemilik = $this->buatBaristaHadir($this->pinPemilik);
        $baristaLain = $this->buatBaristaHadir($this->pinLain);
        $kerja = $this->siapkanPengerjaanAktif($pemilik);

        $this->from('/antrean')->post("/antrean/pengerjaan/{$kerja->id}/selesai", [
            'karyawan_id' => $baristaLain->id,
            'pin' => $this->pinLain,
        ])->assertRedirect('/antrean')->assertSessionHas('galat_kode', 'bukan_pemilik_pengerjaan');

        $this->assertSame(PengerjaanPesanan::STATUS_DIKERJAKAN, $kerja->fresh()->status);
        $this->assertSame(0, AuditLog::where('aksi', 'antrean.selesai')->count());
    }

    public function test_selesai_dengan_pin_pemilik_berhasil_dan_audit_mencatat_pemilik(): void
    {
        $pemilik = $this->buatBaristaHadir($this->pinPemilik);
        $kerja = $this->siapkanPengerjaanAktif($pemilik);

        $this->travelTo(now()->addSeconds(60));

        $this->post("/antrean/pengerjaan/{$kerja->id}/selesai", [
            'karyawan_id' => $pemilik->id,
            'pin' => $this->pinPemilik,
        ])->assertRedirect('/antrean')->assertSessionHas('sukses');

        $this->assertSame(PengerjaanPesanan::STATUS_SELESAI, $kerja->fresh()->status);
        $audit = AuditLog::where('aksi', 'antrean.selesai')->firstOrFail();
        $this->assertSame($pemilik->id, $audit->karyawan_id);
    }

    public function test_selesai_pin_salah_lima_kali_mengunci_pin_pemilik(): void
    {
        $pemilik = $this->buatBaristaHadir($this->pinPemilik);
        $kerja = $this->siapkanPengerjaanAktif($pemilik);

        for ($i = 1; $i <= 4; $i++) {
            $this->from('/antrean')->post("/antrean/pengerjaan/{$kerja->id}/selesai", [
                'karyawan_id' => $pemilik->id,
                'pin' => '0000',
            ])->assertRedirect('/antrean')->assertSessionHas('galat_kode', 'pin_salah');
        }

        $this->from('/antrean')->post("/antrean/pengerjaan/{$kerja->id}/selesai", [
            'karyawan_id' => $pemilik->id,
            'pin' => '0000',
        ])->assertRedirect('/antrean')->assertSessionHas('galat_kode', 'pin_terkunci');

        $this->assertNotNull($pemilik->fresh()->pin_locked_until);
        $this->assertTrue($pemilik->fresh()->pin_locked_until->isFuture());
        $this->assertSame(PengerjaanPesanan::STATUS_DIKERJAKAN, $kerja->fresh()->status);
    }

    public function test_lepas_tanpa_pin_ditolak_dan_status_serta_audit_tidak_berubah(): void
    {
        $pemilik = $this->buatBaristaHadir($this->pinPemilik);
        $kerja = $this->siapkanPengerjaanAktif($pemilik);

        $this->from('/antrean')->post("/antrean/pengerjaan/{$kerja->id}/lepas", [
            'karyawan_id' => $pemilik->id,
            'alasan' => 'Mesin grinder macet',
        ])->assertRedirect('/antrean')->assertSessionHasErrors('pin');

        $this->assertSame(PengerjaanPesanan::STATUS_DIKERJAKAN, $kerja->fresh()->status);
        $this->assertSame(0, AuditLog::where('aksi', 'antrean.lepas')->count());
    }

    public function test_lepas_dengan_pin_barista_lain_ditolak_bukan_pemilik(): void
    {
        $pemilik = $this->buatBaristaHadir($this->pinPemilik);
        $baristaLain = $this->buatBaristaHadir($this->pinLain);
        $kerja = $this->siapkanPengerjaanAktif($pemilik);

        $this->from('/antrean')->post("/antrean/pengerjaan/{$kerja->id}/lepas", [
            'karyawan_id' => $baristaLain->id,
            'pin' => $this->pinLain,
            'alasan' => 'Mesin grinder macet',
        ])->assertRedirect('/antrean')->assertSessionHas('galat_kode', 'bukan_pemilik_pengerjaan');

        $this->assertSame(PengerjaanPesanan::STATUS_DIKERJAKAN, $kerja->fresh()->status);
        $this->assertSame(0, AuditLog::where('aksi', 'antrean.lepas')->count());
    }

    public function test_lepas_dengan_pin_pemilik_berhasil_dan_audit_mencatat_pemilik(): void
    {
        $pemilik = $this->buatBaristaHadir($this->pinPemilik);
        $kerja = $this->siapkanPengerjaanAktif($pemilik);

        $this->post("/antrean/pengerjaan/{$kerja->id}/lepas", [
            'karyawan_id' => $pemilik->id,
            'pin' => $this->pinPemilik,
            'alasan' => 'Mesin grinder perlu dibersihkan',
        ])->assertRedirect('/antrean')->assertSessionHas('sukses');

        $this->assertSame(PengerjaanPesanan::STATUS_DILEPAS, $kerja->fresh()->status);
        $audit = AuditLog::where('aksi', 'antrean.lepas')->firstOrFail();
        $this->assertSame($pemilik->id, $audit->karyawan_id);
    }

    public function test_lepas_pin_salah_lima_kali_mengunci_pin_pemilik(): void
    {
        $pemilik = $this->buatBaristaHadir($this->pinPemilik);
        $kerja = $this->siapkanPengerjaanAktif($pemilik);

        for ($i = 1; $i <= 4; $i++) {
            $this->from('/antrean')->post("/antrean/pengerjaan/{$kerja->id}/lepas", [
                'karyawan_id' => $pemilik->id,
                'pin' => '0000',
                'alasan' => 'Mesin grinder macet',
            ])->assertRedirect('/antrean')->assertSessionHas('galat_kode', 'pin_salah');
        }

        $this->from('/antrean')->post("/antrean/pengerjaan/{$kerja->id}/lepas", [
            'karyawan_id' => $pemilik->id,
            'pin' => '0000',
            'alasan' => 'Mesin grinder macet',
        ])->assertRedirect('/antrean')->assertSessionHas('galat_kode', 'pin_terkunci');

        $this->assertNotNull($pemilik->fresh()->pin_locked_until);
        $this->assertTrue($pemilik->fresh()->pin_locked_until->isFuture());
        $this->assertSame(PengerjaanPesanan::STATUS_DIKERJAKAN, $kerja->fresh()->status);
    }

    public function test_manajer_login_berhasil_melepas_dan_audit_mencatat_manajer(): void
    {
        $pemilik = $this->buatBaristaHadir($this->pinPemilik);
        $manajer = $this->buatKaryawan('manajer');
        $kerja = $this->siapkanPengerjaanAktif($pemilik);

        $this->actingAs($manajer)->post("/antrean/pengerjaan/{$kerja->id}/lepas", [
            'alasan' => 'Pergantian barista mendadak oleh manajer',
        ])->assertRedirect('/antrean')->assertSessionHas('sukses');

        $this->assertSame(PengerjaanPesanan::STATUS_DILEPAS, $kerja->fresh()->status);
        $audit = AuditLog::where('aksi', 'antrean.lepas')->firstOrFail();
        $this->assertSame($manajer->id, $audit->karyawan_id);
    }
}
