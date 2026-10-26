<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Services\KlasifikasiService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class KlasifikasiServiceTest extends TestCase
{
    use MembuatData;

    private KlasifikasiService $klasifikasi;
    private Karyawan $manajer;
    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->klasifikasi = app(KlasifikasiService::class);
        $this->manajer = $this->buatKaryawan('manajer');

        $this->travelTo(Carbon::create(2026, 10, 15, 10, 0, 0, 'Asia/Jakarta'));
    }

    private function tanggal(string $waktu): Carbon
    {
        return Carbon::parse($waktu, 'Asia/Jakarta');
    }

    private function pesananSelesai(): Pesanan
    {
        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => 'KL-'.++$this->urut, 'sumber' => 'kasir', 'total' => 0]);
        $pesanan->forceFill(['status' => Pesanan::STATUS_SELESAI, 'dikonfirmasi_at' => now()->subHour()])->save();

        return $pesanan;
    }

    private function pengerjaan(Pesanan $pesanan, Karyawan $barista, string $mulai, ?int $remakeDariId = null): PengerjaanPesanan
    {
        $waktu = $this->tanggal($mulai);

        $baris = new PengerjaanPesanan();
        $baris->forceFill([
            'pesanan_id' => $pesanan->id,
            'barista_id' => $barista->id,
            'waktu_mulai' => $waktu,
            'waktu_selesai' => $waktu->copy()->addMinutes(5),
            'status' => PengerjaanPesanan::STATUS_SELESAI,
            'durasi_detik' => 300,
            'remake_dari_id' => $remakeDariId,
            'alasan_remake' => $remakeDariId === null ? null : 'Salah rasa',
        ])->save();

        return $baris;
    }

    /** @return array{0: PengerjaanPesanan, 1: PengerjaanPesanan} [asal, baris remake] */
    private function asalDanRemake(?Karyawan $baristaAsal = null, string $mulaiRemake = '2026-10-15 09:00:00'): array
    {
        $baristaAsal ??= $this->buatKaryawan('barista');
        $pesanan = $this->pesananSelesai();

        $asal = $this->pengerjaan($pesanan, $baristaAsal, '2026-10-15 08:00:00');
        $remake = $this->pengerjaan($pesanan, $this->buatKaryawan('barista'), $mulaiRemake, $asal->id);

        return [$asal, $remake];
    }

    private function pesananVoid(?Karyawan $kasir = null, string $voidAt = '2026-10-15 09:30:00'): Pesanan
    {
        $kasir ??= $this->buatKaryawan('kasir');

        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => 'KL-'.++$this->urut, 'sumber' => 'kasir', 'total' => 0]);
        $pesanan->forceFill([
            'status' => Pesanan::STATUS_VOID,
            'dikonfirmasi_at' => now()->subHour(),
            'void_at' => $this->tanggal($voidAt),
            'void_oleh' => $kasir->id,
            'void_alasan' => 'Salah input',
        ])->save();

        return $pesanan;
    }

    // ------------------------------------------------------------ remake

    public function test_manajer_menetapkan_kategori_remake_dan_tercatat_di_audit(): void
    {
        [$asal, $remake] = $this->asalDanRemake();

        $hasil = $this->klasifikasi->kategorikanRemake($this->manajer, $remake, KlasifikasiService::REMAKE_SALAH_BUAT);

        $this->assertSame('salah_buat', $hasil->fresh()->kategori_remake);

        $log = AuditLog::where('aksi', 'remake.kategori')->firstOrFail();
        $this->assertSame($this->manajer->id, $log->karyawan_id);
        $this->assertSame($remake->id, $log->model_id);
        $this->assertNull($log->data_sebelum['kategori_remake']);
        $this->assertSame('salah_buat', $log->data_sesudah['kategori_remake']);
        $this->assertSame($asal->id, $log->data_sesudah['pengerjaan_asal_id']);
        $this->assertSame($asal->barista_id, $log->data_sesudah['barista_asal_id']);
    }

    public function test_admin_boleh_tetapi_barista_kasir_dan_akun_nonaktif_tidak(): void
    {
        [, $remake] = $this->asalDanRemake();

        $this->klasifikasi->kategorikanRemake($this->buatKaryawan('admin'), $remake, KlasifikasiService::REMAKE_BAHAN_BERMASALAH);
        $this->assertSame('bahan_bermasalah', $remake->fresh()->kategori_remake);

        [, $lain] = $this->asalDanRemake();

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->klasifikasi->kategorikanRemake($this->buatKaryawan('barista'), $lain, KlasifikasiService::REMAKE_SALAH_BUAT)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->klasifikasi->kategorikanRemake($this->buatKaryawan('kasir'), $lain, KlasifikasiService::REMAKE_SALAH_BUAT)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->klasifikasi->kategorikanRemake(
                $this->buatKaryawan('manajer', ['is_active' => false]),
                $lain,
                KlasifikasiService::REMAKE_SALAH_BUAT
            )
        );
        $this->assertNull($lain->fresh()->kategori_remake);
    }

    public function test_kategori_remake_di_luar_daftar_dan_baris_bukan_remake_ditolak(): void
    {
        [$asal, $remake] = $this->asalDanRemake();

        $this->harapkanAturanBisnis(
            AturanBisnisException::KATEGORI_TIDAK_VALID,
            fn () => $this->klasifikasi->kategorikanRemake($this->manajer, $remake, 'void_salah_input')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->klasifikasi->kategorikanRemake($this->manajer, $asal, KlasifikasiService::REMAKE_SALAH_BUAT)
        );
    }

    public function test_mengubah_kategori_remake_wajib_beralasan_dan_pengulangan_sama_tidak_diaudit_ulang(): void
    {
        [, $remake] = $this->asalDanRemake();

        $this->klasifikasi->kategorikanRemake($this->manajer, $remake, KlasifikasiService::REMAKE_SALAH_BUAT);
        $this->klasifikasi->kategorikanRemake($this->manajer, $remake, KlasifikasiService::REMAKE_SALAH_BUAT);
        $this->assertSame(1, AuditLog::where('aksi', 'remake.kategori')->count());

        $this->harapkanAturanBisnis(
            AturanBisnisException::ALASAN_WAJIB,
            fn () => $this->klasifikasi->kategorikanRemake($this->manajer, $remake, KlasifikasiService::REMAKE_PERMINTAAN_PELANGGAN)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::ALASAN_WAJIB,
            fn () => $this->klasifikasi->kategorikanRemake($this->manajer, $remake, KlasifikasiService::REMAKE_PERMINTAAN_PELANGGAN, ' tes ')
        );
        $this->assertSame('salah_buat', $remake->fresh()->kategori_remake);

        $this->klasifikasi->kategorikanRemake(
            $this->manajer,
            $remake,
            KlasifikasiService::REMAKE_PERMINTAAN_PELANGGAN,
            'Pelanggan ternyata minta ganti rasa'
        );

        $this->assertSame('permintaan_pelanggan', $remake->fresh()->kategori_remake);

        $log = AuditLog::where('aksi', 'remake.kategori')->orderByDesc('id')->firstOrFail();
        $this->assertSame('salah_buat', $log->data_sebelum['kategori_remake']);
        $this->assertSame('permintaan_pelanggan', $log->data_sesudah['kategori_remake']);
        $this->assertSame('Pelanggan ternyata minta ganti rasa', $log->data_sesudah['alasan_ubah']);
    }

    public function test_tidak_boleh_mengkategorikan_remake_atas_pekerjaan_sendiri(): void
    {
        $manajerSebagaiBarista = $this->buatKaryawan('manajer');
        [, $remake] = $this->asalDanRemake($manajerSebagaiBarista);

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERSETUJUAN_DIRI_SENDIRI,
            fn () => $this->klasifikasi->kategorikanRemake($manajerSebagaiBarista, $remake, KlasifikasiService::REMAKE_PERMINTAAN_PELANGGAN)
        );
        $this->assertNull($remake->fresh()->kategori_remake);

        $this->klasifikasi->kategorikanRemake($this->buatKaryawan('admin'), $remake, KlasifikasiService::REMAKE_PERMINTAAN_PELANGGAN);
        $this->assertSame('permintaan_pelanggan', $remake->fresh()->kategori_remake);
    }

    public function test_daftar_remake_belum_dikategorikan_hanya_yang_dalam_rentang_dan_belum_ditetapkan(): void
    {
        [, $belum] = $this->asalDanRemake(null, '2026-10-15 09:00:00');
        [, $sudah] = $this->asalDanRemake(null, '2026-10-16 09:00:00');
        [, $luar] = $this->asalDanRemake(null, '2026-09-30 09:00:00');
        [$bukanRemake] = $this->asalDanRemake(null, '2026-10-17 09:00:00');

        $this->klasifikasi->kategorikanRemake($this->manajer, $sudah, KlasifikasiService::REMAKE_SALAH_BUAT);

        $daftar = $this->klasifikasi->remakeBelumDikategorikan($this->tanggal('2026-10-01'), $this->tanggal('2026-10-31'));
        $id = $daftar->pluck('id')->all();

        $this->assertContains($belum->id, $id);
        $this->assertNotContains($sudah->id, $id);
        $this->assertNotContains($luar->id, $id);
        $this->assertNotContains($bukanRemake->id, $id);
    }

    // ------------------------------------------------------------ void

    public function test_manajer_menetapkan_kategori_void_dan_tercatat_di_audit(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = $this->pesananVoid($kasir);

        $hasil = $this->klasifikasi->kategorikanVoid($this->manajer, $pesanan, KlasifikasiService::VOID_SALAH_INPUT);

        $this->assertSame('salah_input', $hasil->fresh()->void_kategori);

        $log = AuditLog::where('aksi', 'void.kategori')->firstOrFail();
        $this->assertSame($this->manajer->id, $log->karyawan_id);
        $this->assertSame($pesanan->id, $log->model_id);
        $this->assertNull($log->data_sebelum['void_kategori']);
        $this->assertSame('salah_input', $log->data_sesudah['void_kategori']);
        $this->assertSame($kasir->id, $log->data_sesudah['void_oleh']);
    }

    public function test_kategori_void_menolak_peran_salah_kategori_salah_dan_pesanan_bukan_void(): void
    {
        $void = $this->pesananVoid();

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->klasifikasi->kategorikanVoid($this->buatKaryawan('kasir'), $void, KlasifikasiService::VOID_SALAH_INPUT)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KATEGORI_TIDAK_VALID,
            fn () => $this->klasifikasi->kategorikanVoid($this->manajer, $void, 'salah_buat')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->klasifikasi->kategorikanVoid($this->manajer, $this->pesananSelesai(), KlasifikasiService::VOID_SALAH_INPUT)
        );
        $this->assertNull($void->fresh()->void_kategori);
    }

    public function test_mengubah_kategori_void_wajib_beralasan_dan_tidak_boleh_untuk_void_sendiri(): void
    {
        $void = $this->pesananVoid();

        $this->klasifikasi->kategorikanVoid($this->manajer, $void, KlasifikasiService::VOID_SALAH_INPUT);

        $this->harapkanAturanBisnis(
            AturanBisnisException::ALASAN_WAJIB,
            fn () => $this->klasifikasi->kategorikanVoid($this->manajer, $void, KlasifikasiService::VOID_PELANGGAN_BATAL)
        );

        $this->klasifikasi->kategorikanVoid(
            $this->manajer,
            $void,
            KlasifikasiService::VOID_PELANGGAN_BATAL,
            'Setelah dicek rekaman, pelanggan memang batal'
        );
        $this->assertSame('pelanggan_batal', $void->fresh()->void_kategori);

        $manajerPemvoid = $this->buatKaryawan('manajer');
        $voidSendiri = $this->pesananVoid($manajerPemvoid);

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERSETUJUAN_DIRI_SENDIRI,
            fn () => $this->klasifikasi->kategorikanVoid($manajerPemvoid, $voidSendiri, KlasifikasiService::VOID_LAINNYA)
        );
    }

    public function test_daftar_void_belum_dikategorikan_hanya_yang_dalam_rentang_dan_belum_ditetapkan(): void
    {
        $belum = $this->pesananVoid(null, '2026-10-15 09:30:00');
        $sudah = $this->pesananVoid(null, '2026-10-16 09:30:00');
        $luar = $this->pesananVoid(null, '2026-09-30 09:30:00');
        $bukanVoid = $this->pesananSelesai();

        $this->klasifikasi->kategorikanVoid($this->manajer, $sudah, KlasifikasiService::VOID_PELANGGAN_BATAL);

        $id = $this->klasifikasi->voidBelumDikategorikan($this->tanggal('2026-10-01'), $this->tanggal('2026-10-31'))
            ->pluck('id')->all();

        $this->assertContains($belum->id, $id);
        $this->assertNotContains($sudah->id, $id);
        $this->assertNotContains($luar->id, $id);
        $this->assertNotContains($bukanVoid->id, $id);
    }
}