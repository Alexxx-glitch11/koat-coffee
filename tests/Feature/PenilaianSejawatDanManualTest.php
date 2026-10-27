<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\CatatanKejadian;
use App\Models\DetailPenilaian;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Kriteria;
use App\Models\Penilaian;
use App\Models\PeriodePenilaian;
use App\Models\Shift;
use App\Services\KriteriaManualService;
use App\Services\PenilaianSejawatService;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class PenilaianSejawatDanManualTest extends TestCase
{
    use MembuatData;

    private PenilaianSejawatService $sejawat;
    private KriteriaManualService $manual;
    private PeriodePenilaian $periode;
    private Shift $shiftPagi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferensiSeeder::class);
        $this->sejawat = app(PenilaianSejawatService::class);
        $this->manual = app(KriteriaManualService::class);

        $this->travelTo(Carbon::create(2026, 10, 28, 10, 0, 0, 'Asia/Jakarta'));

        $this->periode = PeriodePenilaian::create([
            'nama' => 'Oktober 2026',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-10-31',
        ]);

        $this->shiftPagi = Shift::where('nama', 'Pagi')->firstOrFail();
    }

    /**
     * Mencatat kedua karyawan hadir pada shift yang sama selama $jumlahHari hari berturut-turut.
     */
    private function buatShiftBersama(Karyawan $a, Karyawan $b, int $jumlahHari, int $offsetMulai = 1): void
    {
        for ($i = 0; $i < $jumlahHari; $i++) {
            $tanggal = Carbon::create(2026, 10, $offsetMulai + $i)->toDateString();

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

    public function test_tumpang_tindih_4_hari_ditolak_dan_5_hari_berhasil(): void
    {
        $penilai = $this->buatKaryawan('barista');
        $dinilai = $this->buatKaryawan('barista');
        $dari = Carbon::parse('2026-10-01');
        $sampai = Carbon::parse('2026-10-14');

        // Baru 4 hari hadir bersama -> ditolak
        $this->buatShiftBersama($penilai, $dinilai, 4, 1);
        $this->assertSame(4, $this->sejawat->hitungHariShiftBersama($penilai->id, $dinilai->id, $dari, $sampai));

        $this->harapkanAturanBisnis(
            AturanBisnisException::SHIFT_BERSAMA_TIDAK_CUKUP,
            fn () => $this->sejawat->kirim($penilai, $dinilai, $this->periode, 1, $dari, $sampai, $this->skorSeragam(4))
        );

        // Tambah hari ke-5 -> tepat 5 hari berhasil
        $this->buatShiftBersama($penilai, $dinilai, 5, 1);
        $this->assertSame(5, $this->sejawat->hitungHariShiftBersama($penilai->id, $dinilai->id, $dari, $sampai));

        $catatan = $this->sejawat->kirim($penilai, $dinilai, $this->periode, 1, $dari, $sampai, [
            'membantu_rekan' => 5,
            'serah_terima_rapi' => 4,
            'komunikatif' => 4,
            'suasana_kerja' => 3,
        ]);

        $this->assertEqualsWithDelta(4.0, (float) $catatan->skor_rata, 0.0001);
        $this->assertSame(4, $catatan->skor);
        $this->assertNull($catatan->komentar);
        $this->assertSame(1, AuditLog::where('aksi', 'sejawat.kirim')->count());
    }

    public function test_menilai_diri_sendiri_dan_penilaian_ganda_ditolak(): void
    {
        $a = $this->buatKaryawan('barista');
        $b = $this->buatKaryawan('barista');
        $dari = Carbon::parse('2026-10-01');
        $sampai = Carbon::parse('2026-10-14');

        $this->harapkanAturanBisnis(
            AturanBisnisException::MENILAI_DIRI_SENDIRI,
            fn () => $this->sejawat->kirim($a, $a, $this->periode, 1, $dari, $sampai, $this->skorSeragam(5))
        );

        $this->buatShiftBersama($a, $b, 5, 1);
        $this->sejawat->kirim($a, $b, $this->periode, 1, $dari, $sampai, $this->skorSeragam(4));

        // Kiriman kedua pada putaran yang sama ditolak
        $this->harapkanAturanBisnis(
            AturanBisnisException::PENILAIAN_SEJAWAT_SUDAH_ADA,
            fn () => $this->sejawat->kirim($a, $b, $this->periode, 1, $dari, $sampai, $this->skorSeragam(5))
        );

        // Putaran ke-2 (2 minggu berikutnya) dengan 5 shift bersama baru diperbolehkan
        $dari2 = Carbon::parse('2026-10-15');
        $sampai2 = Carbon::parse('2026-10-28');
        $this->buatShiftBersama($a, $b, 5, 15);
        $this->sejawat->kirim($a, $b, $this->periode, 2, $dari2, $sampai2, $this->skorSeragam(2));
    }

    public function test_agregat_batas_3_penilai_4_penilai_dan_5_penilai_dengan_pembuangan_ekstrem(): void
    {
        $dinilai = $this->buatKaryawan('barista');
        $dari = Carbon::parse('2026-10-01');
        $sampai = Carbon::parse('2026-10-14');

        $penilai = [];
        for ($i = 1; $i <= 5; $i++) {
            $p = $this->buatKaryawan('barista');
            $this->buatShiftBersama($p, $dinilai, 5, 1);
            $penilai[$i] = $p;
        }

        // Baru 2 penilai -> NULL
        $this->sejawat->kirim($penilai[1], $dinilai, $this->periode, 1, $dari, $sampai, $this->skorSeragam(1));
        $this->sejawat->kirim($penilai[2], $dinilai, $this->periode, 1, $dari, $sampai, $this->skorSeragam(3));

        $agregat2 = $this->sejawat->agregatUntukPeriode($dinilai->id, $this->periode);
        $this->assertNull($agregat2['nilai']);
        $this->assertSame(2, $agregat2['jumlah_penilai']);

        // Tepat 3 penilai (skor 1, 3, 5) -> rata-rata = 3.0 tanpa pembuangan ekstrem
        $this->sejawat->kirim($penilai[3], $dinilai, $this->periode, 1, $dari, $sampai, $this->skorSeragam(5));
        $agregat3 = $this->sejawat->agregatUntukPeriode($dinilai->id, $this->periode);
        $this->assertEqualsWithDelta(3.0, (float) $agregat3['nilai'], 0.0001);
        $this->assertSame(3, $agregat3['jumlah_penilai']);
        $this->assertFalse($agregat3['dibuang_ekstrem']);

        // 4 penilai (skor 1, 3, 5, 5) -> rata-rata = 14/4 = 3.5 tanpa pembuangan ekstrem
        $this->sejawat->kirim($penilai[4], $dinilai, $this->periode, 1, $dari, $sampai, $this->skorSeragam(5));
        $agregat4 = $this->sejawat->agregatUntukPeriode($dinilai->id, $this->periode);
        $this->assertEqualsWithDelta(3.5, (float) $agregat4['nilai'], 0.0001);
        $this->assertSame(4, $agregat4['jumlah_penilai']);
        $this->assertFalse($agregat4['dibuang_ekstrem']);

        // Tepat 5 penilai (skor 1, 3, 5, 5, 4) -> terendah (1) dan tertinggi (5) dibuang, sisa (3, 4, 5) rata-rata = 4.0
        $this->sejawat->kirim($penilai[5], $dinilai, $this->periode, 1, $dari, $sampai, $this->skorSeragam(4));
        $agregat5 = $this->sejawat->agregatUntukPeriode($dinilai->id, $this->periode);
        $this->assertEqualsWithDelta(4.0, (float) $agregat5['nilai'], 0.0001);
        $this->assertSame(5, $agregat5['jumlah_penilai']);
        $this->assertTrue($agregat5['dibuang_ekstrem']);
    }

    public function test_anonimitas_karyawan_dan_hak_audit_admin(): void
    {
        $dinilai = $this->buatKaryawan('barista');
        $rekanLain = $this->buatKaryawan('barista');
        $admin = $this->buatKaryawan('admin');
        $dari = Carbon::parse('2026-10-01');
        $sampai = Carbon::parse('2026-10-14');

        $this->buatShiftBersama($rekanLain, $dinilai, 5, 1);
        $this->sejawat->kirim($rekanLain, $dinilai, $this->periode, 1, $dari, $sampai, $this->skorSeragam(4));

        // Kurang dari 3 penilai -> karyawan tidak bisa melihat skor
        $lihat = $this->sejawat->lihatUntukKaryawan($dinilai, $dinilai, $this->periode);
        $this->assertNull($lihat['nilai']);

        // Karyawan tidak boleh mengintip penilaian rekan lain
        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->sejawat->lihatUntukKaryawan($rekanLain, $dinilai, $this->periode)
        );

        // Hanya admin yang boleh mengaudit rincian siapa menilai siapa
        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->sejawat->auditUntukAdmin($dinilai, $this->periode)
        );

        $audit = $this->sejawat->auditUntukAdmin($admin, $this->periode);
        $this->assertCount(1, $audit);
        $this->assertSame($rekanLain->id, $audit->first()->penilai_id);
    }

    public function test_catatan_kejadian_serta_penulisan_c5_dan_c6_ke_detail_penilaian(): void
    {
        $manajer = $this->buatKaryawan('manajer');
        $dinilai = $this->buatKaryawan('barista');
        $dari = Carbon::parse('2026-10-01');
        $sampai = Carbon::parse('2026-10-14');

        // Catat kejadian perilaku oleh manajer
        $kejadian = $this->manual->catatKejadian(
            $manajer,
            $dinilai,
            CatatanKejadian::TIPE_POSITIF,
            5,
            'Menangani antrean padat saat jam sibuk dengan tenang',
            now()
        );
        $this->assertSame(5, $kejadian->skor);
        $this->assertSame(1, AuditLog::where('aksi', 'kejadian.catat')->count());

        // Siapkan 3 penilai sejawat dengan skor rata-rata 4.0
        for ($i = 1; $i <= 3; $i++) {
            $p = $this->buatKaryawan('barista');
            $this->buatShiftBersama($p, $dinilai, 5, 1);
            $this->sejawat->kirim($p, $dinilai, $this->periode, 1, $dari, $sampai, $this->skorSeragam(4));
        }

        $penilaian = Penilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'karyawan_id' => $dinilai->id,
            'penilai_id' => $manajer->id,
            'jabatan_id' => $dinilai->jabatan_id,
        ]);

        // Isi C5 = 4.5 dan C6 dengan skor manajer = 5.0 -> C6 = 0.5 * 4.0 + 0.5 * 5.0 = 4.5
        $detailC5 = $this->manual->isiC5Kualitas($manajer, $penilaian, 4.5, 'Konsistensi rasa espresso sangat stabil');
        $detailC6 = $this->manual->isiC6KerjaSama($manajer, $penilaian, 5.0, 'Aktif membantu rekan pada jam ramai');

        $this->assertEqualsWithDelta(4.5, (float) $detailC5->nilai_mentah, 0.0001);
        $this->assertEqualsWithDelta(4.5, (float) $detailC6->nilai_mentah, 0.0001);
        $this->assertSame(3, $detailC6->jumlah_sampel);

        // Bila penilaian sudah final, penulisan ditolak
        $penilaian->forceFill(['status' => Penilaian::STATUS_FINAL])->save();
        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->manual->isiC5Kualitas($manajer, $penilaian, 3.0, 'Coba ubah setelah final')
        );

        // Barista tidak boleh mengisi C5
        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->manual->isiC5Kualitas($dinilai, $penilaian, 5.0, 'Menilai sendiri')
        );

        $this->assertSame(1, AuditLog::where('aksi', 'penilaian.manual_c5')->count());
        $this->assertSame(1, AuditLog::where('aksi', 'penilaian.manual_c6')->count());
    }
}
