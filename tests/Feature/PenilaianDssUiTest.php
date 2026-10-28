<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Kriteria;
use App\Models\PengerjaanPesanan;
use App\Models\Penilaian;
use App\Models\PeriodePenilaian;
use App\Models\Pesanan;
use App\Models\Shift;
use App\Services\PinService;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class PenilaianDssUiTest extends TestCase
{
    use MembuatData;

    private Jabatan $jabBarista;

    private Shift $shiftPagi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferensiSeeder::class);

        $this->jabBarista = Jabatan::where('kode', Jabatan::KODE_BARISTA)->firstOrFail();
        $this->shiftPagi = Shift::where('nama', 'Pagi')->firstOrFail();
    }

    public function test_otorisasi_halaman_penilaian_dan_audit_sejawat(): void
    {
        $admin = $this->buatKaryawan('admin');
        $manajer = $this->buatKaryawan('manajer');
        $barista = $this->buatKaryawan('barista');

        // Barista & admin ditolak masuk ke /penilaian (khusus manajer)
        $this->actingAs($barista)->get(route('penilaian.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('penilaian.index'))->assertForbidden();
        $this->actingAs($manajer)->get(route('penilaian.index'))->assertOk();

        // Manajer & barista ditolak masuk ke /admin/sejawat-audit (khusus admin)
        $this->actingAs($manajer)->get(route('sejawat.audit'))->assertForbidden();
        $this->actingAs($barista)->get(route('sejawat.audit'))->assertForbidden();
        $this->actingAs($admin)->get(route('sejawat.audit'))->assertOk();
    }

    public function test_alur_lengkap_penilaian_saw_finalisasi_dan_dashboard_privasi(): void
    {
        config([
            'koat.penilaian.min_shift' => 5,
            'koat.penilaian.min_item' => 3,
        ]);

        $this->travelTo(Carbon::create(2026, 11, 5, 10, 0, 0, 'Asia/Jakarta'));

        $admin = $this->buatKaryawan('admin', ['nama' => 'Admin Utama']);
        $manajer = $this->buatKaryawan('manajer', ['nama' => 'Manajer Satu']);
        $kasir = $this->buatKaryawan('kasir', ['nama' => 'Kasir Tunggal']);
        $barista1 = $this->buatKaryawan('barista', ['nama' => 'Barista Unggul']);
        $barista2 = $this->buatKaryawan('barista', ['nama' => 'Barista Madya']);
        $barista3 = $this->buatKaryawan('barista', ['nama' => 'Barista Pemula']);
        $menu = $this->buatMenu('Kopi Koat', 20000);

        // 1. Manajer membuat periode baru dari UI
        $this->actingAs($manajer)
            ->post(route('penilaian.periode.buat'), [
                'nama' => 'Oktober 2026',
                'tanggal_mulai' => '2026-10-01',
                'tanggal_selesai' => '2026-10-31',
            ])
            ->assertRedirect();

        $periode = PeriodePenilaian::where('nama', 'Oktober 2026')->firstOrFail();
        $this->assertSame(4, Penilaian::where('periode_penilaian_id', $periode->id)->count());

        // Siapkan jadwal & absensi hadir di 5 hari bersama agar memenuhi syarat overlap sejawat (D5) & min_shift
        foreach ([$barista1, $barista2, $barista3, $kasir] as $staf) {
            for ($hari = 1; $hari <= 5; $hari++) {
                $tgl = sprintf('2026-10-%02d', $hari);
                $jadwal = new JadwalKerja();
                $jadwal->fill([
                    'karyawan_id' => $staf->id,
                    'shift_id' => $this->shiftPagi->id,
                    'tanggal' => $tgl,
                ])->save();
                $jadwal->forceFill(['status' => JadwalKerja::STATUS_HADIR])->save();

                $absensi = Absensi::create([
                    'jadwal_kerja_id' => $jadwal->id,
                    'karyawan_id' => $staf->id,
                    'waktu_masuk' => Carbon::parse($tgl.' 08:00:00', 'Asia/Jakarta'),
                    'terlambat' => false,
                    'keterlambatan_menit' => 0,
                ]);
                $absensi->forceFill([
                    'waktu_pulang' => Carbon::parse($tgl.' 16:00:00', 'Asia/Jakarta'),
                    'pulang_awal' => false,
                ])->save();
            }
        }

        // Siapkan pesanan selesai untuk kasir & pengerjaan selesai untuk tiap barista agar C3 & C4 tidak null
        $urut = 0;
        foreach ([$barista1, $barista2, $barista3] as $b) {
            $waktuPesanan = Carbon::parse('2026-10-03 10:00:00', 'Asia/Jakarta');
            $pesanan = new Pesanan();
            $pesanan->fill(['kode' => 'UI-'.(++$urut), 'kasir_id' => $kasir->id, 'sumber' => 'kasir', 'total' => 100000]);
            $pesanan->forceFill([
                'status' => Pesanan::STATUS_SELESAI,
                'dikonfirmasi_at' => $waktuPesanan,
                'created_at' => $waktuPesanan,
            ])->save();

            DB::table('detail_pesanan')->insert([
                'pesanan_id' => $pesanan->id,
                'menu_id' => $menu->id,
                'jumlah' => 5,
                'harga_satuan' => 20000,
                'subtotal' => 100000,
                'created_at' => $waktuPesanan,
                'updated_at' => $waktuPesanan,
            ]);

            $pengerjaan = new PengerjaanPesanan();
            $pengerjaan->forceFill([
                'pesanan_id' => $pesanan->id,
                'barista_id' => $b->id,
                'waktu_mulai' => $waktuPesanan,
                'waktu_selesai' => $waktuPesanan->copy()->addSeconds(300),
                'status' => PengerjaanPesanan::STATUS_SELESAI,
                'durasi_detik' => 300,
                'is_outlier' => false,
            ])->save();
        }

        // 2. Kiosk sejawat: setiap staf dinilai oleh 3 rekan menggunakan PIN agar kuorum sejawat (D5) terpenuhi
        $pinService = app(PinService::class);
        $semuaStaf = [$barista1, $barista2, $barista3, $kasir];
        foreach ($semuaStaf as $staf) {
            $pinService->atur($staf->fresh(), '654321', $admin);
        }

        foreach ($semuaStaf as $dinilai) {
            $nilaiSkor = $dinilai->id === $barista1->id ? 5 : 4;
            foreach ($semuaStaf as $penilai) {
                if ($penilai->id === $dinilai->id) {
                    continue;
                }
                $this->post(route('sejawat.kirim'), [
                    'periode_penilaian_id' => $periode->id,
                    'putaran_ke' => 1,
                    'tanggal_mulai_putaran' => '2026-10-01',
                    'tanggal_selesai_putaran' => '2026-10-14',
                    'penilai_id' => $penilai->id,
                    'dinilai_id' => $dinilai->id,
                    'pin' => '654321',
                    'skor' => [
                        'membantu_rekan' => $nilaiSkor,
                        'serah_terima_rapi' => $nilaiSkor,
                        'komunikatif' => $nilaiSkor,
                        'suasana_kerja' => $nilaiSkor,
                    ],
                ])->assertSessionHas('sukses');
            }
        }

        // Admin dapat melihat rincian audit sejawat
        $this->actingAs($admin)
            ->get(route('sejawat.audit', ['periode_id' => $periode->id]))
            ->assertOk()
            ->assertSee('Barista Unggul')
            ->assertSee('Barista Madya');

        // 3. Manajer menghitung nilai otomatis C1-C4
        $this->actingAs($manajer)
            ->post(route('penilaian.hitung-otomatis', $periode))
            ->assertSessionHas('sukses');

        // 4. Manajer mencatat kejadian harian & mengisi C5/C6 manual untuk semua staf
        $skorPerStaf = [
            $barista1->id => [5, 5],
            $barista2->id => [4, 4],
            $barista3->id => [3, 3],
            $kasir->id => [4, 4],
        ];

        foreach ($skorPerStaf as $karyawanId => [$c5, $c6]) {
            $this->actingAs($manajer)
                ->post(route('penilaian.kejadian'), [
                    'karyawan_id' => $karyawanId,
                    'tipe' => 'positif',
                    'skor' => $c5,
                    'deskripsi' => 'Sangat rapi menjaga area kerja',
                    'tanggal_kejadian' => '2026-10-05',
                ])
                ->assertSessionHas('sukses');

            $penilaian = Penilaian::where('periode_penilaian_id', $periode->id)
                ->where('karyawan_id', $karyawanId)
                ->firstOrFail();

            $this->actingAs($manajer)
                ->post(route('penilaian.simpan-manual', $penilaian), [
                    'skor_c5' => $c5,
                    'catatan_c5' => 'Evaluasi kualitas bulanan',
                    'skor_manajer_c6' => $c6,
                    'catatan_c6' => 'Evaluasi kerja sama bulanan',
                ])
                ->assertSessionHas('sukses');
        }

        // 5. Manajer menjalankan perhitungan SAW dan finalisasi
        $this->actingAs($manajer)
            ->post(route('penilaian.saw', $periode))
            ->assertSessionHas('sukses');

        $this->actingAs($manajer)
            ->post(route('penilaian.finalisasi', $periode))
            ->assertSessionHas('sukses');

        // 6. Halaman laporan cetak menampilkan semua staf, ranking untuk barista (3 orang), tanpa ranking untuk kasir (1 orang)
        $this->actingAs($manajer)
            ->get(route('penilaian.laporan', $periode))
            ->assertOk()
            ->assertSee('Barista Unggul')
            ->assertSee('Kasir Tunggal')
            ->assertSee('Kelompok evaluasi kurang dari 3 orang (1 orang): hanya skor dan predikat yang ditampilkan tanpa peringkat.');

        // 7. Privasi Dashboard Kinerja: Barista Unggul HANYA melihat datanya sendiri, tidak melihat Barista Madya / Pemula
        $this->actingAs($barista1)
            ->get(route('kinerja.index', ['periode_id' => $periode->id]))
            ->assertOk()
            ->assertSee('Barista Unggul')
            ->assertSee('5.00')
            ->assertDontSee('Barista Madya')
            ->assertDontSee('Barista Pemula')
            ->assertDontSee('Kasir Tunggal');

        // 8. Manajer di Dashboard Kinerja melihat seluruh karyawan
        $this->actingAs($manajer)
            ->get(route('kinerja.index', ['periode_id' => $periode->id]))
            ->assertOk()
            ->assertSee('Barista Unggul')
            ->assertSee('Barista Madya')
            ->assertSee('Barista Pemula')
            ->assertSee('Kasir Tunggal');
    }

    public function test_manajer_dapat_mengubah_bobot_kriteria_dari_ui(): void
    {
        $manajer = $this->buatKaryawan('manajer');
        $kriteriaBarista = Kriteria::where('jabatan_id', $this->jabBarista->id)->aktif()->orderBy('kode')->get();

        $bobotBaru = [];
        $nilai = [0.20, 0.20, 0.20, 0.15, 0.15, 0.10];
        foreach ($kriteriaBarista->values() as $idx => $kr) {
            $bobotBaru[$kr->kode] = $nilai[$idx];
        }

        $this->actingAs($manajer)
            ->post(route('penilaian.bobot', $this->jabBarista), [
                'bobot' => $bobotBaru,
                'alasan' => 'Penyesuaian fokus kecepatan & kualitas',
            ])
            ->assertSessionHas('sukses');
    }
}
