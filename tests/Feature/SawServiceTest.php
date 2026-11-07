<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\DetailPenilaian;
use App\Models\HasilDss;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Kriteria;
use App\Models\Penilaian;
use App\Models\PeriodePenilaian;
use App\Models\Shift;
use App\Services\SawService;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class SawServiceTest extends TestCase
{
    use MembuatData;

    private SawService $saw;
    private Karyawan $manajer;
    private PeriodePenilaian $periode;
    private Jabatan $jabatanBarista;
    private Jabatan $jabatanKasir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferensiSeeder::class);
        $this->saw = app(SawService::class);
        $this->manajer = $this->buatKaryawan('manajer');

        // Tanggal setelah masa koreksi retroaktif (2 hari sesudah akhir bulan) agar hambatan() kosong.
        $this->travelTo(Carbon::create(2026, 11, 5, 10, 0, 0, 'Asia/Jakarta'));

        $this->periode = PeriodePenilaian::create([
            'nama' => 'Oktober 2026',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-10-31',
        ]);

        $this->jabatanBarista = Jabatan::where('kode', Jabatan::KODE_BARISTA)->firstOrFail();
        $this->jabatanKasir = Jabatan::where('kode', Jabatan::KODE_KASIR)->firstOrFail();
    }

    /**
     * @param  array<string, ?float>  $nilaiPerKode
     */
    private function buatPenilaianLengkap(Karyawan $karyawan, Jabatan $jabatanSnapshot, array $nilaiPerKode): Penilaian
    {
        $penilaian = Penilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'karyawan_id' => $karyawan->id,
            'penilai_id' => $this->manajer->id,
            'jabatan_id' => $jabatanSnapshot->id,
        ]);

        $kriteria = Kriteria::untukJabatan($jabatanSnapshot->id)->aktif()->get()->keyBy('kode');

        foreach ($nilaiPerKode as $kode => $nilai) {
            if (! $kriteria->has($kode)) {
                continue;
            }

            DetailPenilaian::create([
                'penilaian_id' => $penilaian->id,
                'kriteria_id' => $kriteria[$kode]->id,
                'nilai_mentah' => $nilai,
                'jumlah_sampel' => 30,
                'keterangan' => 'Data uji',
            ]);
        }

        return $penilaian;
    }

    public function test_normalisasi_patokan_dan_relatif_serta_kriteria_cost_bernilai_nol_aman(): void
    {
        $b1 = $this->buatKaryawan('barista', ['nama' => 'Barista Terbaik']);
        $b2 = $this->buatKaryawan('barista', ['nama' => 'Barista Sedang']);
        $b3 = $this->buatKaryawan('barista', ['nama' => 'Barista Kurang']);

        // C4 (laju remake, cost) bernilai 0.0 pada b1 -> tidak boleh membagi dengan nol!
        $this->buatPenilaianLengkap($b1, $this->jabatanBarista, [
            'C1' => 45.0,  // terbaik = 45 -> norm 1.0
            'C2' => 1.0,   // terbaik = 1.0 -> norm 1.0
            'C3' => 1.0,   // terbaik = 1.0 -> norm 1.0
            'C4' => 0.0,   // terbaik = 0.0 -> norm 1.0 (cost = 0)
            'C5' => 5.0,   // terbaik = 5.0 -> norm 1.0
            'C6' => 5.0,   // terbaik = 5.0 -> norm 1.0
        ]);

        $this->buatPenilaianLengkap($b2, $this->jabatanBarista, [
            'C1' => 142.5, // tengah antara 45 dan 240 -> norm 0.5
            'C2' => 0.85,  // tengah antara 0.70 dan 1.0 -> norm 0.5
            'C3' => 0.80,  // tengah antara 0.60 dan 1.0 -> norm 0.5
            'C4' => 5.0,   // tengah antara 0 dan 10 -> norm 0.5
            'C5' => 3.0,   // tengah antara 1 dan 5 -> norm 0.5
            'C6' => 3.0,   // tengah antara 1 dan 5 -> norm 0.5
        ]);

        $this->buatPenilaianLengkap($b3, $this->jabatanBarista, [
            'C1' => 240.0, // terburuk -> norm 0.0
            'C2' => 0.70,
            'C3' => 0.60,
            'C4' => 10.0,
            'C5' => 1.0,
            'C6' => 1.0,
        ]);

        $keluaran = $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);

        $this->assertTrue($keluaran['tampilkan_peringkat']);
        $this->assertEmpty($keluaran['dikecualikan']);
        $this->assertCount(3, $keluaran['hasil']);

        $h1 = $keluaran['hasil'][0];
        $h2 = $keluaran['hasil'][1];
        $h3 = $keluaran['hasil'][2];

        $this->assertSame($b1->id, $h1->karyawan_id);
        $this->assertEqualsWithDelta(1.0, (float) $h1->skor_akhir, 0.00001);
        $this->assertSame(1, $h1->ranking);
        $this->assertSame('Sangat Baik', $h1->predikat);
        $this->assertStringStartsWith('Saran (perlu konfirmasi manajer):', (string) $h1->rekomendasi);

        $this->assertSame($b2->id, $h2->karyawan_id);
        $this->assertEqualsWithDelta(0.5, (float) $h2->skor_akhir, 0.00001);
        $this->assertSame(2, $h2->ranking);
        $this->assertSame('Cukup', $h2->predikat);

        $this->assertSame($b3->id, $h3->karyawan_id);
        $this->assertEqualsWithDelta(0.0, (float) $h3->skor_akhir, 0.00001);
        $this->assertSame(3, $h3->ranking);
        $this->assertSame('Perlu Pembinaan', $h3->predikat);

        // Uji juga mode relatif (Opsi A) ketika C4 = 0.0 -> tidak boleh DivisionByZeroError
        $keluaranRelatif = $this->saw->hitungJabatan(
            $this->manajer,
            $this->periode,
            $this->jabatanBarista,
            null,
            SawService::MODE_RELATIF
        );
        $this->assertEqualsWithDelta(1.0, (float) $keluaranRelatif['hasil'][0]->skor_akhir, 0.00001);
    }

    public function test_skor_sama_berbagi_peringkat_dan_kelompok_kecil_tanpa_peringkat(): void
    {
        $b1 = $this->buatKaryawan('barista');
        $b2 = $this->buatKaryawan('barista');
        $b3 = $this->buatKaryawan('barista');

        $nilaiSama = ['C1' => 90.0, 'C2' => 0.95, 'C3' => 0.90, 'C4' => 2.0, 'C5' => 4.0, 'C6' => 4.0];
        $this->buatPenilaianLengkap($b1, $this->jabatanBarista, $nilaiSama);
        $this->buatPenilaianLengkap($b2, $this->jabatanBarista, $nilaiSama);
        $this->buatPenilaianLengkap($b3, $this->jabatanBarista, [
            'C1' => 150.0, 'C2' => 0.85, 'C3' => 0.80, 'C4' => 4.0, 'C5' => 3.5, 'C6' => 3.5,
        ]);

        $keluaran = $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);

        // b1 dan b2 seri di peringkat 1; b3 di peringkat 3
        $this->assertSame(1, $keluaran['hasil'][0]->ranking);
        $this->assertSame(1, $keluaran['hasil'][1]->ranking);
        $this->assertSame(3, $keluaran['hasil'][2]->ranking);

        // Kasir hanya 1 orang -> tampilkan_peringkat = false (D10), tetapi skor tetap bermakna (bukan otomatis 1.0)
        $kasir = $this->buatKaryawan('kasir');
        $this->buatPenilaianLengkap($kasir, $this->jabatanKasir, [
            'C2' => 0.85,
            'C3' => 0.80,
            'C4' => 0.925,
            'C5' => 3.0,
            'C6' => 3.0,
        ]);

        $keluaranKasir = $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanKasir);
        $this->assertFalse($keluaranKasir['tampilkan_peringkat']);
        $this->assertEqualsWithDelta(0.5, (float) $keluaranKasir['hasil'][0]->skor_akhir, 0.00001);
    }

    public function test_pengecualian_nilai_null_tidak_dihitung_nol_dan_dilaporkan(): void
    {
        $lengkap = $this->buatKaryawan('barista', ['nama' => 'Barista Lengkap']);
        $kurangData = $this->buatKaryawan('barista', ['nama' => 'Barista Baru Masuk']);

        $this->buatPenilaianLengkap($lengkap, $this->jabatanBarista, [
            'C1' => 60.0, 'C2' => 0.95, 'C3' => 0.90, 'C4' => 1.0, 'C5' => 4.0, 'C6' => 4.0,
        ]);

        // Barista baru: C1 bernilai NULL karena sampel kurang dari 30 item
        $this->buatPenilaianLengkap($kurangData, $this->jabatanBarista, [
            'C1' => null, 'C2' => 1.0, 'C3' => 1.0, 'C4' => null, 'C5' => 4.0, 'C6' => 4.0,
        ]);

        $keluaran = $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);

        $this->assertCount(1, $keluaran['hasil']);
        $this->assertSame($lengkap->id, $keluaran['hasil'][0]->karyawan_id);

        $this->assertCount(1, $keluaran['dikecualikan']);
        $this->assertSame($kurangData->id, $keluaran['dikecualikan'][0]['karyawan_id']);
        $this->assertCount(2, $keluaran['dikecualikan'][0]['alasan']);
        $this->assertNull(HasilDss::where('karyawan_id', $kurangData->id)->first());
    }

    public function test_ketahanan_snapshot_bobot_dan_jabatan_serta_idempotensi_hitung_ulang(): void
    {
        $barista = $this->buatKaryawan('barista');
        $this->buatPenilaianLengkap($barista, $this->jabatanBarista, [
            'C1' => 60.0, 'C2' => 0.95, 'C3' => 0.90, 'C4' => 1.0, 'C5' => 4.0, 'C6' => 3.0,
        ]);

        $awal = $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista)['hasil']->first();
        $skorAwal = (float) $awal->skor_akhir;

        // Hitung ulang idempoten: hasil dan jumlah baris tetap sama
        $ulang = $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista)['hasil']->first();
        $this->assertEqualsWithDelta($skorAwal, (float) $ulang->skor_akhir, 0.000001);
        $this->assertSame(1, HasilDss::count());

        // Manajer mengubah bobot kriteria sesudahnya -> hasil_dss yang sudah tersimpan TIDAK berubah
        $this->saw->perbaruiBobotJabatan($this->manajer, $this->jabatanBarista, [
            'C1' => 0.10,
            'C2' => 0.10,
            'C3' => 0.10,
            'C4' => 0.10,
            'C5' => 0.50,
            'C6' => 0.10,
        ], 'Penyesuaian bobot periode depan');

        $tersimpan = HasilDss::firstOrFail();
        $this->assertEqualsWithDelta($skorAwal, (float) $tersimpan->skor_akhir, 0.000001);
        $this->assertEqualsWithDelta(0.30, (float) $tersimpan->snapshot_bobot['C1'], 0.0001);

        // Karyawan pindah jabatan ke kasir -> perhitungan ulang periode lama tetap memakai snapshot penilaian.jabatan_id (barista)
        $barista->forceFill(['jabatan_id' => $this->jabatanKasir->id])->save();
        $setelahPindah = $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);
        $this->assertCount(1, $setelahPindah['hasil']);
        $this->assertSame($this->jabatanBarista->id, $setelahPindah['hasil'][0]->jabatan_id);
    }

    public function test_validasi_jumlah_bobot_dan_finalisasi_periode(): void
    {
        // Jumlah bobot != 1.00 ditolak
        $this->harapkanAturanBisnis(
            AturanBisnisException::BOBOT_TIDAK_VALID,
            fn () => $this->saw->perbaruiBobotJabatan($this->manajer, $this->jabatanBarista, [
                'C1' => 0.50, 'C2' => 0.20, 'C3' => 0.15, 'C4' => 0.10, 'C5' => 0.15, 'C6' => 0.10,
            ], 'Salah jumlah')
        );

        $barista = $this->buatKaryawan('barista');
        $penilaian = $this->buatPenilaianLengkap($barista, $this->jabatanBarista, [
            'C1' => 60.0, 'C2' => 0.95, 'C3' => 0.90, 'C4' => 1.0, 'C5' => 4.0, 'C6' => 4.0,
        ]);
        $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);

        // Bila ada jadwal yang belum ditandai di bulan itu -> hambatan_belum_selesai menolak finalisasi
        $shift = Shift::firstOrFail();
        JadwalKerja::create([
            'karyawan_id' => $barista->id,
            'shift_id' => $shift->id,
            'tanggal' => '2026-10-10',
        ]);

        $this->harapkanAturanBisnis(
            AturanBisnisException::HAMBATAN_BELUM_SELESAI,
            fn () => $this->saw->finalisasiPeriode($this->manajer, $this->periode)
        );

        // Bersihkan hambatan -> finalisasi berhasil
        JadwalKerja::query()->delete();
        $this->saw->finalisasiPeriode($this->manajer, $this->periode);

        $this->assertSame(PeriodePenilaian::STATUS_SELESAI, $this->periode->fresh()->status);
        $this->assertSame(Penilaian::STATUS_FINAL, $penilaian->fresh()->status);

        // Hitung ulang pada periode selesai tanpa alasan ditolak, dengan alasan diaudit berhasil
        $this->harapkanAturanBisnis(
            AturanBisnisException::PERIODE_SUDAH_FINAL,
            fn () => $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista)
        );

        $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista, 'Koreksi audit resmi');
        $this->assertSame(1, AuditLog::where('aksi', 'periode.finalisasi')->count());
    }

    public function test_patokan_hilang_atau_terbaik_sama_dengan_terburuk_melempar_konfigurasi_tidak_valid(): void
    {
        $barista = $this->buatKaryawan('barista');
        $this->buatPenilaianLengkap($barista, $this->jabatanBarista, [
            'C1' => 60.0, 'C2' => 0.95, 'C3' => 0.90, 'C4' => 1.0, 'C5' => 4.0, 'C6' => 4.0,
        ]);

        $patokanAsli = config('koat.saw.patokan');

        // 1. Patokan terbaik hilang pada C1 barista -> KONFIGURASI_TIDAK_VALID dengan menyebut C1 dan kuncinya
        config(['koat.saw.patokan.barista.C1' => ['terburuk' => 240.0]]);
        try {
            $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);
            $this->fail('Seharusnya melempar KONFIGURASI_TIDAK_VALID ketika patokan terbaik C1 hilang.');
        } catch (AturanBisnisException $e) {
            $this->assertSame(AturanBisnisException::KONFIGURASI_TIDAK_VALID, $e->kode);
            $this->assertStringContainsString('C1', $e->getMessage());
            $this->assertStringContainsString('koat.saw.patokan.barista.C1.terbaik', $e->getMessage());
        }

        // 2. Patokan terbaik sama dengan terburuk pada C2 barista -> KONFIGURASI_TIDAK_VALID
        config(['koat.saw.patokan' => $patokanAsli]);
        config(['koat.saw.patokan.barista.C2' => ['terbaik' => 0.85, 'terburuk' => 0.85]]);
        try {
            $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);
            $this->fail('Seharusnya melempar KONFIGURASI_TIDAK_VALID ketika terbaik == terburuk pada C2.');
        } catch (AturanBisnisException $e) {
            $this->assertSame(AturanBisnisException::KONFIGURASI_TIDAK_VALID, $e->kode);
            $this->assertStringContainsString('C2', $e->getMessage());
            $this->assertStringContainsString('koat.saw.patokan.barista.C2', $e->getMessage());
        }

        // 3. Patokan lengkap kembali bekerja normal
        config(['koat.saw.patokan' => $patokanAsli]);
        $keluaran = $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);
        $this->assertCount(1, $keluaran['hasil']);
    }

    public function test_finalisasi_menolak_nilai_manual_kosong_dan_mengizinkan_pengecualian_c6_kosong_serta_data_otomatis_kurang(): void
    {
        $baristaLolos = $this->buatKaryawan('barista', ['nama' => 'Barista Lolos Otomatis']);
        $baristaKurangOtomatis = $this->buatKaryawan('barista', ['nama' => 'Barista Kurang Shift']);

        // Barista yang gugur di kriteria otomatis (C1 & C2 NULL) tidak punya baris C5/C6 sama sekali -> TIDAK boleh memblokir
        $this->buatPenilaianLengkap($baristaKurangOtomatis, $this->jabatanBarista, [
            'C1' => null, 'C2' => null, 'C3' => 0.90, 'C4' => 1.0,
        ]);

        // 1. Barista lolos otomatis (C1-C4 tidak NULL), tetapi baris C6 belum ada -> NILAI_MANUAL_KOSONG
        $penilaianLolos = $this->buatPenilaianLengkap($baristaLolos, $this->jabatanBarista, [
            'C1' => 60.0, 'C2' => 0.95, 'C3' => 0.90, 'C4' => 1.0, 'C5' => 4.0,
        ]);

        $this->harapkanAturanBisnis(
            AturanBisnisException::NILAI_MANUAL_KOSONG,
            fn () => $this->saw->finalisasiPeriode($this->manajer, $this->periode)
        );

        // 2. Baris C5 ada tetapi nilai_mentah NULL -> NILAI_MANUAL_KOSONG
        $kriteriaBarista = Kriteria::untukJabatan($this->jabatanBarista->id)->aktif()->get()->keyBy('kode');
        DetailPenilaian::where('penilaian_id', $penilaianLolos->id)
            ->where('kriteria_id', $kriteriaBarista['C5']->id)
            ->update(['nilai_mentah' => null]);
        DetailPenilaian::create([
            'penilaian_id' => $penilaianLolos->id,
            'kriteria_id' => $kriteriaBarista['C6']->id,
            'nilai_mentah' => 4.0,
            'jumlah_sampel' => 3,
            'keterangan' => 'C6 lengkap',
        ]);

        $this->harapkanAturanBisnis(
            AturanBisnisException::NILAI_MANUAL_KOSONG,
            fn () => $this->saw->finalisasiPeriode($this->manajer, $this->periode)
        );

        // Kembalikan C5 = 4.0, lalu set C6 = NULL pada mode 'manajer_saja' -> tetap NILAI_MANUAL_KOSONG
        DetailPenilaian::where('penilaian_id', $penilaianLolos->id)
            ->where('kriteria_id', $kriteriaBarista['C5']->id)
            ->update(['nilai_mentah' => 4.0]);
        DetailPenilaian::where('penilaian_id', $penilaianLolos->id)
            ->where('kriteria_id', $kriteriaBarista['C6']->id)
            ->update(['nilai_mentah' => null]);
        config(['koat.sejawat.fallback_c6' => 'manajer_saja']);

        $this->harapkanAturanBisnis(
            AturanBisnisException::NILAI_MANUAL_KOSONG,
            fn () => $this->saw->finalisasiPeriode($this->manajer, $this->periode)
        );

        // 3. Pengecualian F-40: saat fallback_c6 = 'kosong', baris C6 yang ADA dengan nilai_mentah NULL TIDAK memblokir,
        //    dan penilaian yang gugur karena data otomatis kurang juga tidak memblokir.
        //    Tambahan pembanding R13C-1: satu barista yang lolos semua kriteria dan sudah dihitung SAW agar periode punya minimal satu peringkat.
        config(['koat.sejawat.fallback_c6' => 'kosong']);
        $baristaPembanding = $this->buatKaryawan('barista', ['nama' => 'Barista Pembanding Lengkap']);
        $this->buatPenilaianLengkap($baristaPembanding, $this->jabatanBarista, [
            'C1' => 55.0, 'C2' => 0.96, 'C3' => 0.92, 'C4' => 1.0, 'C5' => 4.2, 'C6' => 4.1,
        ]);
        $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);
        $this->saw->finalisasiPeriode($this->manajer, $this->periode);
        $this->assertSame(PeriodePenilaian::STATUS_SELESAI, $this->periode->fresh()->status);
    }

    public function test_finalisasi_menolak_saw_belum_dijalankan_dan_saw_usang_serta_menyentuh_updated_at(): void
    {
        $barista = $this->buatKaryawan('barista');
        $penilaian = $this->buatPenilaianLengkap($barista, $this->jabatanBarista, [
            'C1' => 60.0, 'C2' => 0.95, 'C3' => 0.90, 'C4' => 1.0, 'C5' => 4.0, 'C6' => 4.0,
        ]);

        // (a) SAW belum pernah dijalankan untuk jabatan barista -> SAW_BELUM_DIJALANKAN
        $this->harapkanAturanBisnis(
            AturanBisnisException::SAW_BELUM_DIJALANKAN,
            fn () => $this->saw->finalisasiPeriode($this->manajer, $this->periode)
        );

        // (i) Jalankan SAW lalu langsung finalisasi pada periode uji kedua tanpa mengubah apa pun -> berhasil
        $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);

        // (ii) Kasus di mana eksekusi SAW hanya mengubah nilai_normalisasi di detail_penilaian dan kolom hasil_dss tidak berubah:
        //      majukan waktu, ubah nilai_normalisasi menjadi 0 pada detail_penilaian, majukan waktu lagi, jalankan SAW ulang,
        //      lalu pastikan finalisasi tetap berhasil (updated_at pada hasil_dss ikut maju).
        $this->travelTo(Carbon::create(2026, 11, 5, 10, 5, 0, 'Asia/Jakarta'));
        DetailPenilaian::where('penilaian_id', $penilaian->id)->limit(1)->update(['nilai_normalisasi' => 0.0]);

        $this->travelTo(Carbon::create(2026, 11, 5, 10, 10, 0, 'Asia/Jakarta'));
        $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);

        // (iii) Ubah satu baris detail_penilaian SESUDAH SAW (majukan waktu dengan travelTo) -> SAW_USANG
        $this->travelTo(Carbon::create(2026, 11, 5, 10, 15, 0, 'Asia/Jakarta'));
        DetailPenilaian::where('penilaian_id', $penilaian->id)
            ->orderBy('id')
            ->firstOrFail()
            ->update(['keterangan' => 'Diubah sesudah SAW']);

        $this->harapkanAturanBisnis(
            AturanBisnisException::SAW_USANG,
            fn () => $this->saw->finalisasiPeriode($this->manajer, $this->periode)
        );

        // Setelah SAW dijalankan ulang pada waktu baru (tanpa perubahan nilai mentah, hanya menyegarkan),
        // langsung finalisasi tanpa mengubah apa pun -> berhasil!
        $this->travelTo(Carbon::create(2026, 11, 5, 10, 20, 0, 'Asia/Jakarta'));
        $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);
        $this->saw->finalisasiPeriode($this->manajer, $this->periode);

        $this->assertSame(PeriodePenilaian::STATUS_SELESAI, $this->periode->fresh()->status);
        $this->assertSame(Penilaian::STATUS_FINAL, $penilaian->fresh()->status);
    }

    public function test_http_finalisasi_menampilkan_pesan_kilat_bukan_500(): void
    {
        $this->withoutVite();

        $barista = $this->buatKaryawan('barista');
        $this->buatPenilaianLengkap($barista, $this->jabatanBarista, [
            'C1' => 60.0, 'C2' => 0.95, 'C3' => 0.90, 'C4' => 1.0, 'C5' => 4.0, 'C6' => 4.0,
        ]);

        // Belum menjalankan SAW -> POST /penilaian/periode/{periode}/finalisasi mengembalikan redirect + pesan kilat (bukan 500)
        $this->actingAs($this->manajer)
            ->from(route('penilaian.index', ['periode_id' => $this->periode->id]))
            ->post(route('penilaian.finalisasi', $this->periode))
            ->assertRedirect(route('penilaian.index', ['periode_id' => $this->periode->id]))
            ->assertSessionHas('galat_kode', AturanBisnisException::SAW_BELUM_DIJALANKAN)
            ->assertSessionHas('galat');

        // Permintaan JSON juga dipetakan ke 422 oleh PemetaanGalat bawaan
        $this->actingAs($this->manajer)
            ->postJson(route('penilaian.finalisasi', $this->periode))
            ->assertStatus(422)
            ->assertJsonPath('kode', AturanBisnisException::SAW_BELUM_DIJALANKAN);
    }

    public function test_finalisasi_menolak_periode_tanpa_penilaian_yang_diperingkat_sesuai_r13c1(): void
    {
        $this->withoutVite();

        // (ii) Periode tanpa penilaian sama sekali ditolak dengan TIDAK_ADA_YANG_DIPERINGKAT; status tidak berubah
        $this->harapkanAturanBisnis(
            AturanBisnisException::TIDAK_ADA_YANG_DIPERINGKAT,
            fn () => $this->saw->finalisasiPeriode($this->manajer, $this->periode)
        );
        $this->assertSame(PeriodePenilaian::STATUS_DRAFT, $this->periode->fresh()->status);

        // (i) Semua penilaian gugur data otomatis ditolak dengan TIDAK_ADA_YANG_DIPERINGKAT; status periode & penilaian tidak berubah
        $baristaGugur1 = $this->buatKaryawan('barista', ['nama' => 'Barista Gugur 1']);
        $baristaGugur2 = $this->buatKaryawan('barista', ['nama' => 'Barista Gugur 2']);
        $penilaianGugur1 = $this->buatPenilaianLengkap($baristaGugur1, $this->jabatanBarista, [
            'C1' => null, 'C2' => 0.95, 'C3' => 0.90, 'C4' => 1.0,
        ]);
        $penilaianGugur2 = $this->buatPenilaianLengkap($baristaGugur2, $this->jabatanBarista, [
            'C1' => 60.0, 'C2' => null, 'C3' => 0.90, 'C4' => 1.0,
        ]);

        $this->harapkanAturanBisnis(
            AturanBisnisException::TIDAK_ADA_YANG_DIPERINGKAT,
            fn () => $this->saw->finalisasiPeriode($this->manajer, $this->periode)
        );
        $this->assertSame(PeriodePenilaian::STATUS_DRAFT, $this->periode->fresh()->status);
        $this->assertSame(Penilaian::STATUS_DRAFT, $penilaianGugur1->fresh()->status);
        $this->assertSame(Penilaian::STATUS_DRAFT, $penilaianGugur2->fresh()->status);

        // (iv) Galat TIDAK_ADA_YANG_DIPERINGKAT melalui HTTP tampil sebagai pesan kilat, bukan 500
        $this->actingAs($this->manajer)
            ->from(route('penilaian.index', ['periode_id' => $this->periode->id]))
            ->post(route('penilaian.finalisasi', $this->periode))
            ->assertRedirect(route('penilaian.index', ['periode_id' => $this->periode->id]))
            ->assertSessionHas('galat_kode', AturanBisnisException::TIDAK_ADA_YANG_DIPERINGKAT)
            ->assertSessionHas('galat');

        // (iii) Satu penilaian yang ikut peringkat tetap berperilaku seperti sebelumnya (menuntut SAW, lalu berhasil difinalisasi)
        $baristaLolos = $this->buatKaryawan('barista', ['nama' => 'Barista Lolos Penuh']);
        $penilaianLolos = $this->buatPenilaianLengkap($baristaLolos, $this->jabatanBarista, [
            'C1' => 58.0, 'C2' => 0.95, 'C3' => 0.92, 'C4' => 1.0, 'C5' => 4.2, 'C6' => 4.0,
        ]);

        $this->harapkanAturanBisnis(
            AturanBisnisException::SAW_BELUM_DIJALANKAN,
            fn () => $this->saw->finalisasiPeriode($this->manajer, $this->periode)
        );

        $this->saw->hitungJabatan($this->manajer, $this->periode, $this->jabatanBarista);
        $this->saw->finalisasiPeriode($this->manajer, $this->periode);

        $this->assertSame(PeriodePenilaian::STATUS_SELESAI, $this->periode->fresh()->status);
        $this->assertSame(Penilaian::STATUS_FINAL, $penilaianLolos->fresh()->status);
        $this->assertSame(Penilaian::STATUS_FINAL, $penilaianGugur1->fresh()->status);
        $this->assertSame(Penilaian::STATUS_FINAL, $penilaianGugur2->fresh()->status);
    }
}
