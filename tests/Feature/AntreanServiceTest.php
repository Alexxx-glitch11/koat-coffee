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
use App\Services\PesananService;
use App\Services\PinService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class AntreanServiceTest extends TestCase
{
    use MembuatData;

    private AntreanService $antrean;
    private PesananService $pesananLayanan;
    private string $pinUji = '4827';

    protected function setUp(): void
    {
        parent::setUp();

        $this->antrean = app(AntreanService::class);
        $this->pesananLayanan = app(PesananService::class);

        // Waktu dibekukan supaya durasi dan jendela absensi deterministik.
        $this->travelTo(Carbon::create(2026, 10, 15, 10, 0, 0, 'Asia/Jakarta'));
    }

    private function catatHadir(Karyawan $karyawan, ?Carbon $masuk = null, ?Carbon $pulang = null): void
    {
        $shift = Shift::firstOrCreate(
            ['nama' => 'Uji'],
            ['jam_mulai' => '07:00:00', 'jam_selesai' => '13:00:00', 'toleransi_terlambat_menit' => 15]
        );

        $masuk ??= now()->subHour();

        $jadwal = new JadwalKerja();
        $jadwal->fill([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $masuk->toDateString(),
        ])->save();

        Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $karyawan->id,
            'waktu_masuk' => $masuk,
            'waktu_pulang' => $pulang,
        ]);
    }

    private function buatBaristaTanpaAbsensi(array $atribut = []): Karyawan
    {
        $barista = $this->buatKaryawan('barista', $atribut);
        app(PinService::class)->atur($barista, $this->pinUji);

        return $barista->fresh();
    }

    private function buatBaristaHadir(array $atribut = []): Karyawan
    {
        $barista = $this->buatBaristaTanpaAbsensi($atribut);
        $this->catatHadir($barista);

        return $barista;
    }

    private function buatPesanan(string $kode, string $status, Carbon $konfirmasi): Pesanan
    {
        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => $kode, 'sumber' => 'kasir', 'total' => 0]);
        $pesanan->forceFill(['status' => $status, 'dikonfirmasi_at' => $konfirmasi])->save();

        return $pesanan;
    }

    private function buatPesananAntre(string $kode, Carbon $konfirmasi): Pesanan
    {
        return $this->buatPesanan($kode, Pesanan::STATUS_ANTRE, $konfirmasi);
    }

    private function klaim(Karyawan $barista, ?string $pin = null): PengerjaanPesanan
    {
        return $this->antrean->klaimBerikutnya($barista, $pin ?? $this->pinUji);
    }

    public function test_klaim_mengambil_pesanan_antre_tertua(): void
    {
        $barista = $this->buatBaristaHadir();
        $baru = $this->buatPesananAntre('BARU', now()->subMinute());
        $lama = $this->buatPesananAntre('LAMA', now()->subMinutes(10));

        $pengerjaan = $this->klaim($barista);

        $this->assertSame($lama->id, $pengerjaan->pesanan_id);
        $this->assertSame($barista->id, $pengerjaan->barista_id);
        $this->assertSame(PengerjaanPesanan::STATUS_DIKERJAKAN, $pengerjaan->status);
        $this->assertNull($pengerjaan->remake_dari_id);
        $this->assertSame(now()->toDateTimeString(), $pengerjaan->waktu_mulai->toDateTimeString());
        $this->assertSame(Pesanan::STATUS_DIPROSES, $lama->fresh()->status);
        $this->assertSame(Pesanan::STATUS_ANTRE, $baru->fresh()->status);
    }

    public function test_klaim_mengabaikan_pesanan_yang_bukan_antre(): void
    {
        $barista = $this->buatBaristaHadir();

        $this->buatPesanan('MENUNGGU', Pesanan::STATUS_MENUNGGU_KONFIRMASI, now()->subHours(5));
        $this->buatPesanan('DIPROSES', Pesanan::STATUS_DIPROSES, now()->subHours(4));
        $this->buatPesanan('SELESAI', Pesanan::STATUS_SELESAI, now()->subHours(3));
        $this->buatPesanan('VOID', Pesanan::STATUS_VOID, now()->subHours(2));
        $antre = $this->buatPesananAntre('ANTRE', now()->subMinute());

        $this->assertSame($antre->id, $this->klaim($barista)->pesanan_id);
    }

    public function test_waktu_sama_diurutkan_menurut_id(): void
    {
        $barista = $this->buatBaristaHadir();
        $waktu = now()->subMinutes(5);
        $pertama = $this->buatPesananAntre('SAMA-1', $waktu);
        $this->buatPesananAntre('SAMA-2', $waktu);

        $this->assertSame($pertama->id, $this->klaim($barista)->pesanan_id);
    }

    public function test_antrean_kosong_ditolak(): void
    {
        $barista = $this->buatBaristaHadir();

        $this->harapkanAturanBisnis(AturanBisnisException::ANTREAN_KOSONG, fn () => $this->klaim($barista));

        $this->assertSame(0, PengerjaanPesanan::count());
        $this->assertSame(0, $barista->fresh()->pin_attempts);
    }

    public function test_pin_salah_ditolak_tanpa_mengambil_pesanan(): void
    {
        $barista = $this->buatBaristaHadir();
        $pesanan = $this->buatPesananAntre('P1', now()->subMinute());

        $this->harapkanAturanBisnis(AturanBisnisException::PIN_SALAH, fn () => $this->klaim($barista, '0000'));

        $this->assertSame(0, PengerjaanPesanan::count());
        $this->assertSame(Pesanan::STATUS_ANTRE, $pesanan->fresh()->status);
        $this->assertSame(1, $barista->fresh()->pin_attempts);
    }

    public function test_pin_terkunci_menolak_klaim(): void
    {
        $barista = $this->buatBaristaHadir();
        $pesanan = $this->buatPesananAntre('P1', now()->subMinute());
        $maks = (int) config('koat.pin.maks_percobaan');

        for ($i = 1; $i < $maks; $i++) {
            $this->harapkanAturanBisnis(AturanBisnisException::PIN_SALAH, fn () => $this->klaim($barista, '0000'));
        }

        $this->harapkanAturanBisnis(AturanBisnisException::PIN_TERKUNCI, fn () => $this->klaim($barista, '0000'));

        // PIN yang benar pun ditolak selama terkunci.
        $this->harapkanAturanBisnis(AturanBisnisException::PIN_TERKUNCI, fn () => $this->klaim($barista));

        $this->assertSame(0, PengerjaanPesanan::count());
        $this->assertSame(Pesanan::STATUS_ANTRE, $pesanan->fresh()->status);
    }

    public function test_hanya_barista_aktif_boleh_klaim(): void
    {
        $this->buatPesananAntre('P1', now()->subMinute());

        $kasir = $this->buatKaryawan('kasir');
        $this->harapkanAturanBisnis(AturanBisnisException::PERAN_TIDAK_SESUAI, fn () => $this->klaim($kasir));

        $nonaktif = $this->buatBaristaHadir(['is_active' => false]);
        $this->harapkanAturanBisnis(AturanBisnisException::KARYAWAN_TIDAK_AKTIF, fn () => $this->klaim($nonaktif));

        $this->assertSame(0, PengerjaanPesanan::count());
    }

    public function test_belum_absen_ditolak_tanpa_menghabiskan_percobaan_pin(): void
    {
        $this->buatPesananAntre('P1', now()->subMinute());
        $jamMaks = (int) config('koat.antrean.maks_jam_sejak_masuk');

        $tanpaAbsensi = $this->buatBaristaTanpaAbsensi();

        $sudahPulang = $this->buatBaristaTanpaAbsensi();
        $this->catatHadir($sudahPulang, now()->subHours(4), now()->subHour());

        $terlaluTua = $this->buatBaristaTanpaAbsensi();
        $this->catatHadir($terlaluTua, now()->subHours($jamMaks + 1));

        foreach ([$tanpaAbsensi, $sudahPulang, $terlaluTua] as $barista) {
            // PIN sengaja salah: bila syarat diperiksa SETELAH PIN, penghitung akan naik.
            $this->harapkanAturanBisnis(
                AturanBisnisException::BELUM_ABSEN_MASUK,
                fn () => $this->klaim($barista->fresh(), '0000')
            );

            $this->assertSame(0, $barista->fresh()->pin_attempts);
        }

        $this->assertSame(0, PengerjaanPesanan::count());
    }

    public function test_shift_lewat_tengah_malam_tetap_dianggap_hadir(): void
    {
        $this->travelTo(Carbon::create(2026, 10, 16, 0, 30, 0, 'Asia/Jakarta'));

        $barista = $this->buatBaristaTanpaAbsensi();
        $this->catatHadir($barista, Carbon::create(2026, 10, 15, 19, 5, 0, 'Asia/Jakarta'));
        $pesanan = $this->buatPesananAntre('MALAM', now()->subMinutes(5));

        $this->assertSame($pesanan->id, $this->klaim($barista)->pesanan_id);
    }

    public function test_satu_barista_satu_pekerjaan_aktif(): void
    {
        $barista = $this->buatBaristaHadir();
        $p1 = $this->buatPesananAntre('P1', now()->subMinutes(10));
        $p2 = $this->buatPesananAntre('P2', now()->subMinutes(5));

        $this->klaim($barista);

        $this->harapkanAturanBisnis(AturanBisnisException::SUDAH_ADA_PEKERJAAN_AKTIF, fn () => $this->klaim($barista));

        $this->assertSame(1, PengerjaanPesanan::count());
        $this->assertSame(Pesanan::STATUS_DIPROSES, $p1->fresh()->status);
        $this->assertSame(Pesanan::STATUS_ANTRE, $p2->fresh()->status);
    }

    public function test_dua_barista_mendapat_pesanan_berbeda(): void
    {
        $a = $this->buatBaristaHadir();
        $b = $this->buatBaristaHadir();
        $p1 = $this->buatPesananAntre('P1', now()->subMinutes(10));
        $p2 = $this->buatPesananAntre('P2', now()->subMinutes(5));

        $this->assertSame($p1->id, $this->klaim($a)->pesanan_id);
        $this->assertSame($p2->id, $this->klaim($b)->pesanan_id);
        $this->assertSame(2, PengerjaanPesanan::aktif()->count());
    }

    public function test_pesanan_yang_sedang_dikerjakan_tidak_bisa_diambil_barista_lain(): void
    {
        $a = $this->buatBaristaHadir();
        $b = $this->buatBaristaHadir();
        $this->buatPesananAntre('P1', now()->subMinute());

        $this->klaim($a);

        $this->harapkanAturanBisnis(AturanBisnisException::ANTREAN_KOSONG, fn () => $this->klaim($b));

        $this->assertSame(1, PengerjaanPesanan::count());
    }

    public function test_lepas_mengembalikan_pesanan_ke_antrean_dengan_prioritas(): void
    {
        $a = $this->buatBaristaHadir();
        $b = $this->buatBaristaHadir();
        $p1 = $this->buatPesananAntre('P1', now()->subMinutes(10));
        $p2 = $this->buatPesananAntre('P2', now()->subMinutes(5));
        $awal = $p1->fresh()->dikonfirmasi_at->toDateTimeString();

        $kerjaA = $this->klaim($a);
        $this->assertSame($p1->id, $kerjaA->pesanan_id);

        $this->antrean->lepas($a, $kerjaA, 'Harus pulang mendadak');

        $segar = $kerjaA->fresh();
        $this->assertSame(PengerjaanPesanan::STATUS_DILEPAS, $segar->status);
        $this->assertNotNull($segar->waktu_selesai);
        $this->assertNull($segar->durasi_detik);

        $p1Segar = $p1->fresh();
        $this->assertSame(Pesanan::STATUS_ANTRE, $p1Segar->status);
        $this->assertSame($awal, $p1Segar->dikonfirmasi_at->toDateTimeString());

        // B mengambil: P1 (lebih tua) mendahului P2 walau sempat dilepas.
        $this->assertSame($p1->id, $this->klaim($b)->pesanan_id);

        // A bebas lagi: penjaga satu-pekerjaan-aktif tidak menahannya.
        $this->assertSame($p2->id, $this->klaim($a)->pesanan_id);
    }

    public function test_lepas_wewenang_alasan_dan_status(): void
    {
        $a = $this->buatBaristaHadir();
        $b = $this->buatBaristaHadir();
        $manajer = $this->buatKaryawan('manajer');
        $this->buatPesananAntre('P1', now()->subMinute());
        $kerja = $this->klaim($a);

        foreach (['', '   ', 'abcd'] as $buruk) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::ALASAN_WAJIB,
                fn () => $this->antrean->lepas($a, $kerja, $buruk)
            );
        }

        $this->harapkanAturanBisnis(
            AturanBisnisException::BUKAN_PEMILIK_PENGERJAAN,
            fn () => $this->antrean->lepas($b, $kerja, 'Bukan punya saya')
        );
        $this->assertSame(PengerjaanPesanan::STATUS_DIKERJAKAN, $kerja->fresh()->status);

        $this->antrean->lepas($manajer, $kerja, 'Barista meninggalkan shift');
        $this->assertSame(PengerjaanPesanan::STATUS_DILEPAS, $kerja->fresh()->status);

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->antrean->lepas($manajer, $kerja, 'Dilepas dua kali')
        );
    }

    public function test_selesai_menghitung_durasi(): void
    {
        $barista = $this->buatBaristaHadir();
        $this->buatPesananAntre('P1', now()->subMinute());
        $kerja = $this->klaim($barista);

        $this->travelTo(now()->addSeconds(90));
        $hasil = $this->antrean->selesai($barista, $kerja)->fresh();

        $this->assertSame(PengerjaanPesanan::STATUS_SELESAI, $hasil->status);
        $this->assertSame(90, $hasil->durasi_detik);
        $this->assertNotNull($hasil->waktu_selesai);
        $this->assertFalse($hasil->is_outlier);
        $this->assertNull($hasil->catatan_outlier);
        $this->assertSame(Pesanan::STATUS_SELESAI, Pesanan::findOrFail($hasil->pesanan_id)->status);
        $this->assertSame(0, PengerjaanPesanan::aktif()->count());
    }

    public function test_outlier_pada_batas(): void
    {
        $barista = $this->buatBaristaHadir();
        $min = (int) config('koat.antrean.durasi_min_detik');
        $maks = (int) config('koat.antrean.durasi_maks_detik');

        $kasus = [
            [$min - 1, true, 'cepat'],
            [$min, false, null],
            [$maks, false, null],
            [$maks + 1, true, 'lama'],
        ];

        foreach ($kasus as [$detik, $outlier, $kata]) {
            $this->buatPesananAntre('O'.$detik, now()->subMinute());
            $kerja = $this->klaim($barista);

            $this->travelTo(now()->addSeconds($detik));
            $hasil = $this->antrean->selesai($barista, $kerja)->fresh();

            $this->assertSame($detik, $hasil->durasi_detik);
            $this->assertSame($outlier, $hasil->is_outlier, "Durasi {$detik} detik");

            if ($kata === null) {
                $this->assertNull($hasil->catatan_outlier);
            } else {
                $this->assertStringContainsString($kata, (string) $hasil->catatan_outlier);
            }
        }
    }

    public function test_selesai_hanya_oleh_pemilik_dan_hanya_sekali(): void
    {
        $a = $this->buatBaristaHadir();
        $b = $this->buatBaristaHadir();
        $this->buatPesananAntre('P1', now()->subMinute());
        $kerja = $this->klaim($a);

        $this->harapkanAturanBisnis(
            AturanBisnisException::BUKAN_PEMILIK_PENGERJAAN,
            fn () => $this->antrean->selesai($b, $kerja)
        );
        $this->assertSame(PengerjaanPesanan::STATUS_DIKERJAKAN, $kerja->fresh()->status);

        $this->antrean->selesai($a, $kerja);

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->antrean->selesai($a, $kerja)
        );
    }

    public function test_selesai_setelah_pesanan_void_ditolak(): void
    {
        $barista = $this->buatBaristaHadir();
        $kasir = $this->buatKaryawan('kasir');
        $this->buatPesananAntre('P1', now()->subMinute());
        $kerja = $this->klaim($barista);

        $this->pesananLayanan->void(Pesanan::findOrFail($kerja->pesanan_id), $kasir, 'Pelanggan pergi');

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->antrean->selesai($barista, $kerja)
        );

        $this->assertSame(Pesanan::STATUS_VOID, Pesanan::findOrFail($kerja->pesanan_id)->status);
        $this->assertSame(PengerjaanPesanan::STATUS_DILEPAS, $kerja->fresh()->status);
    }

    public function test_daftar_barista_yang_boleh_klaim(): void
    {
        $bebas = $this->buatBaristaHadir();
        $sibuk = $this->buatBaristaHadir();
        $this->buatBaristaTanpaAbsensi();
        $this->buatBaristaHadir(['is_active' => false]);
        $this->buatPesananAntre('P1', now()->subMinute());

        $this->klaim($sibuk);

        $ids = $this->antrean->baristaYangBolehKlaim()->pluck('id')->all();

        $this->assertSame([$bebas->id], $ids);
    }

    public function test_audit_klaim_lepas_selesai(): void
    {
        $a = $this->buatBaristaHadir();
        $b = $this->buatBaristaHadir();
        $this->buatPesananAntre('P1', now()->subMinutes(10));
        $this->buatPesananAntre('P2', now()->subMinutes(5));

        $kerjaA = $this->klaim($a);
        $this->antrean->lepas($a, $kerjaA, 'Harus pulang mendadak');
        $kerjaB = $this->klaim($b);
        $this->travelTo(now()->addSeconds(60));
        $this->antrean->selesai($b, $kerjaB);

        $klaim = AuditLog::where('aksi', 'antrean.klaim')->orderBy('id')->get();
        $this->assertCount(2, $klaim);
        $this->assertSame($a->id, $klaim[0]->karyawan_id);
        $this->assertSame($b->id, $klaim[1]->karyawan_id);
        $this->assertSame('P1', $klaim[0]->data_sesudah['pesanan_kode']);

        $lepas = AuditLog::where('aksi', 'antrean.lepas')->firstOrFail();
        $this->assertSame($a->id, $lepas->karyawan_id);
        $this->assertSame('Harus pulang mendadak', $lepas->data_sesudah['alasan']);

        $selesai = AuditLog::where('aksi', 'antrean.selesai')->firstOrFail();
        $this->assertSame($b->id, $selesai->karyawan_id);
        $this->assertSame(60, $selesai->data_sesudah['durasi_detik']);
    }
}