<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\Pesanan;
use App\Models\Shift;
use App\Services\KaryawanService;
use App\Services\PinService;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class KaryawanServiceTest extends TestCase
{
    use MembuatData;

    private KaryawanService $service;

    private PinService $pinService;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([Jabatan::KODE_ADMIN, Jabatan::KODE_MANAJER, Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR] as $kode) {
            $this->buatJabatan($kode);
        }

        $this->service = $this->app->make(KaryawanService::class);
        $this->pinService = $this->app->make(PinService::class);
    }

    public function test_semua_aksi_menolak_pelaku_bukan_pengelola_dan_pelaku_nonaktif(): void
    {
        $adminAktif = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $targetAktif = $this->buatKaryawan(Jabatan::KODE_BARISTA);
        $targetNonaktif = $this->buatKaryawan(Jabatan::KODE_BARISTA, ['is_active' => false]);

        foreach ([Jabatan::KODE_KASIR, Jabatan::KODE_BARISTA] as $peranSalah) {
            $pelakuSalah = $this->buatKaryawan($peranSalah);

            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->buat($pelakuSalah, 'Baru', 'baru@uji.test', Jabatan::KODE_BARISTA, 'sandi-aman-123')
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->ubah($pelakuSalah, $targetAktif, 'Ubah', $targetAktif->email, Jabatan::KODE_BARISTA)
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->aturKataSandi($pelakuSalah, $targetAktif, 'sandi-baru-123')
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->aturPin($pelakuSalah, $targetAktif, '123456')
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->nonaktifkan($pelakuSalah, $targetAktif)
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->aktifkan($pelakuSalah, $targetNonaktif)
            );
        }

        foreach ([$this->buatKaryawan(Jabatan::KODE_ADMIN, ['is_active' => false]), $this->buatKaryawan(Jabatan::KODE_MANAJER, ['is_active' => false])] as $pengelolaNonaktif) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                fn () => $this->service->buat($pengelolaNonaktif, 'Baru', 'baru@uji.test', Jabatan::KODE_BARISTA, 'sandi-aman-123')
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                fn () => $this->service->ubah($pengelolaNonaktif, $targetAktif, 'Ubah', $targetAktif->email, Jabatan::KODE_BARISTA)
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                fn () => $this->service->aturKataSandi($pengelolaNonaktif, $targetAktif, 'sandi-baru-123')
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                fn () => $this->service->aturPin($pengelolaNonaktif, $targetAktif, '123456')
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                fn () => $this->service->nonaktifkan($pengelolaNonaktif, $targetAktif)
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
                fn () => $this->service->aktifkan($pengelolaNonaktif, $targetNonaktif)
            );
        }

        $this->assertTrue($adminAktif->is_active);
    }

    public function test_manajer_hanya_boleh_mengelola_kasir_dan_barista(): void
    {
        $manajer = $this->buatKaryawan(Jabatan::KODE_MANAJER);
        $adminLain = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $manajerLain = $this->buatKaryawan(Jabatan::KODE_MANAJER);
        $manajerNonaktif = $this->buatKaryawan(Jabatan::KODE_MANAJER, ['is_active' => false]);

        // Manajer boleh membuat, mengubah, atur sandi/PIN, menonaktifkan, dan mengaktifkan Barista & Kasir.
        $barista = $this->service->buat($manajer, 'Budi Barista', 'budi.barista@gmail.com', Jabatan::KODE_BARISTA, 'SandiBudi#2026');
        $this->assertTrue($barista->punyaPeran(Jabatan::KODE_BARISTA));

        $diubah = $this->service->ubah($manajer, $barista, 'Budi Kasir', 'budi.kasir@gmail.com', Jabatan::KODE_KASIR, false, true);
        $this->assertTrue($diubah->punyaPeran(Jabatan::KODE_KASIR));
        $this->assertTrue($diubah->bisa_bar);

        $this->service->aturKataSandi($manajer, $diubah, 'SandiBudiBaru#2026');
        $this->service->aturPin($manajer, $diubah, '654321');
        $this->assertTrue($this->pinService->verifikasi($diubah->fresh(), '654321'));

        $nonaktif = $this->service->nonaktifkan($manajer, $diubah->fresh());
        $this->assertFalse($nonaktif->is_active);
        $aktif = $this->service->aktifkan($manajer, $nonaktif);
        $this->assertTrue($aktif->is_active);

        // Manajer ditolak menyentuh Admin maupun sesama Manajer, serta tidak boleh mempromosikan Kasir/Barista ke Admin/Manajer.
        foreach ([Jabatan::KODE_ADMIN, Jabatan::KODE_MANAJER] as $jabatanTerlarang) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->buat($manajer, 'Ilegal', "ilegal.{$jabatanTerlarang}@gmail.com", $jabatanTerlarang, 'SandiIlegal#2026')
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->ubah($manajer, $aktif->fresh(), $aktif->nama, $aktif->email, $jabatanTerlarang)
            );
        }

        foreach ([$adminLain, $manajerLain] as $targetTerlarang) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->ubah($manajer, $targetTerlarang, 'Ubah', $targetTerlarang->email, Jabatan::KODE_BARISTA)
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->aturKataSandi($manajer, $targetTerlarang, 'SandiBaru#2026')
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->aturPin($manajer, $targetTerlarang, '123456')
            );
            $this->harapkanAturanBisnis(
                AturanBisnisException::PERAN_TIDAK_SESUAI,
                fn () => $this->service->nonaktifkan($manajer, $targetTerlarang)
            );
        }

        $this->harapkanAturanBisnis(
            AturanBisnisException::PERAN_TIDAK_SESUAI,
            fn () => $this->service->aktifkan($manajer, $manajerNonaktif)
        );
    }

    public function test_buat_karyawan_berhasil_dan_menolak_email_ganda_atau_input_tidak_valid(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $sandiUnik = 'SandiRahasiaBuat#2026';

        $karyawan = $this->service->buat(
            $admin,
            '  Rina Barista  ',
            '  rina@koat.local  ',
            Jabatan::KODE_BARISTA,
            $sandiUnik
        );

        $this->assertSame('Rina Barista', $karyawan->nama);
        $this->assertSame('rina@koat.local', $karyawan->email);
        $this->assertTrue($karyawan->is_active);
        $this->assertTrue($karyawan->punyaPeran(Jabatan::KODE_BARISTA));
        $this->assertNull($karyawan->pin_hash);
        $this->assertTrue(Auth::attempt(['email' => 'rina@koat.local', 'password' => $sandiUnik]));

        // Email ganda persis maupun beda huruf besar/kecil ditolak.
        $this->harapkanAturanBisnis(
            AturanBisnisException::EMAIL_SUDAH_DIPAKAI,
            fn () => $this->service->buat($admin, 'Duplikat Satu', 'rina@koat.local', Jabatan::KODE_KASIR, 'sandi-aman-123')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::EMAIL_SUDAH_DIPAKAI,
            fn () => $this->service->buat($admin, 'Duplikat Huruf Besar', 'RINA@KOAT.LOCAL', Jabatan::KODE_KASIR, 'sandi-aman-123')
        );

        // Email milik baris karyawan yang sudah soft-deleted juga tetap ditolak.
        $terhapus = $this->buatKaryawan(Jabatan::KODE_BARISTA, ['email' => 'lama@koat.local']);
        $terhapus->delete();

        $this->harapkanAturanBisnis(
            AturanBisnisException::EMAIL_SUDAH_DIPAKAI,
            fn () => $this->service->buat($admin, 'Pakai Email Lama', 'LAMA@koat.local', Jabatan::KODE_BARISTA, 'sandi-aman-123')
        );

        // Validasi nama, email, jabatan, dan batas panjang kata sandi (A-BARU-2: 8..72 karakter).
        $this->harapkanAturanBisnis(
            AturanBisnisException::NAMA_TIDAK_VALID,
            fn () => $this->service->buat($admin, '   ', 'valid1@koat.local', Jabatan::KODE_BARISTA, 'sandi-aman-123')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::EMAIL_TIDAK_VALID,
            fn () => $this->service->buat($admin, 'Nama Valid', 'bukan-email', Jabatan::KODE_BARISTA, 'sandi-aman-123')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::JABATAN_TIDAK_VALID,
            fn () => $this->service->buat($admin, 'Nama Valid', 'valid2@koat.local', 'direktur', 'sandi-aman-123')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::SANDI_TIDAK_VALID,
            fn () => $this->service->buat($admin, 'Nama Valid', 'valid3@koat.local', Jabatan::KODE_BARISTA, '1234567')
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::SANDI_TIDAK_VALID,
            fn () => $this->service->buat($admin, 'Nama Valid', 'valid4@koat.local', Jabatan::KODE_BARISTA, str_repeat('a', 73))
        );
    }

    public function test_atur_kata_sandi_dan_pin_serta_audit_tanpa_rahasia(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $sandiAwal = 'SandiAwal#8888';
        $sandiBaru = 'SandiBaru#9999';
        $pinBaru = '584920';

        $staf = $this->service->buat($admin, 'Doni Kasir', 'doni@koat.local', Jabatan::KODE_KASIR, $sandiAwal);

        // Nonaktifkan pintasan isHashed pada hasher selama pengujian aturKataSandi agar cast 'password' => 'hashed'
        // selalu meng-hash nilai yang diberikan ke forceFill; bila aturKataSandi memanggil Hash::make() manual
        // sebelum forceFill (mutan M4), sandi akan ter-hash ganda dan login dengan sandi baru gagal.
        \Illuminate\Support\Facades\Hash::extend('bcrypt', fn () => new class(['rounds' => 4]) extends \Illuminate\Hashing\BcryptHasher {
            public function info($hashedValue): array
            {
                return ['algo' => null, 'algoName' => 'unknown', 'options' => []];
            }
        });
        \Illuminate\Support\Facades\Hash::forgetDrivers();

        // Ganti kata sandi: login nyata dengan sandi baru berhasil dan sandi lama gagal (menangkap hash ganda M4).
        $this->service->aturKataSandi($admin, $staf, $sandiBaru);

        Auth::logout();
        $this->assertFalse(Auth::attempt(['email' => 'doni@koat.local', 'password' => $sandiAwal]));
        $this->assertTrue(Auth::attempt(['email' => 'doni@koat.local', 'password' => $sandiBaru]));

        Auth::logout();
        $this->post('/login', ['email' => 'doni@koat.local', 'password' => $sandiBaru])
            ->assertRedirect('/beranda');
        $this->assertAuthenticatedAs($staf->fresh());

        // Simulasikan PIN terkunci pada staf, lalu atur PIN baru lewat KaryawanService::aturPin (A-BARU-3).
        $staf->forceFill([
            'pin_hash' => bcrypt('111111'),
            'pin_attempts' => 5,
            'pin_locked_until' => now()->addMinutes(5),
        ])->save();

        $this->service->aturPin($admin, $staf->fresh(), $pinBaru);

        $stafSegar = $staf->fresh();
        $this->assertSame(0, $stafSegar->pin_attempts);
        $this->assertNull($stafSegar->pin_locked_until);
        $this->assertTrue($this->pinService->verifikasi($stafSegar, $pinBaru));

        // Pastikan ada tepat 1 baris audit 'pin.atur' berpelaku admin.
        $auditPin = AuditLog::where('aksi', 'pin.atur')->where('model_id', $staf->id)->get();
        $this->assertCount(1, $auditPin);
        $this->assertSame($admin->id, $auditPin->first()->karyawan_id);

        // Pemeriksaan menyeluruh audit (M5): tidak ada satu pun baris audit_log yang memuat nilai sandi atau PIN.
        $semuaAudit = AuditLog::all();
        $this->assertNotEmpty($semuaAudit);

        foreach ($semuaAudit as $baris) {
            $jsonSebelum = json_encode($baris->data_sebelum) ?: '';
            $jsonSesudah = json_encode($baris->data_sesudah) ?: '';

            $this->assertStringNotContainsString($sandiAwal, $jsonSebelum);
            $this->assertStringNotContainsString($sandiAwal, $jsonSesudah);
            $this->assertStringNotContainsString($sandiBaru, $jsonSebelum);
            $this->assertStringNotContainsString($sandiBaru, $jsonSesudah);
            $this->assertStringNotContainsString($pinBaru, $jsonSebelum);
            $this->assertStringNotContainsString($pinBaru, $jsonSesudah);
            $this->assertStringNotContainsString((string) $stafSegar->password, $jsonSesudah);
            $this->assertStringNotContainsString((string) $stafSegar->pin_hash, $jsonSesudah);
        }
    }

    public function test_admin_terakhir_tidak_bisa_dinonaktifkan_atau_diganti_jabatannya_dan_diri_sendiri_ditolak(): void
    {
        $admin1 = $this->buatKaryawan(Jabatan::KODE_ADMIN, ['email' => 'admin1@koat.local']);

        // Satu-satunya admin aktif tidak boleh dinonaktifkan dan tidak boleh diganti jabatannya (R11-2, A-BARU-1).
        $this->harapkanAturanBisnis(
            AturanBisnisException::ADMIN_AKTIF_TERAKHIR,
            fn () => $this->service->nonaktifkan($admin1, $admin1)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::ADMIN_AKTIF_TERAKHIR,
            fn () => $this->service->ubah($admin1, $admin1, $admin1->nama, $admin1->email, Jabatan::KODE_MANAJER)
        );
        $this->assertTrue($admin1->fresh()->is_active);
        $this->assertTrue($admin1->fresh()->punyaPeran(Jabatan::KODE_ADMIN));

        // Ubah nama/email tanpa mengubah jabatan pada satu-satunya admin tetap diizinkan.
        $this->service->ubah($admin1, $admin1, 'Admin Utama Baru', 'admin1@koat.local', Jabatan::KODE_ADMIN);
        $this->assertSame('Admin Utama Baru', $admin1->fresh()->nama);

        // Dengan dua admin aktif: admin1 tidak boleh menonaktifkan diri sendiri, tetapi boleh menonaktifkan admin2.
        $admin2 = $this->buatKaryawan(Jabatan::KODE_ADMIN, ['email' => 'admin2@koat.local']);
        $admin2DalamMemori = clone $admin2;

        $this->harapkanAturanBisnis(
            AturanBisnisException::TIDAK_BOLEH_NONAKTIFKAN_DIRI_SENDIRI,
            fn () => $this->service->nonaktifkan($admin1, $admin1)
        );

        $this->service->nonaktifkan($admin1, $admin2);
        $this->assertFalse($admin2->fresh()->is_active);

        // Sesudah admin2 nonaktif di DB, admin1 kembali menjadi satu-satunya admin aktif di DB:
        // bahkan bila permintaan paralel dari objek admin2DalamMemori mencoba menonaktifkan admin1, harus ditolak ADMIN_AKTIF_TERAKHIR.
        $this->harapkanAturanBisnis(
            AturanBisnisException::ADMIN_AKTIF_TERAKHIR,
            fn () => $this->service->nonaktifkan($admin2DalamMemori, $admin1->fresh())
        );
        $this->assertTrue($admin1->fresh()->is_active);

        // Aktifkan kembali admin2: sekarang admin2 boleh diganti jabatannya menjadi manajer karena admin1 masih aktif.
        $this->service->aktifkan($admin1, $admin2->fresh());
        $this->assertTrue($admin2->fresh()->is_active);

        $this->service->ubah($admin1, $admin2->fresh(), 'Mantan Admin', 'admin2@koat.local', Jabatan::KODE_MANAJER);
        $this->assertTrue($admin2->fresh()->punyaPeran(Jabatan::KODE_MANAJER));
    }

    public function test_karyawan_dengan_pengerjaan_aktif_atau_absensi_terbuka_ditolak_sampai_selesai(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $kasir = $this->buatKaryawan(Jabatan::KODE_KASIR);
        $barista = $this->buatKaryawan(Jabatan::KODE_BARISTA);

        // 1. Buat pengerjaan pesanan aktif (STATUS_DIKERJAKAN) untuk barista.
        $pesanan = new Pesanan();
        $pesanan->fill([
            'kode' => 'PSN-UJI-0001',
            'kasir_id' => $kasir->id,
            'sumber' => Pesanan::SUMBER_KASIR,
            'total' => 18000,
        ]);
        $pesanan->forceFill([
            'status' => Pesanan::STATUS_DIPROSES,
            'dikonfirmasi_at' => now(),
            'dikonfirmasi_oleh' => $kasir->id,
        ])->save();

        $pengerjaan = new PengerjaanPesanan();
        $pengerjaan->forceFill([
            'pesanan_id' => $pesanan->id,
            'barista_id' => $barista->id,
            'waktu_mulai' => now()->subMinutes(3),
            'status' => PengerjaanPesanan::STATUS_DIKERJAKAN,
        ])->save();

        // Selama pengerjaan aktif: tidak boleh dinonaktifkan dan tidak boleh diganti jabatan (R11-2, M3).
        $this->harapkanAturanBisnis(
            AturanBisnisException::PEKERJAAN_MASIH_AKTIF,
            fn () => $this->service->nonaktifkan($admin, $barista)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::PEKERJAAN_MASIH_AKTIF,
            fn () => $this->service->ubah($admin, $barista, $barista->nama, $barista->email, Jabatan::KODE_KASIR)
        );
        $this->assertTrue($barista->fresh()->is_active);

        // Selesaikan pengerjaan pesanan.
        $pengerjaan->forceFill([
            'status' => PengerjaanPesanan::STATUS_SELESAI,
            'waktu_selesai' => now(),
            'durasi_detik' => 180,
        ])->save();

        // 2. Buat absensi terbuka (waktu_pulang = null) untuk barista.
        $shift = Shift::create([
            'nama' => 'Pagi Uji',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '16:00:00',
            'toleransi_terlambat_menit' => 15,
        ]);
        $jadwal = JadwalKerja::create([
            'karyawan_id' => $barista->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
        ]);
        $absensi = Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $barista->id,
            'waktu_masuk' => now()->subHour(),
            'waktu_pulang' => null,
            'terlambat' => false,
            'keterlambatan_menit' => 0,
            'pulang_awal' => false,
            'metode' => Absensi::METODE_TOMBOL_WIFI,
        ]);

        // Selama absensi terbuka: tidak boleh dinonaktifkan dan tidak boleh diganti jabatan.
        $this->harapkanAturanBisnis(
            AturanBisnisException::PEKERJAAN_MASIH_AKTIF,
            fn () => $this->service->nonaktifkan($admin, $barista)
        );
        $this->harapkanAturanBisnis(
            AturanBisnisException::PEKERJAAN_MASIH_AKTIF,
            fn () => $this->service->ubah($admin, $barista, $barista->nama, $barista->email, Jabatan::KODE_KASIR)
        );

        // Tutup absensi (isi waktu_pulang): sekarang ganti jabatan dan nonaktifkan berhasil.
        $absensi->forceFill(['waktu_pulang' => now()])->save();

        $baristaDiubah = $this->service->ubah($admin, $barista->fresh(), 'Barista Jadi Kasir', $barista->email, Jabatan::KODE_KASIR);
        $this->assertTrue($baristaDiubah->punyaPeran(Jabatan::KODE_KASIR));

        $baristaNonaktif = $this->service->nonaktifkan($admin, $baristaDiubah);
        $this->assertFalse($baristaNonaktif->is_active);

        // Menonaktifkan lagi saat sudah nonaktif ditolak STATUS_TIDAK_VALID.
        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->service->nonaktifkan($admin, $baristaNonaktif)
        );

        // Mengaktifkan kembali berhasil, dan mengaktifkan lagi saat sudah aktif ditolak STATUS_TIDAK_VALID.
        $baristaAktifLagi = $this->service->aktifkan($admin, $baristaNonaktif);
        $this->assertTrue($baristaAktifLagi->is_active);

        $this->harapkanAturanBisnis(
            AturanBisnisException::STATUS_TIDAK_VALID,
            fn () => $this->service->aktifkan($admin, $baristaAktifLagi)
        );
    }
}
