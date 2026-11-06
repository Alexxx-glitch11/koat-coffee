<?php

namespace Tests\Feature;

use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Penilaian;
use App\Models\PeriodePenilaian;
use App\Models\Shift;
use App\Services\KriteriaManualService;
use App\Services\PenilaianSejawatService;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

/**
 * Privasi rata-rata sejawat pada /kinerja untuk karyawan yang dinilai (R13A-4, F-22 SEMENTARA; R13A-5, F-40).
 * Rata-rata sejawat sengaja dibuat 4.5 agar mudah dikenali di respons HTML.
 */
class KinerjaPrivasiSejawatTest extends TestCase
{
    use MembuatData;

    private PenilaianSejawatService $sejawat;
    private KriteriaManualService $manual;
    private PeriodePenilaian $periode;
    private Shift $shiftPagi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferensiSeeder::class);

        $this->sejawat = app(PenilaianSejawatService::class);
        $this->manual = app(KriteriaManualService::class);
        $this->shiftPagi = Shift::where('nama', 'Pagi')->firstOrFail();

        $this->travelTo(Carbon::create(2026, 10, 20, 10, 0, 0, 'Asia/Jakarta'));

        $this->periode = PeriodePenilaian::create([
            'nama' => 'Oktober 2026',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-10-31',
        ]);
    }

    private function buatShiftBersama(Karyawan $a, Karyawan $b, int $jumlahHari = 5): void
    {
        for ($i = 0; $i < $jumlahHari; $i++) {
            $tanggal = Carbon::create(2026, 10, 1 + $i)->toDateString();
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
    private function skor(int $a, int $b, int $c, int $d): array
    {
        return [
            'membantu_rekan' => $a,
            'serah_terima_rapi' => $b,
            'komunikatif' => $c,
            'suasana_kerja' => $d,
        ];
    }

    /**
     * @return array{0: Karyawan, 1: Karyawan, 2: Penilaian}
     */
    private function siapkanDinilai(): array
    {
        $manajer = $this->buatKaryawan('manajer', ['nama' => 'Manajer Kinerja']);
        $dinilai = $this->buatKaryawan('barista', ['nama' => 'Barista Dinilai Privasi']);

        $penilaian = Penilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'karyawan_id' => $dinilai->id,
            'penilai_id' => $manajer->id,
            'jabatan_id' => $dinilai->jabatan_id,
        ]);

        return [$manajer, $dinilai, $penilaian];
    }

    public function test_dua_penilai_rata_rata_sejawat_tidak_bocor_ke_karyawan_yang_dinilai_di_kinerja(): void
    {
        [$manajer, $dinilai, $penilaian] = $this->siapkanDinilai();

        // Dua penilai: seluruh skor 4 dan seluruh skor 5 -> rata-rata sejawat 4.5.
        foreach ([4, 5] as $i => $nilai) {
            $p = $this->buatKaryawan('barista', ['nama' => 'Penilai Privasi '.($i + 1)]);
            $this->buatShiftBersama($p, $dinilai, 5);
            $this->sejawat->kirim($p, $dinilai, $this->periode, 1, $this->skor($nilai, $nilai, $nilai, $nilai));
        }

        $this->manual->isiC6KerjaSama($manajer, $penilaian, 3, 'Catatan manajer privasi');

        $respons = $this->actingAs($dinilai)
            ->get(route('kinerja.index', ['periode_id' => $this->periode->id]))
            ->assertOk();

        $respons->assertSee('Penilaian rekan belum cukup untuk ditampilkan');
        $respons->assertDontSee('4.5', false);
        $respons->assertDontSee('4,5', false);
        $respons->assertDontSee('4.50', false);
        $respons->assertDontSee('dari 2 penilai', false);
        $respons->assertDontSee('sejawat 4', false);
        $respons->assertDontSee('Gabungan 50:50', false);

        // Mendokumentasikan tampilan SAAT INI (visibilitas tidak diubah oleh revisi ini):
        // nilai mentah C6 gabungan (0.5 x 4.5 + 0.5 x 3 = 3.75) tampil; catatan manajer ikut tersembunyi
        // karena seluruh keterangan C6 diganti teks perlindungan.
        $respons->assertSee('3.75', false);
        $respons->assertDontSee('Catatan manajer privasi', false);
    }

    public function test_satu_penilai_mode_manajer_saja_rata_rata_sejawat_tidak_bocor_ke_karyawan_yang_dinilai_di_kinerja(): void
    {
        config(['koat.sejawat.fallback_c6' => 'manajer_saja']);

        [$manajer, $dinilai, $penilaian] = $this->siapkanDinilai();

        // Satu penilai dengan skor 4, 5, 4, 5 -> rata-rata sejawat 4.5 (di bawah min_penilai = 2).
        $p = $this->buatKaryawan('barista', ['nama' => 'Penilai Privasi Tunggal']);
        $this->buatShiftBersama($p, $dinilai, 5);
        $this->sejawat->kirim($p, $dinilai, $this->periode, 1, $this->skor(4, 5, 4, 5));

        $this->manual->isiC6KerjaSama($manajer, $penilaian, 3, 'Catatan manajer privasi');

        $respons = $this->actingAs($dinilai)
            ->get(route('kinerja.index', ['periode_id' => $this->periode->id]))
            ->assertOk();

        $respons->assertSee('Tanpa penilaian rekan (penilai: 1, minimal 2).', false);
        $respons->assertDontSee('4.5', false);
        $respons->assertDontSee('4,5', false);
        $respons->assertDontSee('4.50', false);
        $respons->assertDontSee('dari 1 penilai', false);
        $respons->assertDontSee('sejawat 4', false);
        $respons->assertDontSee('Gabungan 50:50', false);

        // Mendokumentasikan tampilan SAAT INI (visibilitas tidak diubah oleh revisi ini):
        // nilai mentah C6 = skor manajer (3.00) dan catatan manajer tampil utuh kepada karyawan.
        $respons->assertSee('3.00', false);
        $respons->assertSee('Skor catatan manajer 3/5 (Catatan manajer privasi).', false);
    }
}
