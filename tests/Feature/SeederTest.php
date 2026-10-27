<?php

namespace Tests\Feature;

use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Kriteria;
use App\Models\Menu;
use App\Models\Shift;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SeederTest extends TestCase
{
    public function test_referensi_membuat_empat_jabatan_dengan_kode_stabil(): void
    {
        $this->seed(ReferensiSeeder::class);

        $this->assertEqualsCanonicalizing(
            ['admin', 'manajer', 'barista', 'kasir'],
            Jabatan::pluck('kode')->all()
        );
    }

    public function test_referensi_idempoten(): void
    {
        $this->seed(ReferensiSeeder::class);
        $jabatan = Jabatan::count();
        $kriteria = Kriteria::count();

        $this->seed(ReferensiSeeder::class);

        $this->assertSame($jabatan, Jabatan::count());
        $this->assertSame($kriteria, Kriteria::count());
    }

    public function test_menjalankan_ulang_tidak_menimpa_perubahan_manajer(): void
    {
        $this->seed(ReferensiSeeder::class);

        $barista = Jabatan::where('kode', 'barista')->firstOrFail();
        $c1 = Kriteria::where('jabatan_id', $barista->id)->where('kode', 'C1')->firstOrFail();
        $c1->update(['bobot' => 0.4000]);

        $this->seed(ReferensiSeeder::class);

        $this->assertEqualsWithDelta(0.4, (float) $c1->fresh()->bobot, 0.00001);
    }

    public function test_bobot_aktif_tiap_jabatan_berjumlah_satu(): void
    {
        $this->seed(ReferensiSeeder::class);

        foreach (['barista', 'kasir'] as $kode) {
            $jabatan = Jabatan::where('kode', $kode)->firstOrFail();
            $total = (float) Kriteria::untukJabatan($jabatan->id)->aktif()->sum('bobot');

            $this->assertEqualsWithDelta(1.0, $total, 0.00001, "Total bobot aktif {$kode}");
        }
    }

    public function test_kasir_c1_nonaktif_dan_tidak_berbobot(): void
    {
        $this->seed(ReferensiSeeder::class);

        $kasir = Jabatan::where('kode', 'kasir')->firstOrFail();
        $c1 = Kriteria::where('jabatan_id', $kasir->id)->where('kode', 'C1')->firstOrFail();

        $this->assertFalse($c1->is_active);
        $this->assertEqualsWithDelta(0.0, (float) $c1->bobot, 0.00001);
    }

    public function test_barista_dan_kasir_masing_masing_punya_enam_kriteria(): void
    {
        $this->seed(ReferensiSeeder::class);

        foreach (['barista', 'kasir'] as $kode) {
            $jabatan = Jabatan::where('kode', $kode)->firstOrFail();

            $this->assertSame(
                ['C1', 'C2', 'C3', 'C4', 'C5', 'C6'],
                Kriteria::untukJabatan($jabatan->id)->orderBy('kode')->pluck('kode')->all()
            );
        }
    }

    public function test_demo_membuat_data_dan_password_di_hash_satu_kali(): void
    {
        $this->seed(ReferensiSeeder::class);
        $this->seed(DemoSeeder::class);

        // Datanya memang berubah (T0): demo kini 1 admin, 1 manajer, 1 kasir, 5 barista; shift nyata hanya 2.
        $this->assertSame(8, Karyawan::count());
        $this->assertSame(2, Shift::count());
        $this->assertSame(13, Menu::count());

        $barista = Karyawan::where('email', 'barista1@koat.test')->firstOrFail();

        $this->assertTrue(Hash::check('password', $barista->password));
        $this->assertTrue(Hash::check('1234', $barista->pin_hash));
        $this->assertTrue($barista->punyaPeran('barista'));
        $this->assertTrue($barista->is_active);
    }

    public function test_semua_email_demo_memakai_domain_test(): void
    {
        $this->seed(ReferensiSeeder::class);
        $this->seed(DemoSeeder::class);

        foreach (Karyawan::pluck('email') as $email) {
            $this->assertStringEndsWith('.test', $email);
        }
    }

    public function test_demo_ditolak_di_produksi(): void
    {
        $this->seed(ReferensiSeeder::class);
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);

        // Dipanggil langsung: db:seed di produksi meminta konfirmasi, sehingga tidak sampai ke seeder.
        $this->app->make(DemoSeeder::class)->run();
    }

    public function test_database_seeder_di_testing_hanya_menjalankan_referensi(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(4, Jabatan::count());
        $this->assertSame(0, Karyawan::count());
    }

    public function test_database_seeder_di_local_menambah_data_demo(): void
    {
        $this->app['env'] = 'local';

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(8, Karyawan::count());
    }

    public function test_referensi_membuat_shift_nyata_pagi_dan_siang(): void
    {
        $this->seed(ReferensiSeeder::class);

        $this->assertEqualsCanonicalizing(['Pagi', 'Siang'], Shift::pluck('nama')->all());

        $pagi = Shift::where('nama', 'Pagi')->firstOrFail();
        $siang = Shift::where('nama', 'Siang')->firstOrFail();

        $this->assertSame('08:00:00', $pagi->jam_mulai);
        $this->assertSame('16:00:00', $pagi->jam_selesai);
        $this->assertSame('16:00:00', $siang->jam_mulai);
        $this->assertSame('00:00:00', $siang->jam_selesai);
        $this->assertSame(15, (int) $pagi->toleransi_terlambat_menit);
        $this->assertSame(15, (int) $siang->toleransi_terlambat_menit);
    }

    public function test_seeder_shift_idempoten_dan_tidak_menimpa_perubahan_admin(): void
    {
        $this->seed(ReferensiSeeder::class);
        Shift::where('nama', 'Pagi')->update(['toleransi_terlambat_menit' => 5]);

        $this->seed(ReferensiSeeder::class);

        $this->assertSame(2, Shift::count());
        $this->assertSame(5, (int) Shift::where('nama', 'Pagi')->firstOrFail()->toleransi_terlambat_menit);
    }

    public function test_demo_membuat_komposisi_staf_kafe(): void
    {
        $this->seed(ReferensiSeeder::class);
        $this->seed(DemoSeeder::class);

        foreach (['admin' => 1, 'manajer' => 1, 'kasir' => 1, 'barista' => 5] as $kode => $jumlah) {
            $jabatan = Jabatan::where('kode', $kode)->firstOrFail();
            $this->assertSame($jumlah, Karyawan::where('jabatan_id', $jabatan->id)->count(), $kode);
        }
    }
}