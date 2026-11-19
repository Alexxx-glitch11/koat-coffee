<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Models\Shift;
use App\Services\AntreanService;
use App\Services\PinService;
use App\Services\RemakeService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class RemakeServiceTest extends TestCase
{
    use MembuatData;

    private RemakeService $remake;
    private AntreanService $antrean;
    private string $pinUji = '4827';

    protected function setUp(): void
    {
        parent::setUp();

        $this->remake = app(RemakeService::class);
        $this->antrean = app(AntreanService::class);

        // Waktu dibekukan supaya batas menit dan durasi deterministik.
        $this->travelTo(Carbon::create(2026, 10, 15, 10, 0, 0, 'Asia/Jakarta'));
    }

    private function baristaHadir(): Karyawan
    {
        $barista = $this->buatKaryawan('barista');
        app(PinService::class)->atur($barista, $this->pinUji);

        $shift = Shift::firstOrCreate(
            ['nama' => 'Uji'],
            ['jam_mulai' => '07:00:00', 'jam_selesai' => '13:00:00', 'toleransi_terlambat_menit' => 15]
        );

        $jadwal = new JadwalKerja();
        $jadwal->fill([
            'karyawan_id' => $barista->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
        ])->save();

        Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $barista->id,
            'waktu_masuk' => now()->subHour(),
        ]);

        return $barista->fresh();
    }

    /**
     * @return array{0: Pesanan, 1: PengerjaanPesanan}
     */
    private function pesananSelesai(Karyawan $baristaAsal, int $menitLalu, string $kode): array
    {
        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => $kode, 'sumber' => 'kasir', 'total' => 0]);
        $pesanan->forceFill([
            'status' => Pesanan::STATUS_SELESAI,
            'dikonfirmasi_at' => now()->subMinutes($menitLalu + 20),
        ])->save();

        $asal = new PengerjaanPesanan();
        $asal->forceFill([
            'pesanan_id' => $pesanan->id,
            'barista_id' => $baristaAsal->id,
            'waktu_mulai' => now()->subMinutes($menitLalu + 5),
            'waktu_selesai' => now()->subMinutes($menitLalu),
            'status' => PengerjaanPesanan::STATUS_SELESAI,
            'durasi_detik' => 300,
        ])->save();

        return [$pesanan, $asal];
    }

    private function pesananDenganStatus(string $status, string $kode): Pesanan
    {
        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => $kode, 'sumber' => 'kasir', 'total' => 0]);
        $pesanan->forceFill(['status' => $status, 'dikonfirmasi_at' => now()->subMinutes(30)])->save();

        return $pesanan;
    }

    public function test_kasir_dapat_mencatat_remake(): void
    {
        $a = $this->baristaHadir();
        $kasir = $this->buatKaryawan('kasir');
        [$pesanan] = $this->pesananSelesai($a, 10, 'RM-1');
        $konfirmasiAwal = $pesanan->fresh()->dikonfirmasi_at->toDateTimeString();

        $hasil = $this->remake->catat($pesanan, $kasir, '  Kopi tumpah  ');

        $segar = $pesanan->fresh();
        $this->assertSame(Pesanan::STATUS_ANTRE, $hasil->status);
        $this->assertSame(Pesanan::STATUS_ANTRE, $segar->status);
        $this->assertNotNull($segar->remake_at);
        $this->assertSame($kasir->id, $segar->remake_oleh);
        $this->assertSame('Kopi tumpah', $segar->remake_alasan);
        // Waktu konfirmasi tidak berubah: itulah yang membuat remake didahulukan.
        $this->assertSame($konfirmasiAwal, $segar->dikonfirmasi_at->toDateTimeString());
    }

    public function test_manajer_ditolak_mencatat_remake(): void
    {
        $a = $this->baristaHadir();
        [$pesanan] = $this->pesananSelesai($a, 10, 'RM-1');

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->remake->catat($pesanan, $this->buatKaryawan('manajer'), 'Komplain rasa')
        );

        $this->assertSame(Pesanan::STATUS_SELESAI, $pesanan->fresh()->status);
    }

    public function test_peran_lain_dan_akun_nonaktif_ditolak(): void
    {
        $a = $this->baristaHadir();
        [$pesanan] = $this->pesananSelesai($a, 10, 'RM-1');

        $ditolak = [
            $this->buatKaryawan('barista'),
            $this->buatKaryawan('admin'),
            $this->buatKaryawan('kasir', ['is_active' => false]),
        ];

        foreach ($ditolak as $pelaku) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->remake->catat($pesanan, $pelaku, 'Salah rasa')
            );
        }

        $segar = $pesanan->fresh();
        $this->assertSame(Pesanan::STATUS_SELESAI, $segar->status);
        $this->assertNull($segar->remake_at);
    }

    public function test_alasan_wajib(): void
    {
        $a = $this->baristaHadir();
        $kasir = $this->buatKaryawan('kasir');
        [$pesanan] = $this->pesananSelesai($a, 10, 'RM-1');

        foreach (['', '   ', 'abcd'] as $buruk) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::ALASAN_WAJIB,
                fn () => $this->remake->catat($pesanan, $kasir, $buruk)
            );
        }

        $this->assertSame(Pesanan::STATUS_SELESAI, $pesanan->fresh()->status);
    }

    public function test_hanya_pesanan_selesai_yang_bisa_di_remake(): void
    {
        $kasir = $this->buatKaryawan('kasir');

        foreach ([
            Pesanan::STATUS_MENUNGGU_KONFIRMASI,
            Pesanan::STATUS_ANTRE,
            Pesanan::STATUS_DIPROSES,
            Pesanan::STATUS_VOID,
        ] as $i => $status) {
            $pesanan = $this->pesananDenganStatus($status, 'ST-'.$i);

            $this->harapkanAturanBisnis(
                AturanBisnisException::STATUS_TIDAK_VALID,
                fn () => $this->remake->catat($pesanan, $kasir, 'Salah rasa')
            );

            $this->assertSame($status, $pesanan->fresh()->status);
        }
    }

    public function test_pesanan_selesai_tanpa_pengerjaan_selesai_ditolak(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = $this->pesananDenganStatus(Pesanan::STATUS_SELESAI, 'TANPA-KERJA');

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->remake->catat($pesanan, $kasir, 'Salah rasa')
        );

        $this->assertSame(Pesanan::STATUS_SELESAI, $pesanan->fresh()->status);
    }

    public function test_batas_tepat_diterima_dan_lewat_sedetik_ditolak(): void
    {
        $a = $this->baristaHadir();
        $kasir = $this->buatKaryawan('kasir');
        $this->assertSame(60, (int) config('koat.remake.batas_menit'));

        [$tepat] = $this->pesananSelesai($a, 60, 'RM-60');
        $this->remake->catat($tepat, $kasir, 'Tepat di batas');
        $this->assertSame(Pesanan::STATUS_ANTRE, $tepat->fresh()->status);

        [$lewat] = $this->pesananSelesai($a, 60, 'RM-60B');
        $this->travelTo(now()->addSecond());

        $this->harapkanAturanBisnis(
            AturanBisnisException::REMAKE_LEWAT_BATAS,
            fn () => $this->remake->catat($lewat, $kasir, 'Terlambat sedetik')
        );
        $this->assertSame(Pesanan::STATUS_SELESAI, $lewat->fresh()->status);
    }

    public function test_batas_mengikuti_konfigurasi(): void
    {
        config(['koat.remake.batas_menit' => 30]);

        $a = $this->baristaHadir();
        $kasir = $this->buatKaryawan('kasir');

        [$dalam] = $this->pesananSelesai($a, 29, 'RM-29');
        $this->remake->catat($dalam, $kasir, 'Masih dalam batas');
        $this->assertSame(Pesanan::STATUS_ANTRE, $dalam->fresh()->status);

        [$luar] = $this->pesananSelesai($a, 31, 'RM-31');
        $this->harapkanAturanBisnis(
            AturanBisnisException::REMAKE_LEWAT_BATAS,
            fn () => $this->remake->catat($luar, $kasir, 'Di luar batas')
        );
    }

    public function test_remake_ganda_ditolak_selama_masih_antre(): void
    {
        $a = $this->baristaHadir();
        $kasir = $this->buatKaryawan('kasir');
        [$pesanan] = $this->pesananSelesai($a, 10, 'RM-1');

        $this->remake->catat($pesanan, $kasir, 'Salah rasa');

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->remake->catat($pesanan, $kasir, 'Dicatat dua kali')
        );
    }

    public function test_klaim_remake_mewarisi_asal_dan_alasan_serta_didahulukan(): void
    {
        $a = $this->baristaHadir();
        $b = $this->baristaHadir();
        $kasir = $this->buatKaryawan('kasir');
        [$pesanan, $asal] = $this->pesananSelesai($a, 10, 'RM-LAMA');

        // Pesanan baru yang dikonfirmasi belakangan: remake harus tetap di depannya.
        $baru = $this->pesananDenganStatus(Pesanan::STATUS_ANTRE, 'BARU');
        $baru->forceFill(['dikonfirmasi_at' => now()->subMinute()])->save();

        $this->remake->catat($pesanan, $kasir, 'Kopi tumpah');
        $kerja = $this->antrean->klaimBerikutnya($b, $this->pinUji);

        $this->assertSame($pesanan->id, $kerja->pesanan_id);
        $this->assertSame($asal->id, $kerja->remake_dari_id);
        $this->assertSame('Kopi tumpah', $kerja->alasan_remake);
        $this->assertSame(Pesanan::STATUS_DIPROSES, $pesanan->fresh()->status);
        $this->assertSame(Pesanan::STATUS_ANTRE, $baru->fresh()->status);
        // Remake dihitung untuk barista asal, bukan yang membuat ulang.
        $this->assertSame($a->id, $kerja->remakeDari->barista_id);
    }

    public function test_remake_yang_dilepas_lalu_diklaim_barista_lain_tetap_remake(): void
    {
        $a = $this->baristaHadir();
        $b = $this->baristaHadir();
        $c = $this->baristaHadir();
        $kasir = $this->buatKaryawan('kasir');
        [$pesanan, $asal] = $this->pesananSelesai($a, 10, 'RM-1');

        $this->remake->catat($pesanan, $kasir, 'Rasa hambar');
        $kerjaB = $this->antrean->klaimBerikutnya($b, $this->pinUji);
        $this->antrean->lepas($b, $kerjaB, 'Harus pulang mendadak');

        $kerjaC = $this->antrean->klaimBerikutnya($c, $this->pinUji);

        $this->assertSame($asal->id, $kerjaC->remake_dari_id);
        $this->assertSame('Rasa hambar', $kerjaC->alasan_remake);
        $this->assertSame(Pesanan::STATUS_DIPROSES, $pesanan->fresh()->status);
    }

    public function test_remake_selesai_tidak_dihitung_sebagai_pesanan_biasa(): void
    {
        $a = $this->baristaHadir();
        $b = $this->baristaHadir();
        $kasir = $this->buatKaryawan('kasir');
        [$pesanan, $asal] = $this->pesananSelesai($a, 10, 'RM-1');

        $this->remake->catat($pesanan, $kasir, 'Salah rasa');
        $kerja = $this->antrean->klaimBerikutnya($b, $this->pinUji);
        $this->travelTo(now()->addSeconds(120));
        $this->antrean->selesai($b, $kerja);

        $this->assertSame(Pesanan::STATUS_SELESAI, $pesanan->fresh()->status);
        // Hanya pengerjaan asal yang dihitung untuk rata-rata durasi.
        $this->assertSame(1, PengerjaanPesanan::bukanRemake()->count());
        $this->assertSame(1, $asal->remake()->count());
    }

    public function test_remake_kedua_menunjuk_ke_pengerjaan_terakhir(): void
    {
        $a = $this->baristaHadir();
        $b = $this->baristaHadir();
        $kasir = $this->buatKaryawan('kasir');
        [$pesanan] = $this->pesananSelesai($a, 10, 'RM-1');

        $this->remake->catat($pesanan, $kasir, 'Salah rasa pertama');
        $kerjaB = $this->antrean->klaimBerikutnya($b, $this->pinUji);
        $this->travelTo(now()->addSeconds(120));
        $this->antrean->selesai($b, $kerjaB);

        $this->remake->catat($pesanan->fresh(), $kasir, 'Masih kurang manis');
        $kerjaA = $this->antrean->klaimBerikutnya($a, $this->pinUji);

        $this->assertSame($kerjaB->id, $kerjaA->remake_dari_id);
        $this->assertSame('Masih kurang manis', $kerjaA->alasan_remake);
    }

    public function test_audit_mencatat_pelaku_eksplisit(): void
    {
        $a = $this->baristaHadir();
        $kasir = $this->buatKaryawan('kasir');
        [$pesanan, $asal] = $this->pesananSelesai($a, 10, 'RM-1');

        $this->remake->catat($pesanan, $kasir, 'Salah rasa');

        $log = AuditLog::where('aksi', 'pesanan.remake')->firstOrFail();

        $this->assertSame($kasir->id, $log->karyawan_id);
        $this->assertSame($pesanan->id, $log->model_id);
        $this->assertSame(Pesanan::STATUS_SELESAI, $log->data_sebelum['status']);
        $this->assertSame('Salah rasa', $log->data_sesudah['alasan']);
        $this->assertSame($asal->id, $log->data_sesudah['pengerjaan_asal_id']);
        $this->assertSame($a->id, $log->data_sesudah['barista_asal_id']);
    }

    public function test_kolom_remake_tidak_bisa_diisi_massal(): void
    {
        $pesanan = (new Pesanan())->fill([
            'remake_at' => now(),
            'remake_oleh' => 1,
            'remake_alasan' => 'tidak boleh masuk',
        ]);

        $this->assertSame([], $pesanan->getAttributes());
    }
}