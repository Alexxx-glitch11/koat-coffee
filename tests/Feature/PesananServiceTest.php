<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\DetailPesanan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Services\PesananService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class PesananServiceTest extends TestCase
{
    use MembuatData;

    private PesananService $layanan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->layanan = app(PesananService::class);
    }

    private function buatPesananQr(): Pesanan
    {
        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => 'QR-001', 'sumber' => Pesanan::SUMBER_QR_MEJA, 'nomor_meja' => 3, 'total' => 0]);
        $pesanan->save();

        return $pesanan->refresh();
    }

    private function buatPesananDenganStatus(string $status): Pesanan
    {
        $kasir = $this->buatKaryawan('kasir');

        $pesanan = new Pesanan();
        $pesanan->fill(['kode' => 'UJI-'.$status, 'kasir_id' => $kasir->id, 'sumber' => 'kasir', 'total' => 0]);
        $pesanan->forceFill(['status' => $status, 'dikonfirmasi_at' => now(), 'dikonfirmasi_oleh' => $kasir->id])->save();

        return $pesanan;
    }

    public function test_kasir_membuat_pesanan_langsung_masuk_antrean(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $americano = $this->buatMenu('Americano', 18000);
        $latte = $this->buatMenu('Latte', 25000);

        $pesanan = $this->layanan->buatDariKasir($kasir, [
            ['menu_id' => $americano->id, 'jumlah' => 2, 'catatan' => 'less sugar'],
            ['menu_id' => $latte->id, 'jumlah' => 1],
        ], 7);

        $this->assertSame(Pesanan::STATUS_ANTRE, $pesanan->status);
        $this->assertSame(Pesanan::SUMBER_KASIR, $pesanan->sumber);
        $this->assertSame($kasir->id, $pesanan->kasir_id);
        $this->assertSame($kasir->id, $pesanan->dikonfirmasi_oleh);
        $this->assertNotNull($pesanan->dikonfirmasi_at);
        $this->assertSame(7, $pesanan->nomor_meja);
        $this->assertEqualsWithDelta(61000.0, (float) $pesanan->total, 0.001);
        $this->assertSame(2, $pesanan->detail()->count());
        $this->assertMatchesRegularExpression('/^PSN-\d{6}-\d{5}$/', $pesanan->kode);
        $this->assertSame('less sugar', $pesanan->detail()->where('menu_id', $americano->id)->firstOrFail()->catatan);
    }

    public function test_harga_dihitung_dari_server(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $menu = $this->buatMenu('Americano', 18000);

        $pesanan = $this->layanan->buatDariKasir($kasir, [
            ['menu_id' => $menu->id, 'jumlah' => 1, 'harga_satuan' => 1, 'subtotal' => 1],
        ]);

        $this->assertEqualsWithDelta(18000.0, (float) $pesanan->total, 0.001);
        $this->assertEqualsWithDelta(18000.0, (float) $pesanan->detail()->firstOrFail()->harga_satuan, 0.001);
    }

    public function test_kode_pesanan_unik(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $menu = $this->buatMenu('Americano', 18000);
        $item = [['menu_id' => $menu->id, 'jumlah' => 1]];

        $pertama = $this->layanan->buatDariKasir($kasir, $item);
        $kedua = $this->layanan->buatDariKasir($kasir, $item);

        $this->assertNotSame($pertama->kode, $kedua->kode);
    }

    public function test_pesanan_kosong_ditolak(): void
    {
        $kasir = $this->buatKaryawan('kasir');

        $this->harapkanAturanBisnis(
            AturanBisnisException::PESANAN_KOSONG,
            fn () => $this->layanan->buatDariKasir($kasir, [])
        );
    }

    public function test_jumlah_tidak_valid_ditolak(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $menu = $this->buatMenu('Americano', 18000);

        foreach ([0, -1, 100, 'x', 1.5, null, true] as $buruk) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::JUMLAH_TIDAK_VALID,
                fn () => $this->layanan->buatDariKasir($kasir, [['menu_id' => $menu->id, 'jumlah' => $buruk]])
            );
        }
    }

    public function test_menu_tidak_valid_ditolak(): void
    {
        $kasir = $this->buatKaryawan('kasir');

        $this->harapkanAturanBisnis(
            AturanBisnisException::MENU_TIDAK_DITEMUKAN,
            fn () => $this->layanan->buatDariKasir($kasir, [['menu_id' => 999999, 'jumlah' => 1]])
        );

        $dihapus = $this->buatMenu('Menu Dihapus', 10000);
        $dihapus->delete();
        $this->harapkanAturanBisnis(
            AturanBisnisException::MENU_TIDAK_DITEMUKAN,
            fn () => $this->layanan->buatDariKasir($kasir, [['menu_id' => $dihapus->id, 'jumlah' => 1]])
        );

        $habis = $this->buatMenu('Menu Habis', 10000, false);
        $this->harapkanAturanBisnis(
            AturanBisnisException::MENU_TIDAK_TERSEDIA,
            fn () => $this->layanan->buatDariKasir($kasir, [['menu_id' => $habis->id, 'jumlah' => 1]])
        );
    }

    public function test_nomor_meja_tidak_valid_ditolak(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $menu = $this->buatMenu('Americano', 18000);

        foreach ([0, -3, 70000] as $buruk) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::NOMOR_MEJA_TIDAK_VALID,
                fn () => $this->layanan->buatDariKasir($kasir, [['menu_id' => $menu->id, 'jumlah' => 1]], $buruk)
            );
        }
    }

    public function test_hanya_kasir_aktif_boleh_membuat(): void
    {
        $menu = $this->buatMenu('Americano', 18000);
        $item = [['menu_id' => $menu->id, 'jumlah' => 1]];

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->layanan->buatDariKasir($this->buatKaryawan('barista'), $item)
        );

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->layanan->buatDariKasir($this->buatKaryawan('kasir', ['is_active' => false]), $item)
        );
    }

    public function test_pesanan_gagal_tidak_meninggalkan_baris(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $menu = $this->buatMenu('Americano', 18000);

        $this->harapkanAturanBisnis(
            AturanBisnisException::MENU_TIDAK_DITEMUKAN,
            fn () => $this->layanan->buatDariKasir($kasir, [
                ['menu_id' => $menu->id, 'jumlah' => 1],
                ['menu_id' => 999999, 'jumlah' => 1],
            ])
        );

        $this->assertSame(0, Pesanan::count());
        $this->assertSame(0, DetailPesanan::count());
    }

    public function test_konfirmasi_pesanan_qr(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = $this->buatPesananQr();

        $this->assertSame(Pesanan::STATUS_MENUNGGU_KONFIRMASI, $pesanan->status);
        $this->assertNull($pesanan->dikonfirmasi_at);

        $hasil = $this->layanan->konfirmasi($pesanan, $kasir);

        $this->assertSame(Pesanan::STATUS_ANTRE, $hasil->status);
        $this->assertNotNull($hasil->dikonfirmasi_at);
        $this->assertSame($kasir->id, $hasil->dikonfirmasi_oleh);
        $this->assertNull($hasil->kasir_id);
    }

    public function test_konfirmasi_hanya_dari_menunggu_konfirmasi_dan_oleh_kasir(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = $this->buatPesananQr();

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->layanan->konfirmasi($pesanan, $this->buatKaryawan('barista'))
        );
        $this->assertSame(Pesanan::STATUS_MENUNGGU_KONFIRMASI, $pesanan->fresh()->status);

        $this->layanan->konfirmasi($pesanan, $kasir);

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->layanan->konfirmasi($pesanan, $kasir)
        );
    }

    public function test_void_mencatat_pelaku_waktu_dan_alasan(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = $this->buatPesananDenganStatus(Pesanan::STATUS_ANTRE);

        $this->layanan->void($pesanan, $kasir, '  Pelanggan membatalkan  ');

        $segar = $pesanan->fresh();
        $this->assertSame(Pesanan::STATUS_VOID, $segar->status);
        $this->assertNotNull($segar->void_at);
        $this->assertSame($kasir->id, $segar->void_oleh);
        $this->assertSame('Pelanggan membatalkan', $segar->void_alasan);
    }

    public function test_void_menolak_alasan_kosong(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $pesanan = $this->buatPesananDenganStatus(Pesanan::STATUS_ANTRE);

        foreach (['', '   ', 'x', 'abcd'] as $buruk) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::ALASAN_WAJIB,
                fn () => $this->layanan->void($pesanan, $kasir, $buruk)
            );
        }

        $this->assertSame(Pesanan::STATUS_ANTRE, $pesanan->fresh()->status);
    }

    public function test_void_ditolak_untuk_pesanan_selesai_atau_sudah_void(): void
    {
        $kasir = $this->buatKaryawan('kasir');

        $selesai = $this->buatPesananDenganStatus(Pesanan::STATUS_SELESAI);
        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->layanan->void($selesai, $kasir, 'Salah input')
        );

        $antre = $this->buatPesananDenganStatus(Pesanan::STATUS_ANTRE);
        $this->layanan->void($antre, $kasir, 'Pelanggan pergi');
        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->layanan->void($antre, $kasir, 'Pelanggan pergi')
        );
    }

    public function test_void_hanya_oleh_kasir_manajer_atau_admin(): void
    {
        $pesanan = $this->buatPesananDenganStatus(Pesanan::STATUS_ANTRE);

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->layanan->void($pesanan, $this->buatKaryawan('barista'), 'Salah input')
        );
        $this->assertSame(Pesanan::STATUS_ANTRE, $pesanan->fresh()->status);

        $this->layanan->void($pesanan, $this->buatKaryawan('manajer'), 'Salah input');
        $this->assertSame(Pesanan::STATUS_VOID, $pesanan->fresh()->status);
    }

    public function test_void_saat_diproses_menutup_pengerjaan_aktif(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $barista = $this->buatKaryawan('barista');
        $pesanan = $this->buatPesananDenganStatus(Pesanan::STATUS_DIPROSES);

        $pengerjaan = new PengerjaanPesanan();
        $pengerjaan->forceFill([
            'pesanan_id' => $pesanan->id,
            'barista_id' => $barista->id,
            'waktu_mulai' => now(),
            'status' => PengerjaanPesanan::STATUS_DIKERJAKAN,
        ])->save();

        $this->assertSame(1, DB::table('pengerjaan_pesanan')->whereNotNull('barista_aktif')->count());

        $this->layanan->void($pesanan, $kasir, 'Pelanggan pergi');

        $this->assertSame(Pesanan::STATUS_VOID, $pesanan->fresh()->status);

        $segar = $pengerjaan->fresh();
        $this->assertSame(PengerjaanPesanan::STATUS_DILEPAS, $segar->status);
        $this->assertNotNull($segar->waktu_selesai);

        // Barista bebas lagi: penjaga satu-pekerjaan-aktif tidak lagi menahannya.
        $this->assertSame(0, DB::table('pengerjaan_pesanan')->whereNotNull('barista_aktif')->count());
    }

    public function test_audit_mencatat_pelaku_eksplisit(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $menu = $this->buatMenu('Americano', 18000);

        // Tidak ada sesi login: pelaku harus berasal dari parameter, bukan dari Auth.
        $pesanan = $this->layanan->buatDariKasir($kasir, [['menu_id' => $menu->id, 'jumlah' => 1]]);
        $this->layanan->void($pesanan, $kasir, 'Pelanggan membatalkan');

        $buat = AuditLog::where('aksi', 'pesanan.buat')->firstOrFail();
        $void = AuditLog::where('aksi', 'pesanan.void')->firstOrFail();

        $this->assertSame($kasir->id, $buat->karyawan_id);
        $this->assertSame($kasir->id, $void->karyawan_id);
        $this->assertSame($pesanan->id, $void->model_id);
        $this->assertSame('Pelanggan membatalkan', $void->data_sesudah['alasan']);
        $this->assertSame(Pesanan::STATUS_ANTRE, $void->data_sebelum['status']);
    }
}