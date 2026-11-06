<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\IzinPulangAwal;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Shift;
use App\Services\PinService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

/**
 * F-30 (keputusan pemilik pada revisi T13A): PIN pemilik jadwal selalu wajib saat mengajukan izin pulang awal,
 * termasuk saat pengguna login sebagai pemilik jadwal.
 */
class IzinPinWajibTest extends TestCase
{
    use MembuatData;

    private string $pinPemilik = '4827';
    private string $pinLain = '9135';

    private Karyawan $pemilik;
    private Karyawan $orangLain;
    private JadwalKerja $jadwal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::create(2026, 10, 15, 11, 0, 0, 'Asia/Jakarta'));

        $this->pemilik = $this->buatKaryawan('barista', ['nama' => 'Pemilik Jadwal PIN']);
        $this->orangLain = $this->buatKaryawan('barista', ['nama' => 'Orang Lain PIN']);
        app(PinService::class)->atur($this->pemilik, $this->pinPemilik);
        app(PinService::class)->atur($this->orangLain, $this->pinLain);

        $shift = Shift::firstOrCreate(
            ['nama' => 'Pagi'],
            ['jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00', 'toleransi_terlambat_menit' => 15]
        );

        $this->jadwal = JadwalKerja::create([
            'karyawan_id' => $this->pemilik->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
        ]);

        Absensi::create([
            'jadwal_kerja_id' => $this->jadwal->id,
            'karyawan_id' => $this->pemilik->id,
            'waktu_masuk' => now()->copy()->setTime(8, 0),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(?string $pin): array
    {
        $data = [
            'jadwal_kerja_id' => $this->jadwal->id,
            'kategori' => 'keluarga',
            'keterangan' => 'Menjemput anak',
        ];

        if ($pin !== null) {
            $data['pin'] = $pin;
        }

        return $data;
    }

    public function test_tanpa_pin_ditolak_walau_pengguna_login_sebagai_pemilik_jadwal(): void
    {
        $this->actingAs($this->pemilik)
            ->from('/izin')
            ->post('/izin/ajukan', $this->payload(null))
            ->assertRedirect('/izin')
            ->assertSessionHasErrors(['pin' => 'PIN wajib diisi.']);

        $this->assertSame(0, IzinPulangAwal::count());
        $this->assertSame(0, AuditLog::where('aksi', 'izin.ajukan')->count());
    }

    public function test_pin_milik_orang_lain_ditolak_dan_tidak_ada_izin_tersimpan(): void
    {
        $this->actingAs($this->pemilik)
            ->from('/izin')
            ->post('/izin/ajukan', $this->payload($this->pinLain))
            ->assertRedirect('/izin')
            ->assertSessionHas('galat_kode', 'pin_salah');

        $this->assertSame(0, IzinPulangAwal::count());
        $this->assertSame(0, AuditLog::where('aksi', 'izin.ajukan')->count());
        $this->assertSame(1, (int) $this->pemilik->fresh()->pin_attempts);
    }

    public function test_pin_pemilik_benar_diterima_dan_audit_mencatat_pemilik_sebagai_pelaku(): void
    {
        $this->actingAs($this->pemilik)
            ->from('/izin')
            ->post('/izin/ajukan', $this->payload($this->pinPemilik))
            ->assertRedirect('/izin')
            ->assertSessionHas('sukses');

        $this->assertSame(1, IzinPulangAwal::count());
        $audit = AuditLog::where('aksi', 'izin.ajukan')->firstOrFail();
        $this->assertSame($this->pemilik->id, $audit->karyawan_id);
    }
}
