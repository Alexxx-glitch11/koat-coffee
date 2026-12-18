<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\Menu;
use App\Models\Shift;
use App\Services\AntreanService;
use App\Services\PesananService;
use App\Services\PinService;
use App\Services\RemakeService;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class AdminDataIndukUiTest extends TestCase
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

    public function test_otorisasi_rute_admin_karyawan_dan_menu_serta_tautan_navigasi(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $manajer = $this->buatKaryawan(Jabatan::KODE_MANAJER);
        $kasir = $this->buatKaryawan(Jabatan::KODE_KASIR);
        $barista = $this->buatKaryawan(Jabatan::KODE_BARISTA);
        $target = $this->buatKaryawan(Jabatan::KODE_BARISTA);
        $menu = $this->buatMenu('Kopi Hitam', 15000);

        // Tamu diarahkan ke /login untuk semua rute GET dan POST.
        $this->get(route('admin.karyawan.index'))->assertRedirect('/login');
        $this->post(route('admin.karyawan.buat'), [])->assertRedirect('/login');
        $this->get(route('admin.menu.index'))->assertRedirect('/login');
        $this->post(route('admin.menu.buat'), [])->assertRedirect('/login');

        // Kasir dan barista ditolak 403 pada semua rute admin/karyawan serta admin/menu (M2).
        foreach ([$kasir, $barista] as $stafNonPengelola) {
            $this->actingAs($stafNonPengelola)->get(route('admin.karyawan.index'))->assertForbidden();
            $this->actingAs($stafNonPengelola)->post(route('admin.karyawan.buat'), [
                'nama' => 'Coba',
                'email' => 'coba@koat.local',
                'jabatan_kode' => Jabatan::KODE_BARISTA,
                'password' => 'sandi-aman-123',
            ])->assertForbidden();
            $this->actingAs($stafNonPengelola)->post(route('admin.karyawan.ubah', $target), [
                'nama' => 'Coba',
                'email' => $target->email,
                'jabatan_kode' => Jabatan::KODE_BARISTA,
            ])->assertForbidden();
            $this->actingAs($stafNonPengelola)->post(route('admin.karyawan.sandi', $target), [
                'password' => 'sandi-aman-123',
            ])->assertForbidden();
            $this->actingAs($stafNonPengelola)->post(route('admin.karyawan.pin', $target), [
                'pin' => '123456',
            ])->assertForbidden();
            $this->actingAs($stafNonPengelola)->post(route('admin.karyawan.nonaktifkan', $target))->assertForbidden();
            $this->actingAs($stafNonPengelola)->post(route('admin.karyawan.aktifkan', $target))->assertForbidden();
        }

        // Manajer, kasir, dan barista tetap ditolak 403 pada semua rute admin/menu.
        foreach ([$manajer, $kasir, $barista] as $stafNonAdmin) {
            $this->actingAs($stafNonAdmin)->get(route('admin.menu.index'))->assertForbidden();
            $this->actingAs($stafNonAdmin)->post(route('admin.menu.buat'), [
                'nama' => 'Menu Coba',
                'kategori' => 'Kopi',
                'harga' => 15000,
            ])->assertForbidden();
            $this->actingAs($stafNonAdmin)->post(route('admin.menu.ubah', $menu), [
                'nama' => 'Menu Coba',
                'kategori' => 'Kopi',
                'harga' => 15000,
            ])->assertForbidden();
            $this->actingAs($stafNonAdmin)->post(route('admin.menu.tersedia', $menu), [
                'tersedia' => 0,
            ])->assertForbidden();
            $this->actingAs($stafNonAdmin)->post(route('admin.menu.hapus', $menu))->assertForbidden();
        }

        // Manajer boleh mengakses admin/karyawan untuk kasir & barista, namun ditolak menyentuh Admin/Manajer.
        $this->actingAs($manajer)->get(route('admin.karyawan.index'))->assertOk();
        $this->actingAs($manajer)->postJson(route('admin.karyawan.buat'), [
            'nama' => 'Coba Admin',
            'email' => 'coba.admin@koat.local',
            'jabatan_kode' => Jabatan::KODE_ADMIN,
            'password' => 'sandi-aman-123',
        ])->assertForbidden();
        $this->actingAs($manajer)->postJson(route('admin.karyawan.nonaktifkan', $admin))->assertForbidden();
        $this->actingAs($manajer)->post(route('admin.karyawan.buat'), [
            'nama' => 'Barista Dari Manajer',
            'email' => 'barista.manajer@gmail.com',
            'jabatan_kode' => Jabatan::KODE_BARISTA,
            'password' => 'sandi-aman-123',
        ])->assertRedirect(route('admin.karyawan.index'));
        $this->assertDatabaseHas('karyawan', ['email' => 'barista.manajer@gmail.com']);

        // Pemeriksaan tautan navigasi berdasarkan URL rute (R11-4): menu tetap khusus admin, karyawan tampil untuk admin & manajer.
        $urlKaryawan = route('admin.karyawan.index');
        $urlMenu = route('admin.menu.index');

        $this->actingAs($admin)->get('/beranda')
            ->assertOk()
            ->assertSee($urlKaryawan, false)
            ->assertSee($urlMenu, false);

        $this->actingAs($manajer)->get('/beranda')
            ->assertOk()
            ->assertSee($urlKaryawan, false)
            ->assertDontSee($urlMenu, false);

        $this->actingAs($kasir)->get('/beranda')
            ->assertOk()
            ->assertDontSee($urlKaryawan, false)
            ->assertDontSee($urlMenu, false);
    }

    public function test_alur_ui_karyawan_kontrak_keamanan_dan_pesan_galat_service(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);

        // 1. Buat karyawan baru lewat HTTP, sekaligus kirim field terlarang (jabatan_id admin, is_active=0, pin_hash palsu).
        $idJabatanAdmin = Jabatan::where('kode', Jabatan::KODE_ADMIN)->value('id');

        $this->actingAs($admin)->post(route('admin.karyawan.buat'), [
            'nama' => 'Siti Barista',
            'email' => 'siti@koat.local',
            'jabatan_kode' => Jabatan::KODE_BARISTA,
            'password' => 'SandiSiti#2026',
            'jabatan_id' => $idJabatanAdmin,
            'is_active' => 0,
            'pin_hash' => 'hash-palsu-injeksi',
        ])->assertRedirect(route('admin.karyawan.index'));

        $siti = Karyawan::where('email', 'siti@koat.local')->firstOrFail();
        $this->assertTrue($siti->punyaPeran(Jabatan::KODE_BARISTA));
        $this->assertTrue($siti->is_active);
        $this->assertNull($siti->pin_hash);

        // Halaman menampilkan status PIN "belum diatur" dan tidak pernah menampilkan hash password.
        $this->actingAs($admin)->get(route('admin.karyawan.index'))
            ->assertOk()
            ->assertSee('Siti Barista')
            ->assertSee('belum diatur')
            ->assertDontSee((string) $siti->password);

        // 2. Atur PIN lewat HTTP -> status PIN menjadi "sudah diatur" dan hash PIN tidak tampil di HTML.
        $this->actingAs($admin)->post(route('admin.karyawan.pin', $siti), [
            'pin' => '246810',
        ])->assertRedirect(route('admin.karyawan.index'));

        $siti->refresh();
        $this->assertNotNull($siti->pin_hash);

        $this->actingAs($admin)->get(route('admin.karyawan.index'))
            ->assertOk()
            ->assertSee('sudah diatur')
            ->assertDontSee((string) $siti->pin_hash);

        // 3. Ubah data karyawan lewat HTTP (percobaan injeksi is_active=0 dan pin_hash palsu tidak berpengaruh).
        $hashPinAsli = $siti->pin_hash;
        $this->actingAs($admin)->post(route('admin.karyawan.ubah', $siti), [
            'nama' => 'Siti Kasir',
            'email' => 'siti.kasir@koat.local',
            'jabatan_kode' => Jabatan::KODE_KASIR,
            'jabatan_id' => $idJabatanAdmin,
            'is_active' => 0,
            'pin_hash' => 'hash-palsu-kedua',
        ])->assertRedirect(route('admin.karyawan.index'));

        $siti->refresh();
        $this->assertSame('Siti Kasir', $siti->nama);
        $this->assertSame('siti.kasir@koat.local', $siti->email);
        $this->assertTrue($siti->punyaPeran(Jabatan::KODE_KASIR));
        $this->assertTrue($siti->is_active);
        $this->assertSame($hashPinAsli, $siti->pin_hash);

        // 4. Pesan galat service tampil di halaman lewat komponen pesan-kilat saat admin terakhir mencoba menonaktifkan dirinya.
        $this->actingAs($admin)
            ->from(route('admin.karyawan.index'))
            ->post(route('admin.karyawan.nonaktifkan', $admin))
            ->assertRedirect(route('admin.karyawan.index'))
            ->assertSessionHas('galat_kode', 'admin_aktif_terakhir');

        $this->actingAs($admin)->get(route('admin.karyawan.index'))
            ->assertOk()
            ->assertSee('Satu-satunya admin aktif tidak boleh dinonaktifkan.');

        // 5. Nonaktifkan Siti: Siti tidak bisa login dan sesi yang sedang berjalan ditolak 403 (EnsureKaryawanAktif).
        $this->actingAs($admin)->post(route('admin.karyawan.nonaktifkan', $siti))
            ->assertRedirect(route('admin.karyawan.index'));
        $this->assertFalse($siti->fresh()->is_active);

        $this->post('/keluar')->assertRedirect('/login');
        $this->assertGuest();

        $this->from('/login')->post('/login', [
            'email' => 'siti.kasir@koat.local',
            'password' => 'SandiSiti#2026',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($siti->fresh())->get('/beranda')->assertForbidden();
    }

    public function test_input_lama_sesi_dan_respons_tidak_memuat_sandi_atau_pin_saat_gagal(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $target = $this->buatKaryawan(Jabatan::KODE_BARISTA);

        $sandiPendek = 'SndPdk7';
        $pinSalahFormat = 'PIN99X';

        // 1. Gagal validasi panjang kata sandi pada atur sandi.
        $this->actingAs($admin)
            ->from(route('admin.karyawan.index'))
            ->post(route('admin.karyawan.sandi', $target), [
                'password' => $sandiPendek,
            ])
            ->assertRedirect(route('admin.karyawan.index'))
            ->assertSessionHasErrors('password');

        $oldInputSandi = session('_old_input', []);
        $this->assertArrayNotHasKey('password', $oldInputSandi);
        $this->assertStringNotContainsString($sandiPendek, json_encode($oldInputSandi) ?: '');

        $this->actingAs($admin)->get(route('admin.karyawan.index'))
            ->assertOk()
            ->assertDontSee($sandiPendek);

        // 2. Gagal format PIN pada atur PIN (ditolak PinService::atur -> PemetaanGalat).
        $this->actingAs($admin)
            ->from(route('admin.karyawan.index'))
            ->post(route('admin.karyawan.pin', $target), [
                'pin' => $pinSalahFormat,
            ])
            ->assertRedirect(route('admin.karyawan.index'))
            ->assertSessionHas('galat_kode', 'pin_tidak_valid');

        $oldInputPin = session('_old_input', []);
        $this->assertArrayNotHasKey('pin', $oldInputPin);
        $this->assertStringNotContainsString($pinSalahFormat, json_encode($oldInputPin) ?: '');

        $this->actingAs($admin)->get(route('admin.karyawan.index'))
            ->assertOk()
            ->assertSee('PIN harus 4 sampai 6 digit angka.')
            ->assertDontSee($pinSalahFormat);
    }

    public function test_alur_ui_menu_integrasi_kasir_dan_hapus_lunak_menu_yang_sudah_pernah_dipesan(): void
    {
        $admin = $this->buatKaryawan(Jabatan::KODE_ADMIN);
        $kasir = $this->buatKaryawan(Jabatan::KODE_KASIR);
        $manajer = $this->buatKaryawan(Jabatan::KODE_MANAJER);
        $barista = $this->buatKaryawan(Jabatan::KODE_BARISTA);

        $pinService = $this->app->make(PinService::class);
        $pinService->atur($barista, '123456', $admin);

        // 1. Buat menu baru lewat layar admin -> muncul di /kasir (R11-5).
        $this->actingAs($admin)->post(route('admin.menu.buat'), [
            'nama' => 'Es Kopi Koat',
            'kategori' => 'Kopi',
            'harga' => 20000,
        ])->assertRedirect(route('admin.menu.index'));

        $menu = Menu::where('nama', 'Es Kopi Koat')->firstOrFail();

        $this->actingAs($kasir)->get(route('kasir.index'))
            ->assertOk()
            ->assertSee('Es Kopi Koat');

        // 2. Ubah nama dan harga menu lewat layar admin.
        $this->actingAs($admin)->post(route('admin.menu.ubah', $menu), [
            'nama' => 'Es Kopi Koat Spesial',
            'kategori' => 'kopi',
            'harga' => 23000,
        ])->assertRedirect(route('admin.menu.index'));

        $menu->refresh();
        $this->assertSame('Es Kopi Koat Spesial', $menu->nama);
        $this->assertSame('Kopi', $menu->kategori);
        $this->assertSame('23000.00', (string) $menu->harga);

        // 3. Tandai tidak tersedia (tersedia = false): tidak muncul di daftar pilihan /kasir dan ditolak bila dipesan.
        $this->actingAs($admin)->post(route('admin.menu.tersedia', $menu), [
            'tersedia' => 0,
        ])->assertRedirect(route('admin.menu.index'));
        $this->actingAs($admin)->get(route('admin.menu.index'))->assertOk();

        $this->actingAs($kasir)->get(route('kasir.index'))
            ->assertOk()
            ->assertDontSee('Es Kopi Koat Spesial');

        $this->actingAs($kasir)
            ->from(route('kasir.index'))
            ->post(route('kasir.simpan'), [
                'items' => [
                    ['menu_id' => $menu->id, 'jumlah' => 1],
                ],
            ])
            ->assertRedirect(route('kasir.index'))
            ->assertSessionHas('galat_kode', 'menu_tidak_tersedia');

        // Aktifkan kembali ketersediaan menu.
        $this->actingAs($admin)->post(route('admin.menu.tersedia', $menu), [
            'tersedia' => 1,
        ])->assertRedirect(route('admin.menu.index'));

        // 4. Buat pesanan yang memakai menu ini (antre, selesai, remake, dan void) lalu hapus lunak menu tersebut.
        $pesananService = $this->app->make(PesananService::class);
        $antreanService = $this->app->make(AntreanService::class);
        $remakeService = $this->app->make(RemakeService::class);

        $shift = Shift::create([
            'nama' => 'Pagi Menu',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '16:00:00',
            'toleransi_terlambat_menit' => 15,
        ]);
        $jadwal = JadwalKerja::create([
            'karyawan_id' => $barista->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
        ]);
        Absensi::create([
            'jadwal_kerja_id' => $jadwal->id,
            'karyawan_id' => $barista->id,
            'waktu_masuk' => now()->subMinutes(30),
            'waktu_pulang' => null,
            'terlambat' => false,
            'keterlambatan_menit' => 0,
            'pulang_awal' => false,
            'metode' => Absensi::METODE_TOMBOL_WIFI,
        ]);

        // Pesanan 1: selesai.
        $pesananSelesai = $pesananService->buatDariKasir($kasir, [['menu_id' => $menu->id, 'jumlah' => 1]], 1);
        $pengerjaan1 = $antreanService->klaimBerikutnya($barista, '123456');
        $this->travel(45)->seconds();
        $antreanService->selesai($barista, $pengerjaan1);

        // Pesanan 2: selesai lalu dicatat remake dan diklaim ulang (untuk tinjauan kategori & antrean).
        $pesananRemake = $pesananService->buatDariKasir($kasir, [['menu_id' => $menu->id, 'jumlah' => 2]], 2);
        $pengerjaan2 = $antreanService->klaimBerikutnya($barista, '123456');
        $this->travel(45)->seconds();
        $antreanService->selesai($barista, $pengerjaan2);
        $remakeService->catat($pesananRemake->fresh(), $kasir, 'Rasa kopi kurang sesuai pesanan');

        // Pesanan 3: di-void.
        $pesananVoid = $pesananService->buatDariKasir($kasir, [['menu_id' => $menu->id, 'jumlah' => 1]], 3);
        $pesananService->void($pesananVoid, $kasir, 'Salah tekan menu di kasir');

        // Hapus lunak menu lewat layar admin.
        $this->actingAs($admin)->post(route('admin.menu.hapus', $menu))
            ->assertRedirect(route('admin.menu.index'));
        $this->assertSoftDeleted('menu', ['id' => $menu->id]);

        // Memesan menu yang sudah terhapus lunak lewat POST /kasir/pesanan ditolak MENU_TIDAK_DITEMUKAN.
        $this->actingAs($kasir)
            ->from(route('kasir.index'))
            ->post(route('kasir.simpan'), [
                'items' => [
                    ['menu_id' => $menu->id, 'jumlah' => 1],
                ],
            ])
            ->assertRedirect(route('kasir.index'))
            ->assertSessionHas('galat_kode', 'menu_tidak_ditemukan');

        // Keempat halaman (/kasir, /antrean, /remake, /tinjauan-kategori) tetap membalas 200 OK
        // dan menampilkan nama menu pada pesanan lama (DetailPesanan::menu memakai withTrashed).
        $this->actingAs($kasir)->get(route('kasir.index'))
            ->assertOk()
            ->assertSee($pesananSelesai->kode)
            ->assertSee('Es Kopi Koat Spesial');

        $this->actingAs($kasir)->get(route('antrean.index'))
            ->assertOk()
            ->assertSee($pesananRemake->kode)
            ->assertSee('Es Kopi Koat Spesial');

        $this->actingAs($kasir)->get(route('remake.index'))
            ->assertOk()
            ->assertSee($pesananSelesai->kode)
            ->assertSee('Es Kopi Koat Spesial');

        $this->actingAs($manajer)->get(route('kategori.index'))
            ->assertOk()
            ->assertSee($pesananVoid->kode);
    }
}
