<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PenilaianSejawat;
use App\Models\PeriodePenilaian;
use App\Models\Shift;
use App\Services\PenilaianSejawatService;
use App\Services\PinService;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class SejawatPutaranServerTest extends TestCase
{
    use MembuatData;

    private PenilaianSejawatService $sejawat;
    private PeriodePenilaian $periode;
    private Shift $shiftPagi;
    private string $pinUji = '4827';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferensiSeeder::class);

        $this->sejawat = app(PenilaianSejawatService::class);
        $this->shiftPagi = Shift::where('nama', 'Pagi')->firstOrFail();

        $this->travelTo(Carbon::create(2026, 10, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->periode = PeriodePenilaian::create([
            'nama' => 'Oktober 2026',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-10-31',
        ]);
    }

    private function buatShiftBersamaPadaTanggal(Karyawan $a, Karyawan $b, array $daftarTanggal): void
    {
        foreach ($daftarTanggal as $tanggal) {
            foreach ([$a, $b] as $k) {
                $jadwal = JadwalKerja::firstOrNew([
                    'karyawan_id' => $k->id,
                    'tanggal' => $tanggal,
                ]);
                $jadwal->shift_id = $this->shiftPagi->id;
                $jadwal->forceFill(['status' => JadwalKerja::STATUS_HADIR])->save();
            }
        }
    }

    /**
     * @return array<string, int>
     */
    private function skorValid(): array
    {
        return [
            'membantu_rekan' => 4,
            'serah_terima_rapi' => 4,
            'komunikatif' => 4,
            'suasana_kerja' => 4,
        ];
    }

    public function test_empat_hari_di_putaran_1_dan_enam_hari_bila_diperlebar_tetap_ditolak_walau_klien_mengirim_rentang_lebar(): void
    {
        $penilai = $this->buatKaryawan('barista');
        $dinilai = $this->buatKaryawan('barista');
        app(PinService::class)->atur($penilai, $this->pinUji);

        // 4 hari di putaran 1 (1–14 Okt) + 2 hari di putaran 2 (15–16 Okt) = 6 hari total.
        $this->buatShiftBersamaPadaTanggal($penilai, $dinilai, [
            '2026-10-01',
            '2026-10-02',
            '2026-10-03',
            '2026-10-04',
            '2026-10-15',
            '2026-10-16',
        ]);

        // Klien mencoba mengirim tanggal_mulai_putaran dan tanggal_selesai_putaran yang diperlebar:
        $this->from('/sejawat')->post('/sejawat', [
            'periode_penilaian_id' => $this->periode->id,
            'putaran_ke' => 1,
            'tanggal_mulai_putaran' => '2026-10-01',
            'tanggal_selesai_putaran' => '2026-10-31',
            'penilai_id' => $penilai->id,
            'dinilai_id' => $dinilai->id,
            'pin' => $this->pinUji,
            'skor' => $this->skorValid(),
        ])->assertRedirect('/sejawat')->assertSessionHas('galat_kode', AturanBisnisException::SHIFT_BERSAMA_TIDAK_CUKUP);

        $this->assertSame(0, PenilaianSejawat::count());
    }

    public function test_putaran_ke_3_ditolak_dengan_kode_putaran_tidak_valid(): void
    {
        $penilai = $this->buatKaryawan('barista');
        $dinilai = $this->buatKaryawan('barista');
        app(PinService::class)->atur($penilai, $this->pinUji);

        $this->harapkanAturanBisnis(
            AturanBisnisException::PUTARAN_TIDAK_VALID,
            fn () => $this->sejawat->kirim($penilai, $dinilai, $this->periode, 3, $this->skorValid())
        );

        $this->from('/sejawat')->post('/sejawat', [
            'periode_penilaian_id' => $this->periode->id,
            'putaran_ke' => 3,
            'penilai_id' => $penilai->id,
            'dinilai_id' => $dinilai->id,
            'pin' => $this->pinUji,
            'skor' => $this->skorValid(),
        ])->assertRedirect('/sejawat')->assertSessionHas('galat_kode', AturanBisnisException::PUTARAN_TIDAK_VALID);
    }

    public function test_periode_final_ditolak_dengan_kode_periode_tertutup(): void
    {
        $penilai = $this->buatKaryawan('barista');
        $dinilai = $this->buatKaryawan('barista');
        app(PinService::class)->atur($penilai, $this->pinUji);

        $this->buatShiftBersamaPadaTanggal($penilai, $dinilai, [
            '2026-10-01', '2026-10-02', '2026-10-03', '2026-10-04', '2026-10-05',
        ]);

        $this->periode->forceFill(['status' => PeriodePenilaian::STATUS_SELESAI])->save();

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERIODE_TERTUTUP,
            fn () => $this->sejawat->kirim($penilai, $dinilai, $this->periode, 1, $this->skorValid())
        );

        $this->from('/sejawat')->post('/sejawat', [
            'periode_penilaian_id' => $this->periode->id,
            'putaran_ke' => 1,
            'penilai_id' => $penilai->id,
            'dinilai_id' => $dinilai->id,
            'pin' => $this->pinUji,
            'skor' => $this->skorValid(),
        ])->assertRedirect('/sejawat')->assertSessionHas('galat_kode', AturanBisnisException::PERIODE_TERTUTUP);
    }

    public function test_putaran_2_sebelum_awalnya_ditolak_dan_setelah_awalnya_dengan_hari_bersama_cukup_diterima(): void
    {
        $penilai = $this->buatKaryawan('barista');
        $dinilai = $this->buatKaryawan('barista');
        app(PinService::class)->atur($penilai, $this->pinUji);

        $this->buatShiftBersamaPadaTanggal($penilai, $dinilai, [
            '2026-10-15',
            '2026-10-16',
            '2026-10-17',
            '2026-10-18',
            '2026-10-19',
        ]);

        // Saat ini 10 Oktober 2026 (sebelum putaran 2 yang mulai 15 Oktober 2026): ditolak
        $this->harapkanAturanBisnis(
            AturanBisnisException::PUTARAN_BELUM_DIMULAI,
            fn () => $this->sejawat->kirim($penilai, $dinilai, $this->periode, 2, $this->skorValid())
        );

        // Pada 10 Oktober 2026, tampilan memilih Putaran 1 sebagai bawaan dan tidak memuat input tanggal putaran
        $this->get('/sejawat')
            ->assertOk()
            ->assertDontSee('name="tanggal_mulai_putaran"', false)
            ->assertDontSee('name="tanggal_selesai_putaran"', false);

        // Maju ke 20 Oktober 2026 (setelah putaran 2 dimulai): diterima
        $this->travelTo(Carbon::create(2026, 10, 20, 10, 0, 0, 'Asia/Jakarta'));

        $this->assertSame(2, $this->sejawat->putaranTerakhirDimulai($this->periode));

        $this->post('/sejawat', [
            'periode_penilaian_id' => $this->periode->id,
            'putaran_ke' => 2,
            'penilai_id' => $penilai->id,
            'dinilai_id' => $dinilai->id,
            'pin' => $this->pinUji,
            'skor' => $this->skorValid(),
        ])->assertRedirect('/sejawat')->assertSessionHas('sukses');

        $catatan = PenilaianSejawat::firstOrFail();
        $this->assertSame(2, $catatan->putaran_ke);
        $this->assertSame('2026-10-15', $catatan->tanggal_mulai_putaran->toDateString());
        $this->assertSame('2026-10-31', $catatan->tanggal_selesai_putaran->toDateString());
    }
}
