<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\IzinPulangAwal;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Shift;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class KaryawanNonaktifKioskTest extends TestCase
{
    use MembuatData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferensiSeeder::class);
    }

    /**
     * AC15-1: Karyawan nonaktif tidak muncul pada dropdown pilihan izin pulang awal (GET /izin).
     *
     * Dua karyawan dengan nama unik (Aktif Uji Kuarsa & Nonaktif Uji Zirkon) masing-masing
     * memiliki jadwal yang sudah absen masuk dalam rentang retroaktif.
     * Tamu tanpa login hanya melihat karyawan aktif; setelah karyawan nonaktif diaktifkan
     * kembali, namanya muncul di dropdown.
     */
    public function test_karyawan_nonaktif_tidak_tampil_pada_dropdown_izin_dan_muncul_setelah_diaktifkan(): void
    {
        $shift = Shift::firstOrFail();
        $tanggal = now()->toDateString();

        $aktif = $this->buatKaryawan(Jabatan::KODE_BARISTA, [
            'nama' => 'Aktif Uji Kuarsa',
            'email' => 'kuarsa@koat.local',
            'is_active' => true,
        ]);

        $nonaktif = $this->buatKaryawan(Jabatan::KODE_BARISTA, [
            'nama' => 'Nonaktif Uji Zirkon',
            'email' => 'zirkon@koat.local',
            'is_active' => false,
        ]);

        // Berikan jadwal dan absen masuk untuk keduanya pada hari ini (dalam rentang retroaktif).
        $jadwalAktif = JadwalKerja::create([
            'karyawan_id' => $aktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
            'status' => JadwalKerja::STATUS_HADIR,
        ]);
        Absensi::create([
            'jadwal_kerja_id' => $jadwalAktif->id,
            'karyawan_id' => $aktif->id,
            'waktu_masuk' => Carbon::parse($tanggal.' 08:00:00', 'Asia/Jakarta'),
        ]);

        $jadwalNonaktif = JadwalKerja::create([
            'karyawan_id' => $nonaktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
            'status' => JadwalKerja::STATUS_HADIR,
        ]);
        Absensi::create([
            'jadwal_kerja_id' => $jadwalNonaktif->id,
            'karyawan_id' => $nonaktif->id,
            'waktu_masuk' => Carbon::parse($tanggal.' 08:00:00', 'Asia/Jakarta'),
        ]);

        // 1. Sebagai tamu tanpa login: nama aktif tampil di dropdown, nama nonaktif TIDAK tampil (M1).
        $responsTamu = $this->get('/izin');
        $responsTamu->assertOk();
        $responsTamu->assertSee('Aktif Uji Kuarsa');
        $responsTamu->assertDontSee('Nonaktif Uji Zirkon');

        // 2. Aktifkan kembali karyawan nonaktif: namanya sekarang harus muncul di dropdown.
        $nonaktif->forceFill(['is_active' => true])->save();

        $responsSetelahAktif = $this->get('/izin');
        $responsSetelahAktif->assertOk();
        $responsSetelahAktif->assertSee('Nonaktif Uji Zirkon');
    }

    /**
     * AC15-2: Pengajuan izin milik karyawan nonaktif ditolak dan riwayat izin tetap tampil bagi manajer.
     */
    public function test_pengajuan_izin_karyawan_nonaktif_ditolak_dan_riwayat_tetap_tampil_bagi_manajer(): void
    {
        $shift = Shift::firstOrFail();
        $tanggal = now()->toDateString();
        $pinZirkon = '654321';

        $manajer = $this->buatKaryawan(Jabatan::KODE_MANAJER, [
            'nama' => 'Manajer Uji Topaz',
            'email' => 'topaz@koat.local',
        ]);

        $nonaktif = $this->buatKaryawan(Jabatan::KODE_BARISTA, [
            'nama' => 'Nonaktif Uji Zirkon',
            'email' => 'zirkon.pengajuan@koat.local',
            'is_active' => false,
            'pin_hash' => bcrypt($pinZirkon),
        ]);

        $jadwal = JadwalKerja::create([
            'karyawan_id' => $nonaktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
            'status' => JadwalKerja::STATUS_HADIR,
        ]);
        Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $nonaktif->id,
            'waktu_masuk' => Carbon::parse($tanggal.' 08:00:00', 'Asia/Jakarta'),
        ]);

        // Buat satu riwayat izin yang sudah disetujui sebelumnya saat staf masih aktif.
        $izinLama = new IzinPulangAwal([
            'karyawan_id' => $nonaktif->id,
            'jadwal_kerja_id' => $jadwal->id,
            'kategori_alasan' => IzinPulangAwal::ALASAN_SAKIT,
            'keterangan' => 'Izin lama saat masih aktif',
        ]);
        $izinLama->forceFill([
            'status' => IzinPulangAwal::STATUS_DISETUJUI,
            'disetujui_oleh' => $manajer->id,
            'waktu_disetujui' => now(),
            'retroaktif' => false,
        ])->save();

        $jumlahIzinAwal = IzinPulangAwal::count();

        // 1. Coba ajukan izin pulang awal baru dengan PIN yang benar untuk jadwal karyawan nonaktif: harus ditolak.
        $responsAjukan = $this->post('/izin/ajukan', [
            'jadwal_kerja_id' => $jadwal->id,
            'kategori' => IzinPulangAwal::ALASAN_KELUARGA,
            'keterangan' => 'Mencoba ajukan izin baru',
            'pin' => $pinZirkon,
        ]);

        // Ditolak dengan galat di sesi dan tidak ada baris baru di izin_pulang_awal.
        $responsAjukan->assertSessionHas('galat');
        $this->assertSame($jumlahIzinAwal, IzinPulangAwal::count());

        // 2. Sebagai manajer yang login: riwayat izin lama milik karyawan nonaktif tetap terlihat di daftar.
        $responsManajer = $this->actingAs($manajer)->get('/izin');
        $responsManajer->assertOk();
        $responsManajer->assertSee('Nonaktif Uji Zirkon');
        $responsManajer->assertSee('Izin lama saat masih aktif');
    }

    /**
     * AC15-3: Karyawan nonaktif tidak muncul pada jadwal shift kartu publik kiosk absensi (GET /absen).
     */
    public function test_karyawan_nonaktif_tidak_tampil_pada_jadwal_shift_kiosk_absen_dan_muncul_setelah_diaktifkan(): void
    {
        $shift = Shift::firstOrFail();
        $tanggal = now()->toDateString();

        $aktif = $this->buatKaryawan(Jabatan::KODE_BARISTA, [
            'nama' => 'Barista Aktif Obsidian',
            'email' => 'obsidian@koat.local',
            'is_active' => true,
        ]);

        $nonaktif = $this->buatKaryawan(Jabatan::KODE_BARISTA, [
            'nama' => 'Barista Nonaktif Bismut',
            'email' => 'bismut@koat.local',
            'is_active' => false,
        ]);

        // Buat jadwal kerja hari ini untuk keduanya.
        JadwalKerja::create([
            'karyawan_id' => $aktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
            'status' => JadwalKerja::STATUS_DIJADWALKAN,
        ]);

        JadwalKerja::create([
            'karyawan_id' => $nonaktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
            'status' => JadwalKerja::STATUS_DIJADWALKAN,
        ]);

        // 1. Sebagai tamu tanpa login di kiosk absen:
        // Barista aktif tampil di kartu "Jadwal Shift", barista nonaktif TIDAK tampil (M2).
        $responsKiosk = $this->get('/absen');
        $responsKiosk->assertOk();
        $responsKiosk->assertSee('Barista Aktif Obsidian');
        $responsKiosk->assertDontSee('Barista Nonaktif Bismut');

        // 2. Aktifkan kembali barista nonaktif: namanya sekarang muncul di kartu "Jadwal Shift".
        $nonaktif->forceFill(['is_active' => true])->save();

        $responsSetelahAktif = $this->get('/absen');
        $responsSetelahAktif->assertOk();
        $responsSetelahAktif->assertSee('Barista Nonaktif Bismut');
    }
}
