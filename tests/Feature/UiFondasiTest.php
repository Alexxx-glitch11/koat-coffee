<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Support\PemetaanGalat;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class UiFondasiTest extends TestCase
{
    use MembuatData;

    protected function setUp(): void
    {
        parent::setUp();

        // Aset Vite belum dibangun di lingkungan uji; tes HTTP tidak bergantung padanya.
        $this->withoutVite();

        Route::middleware(['web', 'auth', 'peran:admin,manajer'])->get('/uji-manajemen', fn () => 'ok');
        Route::middleware('web')->get('/uji-galat/{kode}', function (string $kode) {
            throw new AturanBisnisException($kode, 'Pesan uji berbahasa Indonesia.');
        });
    }

    public function test_tamu_dialihkan_ke_login(): void
    {
        $this->get('/beranda')->assertRedirect('/login');
        $this->get('/uji-manajemen')->assertRedirect('/login');
        $this->get('/')->assertRedirect('/beranda');
    }

    public function test_halaman_login_tampil_untuk_tamu(): void
    {
        $this->get('/login')->assertOk()->assertSee('Kata sandi');
    }

    public function test_login_berhasil_lalu_beranda_tampil(): void
    {
        $k = $this->buatKaryawan('manajer', ['email' => 'm@uji.test']);

        $this->post('/login', ['email' => 'm@uji.test', 'password' => 'rahasia-uji'])->assertRedirect('/beranda');
        $this->assertAuthenticatedAs($k);
        $this->get('/beranda')->assertOk()->assertSee($k->nama);
    }

    public function test_login_gagal_kata_sandi_salah(): void
    {
        $this->buatKaryawan('manajer', ['email' => 'm@uji.test']);

        $this->from('/login')->post('/login', ['email' => 'm@uji.test', 'password' => 'salah'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_akun_nonaktif_tidak_bisa_login(): void
    {
        $this->buatKaryawan('manajer', ['email' => 'n@uji.test', 'is_active' => false]);

        $this->from('/login')->post('/login', ['email' => 'n@uji.test', 'password' => 'rahasia-uji'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_dibatasi_setelah_lima_percobaan(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'x@uji.test', 'password' => 'salah']);
        }

        $this->post('/login', ['email' => 'x@uji.test', 'password' => 'salah'])->assertStatus(429);
    }

    public function test_keluar_mengakhiri_sesi(): void
    {
        $k = $this->buatKaryawan('kasir');

        $this->actingAs($k)->post('/keluar')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_peran_salah_ditolak_403_dan_peran_benar_lolos(): void
    {
        $this->actingAs($this->buatKaryawan('barista'))->get('/uji-manajemen')->assertForbidden();
        $this->actingAs($this->buatKaryawan('kasir'))->get('/uji-manajemen')->assertForbidden();
        $this->actingAs($this->buatKaryawan('admin'))->get('/uji-manajemen')->assertOk();
        $this->actingAs($this->buatKaryawan('manajer'))->get('/uji-manajemen')->assertOk();
    }

    public function test_akun_dinonaktifkan_saat_sesi_berjalan_dikeluarkan(): void
    {
        $k = $this->buatKaryawan('admin');
        $this->actingAs($k)->get('/uji-manajemen')->assertOk();

        $k->forceFill(['is_active' => false])->save();

        $this->get('/uji-manajemen')->assertForbidden();
        $this->assertGuest();
    }

    public function test_pemetaan_status_untuk_beberapa_kode(): void
    {
        foreach ([AturanBisnisException::PERAN_TIDAK_SESUAI, AturanBisnisException::PERSETUJUAN_DIRI_SENDIRI] as $kode) {
            $this->assertSame(403, PemetaanGalat::status($kode), $kode);
        }

        foreach ([
            AturanBisnisException::SUDAH_ABSEN_MASUK,
            AturanBisnisException::IZIN_SUDAH_ADA,
            AturanBisnisException::JADWAL_SUDAH_ADA,
            AturanBisnisException::SUDAH_ADA_PEKERJAAN_AKTIF,
            AturanBisnisException::PESANAN_SUDAH_DIAMBIL,
            AturanBisnisException::IZIN_SUDAH_DIPROSES,
        ] as $kode) {
            $this->assertSame(409, PemetaanGalat::status($kode), $kode);
        }

        foreach ([AturanBisnisException::PIN_SALAH, AturanBisnisException::PIN_TERKUNCI, AturanBisnisException::ALASAN_WAJIB, 'kode_baru_tak_dikenal'] as $kode) {
            $this->assertSame(422, PemetaanGalat::status($kode), $kode);
        }
    }

    public function test_galat_bisnis_json_memakai_status_dan_pesan(): void
    {
        $this->getJson('/uji-galat/'.AturanBisnisException::PESANAN_SUDAH_DIAMBIL)
            ->assertStatus(409)
            ->assertExactJson(['kode' => 'pesanan_sudah_diambil', 'pesan' => 'Pesan uji berbahasa Indonesia.']);

        $this->getJson('/uji-galat/'.AturanBisnisException::PERAN_TIDAK_SESUAI)->assertStatus(403);
        $this->getJson('/uji-galat/'.AturanBisnisException::PIN_SALAH)->assertStatus(422);
    }

    public function test_galat_bisnis_form_kembali_dengan_pesan_kilat(): void
    {
        $this->from('/login')->get('/uji-galat/'.AturanBisnisException::PIN_SALAH)
            ->assertRedirect('/login')
            ->assertSessionHas('galat', 'Pesan uji berbahasa Indonesia.')
            ->assertSessionHas('galat_kode', 'pin_salah');

        $this->get('/login')->assertSee('Pesan uji berbahasa Indonesia.');
    }

    public function test_komponen_kiosk_menampilkan_nama_dan_tidak_mengisi_ulang_pin(): void
    {
        $a = $this->buatKaryawan('barista', ['nama' => 'Budi Uji']);

        $html = View::make('components.kiosk-pin', [
            'karyawan' => collect([$a]),
            'aksi' => '/uji-aksi',
            'tombol' => 'Ambil',
            'attributes' => new \Illuminate\View\ComponentAttributeBag(),
            'slot' => '',
        ])->render();

        $this->assertStringContainsString('Budi Uji', $html);
        $this->assertStringContainsString('action="/uji-aksi"', $html);
        $this->assertStringContainsString('name="pin"', $html);
        $this->assertStringContainsString('type="password"', $html);
        $this->assertStringContainsString('name="_token"', $html);
    }
}
