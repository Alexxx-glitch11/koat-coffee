<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PenilaianSejawat;
use App\Models\PeriodePenilaian;
use App\Models\Shift;
use App\Services\PinService;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

/**
 * F-30: PIN penilai selalu wajib saat mengirim penilaian sejawat, termasuk saat pengguna login sebagai penilai.
 */
class SejawatPinWajibTest extends TestCase
{
    use MembuatData;

    private string $pinPenilai = '482716';
    private string $pinLain = '913524';

    private PeriodePenilaian $periode;
    private Karyawan $penilai;
    private Karyawan $dinilai;
    private Karyawan $orangLain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferensiSeeder::class);
        $this->travelTo(Carbon::create(2026, 10, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->periode = PeriodePenilaian::create([
            'nama' => 'Oktober 2026',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-10-31',
        ]);

        $this->penilai = $this->buatKaryawan('barista', ['nama' => 'Penilai PIN']);
        $this->dinilai = $this->buatKaryawan('barista', ['nama' => 'Dinilai PIN']);
        $this->orangLain = $this->buatKaryawan('kasir', ['nama' => 'Orang Lain PIN']);

        app(PinService::class)->atur($this->penilai, $this->pinPenilai);
        app(PinService::class)->atur($this->orangLain, $this->pinLain);

        $shift = Shift::where('nama', 'Pagi')->firstOrFail();
        for ($i = 0; $i < 5; $i++) {
            $tanggal = Carbon::create(2026, 10, 1 + $i)->toDateString();
            foreach ([$this->penilai, $this->dinilai] as $k) {
                $jadwal = JadwalKerja::firstOrNew(['karyawan_id' => $k->id, 'tanggal' => $tanggal]);
                $jadwal->shift_id = $shift->id;
                $jadwal->forceFill(['status' => JadwalKerja::STATUS_HADIR])->save();
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(?string $pin): array
    {
        $data = [
            'periode_penilaian_id' => $this->periode->id,
            'putaran_ke' => 1,
            'penilai_id' => $this->penilai->id,
            'dinilai_id' => $this->dinilai->id,
            'skor' => [
                'membantu_rekan' => 4,
                'serah_terima_rapi' => 4,
                'komunikatif' => 4,
                'suasana_kerja' => 4,
            ],
        ];

        if ($pin !== null) {
            $data['pin'] = $pin;
        }

        return $data;
    }

    public function test_tanpa_pin_ditolak_walau_pengguna_login_sebagai_penilai(): void
    {
        $this->actingAs($this->penilai)
            ->from(route('sejawat.index'))
            ->post(route('sejawat.kirim'), $this->payload(null))
            ->assertRedirect(route('sejawat.index'))
            ->assertSessionHasErrors(['pin' => 'PIN wajib diisi.']);

        $this->assertSame(0, PenilaianSejawat::count());
        $this->assertSame(0, AuditLog::where('aksi', 'sejawat.kirim')->count());
    }

    public function test_pin_milik_orang_lain_ditolak_dan_tidak_ada_penilaian_tersimpan(): void
    {
        $this->actingAs($this->penilai)
            ->from(route('sejawat.index'))
            ->post(route('sejawat.kirim'), $this->payload($this->pinLain))
            ->assertRedirect(route('sejawat.index'))
            ->assertSessionHas('galat_kode', 'pin_salah');

        $this->assertSame(0, PenilaianSejawat::count());
        $this->assertSame(0, AuditLog::where('aksi', 'sejawat.kirim')->count());
        $this->assertSame(1, (int) $this->penilai->fresh()->pin_attempts);
    }

    public function test_pin_penilai_benar_diterima_dan_audit_mencatat_penilai_sebagai_pelaku(): void
    {
        $this->actingAs($this->penilai)
            ->from(route('sejawat.index'))
            ->post(route('sejawat.kirim'), $this->payload($this->pinPenilai))
            ->assertRedirect(route('sejawat.index'))
            ->assertSessionHas('sukses');

        $this->assertSame(1, PenilaianSejawat::count());
        $audit = AuditLog::where('aksi', 'sejawat.kirim')->firstOrFail();
        $this->assertSame($this->penilai->id, $audit->karyawan_id);
    }
}
