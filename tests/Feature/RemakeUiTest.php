<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\DetailPesanan;
use App\Models\Karyawan;
use App\Models\Menu;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class RemakeUiTest extends TestCase
{
    use MembuatData;

    private Karyawan $baristaAsal;
    private Menu $menuLatte;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->travelTo(Carbon::create(2026, 10, 20, 14, 0, 0, 'Asia/Jakarta'));
        $this->baristaAsal = $this->buatKaryawan('barista', ['nama' => 'Barista Rahasia Privasi']);
        $this->menuLatte = $this->buatMenu('Koat Signature Latte', 28000);
    }

    /**
     * @return array{0: Pesanan, 1: PengerjaanPesanan}
     */
    private function buatPesananSelesai(int $menitLalu, string $kode, int $jumlahItem = 2): array
    {
        $pesanan = new Pesanan();
        $pesanan->fill([
            'kode' => $kode,
            'sumber' => Pesanan::SUMBER_KASIR,
            'nomor_meja' => 4,
            'total' => $this->menuLatte->harga * $jumlahItem,
        ]);
        $pesanan->forceFill([
            'status' => Pesanan::STATUS_SELESAI,
            'dikonfirmasi_at' => now()->subMinutes($menitLalu + 20),
        ])->save();

        DetailPesanan::create([
            'pesanan_id' => $pesanan->id,
            'menu_id' => $this->menuLatte->id,
            'jumlah' => $jumlahItem,
            'harga_satuan' => $this->menuLatte->harga,
            'subtotal' => $this->menuLatte->harga * $jumlahItem,
        ]);

        $pengerjaan = new PengerjaanPesanan();
        $pengerjaan->forceFill([
            'pesanan_id' => $pesanan->id,
            'barista_id' => $this->baristaAsal->id,
            'waktu_mulai' => now()->subMinutes($menitLalu + 5),
            'waktu_selesai' => now()->subMinutes($menitLalu),
            'status' => PengerjaanPesanan::STATUS_SELESAI,
            'durasi_detik' => 300,
        ])->save();

        return [$pesanan, $pengerjaan];
    }

    private function buatPesananStatusLain(string $status, string $kode, int $menitKonfirmasiLalu = 5): Pesanan
    {
        $pesanan = new Pesanan();
        $pesanan->fill([
            'kode' => $kode,
            'sumber' => Pesanan::SUMBER_KASIR,
            'total' => $this->menuLatte->harga,
        ]);
        $pesanan->forceFill([
            'status' => $status,
            'dikonfirmasi_at' => now()->subMinutes($menitKonfirmasiLalu),
        ])->save();

        DetailPesanan::create([
            'pesanan_id' => $pesanan->id,
            'menu_id' => $this->menuLatte->id,
            'jumlah' => 1,
            'harga_satuan' => $this->menuLatte->harga,
            'subtotal' => $this->menuLatte->harga,
        ]);

        return $pesanan;
    }

    public function test_tamu_barista_dan_admin_ditolak_pada_get_dan_post_remake(): void
    {
        [$pesanan] = $this->buatPesananSelesai(10, 'RM-AKSES-01');

        // Tamu diarahkan ke login
        $this->get(route('remake.index'))->assertRedirect('/login');
        $this->post(route('remake.catat', $pesanan), ['alasan' => 'Kopi tumpah di meja'])->assertRedirect('/login');

        // Barista (login) dan Admin mendapat 403 pada GET maupun POST
        foreach (['barista', 'admin'] as $peran) {
            $pengguna = $this->buatKaryawan($peran);
            $this->actingAs($pengguna)->get(route('remake.index'))->assertForbidden();
            $this->actingAs($pengguna)
                ->post(route('remake.catat', $pesanan), ['alasan' => 'Kopi tumpah di meja'])
                ->assertForbidden();
        }

        $this->assertSame(Pesanan::STATUS_SELESAI, $pesanan->fresh()->status);
        $this->assertSame(0, AuditLog::where('aksi', 'pesanan.remake')->count());
    }

    public function test_kasir_dan_manajer_berhasil_mencatat_remake_serta_audit_mencatat_pelaku_login(): void
    {
        $kasir = $this->buatKaryawan('kasir');
        $manajer = $this->buatKaryawan('manajer');
        $karyawanLain = $this->buatKaryawan('kasir');

        [$pesananKasir, $asalKasir] = $this->buatPesananSelesai(10, 'RM-KSR-01');
        [$pesananManajer, $asalManajer] = $this->buatPesananSelesai(12, 'RM-MNJ-01');

        // 1. Kasir berhasil mencatat remake (meski mencoba mengirim karyawan_id/remake_oleh palsu di body)
        $this->actingAs($kasir)
            ->post(route('remake.catat', $pesananKasir), [
                'alasan' => '  Rasa espresso terlalu asam  ',
                'karyawan_id' => $karyawanLain->id,
                'remake_oleh' => $karyawanLain->id,
            ])
            ->assertRedirect(route('remake.index'))
            ->assertSessionHas('sukses', 'Pesanan RM-KSR-01 dikembalikan ke antrean untuk dibuat ulang.');

        $auditKasir = AuditLog::where('aksi', 'pesanan.remake')
            ->where('model_id', $pesananKasir->id)
            ->firstOrFail();
        $this->assertSame($kasir->id, $auditKasir->karyawan_id);
        $this->assertSame($asalKasir->id, $auditKasir->data_sesudah['pengerjaan_asal_id']);

        $segarKasir = $pesananKasir->fresh();
        $this->assertSame(Pesanan::STATUS_ANTRE, $segarKasir->status);
        $this->assertSame($kasir->id, $segarKasir->remake_oleh);
        $this->assertSame('Rasa espresso terlalu asam', $segarKasir->remake_alasan);
        $this->assertNotNull($segarKasir->remake_at);

        // 2. Manajer berhasil mencatat remake
        $this->actingAs($manajer)
            ->post(route('remake.catat', $pesananManajer), [
                'alasan' => 'Minuman dingin padahal pesan panas',
            ])
            ->assertRedirect(route('remake.index'))
            ->assertSessionHas('sukses', 'Pesanan RM-MNJ-01 dikembalikan ke antrean untuk dibuat ulang.');

        $segarManajer = $pesananManajer->fresh();
        $this->assertSame(Pesanan::STATUS_ANTRE, $segarManajer->status);
        $this->assertSame($manajer->id, $segarManajer->remake_oleh);
        $this->assertSame('Minuman dingin padahal pesan panas', $segarManajer->remake_alasan);

        $auditManajer = AuditLog::where('aksi', 'pesanan.remake')
            ->where('model_id', $pesananManajer->id)
            ->firstOrFail();
        $this->assertSame($manajer->id, $auditManajer->karyawan_id);
        $this->assertSame($asalManajer->id, $auditManajer->data_sesudah['pengerjaan_asal_id']);
    }

    public function test_pesanan_bukan_selesai_lewat_batas_alasan_pendek_dan_remake_kedua_ditolak_dengan_pesan_service(): void
    {
        $kasir = $this->buatKaryawan('kasir');

        // 1. Pesanan bukan selesai ditolak dan pesan galat service tampil
        $pesananAntre = $this->buatPesananStatusLain(Pesanan::STATUS_ANTRE, 'RM-BELUM-SELESAI');
        $this->actingAs($kasir)
            ->from(route('remake.index'))
            ->post(route('remake.catat', $pesananAntre), ['alasan' => 'Salah buat minuman'])
            ->assertRedirect(route('remake.index'))
            ->assertSessionHas('galat_kode', AturanBisnisException::STATUS_TIDAK_VALID);

        $this->actingAs($kasir)
            ->get(route('remake.index'))
            ->assertOk()
            ->assertSee('Pesanan berstatus [antre]; hanya pesanan yang sudah selesai yang bisa di-remake.');

        // 2. Pesanan lewat batas menit ditolak dengan pesan service tampil, dan pesanan tidak berubah
        [$pesananBatas] = $this->buatPesananSelesai(60, 'RM-LEWAT-BATAS');
        Carbon::setTestNow(now()->addSecond());

        $this->actingAs($kasir)
            ->from(route('remake.index'))
            ->post(route('remake.catat', $pesananBatas), ['alasan' => 'Komplain lewat 60 menit'])
            ->assertRedirect(route('remake.index'))
            ->assertSessionHas('galat_kode', AturanBisnisException::REMAKE_LEWAT_BATAS);

        $this->actingAs($kasir)
            ->get(route('remake.index'))
            ->assertOk()
            ->assertSee('Remake hanya boleh dicatat paling lama 60 menit setelah pesanan selesai.');

        $segarBatas = $pesananBatas->fresh();
        $this->assertSame(Pesanan::STATUS_SELESAI, $segarBatas->status);
        $this->assertNull($segarBatas->remake_at);
        $this->assertNull($segarBatas->remake_oleh);

        // 3. Alasan kosong ditolak validasi, dan alasan pendek (< 5 karakter) ditolak service dengan pesan "minimal 5 karakter"
        [$pesananValid] = $this->buatPesananSelesai(5, 'RM-ALASAN-PENDEK');
        $this->actingAs($kasir)
            ->from(route('remake.index'))
            ->post(route('remake.catat', $pesananValid), ['alasan' => ''])
            ->assertSessionHasErrors('alasan');

        $this->actingAs($kasir)
            ->from(route('remake.index'))
            ->post(route('remake.catat', $pesananValid), ['alasan' => 'abcd'])
            ->assertRedirect(route('remake.index'))
            ->assertSessionHas('galat_kode', AturanBisnisException::ALASAN_WAJIB);

        $this->actingAs($kasir)
            ->get(route('remake.index'))
            ->assertOk()
            ->assertSee('Alasan remake wajib diisi (minimal 5 karakter).');
        $this->assertSame(Pesanan::STATUS_SELESAI, $pesananValid->fresh()->status);

        // 4. Remake kedua pada pesanan yang sama ditolak karena status sudah kembali 'antre'
        $this->actingAs($kasir)
            ->post(route('remake.catat', $pesananValid), ['alasan' => 'Gelas retak saat disajikan'])
            ->assertRedirect(route('remake.index'))
            ->assertSessionHas('sukses');
        $this->assertSame(Pesanan::STATUS_ANTRE, $pesananValid->fresh()->status);

        $this->actingAs($kasir)
            ->from(route('remake.index'))
            ->post(route('remake.catat', $pesananValid), ['alasan' => 'Coba remake kedua kali'])
            ->assertRedirect(route('remake.index'))
            ->assertSessionHas('galat_kode', AturanBisnisException::STATUS_TIDAK_VALID);
    }

    public function test_halaman_remake_hanya_memuat_pesanan_dalam_batas_urut_terbaru_tanpa_nama_barista_dan_tanpa_kategori(): void
    {
        $kasir = $this->buatKaryawan('kasir');

        // Keadaan kosong lebih dulu
        $this->actingAs($kasir)
            ->get(route('remake.index'))
            ->assertOk()
            ->assertSee('Tidak ada pesanan selesai dalam 60 menit terakhir.');

        [$pesananLamaDalamBatas] = $this->buatPesananSelesai(25, 'RM-DALAM-25', 3);
        [$pesananBaruDalamBatas] = $this->buatPesananSelesai(5, 'RM-DALAM-05', 2);
        [$pesananLuarBatas] = $this->buatPesananSelesai(61, 'RM-LUAR-61', 1);
        $pesananDiproses = $this->buatPesananStatusLain(Pesanan::STATUS_DIPROSES, 'RM-DIPROSES');
        $pesananVoid = $this->buatPesananStatusLain(Pesanan::STATUS_VOID, 'RM-VOID');

        $respons = $this->actingAs($kasir)
            ->get(route('remake.index'))
            ->assertOk();

        // Hanya pesanan selesai dalam batas yang tampil, urut dari yang paling baru selesai
        $respons->assertSeeInOrder([
            $pesananBaruDalamBatas->kode,
            $pesananLamaDalamBatas->kode,
        ]);
        $respons->assertSee('Koat Signature Latte');
        $respons->assertSee('Catat Remake');

        // Pesanan di luar batas dan bukan selesai tidak muncul
        $respons->assertDontSee($pesananLuarBatas->kode);
        $respons->assertDontSee($pesananDiproses->kode);
        $respons->assertDontSee($pesananVoid->kode);

        // Privasi & F-13: tidak menampilkan nama barista dan tidak ada input kategori
        $respons->assertDontSee('Barista Rahasia Privasi');
        $respons->assertDontSee('salah_buat');
        $respons->assertDontSee('permintaan_pelanggan');
    }

    public function test_antrean_menampilkan_pesanan_remake_dengan_lencana_dan_berada_di_depan_pesanan_baru(): void
    {
        $kasir = $this->buatKaryawan('kasir');

        // Pesanan yang dikonfirmasi lebih awal dan sudah selesai 10 menit lalu
        [$pesananRemake] = $this->buatPesananSelesai(10, 'RM-PRIORITAS-01');
        // Pesanan antre biasa yang dikonfirmasi lebih lambat (2 menit lalu)
        $pesananBaru = $this->buatPesananStatusLain(Pesanan::STATUS_ANTRE, 'ANTRE-BARU-02', 2);

        $this->actingAs($kasir)
            ->post(route('remake.catat', $pesananRemake), ['alasan' => 'Kopi terlalu pahit'])
            ->assertRedirect(route('remake.index'));

        $this->get(route('antrean.index'))
            ->assertOk()
            ->assertSee('REMAKE: Kopi terlalu pahit')
            ->assertSeeInOrder([
                $pesananRemake->kode,
                'REMAKE: Kopi terlalu pahit',
                $pesananBaru->kode,
            ]);
    }

    public function test_tautan_navigasi_remake_hanya_tampil_untuk_kasir_dan_manajer(): void
    {
        $urlRemake = route('remake.index');

        foreach (['kasir', 'manajer'] as $peranBoleh) {
            $pengguna = $this->buatKaryawan($peranBoleh);
            $this->actingAs($pengguna)
                ->get(route('beranda'))
                ->assertOk()
                ->assertSee('href="'.$urlRemake.'"', false);
        }

        foreach (['admin', 'barista'] as $peranTidakBoleh) {
            $pengguna = $this->buatKaryawan($peranTidakBoleh);
            $this->actingAs($pengguna)
                ->get(route('beranda'))
                ->assertOk()
                ->assertDontSee('href="'.$urlRemake.'"', false);
        }
    }
}
