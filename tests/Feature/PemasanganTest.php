<?php

namespace Tests\Feature;

use App\Console\Commands\AturSandiKaryawan;
use App\Console\Commands\BuatAdminPertama;
use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Kriteria;
use App\Models\Shift;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class PemasanganTest extends TestCase
{
    use MembuatData;

    /**
     * AC14-1: Skenario instalasi dari nol pada database yang baru dimigrasi.
     *
     * Menjalankan ReferensiSeeder lalu koat:buat-admin dengan input interaktif.
     * Memastikan admin aktif dibuat, PIN null, login web berhasil, halaman /admin/karyawan 200,
     * serta audit log tercatat tanpa memuat nilai sandi ataupun hash-nya.
     * Juga membuktikan penegasan bahwa karyawan_id bernilai NULL meski sebelumnya ada sesi login.
     */
    public function test_instalasi_dari_nol_dan_buat_admin_pertama_berhasil(): void
    {
        // 1. Simulasikan sesi login sebelumnya (mis. staf lain), lalu bersihkan dengan Auth::logout().
        // Sesuai penegasan (2): karyawan_id pada baris audit harus bernilai NULL secara eksplisit.
        $this->seed(ReferensiSeeder::class);
        $stafLain = $this->buatKaryawan(Jabatan::KODE_BARISTA, ['email' => 'staf.lama@koat.local']);
        $this->actingAs($stafLain);
        $this->assertNotNull(Auth::id());

        Auth::logout();
        $this->assertNull(Auth::id());

        // Bersihkan karyawan uji agar database kembali bersih hanya berisi data referensi seeder.
        Karyawan::query()->forceDelete();
        AuditLog::query()->forceDelete();

        $namaAdmin = 'Admin Utama Koat';
        $emailAdmin = 'admin.utama@koat.local';
        $sandiAdmin = 'SandiAdmin#2026';

        // 2. Jalankan perintah koat:buat-admin secara interaktif.
        $this->artisan('koat:buat-admin')
            ->expectsQuestion('Nama admin', $namaAdmin)
            ->expectsQuestion('Email admin', $emailAdmin)
            ->expectsQuestion('Kata sandi', $sandiAdmin)
            ->expectsQuestion('Konfirmasi kata sandi', $sandiAdmin)
            ->expectsOutput("Akun admin [{$namaAdmin}] ({$emailAdmin}) berhasil dibuat.")
            ->assertExitCode(0);

        // 3. Verifikasi record admin di database.
        $admin = Karyawan::where('email', $emailAdmin)->first();
        $this->assertNotNull($admin);
        $this->assertSame($namaAdmin, $admin->nama);
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->punyaPeran(Jabatan::KODE_ADMIN));
        $this->assertNull($admin->pin_hash);

        // 4. Verifikasi login nyata via POST /login dengan kata sandi yang diketik.
        $this->post('/login', [
            'email' => $emailAdmin,
            'password' => $sandiAdmin,
        ])->assertRedirect('/beranda');

        $this->assertAuthenticatedAs($admin);

        // 5. Verifikasi akses ke halaman admin karyawan (GET /admin/karyawan -> 200).
        $this->get('/admin/karyawan')->assertOk();

        // 6. Verifikasi baris audit: aksi 'karyawan.buat_admin_pertama', karyawan_id NULL, data audit bersih dari rahasia.
        $audit = AuditLog::where('aksi', 'karyawan.buat_admin_pertama')
            ->where('model_id', $admin->id)
            ->first();

        $this->assertNotNull($audit);
        $this->assertNull($audit->karyawan_id, 'karyawan_id pada audit sistem harus bernilai NULL secara eksplisit.');
        $this->assertSame($admin->nama, $audit->data_sesudah['nama'] ?? null);
        $this->assertSame($admin->email, $audit->data_sesudah['email'] ?? null);
        $this->assertSame(Jabatan::KODE_ADMIN, $audit->data_sesudah['jabatan_kode'] ?? null);

        // Pemeriksaan menyeluruh bahwa nilai sandi teks biasa maupun hash bcrypt tidak ada di seluruh kolom audit_log.
        $semuaAudit = AuditLog::all();
        foreach ($semuaAudit as $log) {
            $jsonSebelum = json_encode($log->data_sebelum) ?: '';
            $jsonSesudah = json_encode($log->data_sesudah) ?: '';

            $this->assertStringNotContainsString($sandiAdmin, $jsonSebelum);
            $this->assertStringNotContainsString($sandiAdmin, $jsonSesudah);
            $this->assertStringNotContainsString((string) $admin->password, $jsonSebelum);
            $this->assertStringNotContainsString((string) $admin->password, $jsonSesudah);
        }
    }

    /**
     * AC14-2: Pengujian seluruh kasus penolakan pada perintah koat:buat-admin.
     *
     * Membuktikan bahwa pada setiap penolakan, jumlah baris karyawan dan audit tidak bertambah.
     */
    public function test_penolakan_buat_admin_pertama_dan_keutuhan_data(): void
    {
        // Kasus A: Baris jabatan admin belum ada di database (seeder belum jalan).
        $jumlahKaryawanAwal = Karyawan::count();
        $jumlahAuditAwal = AuditLog::count();

        $this->artisan('koat:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Baru')
            ->expectsQuestion('Email admin', 'admin.baru@koat.local')
            ->expectsQuestion('Kata sandi', 'SandiValid#1234')
            ->expectsQuestion('Konfirmasi kata sandi', 'SandiValid#1234')
            ->expectsOutputToContain('php artisan db:seed --class=ReferensiSeeder --force')
            ->assertExitCode(1);

        $this->assertSame($jumlahKaryawanAwal, Karyawan::count());
        $this->assertSame($jumlahAuditAwal, AuditLog::count());

        // Jalankan ReferensiSeeder untuk kasus-kasus berikutnya.
        $this->seed(ReferensiSeeder::class);

        // Kasus B: Tanpa interaksi (--no-interaction) ditolak sebelum menyentuh database.
        $this->artisan('koat:buat-admin', ['--no-interaction' => true])
            ->expectsOutputToContain('memerlukan interaksi terminal')
            ->assertExitCode(1);

        $this->assertSame($jumlahKaryawanAwal, Karyawan::count());
        $this->assertSame($jumlahAuditAwal, AuditLog::count());

        // Kasus C: Konfirmasi kata sandi berbeda.
        $this->artisan('koat:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Baru')
            ->expectsQuestion('Email admin', 'admin.baru@koat.local')
            ->expectsQuestion('Kata sandi', 'SandiValid#1234')
            ->expectsQuestion('Konfirmasi kata sandi', 'SandiBeda#9999')
            ->expectsOutput('Konfirmasi kata sandi tidak cocok.')
            ->assertExitCode(1);

        $this->assertSame($jumlahKaryawanAwal, Karyawan::count());
        $this->assertSame($jumlahAuditAwal, AuditLog::count());

        // Kasus D: Email tidak valid.
        $this->artisan('koat:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Baru')
            ->expectsQuestion('Email admin', 'bukan-email-valid')
            ->expectsQuestion('Kata sandi', 'SandiValid#1234')
            ->expectsQuestion('Konfirmasi kata sandi', 'SandiValid#1234')
            ->expectsOutput('Format alamat email tidak valid.')
            ->assertExitCode(1);

        $this->assertSame($jumlahKaryawanAwal, Karyawan::count());
        $this->assertSame($jumlahAuditAwal, AuditLog::count());

        // Kasus E: Kata sandi terlalu pendek (< 8 karakter) dan terlalu panjang (> 72 karakter) (M4).
        $this->artisan('koat:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Baru')
            ->expectsQuestion('Email admin', 'admin.pendek@koat.local')
            ->expectsQuestion('Kata sandi', '1234567')
            ->expectsQuestion('Konfirmasi kata sandi', '1234567')
            ->expectsOutputToContain('Kata sandi harus terdiri dari 8 sampai 72 karakter.')
            ->assertExitCode(1);

        $sandiPanjang = str_repeat('A', 73);
        $this->artisan('koat:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Baru')
            ->expectsQuestion('Email admin', 'admin.panjang@koat.local')
            ->expectsQuestion('Kata sandi', $sandiPanjang)
            ->expectsQuestion('Konfirmasi kata sandi', $sandiPanjang)
            ->expectsOutputToContain('Kata sandi harus terdiri dari 8 sampai 72 karakter.')
            ->assertExitCode(1);

        $this->assertSame($jumlahKaryawanAwal, Karyawan::count());
        $this->assertSame($jumlahAuditAwal, AuditLog::count());

        // Kasus F: Email ganda (termasuk email yang sudah terhapus lunak, dan beda huruf besar-kecil) (M3).
        $adminLama = $this->buatKaryawan(Jabatan::KODE_BARISTA, ['email' => 'lama@koat.local']);
        $adminLama->delete(); // Soft-deleted

        $this->artisan('koat:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Baru')
            ->expectsQuestion('Email admin', 'LAMA@koat.local')
            ->expectsQuestion('Kata sandi', 'SandiValid#1234')
            ->expectsQuestion('Konfirmasi kata sandi', 'SandiValid#1234')
            ->expectsOutput('Alamat email tersebut sudah digunakan oleh karyawan lain.')
            ->assertExitCode(1);

        // Kasus G: Bila hanya ada admin nonaktif, pembuatan admin baru diizinkan.
        $adminNonaktif = $this->buatKaryawan(Jabatan::KODE_ADMIN, [
            'email' => 'admin.nonaktif@koat.local',
            'is_active' => false,
        ]);

        $this->artisan('koat:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Pengganti')
            ->expectsQuestion('Email admin', 'admin.aktif@koat.local')
            ->expectsQuestion('Kata sandi', 'SandiBaru#8888')
            ->expectsQuestion('Konfirmasi kata sandi', 'SandiBaru#8888')
            ->assertExitCode(0);

        $this->assertTrue(Karyawan::where('email', 'admin.aktif@koat.local')->value('is_active'));

        // Kasus H: Sudah ada admin aktif (termasuk dua pemanggilan beruntun: pemanggilan kedua ditolak) (M1).
        $jumlahKaryawanSaatIni = Karyawan::count();
        $jumlahAuditSaatIni = AuditLog::count();

        $this->artisan('koat:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Kedua')
            ->expectsQuestion('Email admin', 'admin.kedua@koat.local')
            ->expectsQuestion('Kata sandi', 'SandiKedua#8888')
            ->expectsQuestion('Konfirmasi kata sandi', 'SandiKedua#8888')
            ->expectsOutputToContain('Perintah ini hanya untuk pemasangan awal, gunakan layar Karyawan')
            ->assertExitCode(1);

        $this->assertSame($jumlahKaryawanSaatIni, Karyawan::count());
        $this->assertSame($jumlahAuditSaatIni, AuditLog::count());
    }

    /**
     * AC14-3: Pengujian perintah koat:atur-sandi (pemulihan kata sandi terminal).
     */
    public function test_atur_sandi_terminal_berhasil_dan_menolak_kasus_salah(): void
    {
        $this->seed(ReferensiSeeder::class);
        $sandiLama = 'SandiLama#1111';
        $sandiBaru = 'SandiBaru#2222';
        $karyawan = $this->buatKaryawan(Jabatan::KODE_KASIR, [
            'email' => 'kasir.uji@koat.local',
            'password' => $sandiLama,
            'is_active' => true,
        ]);
        $karyawan->forceFill(['pin_hash' => bcrypt('123456')])->save();

        // 1. Login awal dengan sandi lama berhasil.
        $this->post('/login', [
            'email' => 'kasir.uji@koat.local',
            'password' => $sandiLama,
        ])->assertRedirect('/beranda');

        Auth::logout();

        // 2. Penolakan: tanpa interaksi ditolak.
        $this->artisan('koat:atur-sandi', [
            'email' => 'kasir.uji@koat.local',
            '--no-interaction' => true,
        ])->assertExitCode(1);

        // 3. Penolakan: email tidak dikenal / tidak ditemukan ditolak.
        $this->artisan('koat:atur-sandi', ['email' => 'tidak.ada@koat.local'])
            ->expectsQuestion('Kata sandi baru', $sandiBaru)
            ->expectsQuestion('Konfirmasi kata sandi baru', $sandiBaru)
            ->expectsOutputToContain('tidak ditemukan')
            ->assertExitCode(1);

        // 4. Penolakan: kata sandi pendek (< 8 karakter) ditolak.
        $this->artisan('koat:atur-sandi', ['email' => 'kasir.uji@koat.local'])
            ->expectsQuestion('Kata sandi baru', '123')
            ->expectsQuestion('Konfirmasi kata sandi baru', '123')
            ->expectsOutputToContain('Kata sandi harus terdiri dari 8 sampai 72 karakter.')
            ->assertExitCode(1);

        // 5. Penolakan: konfirmasi kata sandi berbeda ditolak.
        $this->artisan('koat:atur-sandi', ['email' => 'kasir.uji@koat.local'])
            ->expectsQuestion('Kata sandi baru', $sandiBaru)
            ->expectsQuestion('Konfirmasi kata sandi baru', 'SandiLain#9999')
            ->expectsOutput('Konfirmasi kata sandi tidak cocok.')
            ->assertExitCode(1);

        // 6. Jalankan pemulihan kata sandi dengan benar.
        $this->artisan('koat:atur-sandi', ['email' => 'kasir.uji@koat.local'])
            ->expectsQuestion('Kata sandi baru', $sandiBaru)
            ->expectsQuestion('Konfirmasi kata sandi baru', $sandiBaru)
            ->expectsOutputToContain('berhasil diatur ulang')
            ->assertExitCode(0);

        // 7. Login lama harus gagal, login baru harus berhasil.
        $this->post('/login', [
            'email' => 'kasir.uji@koat.local',
            'password' => $sandiLama,
        ])->assertSessionHasErrors();

        $this->post('/login', [
            'email' => 'kasir.uji@koat.local',
            'password' => $sandiBaru,
        ])->assertRedirect('/beranda');

        // 8. Verifikasi status aktif, jabatan, dan PIN tidak berubah.
        $segar = $karyawan->fresh();
        $this->assertTrue($segar->is_active);
        $this->assertTrue($segar->punyaPeran(Jabatan::KODE_KASIR));
        $this->assertNotNull($segar->pin_hash);

        // 9. Verifikasi audit log: tercatat tanpa kata sandi dan karyawan_id NULL.
        $audit = AuditLog::where('aksi', 'karyawan.atur_sandi_terminal')
            ->where('model_id', $karyawan->id)
            ->first();

        $this->assertNotNull($audit);
        $this->assertNull($audit->karyawan_id);
        $this->assertNull($audit->data_sebelum);
        $this->assertNull($audit->data_sesudah);
    }

    /**
     * AC14-4: ReferensiSeeder aman dijalankan dua kali dan bobot kriteria yang diubah tidak ditimpa.
     */
    public function test_referensi_seeder_idempoten_dan_tidak_menimpa_bobot_kriteria(): void
    {
        $this->seed(ReferensiSeeder::class);

        $jumlahJabatanAwal = Jabatan::count();
        $jumlahKriteriaAwal = Kriteria::count();
        $jumlahShiftAwal = Shift::count();

        $this->assertGreaterThan(0, $jumlahJabatanAwal);
        $this->assertGreaterThan(0, $jumlahKriteriaAwal);
        $this->assertGreaterThan(0, $jumlahShiftAwal);

        // Ubah bobot salah satu kriteria (misal C1 barista dari 0.3000 menjadi 0.4000).
        $kriteriaC1 = Kriteria::where('kode', 'C1')->first();
        $this->assertNotNull($kriteriaC1);
        $kriteriaC1->update(['bobot' => 0.4000]);

        // Jalankan ulang ReferensiSeeder.
        $this->seed(ReferensiSeeder::class);

        $this->assertSame($jumlahJabatanAwal, Jabatan::count());
        $this->assertSame($jumlahKriteriaAwal, Kriteria::count());
        $this->assertSame($jumlahShiftAwal, Shift::count());

        // Pastikan bobot yang sudah diubah tidak tertimpa kembali ke nilai awal.
        $this->assertSame(0.4, (float) $kriteriaC1->fresh()->bobot);
    }

    /**
     * AC14-5: Pengujian teks pada runbook docs/RUNBOOK_PC_KASIR.md dan pemeriksaan argumen secret(..., false).
     *
     * CATATAN: Ini adalah pengujian teks struktural dokumen dan kode, bukan bukti perilaku runtime.
     */
    public function test_verifikasi_teks_runbook_dan_argumen_secret_perintah(): void
    {
        $jalurRunbook = base_path('docs/RUNBOOK_PC_KASIR.md');
        $this->assertFileExists($jalurRunbook);

        $isiRunbook = (string) file_get_contents($jalurRunbook);

        // 1. Di Bagian 2: db:seed ReferensiSeeder muncul sebelum koat:buat-admin, dan keduanya sebelum config:cache.
        $posSeeder = strpos($isiRunbook, 'php artisan db:seed --class=ReferensiSeeder --force');
        $posBuatAdmin = strpos($isiRunbook, 'php artisan koat:buat-admin');
        $posConfigCache = strpos($isiRunbook, 'php artisan config:cache');

        $this->assertNotFalse($posSeeder, 'Perintah ReferensiSeeder harus ada di runbook.');
        $this->assertNotFalse($posBuatAdmin, 'Perintah koat:buat-admin harus ada di runbook.');
        $this->assertNotFalse($posConfigCache, 'Perintah config:cache harus ada di runbook.');

        $this->assertLessThan($posBuatAdmin, $posSeeder, 'ReferensiSeeder harus dijalankan sebelum koat:buat-admin.');
        $this->assertLessThan($posConfigCache, $posBuatAdmin, 'koat:buat-admin harus dijalankan sebelum config:cache.');

        // 2. koat:atur-sandi disebut pada bagian pemulihan kata sandi.
        $this->assertStringContainsString('php artisan koat:atur-sandi <email-karyawan>', $isiRunbook);

        // 3. Sesuai KLARIFIKASI AC14-5: blok perintah PowerShell pada Bagian 2 langkah 4 tidak boleh memuat DemoSeeder.
        $cocokBlokLangkah4 = preg_match('/4\.\s*Bangun aset.*?```powershell\s*\R(.*?)\R\s*```/s', $isiRunbook, $tangkapan);
        $this->assertSame(1, $cocokBlokLangkah4, 'Blok perintah PowerShell Bagian 2 langkah 4 harus ditemukan.');
        $this->assertStringNotContainsString('DemoSeeder', $tangkapan[1], 'Blok perintah pemasangan tidak boleh memuat DemoSeeder.');

        // 4. Pastikan tetap tepat SATU blok dotenv di seluruh runbook (tidak bertambah).
        $jumlahDotenv = preg_match_all('/```dotenv\s*\R/s', $isiRunbook);
        $this->assertSame(1, $jumlahDotenv, 'Harus ada tepat satu blok ```dotenv di runbook.');

        // 5. Uji teks kode perintah: setiap pemanggilan secret() di BuatAdminPertama dan AturSandiKaryawan
        // harus menyertakan argumen kedua false ($this->secret(..., false)).
        $berkasPerintah = [
            app_path('Console/Commands/BuatAdminPertama.php'),
            app_path('Console/Commands/AturSandiKaryawan.php'),
        ];

        foreach ($berkasPerintah as $berkas) {
            $this->assertFileExists($berkas);
            $kode = (string) file_get_contents($berkas);

            // Cocokkan pemanggilan secret(...)
            preg_match_all('/->secret\s*\((.*?)\)/s', $kode, $hasil);
            $this->assertNotEmpty($hasil[1], "Pemanggilan secret() harus ditemukan di {$berkas}");

            foreach ($hasil[1] as $argumen) {
                $bagian = array_map('trim', explode(',', $argumen));
                $this->assertCount(2, $bagian, "secret() di {$berkas} harus memiliki 2 argumen: {$argumen}");
                $this->assertSame('false', $bagian[1], "Argumen kedua secret() di {$berkas} WAJIB bernilai false: {$argumen}");
            }
        }
    }
}
