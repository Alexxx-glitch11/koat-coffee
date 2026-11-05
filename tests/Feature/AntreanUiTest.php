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

class AntreanUiTest extends TestCase
{
    use MembuatData;

    private string $pinUji = '4827';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::create(2026, 10, 15, 10, 0, 0, 'Asia/Jakarta'));
    }

    private function buatBarista(bool $hadir = true): Karyawan
    {
        $barista = $this->buatKaryawan('barista');
        app(PinService::class)->atur($barista, $this->pinUji);

        if ($hadir) {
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
        }

        return $barista->fresh();
    }

    private function buatPesananAntre(string $kode, Carbon $konfirmasi): Pesanan
    {
        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => $kode, 'sumber' => 'kasir', 'total' => 25000]);
        $pesanan->forceFill(['status' => Pesanan::STATUS_ANTRE, 'dikonfirmasi_at' => $konfirmasi])->save();

        return $pesanan;
    }

    public function test_halaman_kiosk_antrean_tampil_fifo_dan_hanya_barista_hadir_yang_bisa_dipilih(): void
    {
        $baristaHadir = $this->buatBarista(true);
        $baristaBelumAbsen = $this->buatBarista(false);
        $this->buatPesananAntre('PSN-BARU', now()->subMinute());
        $this->buatPesananAntre('PSN-LAMA', now()->subMinutes(10));

        $respons = $this->get('/antrean')->assertOk();

        $respons->assertSeeInOrder(['PSN-LAMA', 'PSN-BARU']);
        $respons->assertSee($baristaHadir->nama);
        $respons->assertDontSee($baristaBelumAbsen->nama);
    }

    public function test_klaim_mengambil_pesanan_fifo_tertua_dengan_pin_benar(): void
    {
        $barista = $this->buatBarista(true);
        $baru = $this->buatPesananAntre('PSN-BARU', now()->subMinute());
        $lama = $this->buatPesananAntre('PSN-LAMA', now()->subMinutes(10));

        $this->post('/antrean/klaim', [
            'karyawan_id' => $barista->id,
            'pin' => $this->pinUji,
        ])->assertRedirect('/antrean')->assertSessionHas('sukses');

        $this->assertSame(Pesanan::STATUS_DIPROSES, $lama->fresh()->status);
        $this->assertSame(Pesanan::STATUS_ANTRE, $baru->fresh()->status);

        $kerja = PengerjaanPesanan::firstOrFail();
        $this->assertSame($barista->id, $kerja->barista_id);
        $this->assertSame($lama->id, $kerja->pesanan_id);
        $this->assertSame(1, AuditLog::where('aksi', 'antrean.klaim')->count());
    }

    public function test_klaim_dengan_pin_salah_ditolak_422_pesan_kilat(): void
    {
        $barista = $this->buatBarista(true);
        $pesanan = $this->buatPesananAntre('PSN-1', now()->subMinute());

        $this->from('/antrean')->post('/antrean/klaim', [
            'karyawan_id' => $barista->id,
            'pin' => '0000',
        ])->assertRedirect('/antrean')->assertSessionHas('galat_kode', 'pin_salah');

        $this->assertSame(Pesanan::STATUS_ANTRE, $pesanan->fresh()->status);
        $this->assertSame(1, $barista->fresh()->pin_attempts);
    }

    public function test_klaim_oleh_barista_belum_absen_ditolak_tanpa_menaikkan_percobaan_pin(): void
    {
        $barista = $this->buatBarista(false);
        $this->buatPesananAntre('PSN-1', now()->subMinute());

        $this->from('/antrean')->post('/antrean/klaim', [
            'karyawan_id' => $barista->id,
            'pin' => '0000',
        ])->assertRedirect('/antrean')->assertSessionHas('galat_kode', 'belum_absen_masuk');

        $this->assertSame(0, $barista->fresh()->pin_attempts);
    }

    public function test_klaim_kedua_saat_masih_mengerjakan_ditolak_konflik(): void
    {
        $barista = $this->buatBarista(true);
        $this->buatPesananAntre('PSN-1', now()->subMinutes(5));
        $this->buatPesananAntre('PSN-2', now()->subMinute());

        $this->post('/antrean/klaim', ['karyawan_id' => $barista->id, 'pin' => $this->pinUji]);

        $this->from('/antrean')->post('/antrean/klaim', [
            'karyawan_id' => $barista->id,
            'pin' => $this->pinUji,
        ])->assertRedirect('/antrean')->assertSessionHas('galat_kode', 'sudah_ada_pekerjaan_aktif');

        // Permintaan JSON mendapat HTTP 409 Conflict sesuai PemetaanGalat.
        $this->postJson('/antrean/klaim', [
            'karyawan_id' => $barista->id,
            'pin' => $this->pinUji,
        ])->assertStatus(409)->assertJsonPath('kode', 'sudah_ada_pekerjaan_aktif');
    }

    public function test_selesai_tanpa_pin_menutup_pengerjaan_dan_mencatat_durasi(): void
    {
        $barista = $this->buatBarista(true);
        $pesanan = $this->buatPesananAntre('PSN-1', now()->subMinute());

        $this->post('/antrean/klaim', ['karyawan_id' => $barista->id, 'pin' => $this->pinUji]);
        $kerja = PengerjaanPesanan::firstOrFail();

        $this->travelTo(now()->addSeconds(75));

        $this->post("/antrean/pengerjaan/{$kerja->id}/selesai", ['karyawan_id' => $barista->id, 'pin' => $this->pinUji])
            ->assertRedirect('/antrean')
            ->assertSessionHas('sukses');

        $kerja->refresh();
        $this->assertSame(PengerjaanPesanan::STATUS_SELESAI, $kerja->status);
        $this->assertSame(75, $kerja->durasi_detik);
        $this->assertSame(Pesanan::STATUS_SELESAI, $pesanan->fresh()->status);
        $this->assertSame(1, AuditLog::where('aksi', 'antrean.selesai')->count());
    }

    public function test_selesai_dua_kali_ditolak(): void
    {
        $barista = $this->buatBarista(true);
        $this->buatPesananAntre('PSN-1', now()->subMinute());

        $this->post('/antrean/klaim', ['karyawan_id' => $barista->id, 'pin' => $this->pinUji]);
        $kerja = PengerjaanPesanan::firstOrFail();

        $this->post("/antrean/pengerjaan/{$kerja->id}/selesai", ['karyawan_id' => $barista->id, 'pin' => $this->pinUji]);

        $this->from('/antrean')->post("/antrean/pengerjaan/{$kerja->id}/selesai", ['karyawan_id' => $barista->id, 'pin' => $this->pinUji])
            ->assertRedirect('/antrean')
            ->assertSessionHas('galat_kode', 'status_tidak_valid');
    }

    public function test_lepas_dengan_alasan_mengembalikan_pesanan_ke_depan_antrean(): void
    {
        $barista = $this->buatBarista(true);
        $pesanan = $this->buatPesananAntre('PSN-1', now()->subMinutes(10));

        $this->post('/antrean/klaim', ['karyawan_id' => $barista->id, 'pin' => $this->pinUji]);
        $kerja = PengerjaanPesanan::firstOrFail();

        $this->post("/antrean/pengerjaan/{$kerja->id}/lepas", ['karyawan_id' => $barista->id, 'pin' => $this->pinUji, 'alasan' => 'Mesin espresso perlu dibilas'])
            ->assertRedirect('/antrean')
            ->assertSessionHas('sukses');

        $this->assertSame(PengerjaanPesanan::STATUS_DILEPAS, $kerja->fresh()->status);
        $this->assertSame(Pesanan::STATUS_ANTRE, $pesanan->fresh()->status);
        $this->assertSame(1, AuditLog::where('aksi', 'antrean.lepas')->count());
    }

    public function test_lepas_alasan_terlalu_pendek_ditolak(): void
    {
        $barista = $this->buatBarista(true);
        $this->buatPesananAntre('PSN-1', now()->subMinute());

        $this->post('/antrean/klaim', ['karyawan_id' => $barista->id, 'pin' => $this->pinUji]);
        $kerja = PengerjaanPesanan::firstOrFail();

        $this->from('/antrean')->post("/antrean/pengerjaan/{$kerja->id}/lepas", ['karyawan_id' => $barista->id, 'pin' => $this->pinUji, 'alasan' => 'abc'])
            ->assertRedirect('/antrean')
            ->assertSessionHas('galat_kode', 'alasan_wajib');

        $this->assertSame(PengerjaanPesanan::STATUS_DIKERJAKAN, $kerja->fresh()->status);
    }

    public function test_manajer_login_bisa_melepas_pengerjaan_dan_tercatat_sebagai_pelaku(): void
    {
        $barista = $this->buatBarista(true);
        $manajer = $this->buatKaryawan('manajer');
        $this->buatPesananAntre('PSN-1', now()->subMinute());

        $this->post('/antrean/klaim', ['karyawan_id' => $barista->id, 'pin' => $this->pinUji]);
        $kerja = PengerjaanPesanan::firstOrFail();

        $this->actingAs($manajer)->post("/antrean/pengerjaan/{$kerja->id}/lepas", [
            'alasan' => 'Barista harus istirahat darurat',
        ])->assertRedirect('/antrean')->assertSessionHas('sukses');

        $audit = AuditLog::where('aksi', 'antrean.lepas')->firstOrFail();
        $this->assertSame($manajer->id, $audit->karyawan_id);
    }
}
