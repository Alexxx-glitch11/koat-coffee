<?php

namespace Tests\Feature;

use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Services\KaryawanService;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use MembuatData;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        foreach ([Jabatan::KODE_ADMIN, Jabatan::KODE_MANAJER, Jabatan::KODE_BARISTA, Jabatan::KODE_KASIR] as $kode) {
            $this->buatJabatan($kode);
        }
    }

    public function test_halaman_login_menampilkan_tombol_masuk_dengan_google(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('auth.google.redirect'), false)
            ->assertSee('Masuk dengan Google');
    }

    public function test_redirect_google_menolak_rapi_jika_belum_dikonfigurasi_dan_memakai_prompt_select_account_jika_siap(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->get(route('auth.google.redirect'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('galat');

        config([
            'services.google.client_id' => 'google-client-id-uji',
            'services.google.client_secret' => 'google-client-secret-uji',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);

        $respons = $this->get(route('auth.google.redirect'));
        $respons->assertRedirect();
        $lokasi = (string) $respons->headers->get('Location');
        $this->assertStringContainsString('accounts.google.com', $lokasi);
        $this->assertStringContainsString('prompt=select_account', $lokasi);
    }

    public function test_karyawan_terdaftar_dan_aktif_semua_peran_bisa_login_via_google_dan_tautkan_google_id(): void
    {
        foreach ([Jabatan::KODE_ADMIN, Jabatan::KODE_MANAJER, Jabatan::KODE_KASIR, Jabatan::KODE_BARISTA] as $idx => $peran) {
            $email = "staf.{$peran}@gmail.com";
            $googleId = "google-uid-{$idx}";
            $karyawan = $this->buatKaryawan($peran, ['email' => $email]);

            $this->mockSocialiteUser($googleId, strtoupper($email), true);

            $this->get(route('auth.google.callback'))
                ->assertRedirect(route('beranda'));

            $this->assertAuthenticatedAs($karyawan->fresh());
            $this->assertSame($googleId, $karyawan->fresh()->google_id);

            $this->assertDatabaseHas('audit_log', [
                'aksi' => 'karyawan.taut_google',
                'model_type' => Karyawan::class,
                'model_id' => $karyawan->id,
            ]);
            $this->assertDatabaseHas('audit_log', [
                'aksi' => 'auth.login_google',
                'model_type' => Karyawan::class,
                'model_id' => $karyawan->id,
            ]);

            $this->post(route('keluar'))
                ->assertRedirect(route('login'));
            $this->assertGuest();
        }
    }

    public function test_email_google_tidak_terdaftar_ditolak_dan_tidak_membuat_akun_baru(): void
    {
        $jumlahAwal = Karyawan::count();

        $this->mockSocialiteUser('google-uid-asing', 'orang.luar@gmail.com', true);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('galat');

        $this->assertGuest();
        $this->assertSame($jumlahAwal, Karyawan::count());
        $this->assertDatabaseMissing('karyawan', ['email' => 'orang.luar@gmail.com']);
    }

    public function test_karyawan_nonaktif_atau_soft_deleted_ditolak_saat_login_google(): void
    {
        $this->buatKaryawan(Jabatan::KODE_BARISTA, [
            'email' => 'nonaktif@gmail.com',
            'is_active' => false,
        ]);

        $this->mockSocialiteUser('google-uid-nonaktif', 'nonaktif@gmail.com', true);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('galat');
        $this->assertGuest();

        $terhapus = $this->buatKaryawan(Jabatan::KODE_KASIR, [
            'email' => 'terhapus@gmail.com',
        ]);
        $terhapus->delete();

        $this->mockSocialiteUser('google-uid-terhapus', 'terhapus@gmail.com', true);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('galat');
        $this->assertGuest();
    }

    public function test_email_google_belum_terverifikasi_ditolak(): void
    {
        $this->buatKaryawan(Jabatan::KODE_BARISTA, [
            'email' => 'belum.verif@gmail.com',
        ]);

        $this->mockSocialiteUser('google-uid-unverified', 'belum.verif@gmail.com', false);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('galat');
        $this->assertGuest();
    }

    public function test_google_id_berbeda_tidak_bisa_mengambil_alih_akun_yang_sudah_tertaut(): void
    {
        $this->buatKaryawan(Jabatan::KODE_KASIR, [
            'email' => 'kasir.tertaut@gmail.com',
            'google_id' => 'google-uid-asli',
        ]);

        $this->mockSocialiteUser('google-uid-lain', 'kasir.tertaut@gmail.com', true);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('galat');
        $this->assertGuest();
    }

    public function test_ubah_email_karyawan_melepas_tautan_google_id_lama(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $barista = $this->buatKaryawan(Jabatan::KODE_BARISTA, [
            'email' => 'barista.lama@gmail.com',
            'google_id' => 'google-uid-barista-lama',
        ]);

        $service = $this->app->make(KaryawanService::class);
        $service->ubah($admin, $barista, $barista->nama, 'barista.baru@gmail.com', Jabatan::KODE_BARISTA);

        $this->assertNull($barista->fresh()->google_id);

        $this->mockSocialiteUser('google-uid-barista-lama', 'barista.lama@gmail.com', true);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('galat');
        $this->assertGuest();
    }

    private function mockSocialiteUser(string $id, string $email, bool $emailVerified): void
    {
        config([
            'services.google.client_id' => 'google-client-id-uji',
            'services.google.client_secret' => 'google-client-secret-uji',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);

        $googleUser = new SocialiteUser();
        $googleUser->id = $id;
        $googleUser->email = $email;
        $googleUser->user = ['email_verified' => $emailVerified];

        $provider = Mockery::mock();
        $provider->shouldReceive('redirectUrl')
            ->once()
            ->with('http://localhost/auth/google/callback')
            ->andReturnSelf();
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
    }
}
