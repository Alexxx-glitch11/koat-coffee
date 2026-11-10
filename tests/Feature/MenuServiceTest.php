<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\DetailPesanan;
use App\Models\Jabatan;
use App\Models\Menu;
use App\Services\MenuService;
use App\Services\PesananService;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class MenuServiceTest extends TestCase
{
    use MembuatData;

    private MenuService $service;

    private PesananService $pesananService;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([Jabatan::KODE_ADMIN, Jabatan::KODE_MANAJER, Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR] as $kode) {
            $this->buatJabatan($kode);
        }

        $this->service = $this->app->make(MenuService::class);
        $this->pesananService = $this->app->make(PesananService::class);
    }

    public function test_semua_aksi_menu_menolak_pelaku_bukan_admin_dan_pelaku_nonaktif(): void
    {
        $menu = $this->buatMenu('Americano', 18000);

        foreach ([Jabatan::KODE_KASIR, Jabatan::KODE_MANAJER, Jabatan::KODE_BARISTA] as $peranSalah) {
            $pelakuSalah = $this->buatKaryawan($peranSalah);

            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->buat($pelakuSalah, 'Menu Baru', 'Kopi', 20000)
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->ubah($pelakuSalah, $menu, 'Americano Ubah', 'Kopi', 21000)
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->aturTersedia($pelakuSalah, $menu, false)
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->hapus($pelakuSalah, $menu)
            );
        }

        $adminNonaktif = $this->buatKaryawan(Jabatan::KODE_ADMIN, ['is_active' => false]);

        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->service->buat($adminNonaktif, 'Menu Baru', 'Kopi', 20000)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->service->ubah($adminNonaktif, $menu, 'Americano Ubah', 'Kopi', 21000)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->service->aturTersedia($adminNonaktif, $menu, false)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->service->hapus($adminNonaktif, $menu)
        );
    }

    public function test_validasi_harga_menolak_desimal_nol_negatif_teks_dan_terlalu_besar(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $menu = $this->service->buat($admin, 'Kopi Tubruk', 'Kopi', 15000);

        $hargaTidakValid = [
            '12.5',
            12.5,
            '18000.00',
            0,
            '0',
            -1000,
            '-1000',
            'delapan belas ribu',
            '',
            100000000,
            '100000000',
        ];

        foreach ($hargaTidakValid as $nilaiSalah) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::HARGA_TIDAK_VALID,
                fn () => $this->service->buat($admin, 'Menu Gagal', 'Kopi', $nilaiSalah)
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::HARGA_TIDAK_VALID,
                fn () => $this->service->ubah($admin, $menu, 'Kopi Tubruk', 'Kopi', $nilaiSalah)
            );
        }

        // Nama dan kategori kosong juga ditolak.
        $this->harapkanAturanBisnis(
            AturanBisnisException::NAMA_TIDAK_VALID,
            fn () => $this->service->buat($admin, '   ', 'Kopi', 15000)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::KATEGORI_TIDAK_VALID,
            fn () => $this->service->buat($admin, 'Kopi Valid', '   ', 15000)
        );
    }

    public function test_normalisasi_kategori_memakai_ejaan_yang_sudah_ada(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);

        $m1 = $this->service->buat($admin, 'Espresso', '  Kopi Spesial  ', 16000);
        $this->assertSame('Kopi Spesial', $m1->kategori);

        // Kategori dengan huruf besar/kecil berbeda memakai ejaan 'Kopi Spesial' yang sudah ada (A-BARU-4).
        $m2 = $this->service->buat($admin, 'Latte', '  kopi spesial ', 24000);
        $this->assertSame('Kopi Spesial', $m2->kategori);

        $m3 = $this->service->buat($admin, 'Roti Bakar', 'Makanan Ringan', 18000);
        $this->assertSame('Makanan Ringan', $m3->kategori);

        $m3Diubah = $this->service->ubah($admin, $m3, 'Roti Bakar Keju', 'KOPI SPESIAL', 20000);
        $this->assertSame('Kopi Spesial', $m3Diubah->kategori);
    }

    public function test_ubah_harga_tidak_mengubah_harga_satuan_pesanan_lama_dan_mencatat_audit_lengkap(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $kasir = $this->buatKaryawan(Jabatan::KODE_KASIR);

        $menu = $this->service->buat($admin, 'Cappuccino', 'Kopi', 22000);

        // Buat pesanan nyata lewat PesananService dengan harga awal Rp 22.000 x 2 = Rp 44.000.
        $pesananLama = $this->pesananService->buatDariKasir($kasir, [
            ['menu_id' => $menu->id, 'jumlah' => 2],
        ], 5);

        $detailAwal = DetailPesanan::where('pesanan_id', $pesananLama->id)->firstOrFail();
        $this->assertSame('22000.00', (string) $detailAwal->harga_satuan);
        $this->assertSame('44000.00', (string) $detailAwal->subtotal);
        $this->assertSame('44000.00', (string) $pesananLama->total);

        // Ubah harga menu menjadi Rp 29.000.
        $menuDiubah = $this->service->ubah($admin, $menu, 'Cappuccino Besar', 'Kopi', 29000);
        $this->assertSame('29000.00', (string) $menuDiubah->harga);

        // Pesanan lama tidak berubah harga_satuan maupun subtotalnya (R11-3).
        $detailSesudah = DetailPesanan::where('pesanan_id', $pesananLama->id)->firstOrFail();
        $this->assertSame('22000.00', (string) $detailSesudah->harga_satuan);
        $this->assertSame('44000.00', (string) $detailSesudah->subtotal);
        $this->assertSame('44000.00', (string) $pesananLama->fresh()->total);

        // Ubah ketersediaan dan hapus lunak, lalu periksa catatan audit sebelum & sesudah.
        $this->service->aturTersedia($admin, $menuDiubah, false);
        $this->assertFalse($menuDiubah->fresh()->tersedia);

        $this->service->hapus($admin, $menuDiubah->fresh());
        $this->assertSoftDeleted('menu', ['id' => $menu->id]);

        // Menu yang sudah dihapus lunak tidak bisa diubah atau dihapus ulang.
        $this->harapkanAturanBisnis(
            AturanBisnisException::MENU_TIDAK_DITEMUKAN,
            fn () => $this->service->ubah($admin, $menu, 'Cappuccino', 'Kopi', 30000)
        );

        $auditBuat = AuditLog::where('aksi', 'menu.buat')->where('model_id', $menu->id)->firstOrFail();
        $this->assertNull($auditBuat->data_sebelum);
        $this->assertSame(22000, $auditBuat->data_sesudah['harga']);

        $auditUbah = AuditLog::where('aksi', 'menu.ubah')->where('model_id', $menu->id)->firstOrFail();
        $this->assertSame(22000, $auditUbah->data_sebelum['harga']);
        $this->assertSame(29000, $auditUbah->data_sesudah['harga']);

        $auditTersedia = AuditLog::where('aksi', 'menu.tersedia')->where('model_id', $menu->id)->firstOrFail();
        $this->assertTrue($auditTersedia->data_sebelum['tersedia']);
        $this->assertFalse($auditTersedia->data_sesudah['tersedia']);

        $auditHapus = AuditLog::where('aksi', 'menu.hapus')->where('model_id', $menu->id)->firstOrFail();
        $this->assertSame('Cappuccino Besar', $auditHapus->data_sebelum['nama']);
        $this->assertNotNull($auditHapus->data_sesudah['deleted_at']);
    }
}
