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

class SejawatTampilanTest extends TestCase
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
    private function skorSeragam(int $nilai): array
    {
        return [
            'membantu_rekan' => $nilai,
            'serah_terima_rapi' => $nilai,
            'komunikatif' => $nilai,
            'suasana_kerja' => $nilai,
        ];
    }

    public function test_dua_penilai_dipakai_namun_disembunyikan_dari_karyawan_dan_manajer_melihat_anonimitas_terbatas_serta_tiga_dan_lima_penilai(): void
    {
        $manajer = $this->buatKaryawan('manajer');
        $dinilai = $this->buatKaryawan('barista', ['nama' => 'Barista Dinilai']);

        $penilaian = Penilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'karyawan_id' => $dinilai->id,
            'penilai_id' => $manajer->id,
            'jabatan_id' => $dinilai->jabatan_id,
        ]);

        $penilai = [];
        for ($i = 1; $i <= 5; $i++) {
            $p = $this->buatKaryawan('barista', ['nama' => "Penilai {$i}"]);
            $this->buatShiftBersama($p, $dinilai, 5);
            $penilai[$i] = $p;
        }

        // 1. Dua penilai (skor 3 dan 5 -> rata-rata 4.0): skor dipakai (min_penilai = 2)
        $this->sejawat->kirim($penilai[1], $dinilai, $this->periode, 1, $this->skorSeragam(3));
        $this->sejawat->kirim($penilai[2], $dinilai, $this->periode, 1, $this->skorSeragam(5));

        $agregat2 = $this->sejawat->agregatUntukPeriode($dinilai->id, $this->periode);
        $this->assertEqualsWithDelta(4.0, (float) $agregat2['nilai'], 0.0001);
        $this->assertSame(2, $agregat2['jumlah_penilai']);
        $this->assertTrue($agregat2['anonimitas_terbatas']);

        // Dipakai dalam perhitungan C6 (0.5 * 4.0 + 0.5 * 5.0 = 4.5)
        $detailC6 = $this->manual->isiC6KerjaSama($manajer, $penilaian, 5.0, 'Kooperatif dengan tim');
        $this->assertEqualsWithDelta(4.5, (float) $detailC6->nilai_mentah, 0.0001);

        // Kepada karyawan yang dinilai: tidak melihat angka rekan, hanya teks perlindungan
        $lihatKaryawan2 = $this->sejawat->lihatUntukKaryawan($dinilai, $dinilai, $this->periode);
        $this->assertNull($lihatKaryawan2['nilai']);
        $this->assertNull($lihatKaryawan2['jumlah_penilai']);
        $this->assertSame('Penilaian rekan belum cukup untuk ditampilkan', $lihatKaryawan2['keterangan']);

        $this->actingAs($dinilai)
            ->get(route('kinerja.index', ['periode_id' => $this->periode->id]))
            ->assertOk()
            ->assertSee('Penilaian rekan belum cukup untuk ditampilkan')
            ->assertDontSee('Rata-rata penilaian dari')
            ->assertDontSee('sejawat 4');

        // Kepada manajer: melihat angka, jumlah penilai, dan label "anonimitas terbatas"
        $lihatManajer2 = $this->sejawat->lihatUntukKaryawan($manajer, $dinilai, $this->periode);
        $this->assertEqualsWithDelta(4.0, (float) $lihatManajer2['nilai'], 0.0001);
        $this->assertSame(2, $lihatManajer2['jumlah_penilai']);
        $this->assertTrue($lihatManajer2['anonimitas_terbatas']);
        $this->assertStringContainsString('anonimitas terbatas', $lihatManajer2['keterangan']);

        $this->actingAs($manajer)
            ->get(route('penilaian.index', ['periode_id' => $this->periode->id]))
            ->assertOk()
            ->assertSee('2 penilai')
            ->assertSee('anonimitas terbatas');

        // 2. Tiga penilai (skor 3, 5, 4 -> rata-rata 4.0): karyawan melihat rata-rata
        $this->sejawat->kirim($penilai[3], $dinilai, $this->periode, 1, $this->skorSeragam(4));

        $lihatKaryawan3 = $this->sejawat->lihatUntukKaryawan($dinilai, $dinilai, $this->periode);
        $this->assertEqualsWithDelta(4.0, (float) $lihatKaryawan3['nilai'], 0.0001);
        $this->assertSame(3, $lihatKaryawan3['jumlah_penilai']);
        $this->assertFalse($lihatKaryawan3['anonimitas_terbatas']);

        $this->actingAs($dinilai)
            ->get(route('kinerja.index', ['periode_id' => $this->periode->id]))
            ->assertOk()
            ->assertSee('4.00')
            ->assertDontSee('Penilaian rekan belum cukup untuk ditampilkan');

        // 3. Lima penilai (skor 3, 5, 4, 1, 5 -> buang 1 dan 5, sisa 3, 4, 5 -> rata-rata 4.0): membuang ekstrem
        $this->sejawat->kirim($penilai[4], $dinilai, $this->periode, 1, $this->skorSeragam(1));
        $this->sejawat->kirim($penilai[5], $dinilai, $this->periode, 1, $this->skorSeragam(5));

        $agregat5 = $this->sejawat->agregatUntukPeriode($dinilai->id, $this->periode);
        $this->assertEqualsWithDelta(4.0, (float) $agregat5['nilai'], 0.0001);
        $this->assertSame(5, $agregat5['jumlah_penilai']);
        $this->assertTrue($agregat5['dibuang_ekstrem']);
    }
}
