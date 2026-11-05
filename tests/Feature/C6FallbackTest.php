<?php

namespace Tests\Feature;

use App\Models\DetailPenilaian;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Kriteria;
use App\Models\Penilaian;
use App\Models\PeriodePenilaian;
use App\Models\Shift;
use App\Services\KriteriaManualService;
use App\Services\PenilaianSejawatService;
use App\Services\SawService;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class C6FallbackTest extends TestCase
{
    use MembuatData;

    private KriteriaManualService $manual;
    private PenilaianSejawatService $sejawat;
    private SawService $saw;
    private PeriodePenilaian $periode;
    private Jabatan $jabBarista;
    private Shift $shiftPagi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferensiSeeder::class);

        $this->manual = app(KriteriaManualService::class);
        $this->sejawat = app(PenilaianSejawatService::class);
        $this->saw = app(SawService::class);
        $this->jabBarista = Jabatan::where('kode', Jabatan::KODE_BARISTA)->firstOrFail();
        $this->shiftPagi = Shift::where('nama', 'Pagi')->firstOrFail();

        $this->travelTo(Carbon::create(2026, 10, 20, 10, 0, 0, 'Asia/Jakarta'));

        $this->periode = PeriodePenilaian::create([
            'nama' => 'Oktober 2026',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-10-31',
        ]);
    }

    private function isiKriteriaOtomatisLengkap(Penilaian $penilaian): void
    {
        $nilaiContoh = [
            'C1' => 90.0,
            'C2' => 1.0,
            'C3' => 1.0,
            'C4' => 0.0,
        ];

        $kriteriaOtomatis = Kriteria::where('jabatan_id', $penilaian->jabatan_id)
            ->aktif()
            ->where('sumber', Kriteria::SUMBER_OTOMATIS)
            ->get();

        foreach ($kriteriaOtomatis as $k) {
            DetailPenilaian::updateOrCreate(
                ['penilaian_id' => $penilaian->id, 'kriteria_id' => $k->id],
                [
                    'nilai_mentah' => $nilaiContoh[$k->kode] ?? 1.0,
                    'jumlah_sampel' => 10,
                    'keterangan' => 'Data otomatis lengkap',
                ]
            );
        }
    }

    private function buatSatuPenilaiSejawat(Karyawan $penilai, Karyawan $dinilai): void
    {
        for ($i = 0; $i < 5; $i++) {
            $tanggal = Carbon::create(2026, 10, 1 + $i)->toDateString();
            foreach ([$penilai, $dinilai] as $k) {
                $jadwal = JadwalKerja::firstOrNew([
                    'karyawan_id' => $k->id,
                    'tanggal' => $tanggal,
                ]);
                $jadwal->shift_id = $this->shiftPagi->id;
                $jadwal->forceFill(['status' => JadwalKerja::STATUS_HADIR])->save();
            }
        }

        $this->sejawat->kirim($penilai, $dinilai, $this->periode, 1, [
            'membantu_rekan' => 4,
            'serah_terima_rapi' => 4,
            'komunikatif' => 4,
            'suasana_kerja' => 4,
        ]);
    }

    public function test_fallback_manajer_saja_mengisi_c6_mengikutsertakan_saw_dan_menampilkan_label_di_dashboard_serta_laporan(): void
    {
        config([
            'koat.sejawat.min_penilai' => 2,
            'koat.sejawat.fallback_c6' => 'manajer_saja',
        ]);

        $manajer = $this->buatKaryawan('manajer');
        $barista = $this->buatKaryawan('barista', ['nama' => 'Barista Fallback Manajer']);
        $rekanTunggal = $this->buatKaryawan('barista', ['nama' => 'Rekan Tunggal']);

        // Hanya 1 penilai (di bawah min_penilai = 2)
        $this->buatSatuPenilaiSejawat($rekanTunggal, $barista);

        $penilaian = Penilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'karyawan_id' => $barista->id,
            'penilai_id' => $manajer->id,
            'jabatan_id' => $this->jabBarista->id,
        ]);

        $this->isiKriteriaOtomatisLengkap($penilaian);
        $this->manual->isiC5Kualitas($manajer, $penilaian, 4.0, 'Rapi dan konsisten');
        $detailC6 = $this->manual->isiC6KerjaSama($manajer, $penilaian, 4.25, 'Bekerja sama dengan baik');

        $this->assertEqualsWithDelta(4.25, (float) $detailC6->nilai_mentah, 0.0001);
        $this->assertStringContainsString('Tanpa penilaian rekan (penilai: 1, minimal 2).', (string) $detailC6->keterangan);

        // Ikut perhitungan SAW (tidak dikecualikan)
        $hasilSaw = $this->saw->hitungJabatan($manajer, $this->periode, $this->jabBarista);
        $this->assertCount(1, $hasilSaw['hasil']);
        $this->assertCount(0, $hasilSaw['dikecualikan']);

        // Label tampil di dashboard (karyawan dan manajer) serta laporan cetak
        $this->actingAs($barista)
            ->get(route('kinerja.index', ['periode_id' => $this->periode->id]))
            ->assertOk()
            ->assertSee('Tanpa penilaian rekan (penilai: 1, minimal 2).');

        $this->actingAs($manajer)
            ->get(route('kinerja.index', ['periode_id' => $this->periode->id]))
            ->assertOk()
            ->assertSee('Tanpa penilaian rekan (penilai: 1, minimal 2).');

        $this->actingAs($manajer)
            ->get(route('penilaian.laporan', $this->periode))
            ->assertOk()
            ->assertSee('Tanpa penilaian rekan (penilai: 1, minimal 2).');
    }

    public function test_fallback_kosong_menghasilkan_c6_null_dan_dikecualikan_dari_saw(): void
    {
        config([
            'koat.sejawat.min_penilai' => 2,
            'koat.sejawat.fallback_c6' => 'kosong',
        ]);

        $manajer = $this->buatKaryawan('manajer');
        $barista = $this->buatKaryawan('barista', ['nama' => 'Barista Fallback Kosong']);

        $penilaian = Penilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'karyawan_id' => $barista->id,
            'penilai_id' => $manajer->id,
            'jabatan_id' => $this->jabBarista->id,
        ]);

        $this->isiKriteriaOtomatisLengkap($penilaian);
        $this->manual->isiC5Kualitas($manajer, $penilaian, 4.0, 'Rapi dan konsisten');
        $detailC6 = $this->manual->isiC6KerjaSama($manajer, $penilaian, 4.5, 'Catatan manajer ada namun rekan kosong');

        $this->assertNull($detailC6->nilai_mentah);

        $hasilSaw = $this->saw->hitungJabatan($manajer, $this->periode, $this->jabBarista);
        $this->assertCount(0, $hasilSaw['hasil']);
        $this->assertCount(1, $hasilSaw['dikecualikan']);
        $this->assertSame($barista->id, $hasilSaw['dikecualikan'][0]['karyawan_id']);
    }
}
