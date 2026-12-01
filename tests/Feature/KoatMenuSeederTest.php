<?php

namespace Tests\Feature;

use App\Models\Menu;
use Database\Seeders\DemoSeeder;
use Database\Seeders\KoatMenuSeeder;
use Database\Seeders\ReferensiSeeder;
use Tests\TestCase;

class KoatMenuSeederTest extends TestCase
{
    public function test_koat_menu_seeder_mengisi_menu_resmi_yogyakarta_secara_idempoten(): void
    {
        $this->seed(ReferensiSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->seed(KoatMenuSeeder::class);
        $this->seed(KoatMenuSeeder::class);

        $jumlahResmi = count(KoatMenuSeeder::daftarMenu());

        $this->assertSame($jumlahResmi, Menu::count());
        $this->assertDatabaseHas('menu', [
            'nama' => 'Koat OG (R)',
            'kategori' => 'Coffee Milk',
            'harga' => 22000,
            'tersedia' => true,
        ]);
        $this->assertDatabaseHas('menu', [
            'nama' => 'Ayam Geprek Sambal Koat',
            'kategori' => 'Main Course',
            'harga' => 27000,
        ]);
        $this->assertSoftDeleted('menu', ['nama' => 'Croissant']);
    }
}
