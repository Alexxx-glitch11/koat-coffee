<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\IzinPulangAwal;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Models\Shift;
use App\Services\KlasifikasiService;
use App\Services\PinService;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class IzinDanKategoriUiTest extends TestCase
{
    use MembuatData;

    private string $pinUji = '4827';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::create(2026, 10, 15, 11, 0, 0, 'Asia/Jakarta'));
    }

    private function buatShiftPagi(): Shift
    {
        return Shift::firstOrCreate(
            ['nama' => 'Pagi'],
            ['jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00', 'toleransi_terlambat_menit' => 15]
        );
    }

    private function buatJadwalDenganAbsensi(Karyawan $karyawan, ?Carbon $tanggal = null): JadwalKerja
    {
        $tanggal ??= now();
        $shift = $this->buatShiftPagi();

        $jadwal = JadwalKerja::create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal->toDateString(),
        ]);

        Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $karyawan->id,
            'waktu_masuk' => $tanggal->copy()->setTime(8, 0),
        ]);

        return $jadwal;
    }

    public function test_pengajuan_izin_kiosk_dengan_pin_benar_dan_salah(): void
    {
        $barista = $this->buatKaryawan('barista');
        app(PinService::class)->atur($barista, $this->pinUji);
        $jadwal = $this->buatJadwalDenganAbsensi($barista);

        // PIN salah ditolak
        $this->from('/izin')->post('/izin/ajukan', [
            'jadwal_kerja_id' => $jadwal->id,
            'kategori' => 'keluarga',
            'pin' => '0000',
        ])->assertRedirect('/izin')->assertSessionHas('galat_kode', 'pin_salah');

        $this->assertSame(0, IzinPulangAwal::count());

        // PIN benar berhasil
        $this->post('/izin/ajukan', [
            'jadwal_kerja_id' => $jadwal->id,
            'kategori' => 'keluarga',
            'keterangan' => 'Menjemput anak sekolah',
            'pin' => $this->pinUji,
        ])->assertRedirect('/izin')->assertSessionHas('sukses');

        $izin = IzinPulangAwal::firstOrFail();
        $this->assertSame(IzinPulangAwal::STATUS_MENUNGGU, $izin->status);
        $this->assertSame('keluarga', $izin->kategori_alasan);
    }

    public function test_manajer_menyetujui_dan_menolak_izin_serta_ringkasan_bulanan_tiga_kali(): void
    {
        $barista = $this->buatKaryawan('barista', ['nama' => 'Barista Sering Izin']);
        $manajer = $this->buatKaryawan('manajer');

        for ($i = 0; $i < 3; $i++) {
            $tanggal = now()->copy()->subDays($i);
            $jadwal = $this->buatJadwalDenganAbsensi($barista, $tanggal);

            $izin = new IzinPulangAwal([
                'karyawan_id' => $barista->id,
                'jadwal_kerja_id' => $jadwal->id,
                'kategori_alasan' => 'keluarga',
            ]);
            $izin->forceFill(['status' => IzinPulangAwal::STATUS_MENUNGGU, 'retroaktif' => false])->save();

            $this->actingAs($manajer)->from('/izin')->post("/izin/{$izin->id}/setujui")
                ->assertRedirect('/izin')
                ->assertSessionHas('sukses');
        }

        // Halaman manajer menampilkan penanda >= 3 kali
        $this->actingAs($manajer)->get('/izin')
            ->assertOk()
            ->assertSee('Barista Sering Izin')
            ->assertSee('Perlu Tinjauan');
    }

    public function test_persetujuan_izin_diri_sendiri_ditolak_403(): void
    {
        $manajer = $this->buatKaryawan('manajer');
        $jadwal = $this->buatJadwalDenganAbsensi($manajer);

        $izin = new IzinPulangAwal([
            'karyawan_id' => $manajer->id,
            'jadwal_kerja_id' => $jadwal->id,
            'kategori_alasan' => 'sakit',
        ]);
        $izin->forceFill(['status' => IzinPulangAwal::STATUS_MENUNGGU, 'retroaktif' => false])->save();

        // Form kembali dengan kode persetujuan_diri_sendiri; JSON mendapat 403
        $this->actingAs($manajer)->postJson("/izin/{$izin->id}/setujui")
            ->assertStatus(403)
            ->assertJsonPath('kode', 'persetujuan_diri_sendiri');

        $this->assertSame(IzinPulangAwal::STATUS_MENUNGGU, $izin->fresh()->status);
    }

    public function test_tinjauan_kategori_remake_dan_void_oleh_manajer(): void
    {
        $manajer = $this->buatKaryawan('manajer');
        $baristaAsal = $this->buatKaryawan('barista');
        $baristaRemake = $this->buatKaryawan('barista');
        $kasir = $this->buatKaryawan('kasir');

        // Barista ditolak 403 membuka halaman kategori
        $this->actingAs($baristaAsal)->get('/tinjauan-kategori')->assertForbidden();

        // Siapkan pesanan selesai lalu remake
        $pesananRemake = new Pesanan(['kode' => 'PSN-RMK-01', 'kasir_id' => $kasir->id, 'sumber' => 'kasir', 'total' => 20000]);
        $pesananRemake->forceFill(['status' => Pesanan::STATUS_DIPROSES, 'dikonfirmasi_at' => now()->subMinutes(20)])->save();

        $kerjaAsal = new PengerjaanPesanan(['pesanan_id' => $pesananRemake->id, 'barista_id' => $baristaAsal->id, 'waktu_mulai' => now()->subMinutes(18)]);
        $kerjaAsal->forceFill(['status' => PengerjaanPesanan::STATUS_SELESAI, 'waktu_selesai' => now()->subMinutes(15), 'durasi_detik' => 180])->save();

        $kerjaRemake = new PengerjaanPesanan([
            'pesanan_id' => $pesananRemake->id,
            'barista_id' => $baristaRemake->id,
            'waktu_mulai' => now()->subMinutes(10),
            'remake_dari_id' => $kerjaAsal->id,
            'alasan_remake' => 'Takaran gula salah',
        ]);
        $kerjaRemake->forceFill(['status' => PengerjaanPesanan::STATUS_SELESAI, 'waktu_selesai' => now()->subMinutes(8), 'durasi_detik' => 120])->save();

        // Siapkan pesanan void
        $pesananVoid = new Pesanan(['kode' => 'PSN-VOID-01', 'kasir_id' => $kasir->id, 'sumber' => 'kasir', 'total' => 18000]);
        $pesananVoid->forceFill([
            'status' => Pesanan::STATUS_VOID,
            'void_at' => now()->subMinutes(5),
            'void_oleh' => $kasir->id,
            'void_alasan' => 'Salah pencet menu',
        ])->save();

        // Halaman menampilkan keduanya di daftar belum dikategorikan
        $this->actingAs($manajer)->get('/tinjauan-kategori')
            ->assertOk()
            ->assertSee('PSN-RMK-01')
            ->assertSee('PSN-VOID-01');

        // Kategorikan remake
        $this->actingAs($manajer)->from('/tinjauan-kategori')->post("/tinjauan-kategori/remake/{$kerjaRemake->id}", [
            'kategori' => KlasifikasiService::REMAKE_SALAH_BUAT,
        ])->assertRedirect('/tinjauan-kategori')->assertSessionHas('sukses');

        $this->assertSame(KlasifikasiService::REMAKE_SALAH_BUAT, $kerjaRemake->fresh()->kategori_remake);

        // Kategorikan void
        $this->actingAs($manajer)->from('/tinjauan-kategori')->post("/tinjauan-kategori/void/{$pesananVoid->id}", [
            'kategori' => KlasifikasiService::VOID_SALAH_INPUT,
        ])->assertRedirect('/tinjauan-kategori')->assertSessionHas('sukses');

        $this->assertSame(KlasifikasiService::VOID_SALAH_INPUT, $pesananVoid->fresh()->void_kategori);

        // Mengubah kategori tanpa alasan ditolak
        $this->actingAs($manajer)->from('/tinjauan-kategori')->post("/tinjauan-kategori/void/{$pesananVoid->id}", [
            'kategori' => KlasifikasiService::VOID_PELANGGAN_BATAL,
        ])->assertRedirect('/tinjauan-kategori')->assertSessionHas('galat_kode', 'alasan_wajib');

        $this->assertSame(1, AuditLog::where('aksi', 'remake.kategori')->count());
        $this->assertSame(1, AuditLog::where('aksi', 'void.kategori')->count());
    }
}
