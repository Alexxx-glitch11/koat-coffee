<?php

namespace Tests\Feature;

use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use Illuminate\Database\UniqueConstraintViolationException;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class PengerjaanPesananModelTest extends TestCase
{
    use MembuatData;

    private function buatPesanan(string $kode): Pesanan
    {
        return Pesanan::create(['kode' => $kode, 'sumber' => 'kasir', 'total' => 0]);
    }

    private function mulaiPengerjaan(Pesanan $pesanan, Karyawan $barista): PengerjaanPesanan
    {
        $pengerjaan = new PengerjaanPesanan();
        $pengerjaan->forceFill([
            'pesanan_id' => $pesanan->id,
            'barista_id' => $barista->id,
            'waktu_mulai' => now(),
            'status' => 'dikerjakan',
        ])->save();

        return $pengerjaan;
    }

    public function test_kolom_virtual_dan_status_tidak_bisa_diisi_massal(): void
    {
        $pengerjaan = (new PengerjaanPesanan())->fill([
            'barista_aktif' => 5,
            'pesanan_aktif' => 6,
            'status' => 'selesai',
            'durasi_detik' => 10,
            'is_outlier' => true,
        ]);

        $this->assertSame([], $pengerjaan->getAttributes());
    }

    public function test_scope_dan_relasi_remake(): void
    {
        $baristaAsal = $this->buatKaryawan('barista');
        $baristaRemake = $this->buatKaryawan('barista');
        $pesanan = $this->buatPesanan('UJI-001');

        $asal = new PengerjaanPesanan();
        $asal->forceFill([
            'pesanan_id' => $pesanan->id,
            'barista_id' => $baristaAsal->id,
            'waktu_mulai' => now()->subMinutes(5),
            'waktu_selesai' => now()->subMinutes(3),
            'status' => 'selesai',
            'durasi_detik' => 120,
        ])->save();

        $remake = new PengerjaanPesanan();
        $remake->forceFill([
            'pesanan_id' => $pesanan->id,
            'barista_id' => $baristaRemake->id,
            'waktu_mulai' => now(),
            'status' => 'dikerjakan',
            'remake_dari_id' => $asal->id,
            'alasan_remake' => 'Salah rasa',
        ])->save();

        $this->assertSame(1, PengerjaanPesanan::aktif()->count());
        $this->assertSame(1, PengerjaanPesanan::bukanRemake()->count());
        $this->assertSame($asal->id, $remake->remakeDari->id);
        $this->assertSame(1, $asal->remake()->count());
        // Remake dihitung untuk barista ASAL, bukan yang membuat ulang.
        $this->assertSame($baristaAsal->id, $remake->remakeDari->barista_id);
    }

    public function test_dua_pengerjaan_aktif_satu_barista_ditolak_database(): void
    {
        $barista = $this->buatKaryawan('barista');
        $this->mulaiPengerjaan($this->buatPesanan('UJI-001'), $barista);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->mulaiPengerjaan($this->buatPesanan('UJI-002'), $barista);
    }

    public function test_dua_barista_satu_pesanan_aktif_ditolak_database(): void
    {
        $pesanan = $this->buatPesanan('UJI-001');
        $this->mulaiPengerjaan($pesanan, $this->buatKaryawan('barista'));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->mulaiPengerjaan($pesanan, $this->buatKaryawan('barista'));
    }

    public function test_pesanan_bisa_diambil_lagi_setelah_dilepas(): void
    {
        $pesanan = $this->buatPesanan('UJI-001');
        $pertama = $this->mulaiPengerjaan($pesanan, $this->buatKaryawan('barista'));

        $pertama->forceFill(['status' => 'dilepas'])->save();

        $kedua = $this->mulaiPengerjaan($pesanan, $this->buatKaryawan('barista'));

        $this->assertSame(1, PengerjaanPesanan::aktif()->count());
        $this->assertSame($kedua->id, PengerjaanPesanan::aktif()->firstOrFail()->id);
    }
}