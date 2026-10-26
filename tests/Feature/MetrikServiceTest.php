<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\DetailPenilaian;
use App\Models\IzinPulangAwal;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Menu;
use App\Models\PengerjaanPesanan;
use App\Models\Penilaian;
use App\Models\PeriodePenilaian;
use App\Models\Pesanan;
use App\Models\Shift;
use App\Services\KlasifikasiService;
use App\Services\MetrikService;
use Database\Seeders\JabatanSeeder;
use Database\Seeders\KriteriaSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class MetrikServiceTest extends TestCase
{
    use MembuatData;

    private MetrikService $metrik;
    private Menu $menu;
    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Memakai seeder asli supaya MetrikService diuji terhadap kode kriteria yang benar-benar dipakai.
        $this->seed(JabatanSeeder::class);
        $this->seed(KriteriaSeeder::class);

        $this->metrik = app(MetrikService::class);
        $this->menu = $this->buatMenu('Kopi Uji', 20000);

        config([
            'koat.penilaian.min_shift' => 8,
            'koat.penilaian.min_item' => 30,
            'koat.penilaian.kecualikan_outlier' => true,
            'koat.penilaian.kredit_pulang_awal_tanpa_izin' => 0.5,
            'koat.izin.maks_retroaktif_hari' => 2,
        ]);

        $this->travelTo(Carbon::create(2026, 11, 10, 9, 0, 0, 'Asia/Jakarta'));
    }

    private function dari(): Carbon
    {
        return Carbon::parse('2026-10-01', 'Asia/Jakarta');
    }

    private function sampai(): Carbon
    {
        return Carbon::parse('2026-10-31', 'Asia/Jakarta');
    }

    private function jabatan(string $kode): Jabatan
    {
        return Jabatan::where('kode', $kode)->firstOrFail();
    }

    private function waktu(string $w): Carbon
    {
        return Carbon::parse($w, 'Asia/Jakarta');
    }

    // ------------------------------------------------------------ pembantu data

    private function hari(Karyawan $k, string $tanggal, string $status = 'hadir', bool $terlambat = false, bool $pulangAwal = false): JadwalKerja
    {
        $shift = Shift::firstOrCreate(
            ['nama' => 'Uji Metrik'],
            ['jam_mulai' => '07:00:00', 'jam_selesai' => '13:00:00', 'toleransi_terlambat_menit' => 15]
        );

        $jadwal = new JadwalKerja();
        $jadwal->fill(['karyawan_id' => $k->id, 'shift_id' => $shift->id, 'tanggal' => $tanggal])->save();
        $jadwal->forceFill(['status' => $status])->save();

        if ($status === JadwalKerja::STATUS_HADIR) {
            $absensi = Absensi::create([
                'jadwal_kerja_id' => $jadwal->id,
                'karyawan_id' => $k->id,
                'waktu_masuk' => $this->waktu("{$tanggal} 07:00:00"),
                'terlambat' => $terlambat,
                'keterlambatan_menit' => $terlambat ? 20 : 0,
            ]);
            $absensi->forceFill([
                'waktu_pulang' => $this->waktu("{$tanggal} 13:00:00"),
                'pulang_awal' => $pulangAwal,
            ])->save();
        }

        return $jadwal;
    }

    private function izinPulangAwal(JadwalKerja $jadwal, string $status): IzinPulangAwal
    {
        $izin = new IzinPulangAwal();
        $izin->fill([
            'karyawan_id' => $jadwal->karyawan_id,
            'jadwal_kerja_id' => $jadwal->id,
            'kategori_alasan' => IzinPulangAwal::ALASAN_KELUARGA,
        ]);
        $izin->forceFill(['status' => $status])->save();

        return $izin;
    }

    /** Pesanan selesai dengan satu baris menu berjumlah $item. */
    private function pesananDenganItem(int $item, string $created = '2026-10-05 08:00:00'): Pesanan
    {
        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => 'MT-'.++$this->urut, 'sumber' => 'kasir', 'total' => 0]);
        $pesanan->forceFill([
            'status' => Pesanan::STATUS_SELESAI,
            'dikonfirmasi_at' => $this->waktu($created),
            'created_at' => $this->waktu($created),
        ])->save();

        DB::table('detail_pesanan')->insert([
            'pesanan_id' => $pesanan->id,
            'menu_id' => $this->menu->id,
            'jumlah' => $item,
            'harga_satuan' => 20000,
            'subtotal' => 20000 * $item,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $pesanan;
    }

    private function pengerjaanSelesai(
        Karyawan $barista,
        string $mulai,
        int $item,
        int $durasi,
        bool $outlier = false,
        ?int $remakeDariId = null,
        ?string $kategoriRemake = null,
        ?Pesanan $pesanan = null
    ): PengerjaanPesanan {
        $pesanan ??= $this->pesananDenganItem($item, $mulai);
        $waktu = $this->waktu($mulai);

        $baris = new PengerjaanPesanan();
        $baris->forceFill([
            'pesanan_id' => $pesanan->id,
            'barista_id' => $barista->id,
            'waktu_mulai' => $waktu,
            'waktu_selesai' => $waktu->copy()->addSeconds($durasi),
            'status' => PengerjaanPesanan::STATUS_SELESAI,
            'durasi_detik' => $durasi,
            'is_outlier' => $outlier,
            'remake_dari_id' => $remakeDariId,
            'alasan_remake' => $remakeDariId === null ? null : 'Salah rasa',
            'kategori_remake' => $kategoriRemake,
        ])->save();

        return $baris;
    }

    private function pesananKasir(Karyawan $kasir, string $status = 'selesai', ?string $voidKategori = null, string $created = '2026-10-10 10:00:00'): Pesanan
    {
        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => 'MT-'.++$this->urut, 'kasir_id' => $kasir->id, 'sumber' => 'kasir', 'total' => 0]);
        $atribut = ['status' => $status, 'created_at' => $this->waktu($created)];

        if ($status === Pesanan::STATUS_VOID) {
            $atribut += ['void_at' => $this->waktu($created), 'void_oleh' => $kasir->id, 'void_alasan' => 'Salah input', 'void_kategori' => $voidKategori];
        }

        $pesanan->forceFill($atribut)->save();

        return $pesanan;
    }

    // ------------------------------------------------------------ kehadiran dan tepat waktu

    public function test_kehadiran_dan_tepat_waktu_dengan_izin_netral_dan_pulang_awal_setengah(): void
    {
        $barista = $this->buatKaryawan('barista');

        foreach (range(1, 8) as $d) {
            $this->hari($barista, sprintf('2026-10-%02d', $d), 'hadir', terlambat: in_array($d, [3, 4], true));
        }
        $this->hari($barista, '2026-10-09', 'hadir', pulangAwal: true);                       // pulang awal tanpa izin
        $dgnIzin = $this->hari($barista, '2026-10-10', 'hadir', pulangAwal: true);            // pulang awal, izin disetujui
        $this->izinPulangAwal($dgnIzin, IzinPulangAwal::STATUS_DISETUJUI);
        $this->hari($barista, '2026-10-12', 'alpa');
        $this->hari($barista, '2026-10-13', 'izin');                                          // izin penuh: netral

        $hasil = $this->metrik->hitung($barista->id, $this->jabatan('barista'), $this->dari(), $this->sampai());

        // hadir 10, alpa 1, izin dikecualikan -> penyebut 11; pulang awal tanpa izin 1 -> (10 - 0,5) / 11
        $this->assertEqualsWithDelta(9.5 / 11, $hasil['C2']['nilai'], 0.0000001);
        $this->assertSame(11, $hasil['C2']['sampel']);
        $this->assertStringContainsString('izin 1 hari dikecualikan', $hasil['C2']['keterangan']);

        // hadir 10, dua terlambat -> 8 / 10
        $this->assertEqualsWithDelta(0.8, $hasil['C3']['nilai'], 0.0000001);
        $this->assertSame(10, $hasil['C3']['sampel']);
    }

    public function test_izin_pulang_awal_yang_ditolak_atau_menunggu_tidak_membebaskan_pengurangan(): void
    {
        $barista = $this->buatKaryawan('barista');

        foreach (range(1, 6) as $d) {
            $this->hari($barista, sprintf('2026-10-%02d', $d));
        }
        $ditolak = $this->hari($barista, '2026-10-07', 'hadir', pulangAwal: true);
        $menunggu = $this->hari($barista, '2026-10-08', 'hadir', pulangAwal: true);
        $this->izinPulangAwal($ditolak, IzinPulangAwal::STATUS_DITOLAK);
        $this->izinPulangAwal($menunggu, IzinPulangAwal::STATUS_MENUNGGU);

        $hasil = $this->metrik->hitung($barista->id, $this->jabatan('barista'), $this->dari(), $this->sampai());

        // 8 hadir, dua pulang awal tanpa izin yang disetujui -> (8 - 2 x 0,5) / 8 = 0,875
        $this->assertEqualsWithDelta(0.875, $hasil['C2']['nilai'], 0.0000001);
    }

    public function test_data_kurang_dari_minimum_menghasilkan_null_bukan_nol(): void
    {
        $barista = $this->buatKaryawan('barista');

        foreach (range(1, 5) as $d) {
            $this->hari($barista, sprintf('2026-10-%02d', $d));
        }

        $hasil = $this->metrik->hitung($barista->id, $this->jabatan('barista'), $this->dari(), $this->sampai());

        $this->assertNull($hasil['C2']['nilai']);
        $this->assertSame(5, $hasil['C2']['sampel']);
        $this->assertNull($hasil['C3']['nilai']);
        $this->assertSame(5, $hasil['C3']['sampel']);
        $this->assertNull($hasil['C1']['nilai']);
        $this->assertSame(0, $hasil['C1']['sampel']);
        $this->assertNull($hasil['C4']['nilai']);
    }

    public function test_kriteria_otomatis_per_jabatan_dan_kriteria_manual_serta_nonaktif_tidak_dihitung(): void
    {
        $barista = $this->buatKaryawan('barista');
        $kasir = $this->buatKaryawan('kasir');

        $hasilBarista = $this->metrik->hitung($barista->id, $this->jabatan('barista'), $this->dari(), $this->sampai());
        $hasilKasir = $this->metrik->hitung($kasir->id, $this->jabatan('kasir'), $this->dari(), $this->sampai());

        $this->assertSame(['C1', 'C2', 'C3', 'C4'], array_keys($hasilBarista));
        $this->assertSame(['C2', 'C3', 'C4'], array_keys($hasilKasir)); // C1 kasir nonaktif, C5 dan C6 manual
    }

    // ------------------------------------------------------------ durasi per item

    public function test_durasi_per_item_mengecualikan_outlier_remake_dilepas_orang_lain_dan_di_luar_periode(): void
    {
        $x = $this->buatKaryawan('barista');
        $y = $this->buatKaryawan('barista');

        $normal = [];
        foreach (range(1, 10) as $i) {
            $normal[] = $this->pengerjaanSelesai($x, sprintf('2026-10-%02d 08:00:00', $i), 4, 240);
        }

        $this->pengerjaanSelesai($x, '2026-10-11 08:00:00', 2, 2000, outlier: true);              // outlier
        $this->pengerjaanSelesai($y, '2026-10-11 09:00:00', 4, 100);                              // barista lain
        $this->pengerjaanSelesai($x, '2026-09-30 08:00:00', 4, 300);                              // di luar periode
        $this->pengerjaanSelesai($x, '2026-10-12 08:00:00', 4, 999, remakeDariId: $normal[0]->id); // baris remake

        $dilepas = new PengerjaanPesanan();
        $dilepas->forceFill([
            'pesanan_id' => $this->pesananDenganItem(4)->id,
            'barista_id' => $x->id,
            'waktu_mulai' => $this->waktu('2026-10-13 08:00:00'),
            'status' => PengerjaanPesanan::STATUS_DILEPAS,
        ])->save();

        $hasil = $this->metrik->hitung($x->id, $this->jabatan('barista'), $this->dari(), $this->sampai());

        // 10 pengerjaan x 4 item, masing-masing 240 detik -> 2400 / 40 = 60 detik per item
        $this->assertEqualsWithDelta(60.0, $hasil['C1']['nilai'], 0.0000001);
        $this->assertSame(40, $hasil['C1']['sampel']);
        $this->assertStringContainsString('1 pengerjaan outlier dikecualikan', $hasil['C1']['keterangan']);
    }

    public function test_outlier_bisa_diikutkan_lewat_config(): void
    {
        config(['koat.penilaian.kecualikan_outlier' => false]);

        $x = $this->buatKaryawan('barista');

        foreach (range(1, 10) as $i) {
            $this->pengerjaanSelesai($x, sprintf('2026-10-%02d 08:00:00', $i), 4, 240);
        }
        $this->pengerjaanSelesai($x, '2026-10-11 08:00:00', 2, 2000, outlier: true);

        $hasil = $this->metrik->hitung($x->id, $this->jabatan('barista'), $this->dari(), $this->sampai());

        // (2400 + 2000) / (40 + 2)
        $this->assertEqualsWithDelta(4400 / 42, $hasil['C1']['nilai'], 0.0000001);
        $this->assertSame(42, $hasil['C1']['sampel']);
        $this->assertStringContainsString('1 pengerjaan outlier ikut dihitung', $hasil['C1']['keterangan']);
    }

    public function test_durasi_null_bila_item_kurang_dari_minimum(): void
    {
        $x = $this->buatKaryawan('barista');

        foreach (range(1, 5) as $i) {
            $this->pengerjaanSelesai($x, sprintf('2026-10-%02d 08:00:00', $i), 4, 240); // 20 item
        }

        $hasil = $this->metrik->hitung($x->id, $this->jabatan('barista'), $this->dari(), $this->sampai());

        $this->assertNull($hasil['C1']['nilai']);
        $this->assertSame(20, $hasil['C1']['sampel']);
    }

    // ------------------------------------------------------------ laju remake

    public function test_laju_remake_hanya_menghitung_salah_buat_untuk_barista_asal_dalam_periode(): void
    {
        $x = $this->buatKaryawan('barista');
        $y = $this->buatKaryawan('barista');

        $asal = [];
        foreach (range(1, 10) as $i) {
            $asal[] = $this->pengerjaanSelesai($x, sprintf('2026-10-%02d 08:00:00', $i), 4, 240);
        }
        $asalOutlier = $this->pengerjaanSelesai($x, '2026-10-11 08:00:00', 2, 2000, outlier: true); // tetap dihitung sebagai item dikerjakan

        $remake = fn (PengerjaanPesanan $a, ?string $kategori) => $this->pengerjaanSelesai(
            $y,
            '2026-10-20 08:00:00',
            4,
            200,
            remakeDariId: $a->id,
            kategoriRemake: $kategori,
            pesanan: Pesanan::findOrFail($a->pesanan_id)
        );

        $remake($asal[0], KlasifikasiService::REMAKE_SALAH_BUAT);            // dihitung: 4 item
        $remake($asal[1], KlasifikasiService::REMAKE_SALAH_BUAT);            // dihitung: 4 item
        $remake($asal[2], KlasifikasiService::REMAKE_PERMINTAAN_PELANGGAN);  // bukan kesalahan
        $remake($asal[3], null);                                             // belum dikategorikan: tidak dihitung

        $luar = $this->pengerjaanSelesai($x, '2026-09-30 08:00:00', 4, 240);
        $remake($luar, KlasifikasiService::REMAKE_SALAH_BUAT);               // asal di luar periode: tidak dihitung

        $hasilX = $this->metrik->hitung($x->id, $this->jabatan('barista'), $this->dari(), $this->sampai());
        $hasilY = $this->metrik->hitung($y->id, $this->jabatan('barista'), $this->dari(), $this->sampai());

        // 8 item remake dari 42 item dikerjakan (40 + 2 outlier), per 100 item
        $this->assertEqualsWithDelta(8 / 42 * 100, $hasilX['C4']['nilai'], 0.0000001);
        $this->assertSame(42, $hasilX['C4']['sampel']);

        // Y hanya membuat ulang: tidak ada pengerjaan asli, jadi data tidak cukup dan remake tidak menjadi miliknya
        $this->assertNull($hasilY['C4']['nilai']);
        $this->assertSame(0, $hasilY['C4']['sampel']);
    }

    // ------------------------------------------------------------ rasio tanpa void (kasir)

    public function test_rasio_tanpa_void_hanya_menghitung_void_salah_input(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $lain = $this->buatKaryawan('kasir');

        foreach (range(1, 3) as $i) {
            $this->pesananKasir($kasir, Pesanan::STATUS_VOID, KlasifikasiService::VOID_SALAH_INPUT);
        }
        $this->pesananKasir($kasir, Pesanan::STATUS_VOID, KlasifikasiService::VOID_PELANGGAN_BATAL);
        $this->pesananKasir($kasir, Pesanan::STATUS_VOID, null); // belum dikategorikan: tidak dihitung
        foreach (range(1, 35) as $i) {
            $this->pesananKasir($kasir);
        }
        foreach (range(1, 10) as $i) {
            $this->pesananKasir($lain);
        }
        $this->pesananKasir($kasir, Pesanan::STATUS_SELESAI, null, '2026-09-30 10:00:00'); // di luar periode

        $hasil = $this->metrik->hitung($kasir->id, $this->jabatan('kasir'), $this->dari(), $this->sampai());
        $hasilLain = $this->metrik->hitung($lain->id, $this->jabatan('kasir'), $this->dari(), $this->sampai());

        // 40 pesanan, 3 void salah input -> 1 - 3/40
        $this->assertEqualsWithDelta(0.925, $hasil['C4']['nilai'], 0.0000001);
        $this->assertSame(40, $hasil['C4']['sampel']);
        $this->assertNull($hasilLain['C4']['nilai']); // 10 pesanan < minimum
        $this->assertSame(10, $hasilLain['C4']['sampel']);
    }

    // ------------------------------------------------------------ hambatan

    public function test_hambatan_kosong_bila_semua_beres_dan_periode_sudah_final(): void
    {
        $barista = $this->buatKaryawan('barista');
        $this->hari($barista, '2026-10-01');

        $this->assertSame([], $this->metrik->hambatan($this->dari(), $this->sampai()));
    }

    public function test_hambatan_mendaftar_semua_masalah_dengan_id_nya(): void
    {
        $barista = $this->buatKaryawan('barista');
        $kasir = $this->buatKaryawan('kasir');

        $basi = $this->hari($barista, '2026-10-20', 'dijadwalkan');
        $hadirIzin = $this->hari($kasir, '2026-10-21', 'hadir', pulangAwal: true);
        $izin = $this->izinPulangAwal($hadirIzin, IzinPulangAwal::STATUS_MENUNGGU);

        $asal = $this->pengerjaanSelesai($barista, '2026-10-22 08:00:00', 4, 240);
        $remake = $this->pengerjaanSelesai(
            $this->buatKaryawan('barista'),
            '2026-10-22 09:00:00',
            4,
            200,
            remakeDariId: $asal->id,
            pesanan: Pesanan::findOrFail($asal->pesanan_id)
        );
        $void = $this->pesananKasir($kasir, Pesanan::STATUS_VOID, null);

        $hambatan = collect($this->metrik->hambatan($this->dari(), $this->sampai()))->keyBy('kode');

        $this->assertSame(
            ['izin_belum_diputuskan', 'jadwal_belum_ditandai', 'remake_belum_dikategorikan', 'void_belum_dikategorikan'],
            $hambatan->keys()->sort()->values()->all()
        );
        $this->assertSame([$basi->id], $hambatan['jadwal_belum_ditandai']['ids']);
        $this->assertSame([$izin->id], $hambatan['izin_belum_diputuskan']['ids']);
        $this->assertSame([$remake->id], $hambatan['remake_belum_dikategorikan']['ids']);
        $this->assertSame([$void->id], $hambatan['void_belum_dikategorikan']['ids']);
        $this->assertSame(1, $hambatan['void_belum_dikategorikan']['jumlah']);
    }

    public function test_periode_belum_final_selama_masa_koreksi_retroaktif(): void
    {
        $kodeHambatan = fn () => collect($this->metrik->hambatan($this->dari(), $this->sampai()))->pluck('kode')->all();

        $this->travelTo(Carbon::create(2026, 11, 2, 23, 59, 59, 'Asia/Jakarta'));
        $this->assertContains('periode_belum_final', $kodeHambatan());

        $this->travelTo(Carbon::create(2026, 11, 3, 0, 0, 0, 'Asia/Jakarta'));
        $this->assertNotContains('periode_belum_final', $kodeHambatan());
    }

    // ------------------------------------------------------------ menulis ke penilaian

    private function penilaian(Karyawan $karyawan, string $kodeJabatan, ?Karyawan $penilai = null): Penilaian
    {
        $periode = PeriodePenilaian::firstOrCreate(
            ['nama' => 'Oktober 2026'],
            ['tanggal_mulai' => '2026-10-01', 'tanggal_selesai' => '2026-10-31']
        );

        $penilaian = new Penilaian();
        $penilaian->fill([
            'periode_penilaian_id' => $periode->id,
            'karyawan_id' => $karyawan->id,
            'penilai_id' => ($penilai ?? $this->buatKaryawan('manajer'))->id,
            'jabatan_id' => $this->jabatan($kodeJabatan)->id,
        ])->save();

        return $penilaian;
    }

    private function detailPerKode(Penilaian $penilaian): \Illuminate\Support\Collection
    {
        return DetailPenilaian::query()->where('penilaian_id', $penilaian->id)->with('kriteria')->get()
            ->keyBy(fn ($d) => $d->kriteria->kode);
    }

    public function test_manajer_menulis_nilai_otomatis_ke_detail_penilaian_tanpa_menyentuh_kriteria_manual(): void
    {
        $manajer = $this->buatKaryawan('manajer');
        $barista = $this->buatKaryawan('barista');

        foreach (range(1, 10) as $d) {
            $this->hari($barista, sprintf('2026-10-%02d', $d));
        }

        $penilaian = $this->penilaian($barista, 'barista', $manajer);
        $keluaran = $this->metrik->tulisKePenilaian($manajer, $penilaian);

        $detail = $this->detailPerKode($penilaian);

        $this->assertSame(['C1', 'C2', 'C3', 'C4'], $detail->keys()->sort()->values()->all());
        $this->assertEqualsWithDelta(1.0, (float) $detail['C2']->nilai_mentah, 0.0001);
        $this->assertSame(10, $detail['C2']->jumlah_sampel);
        $this->assertNull($detail['C1']->nilai_mentah);          // data tidak cukup: NULL, bukan 0
        $this->assertSame(0, $detail['C1']->jumlah_sampel);
        $this->assertNotNull($detail['C1']->keterangan);
        $this->assertSame(['C1', 'C2', 'C3', 'C4'], array_keys($keluaran['hasil']));

        $log = AuditLog::where('aksi', 'penilaian.metrik')->firstOrFail();
        $this->assertSame($manajer->id, $log->karyawan_id);
        $this->assertSame($penilaian->id, $log->model_id);
    }

    public function test_menulis_ulang_idempoten_dan_mengosongkan_normalisasi(): void
    {
        $manajer = $this->buatKaryawan('manajer');
        $barista = $this->buatKaryawan('barista');

        foreach (range(1, 10) as $d) {
            $this->hari($barista, sprintf('2026-10-%02d', $d));
        }

        $penilaian = $this->penilaian($barista, 'barista', $manajer);
        $this->metrik->tulisKePenilaian($manajer, $penilaian);
        $this->metrik->tulisKePenilaian($manajer, $penilaian);

        $this->assertSame(4, DetailPenilaian::where('penilaian_id', $penilaian->id)->count());

        $c2 = $this->detailPerKode($penilaian)['C2'];
        $c2->forceFill(['nilai_normalisasi' => 0.5])->save();

        $this->hari($barista, '2026-10-20', 'alpa'); // data berubah: 10 hadir dari 11
        $this->metrik->tulisKePenilaian($manajer, $penilaian);

        $c2 = $this->detailPerKode($penilaian)['C2'];
        $this->assertEqualsWithDelta(10 / 11, (float) $c2->nilai_mentah, 0.0001);
        $this->assertSame(11, $c2->jumlah_sampel);
        $this->assertNull($c2->nilai_normalisasi);
        $this->assertSame(4, DetailPenilaian::where('penilaian_id', $penilaian->id)->count());
    }

    public function test_kasir_hanya_mendapat_tiga_baris_karena_kriteria_waktu_konfirmasi_nonaktif(): void
    {
        $manajer = $this->buatKaryawan('manajer');
        $kasir = $this->buatKaryawan('kasir');

        $penilaian = $this->penilaian($kasir, 'kasir', $manajer);
        $this->metrik->tulisKePenilaian($manajer, $penilaian);

        $this->assertSame(['C2', 'C3', 'C4'], $this->detailPerKode($penilaian)->keys()->sort()->values()->all());
    }

    public function test_hanya_manajer_dan_hanya_untuk_penilaian_draft(): void
    {
        $manajer = $this->buatKaryawan('manajer');
        $barista = $this->buatKaryawan('barista');
        $penilaian = $this->penilaian($barista, 'barista', $manajer);

        foreach ([$this->buatKaryawan('barista'), $this->buatKaryawan('admin')] as $bukanManajer) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->metrik->tulisKePenilaian($bukanManajer, $penilaian)
            );
        }
        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->metrik->tulisKePenilaian($this->buatKaryawan('manajer', ['is_active' => false]), $penilaian)
        );

        $penilaian->forceFill(['status' => Penilaian::STATUS_FINAL])->save();

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->metrik->tulisKePenilaian($manajer, $penilaian)
        );
        $this->assertSame(0, DetailPenilaian::where('penilaian_id', $penilaian->id)->count());
    }
}