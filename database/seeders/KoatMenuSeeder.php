<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Seeder;

/**
 * Daftar menu resmi Koat Coffee Yogyakarta (fokus cabang Jakal & Palagan)
 * berdasarkan PDF menu dine-in resmi dari Linktree @koatcoffee.idn.
 * Idempoten: aman dijalankan berulang di lokal maupun produksi.
 */
class KoatMenuSeeder extends Seeder
{
    public function run(): void
    {
        $daftarMenu = self::daftarMenu();
        $namaResmi = array_column($daftarMenu, 0);

        foreach ($daftarMenu as [$nama, $kategori, $harga]) {
            $stasiun = self::tentukanStasiun($nama, $kategori);

            Menu::withTrashed()->updateOrCreate(
                ['nama' => $nama],
                [
                    'kategori' => $kategori,
                    'stasiun' => $stasiun,
                    'harga' => $harga,
                    'tersedia' => true,
                    'deleted_at' => null,
                ]
            );
        }

        // Nonaktifkan (soft-delete) menu contoh lama/simulasi yang bukan bagian dari menu resmi Koat Yogyakarta.
        $menuLama = [
            'Americano',
            'Cappuccino',
            'Latte',
            'Espresso',
            'Mocha',
            'Matcha Latte',
            'Coklat Panas',
            'Thai Tea',
            'Jus Jeruk',
            'Croissant',
            'Sandwich',
            'Roti Bakar',
        ];

        Menu::whereIn('nama', array_diff($menuLama, $namaResmi))->delete();
        Menu::where('nama', 'like', '%(Simulasi)%')->delete();
    }

    private static function tentukanStasiun(string $nama, string $kategori): string
    {
        if (in_array($kategori, ['Noodle', 'Main Course', 'Snack & Bites', 'Sweet Bites'], true)) {
            return Menu::STASIUN_KITCHEN;
        }

        if ($kategori === 'Additional & Add Ons' && in_array($nama, ['Sambal Koat', 'Sambal Matah', 'Nasi Putih', 'Telur'], true)) {
            return Menu::STASIUN_KITCHEN;
        }

        return Menu::STASIUN_BAR;
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: int}>
     */
    public static function daftarMenu(): array
    {
        return [
            // Espresso Based
            ['Americano (Hot)', 'Espresso Based', 18000],
            ['Americano (R)', 'Espresso Based', 20000],
            ['Americano (L)', 'Espresso Based', 22000],
            ['Cappuccino (Hot)', 'Espresso Based', 22000],
            ['Café Latte (Hot)', 'Espresso Based', 22000],
            ['Café Latte (R)', 'Espresso Based', 24000],
            ['Café Latte (L)', 'Espresso Based', 28000],
            ['Creamy Latte (R)', 'Espresso Based', 25000],
            ['Creamy Latte (L)', 'Espresso Based', 30000],
            ['Fruity Americano', 'Espresso Based', 29000],
            ['Espresso Tonic', 'Espresso Based', 33000],
            ['Dirty Latte', 'Espresso Based', 35000],

            // Coffee Milk
            ['Koat OG (R)', 'Coffee Milk', 22000],
            ['Koat OG (L)', 'Coffee Milk', 27000],
            ['Coconut (R)', 'Coffee Milk', 23000],
            ['Coconut (L)', 'Coffee Milk', 28000],
            ['Tabina (R)', 'Coffee Milk', 25000],
            ['Tabina (L)', 'Coffee Milk', 31000],
            ['Nismara (R)', 'Coffee Milk', 25000],
            ['Nismara (L)', 'Coffee Milk', 31000],
            ['Magani (R)', 'Coffee Milk', 25000],
            ['Magani (L)', 'Coffee Milk', 31000],
            ['Butterscotch (R)', 'Coffee Milk', 25000],
            ['Butterscotch (L)', 'Coffee Milk', 32000],
            ['Nira (R)', 'Coffee Milk', 26000],
            ['Nira (L)', 'Coffee Milk', 29000],
            ['Kalpa (R)', 'Coffee Milk', 28000],
            ['Kalpa (L)', 'Coffee Milk', 32000],
            ['Tiramisu (R)', 'Coffee Milk', 28000],
            ['Tiramisu (L)', 'Coffee Milk', 32000],

            // Healthy & Special Coffee
            ['Cinnamon Coffee (R)', 'Healthy & Special Coffee', 32000],
            ['Cinnamon Coffee (L)', 'Healthy & Special Coffee', 37000],
            ['Ginger Coffee (R)', 'Healthy & Special Coffee', 32000],
            ['Ginger Coffee (L)', 'Healthy & Special Coffee', 37000],
            ['Lemongrass Coffee (R)', 'Healthy & Special Coffee', 32000],
            ['Lemongrass Coffee (L)', 'Healthy & Special Coffee', 37000],
            ['Jahe Manis (R)', 'Healthy & Special Coffee', 34000],
            ['Jahe Manis (L)', 'Healthy & Special Coffee', 37000],
            ['Kayu Harum (R)', 'Healthy & Special Coffee', 34000],
            ['Kayu Harum (L)', 'Healthy & Special Coffee', 37000],
            ['Sari Wangi (R)', 'Healthy & Special Coffee', 35000],
            ['Sari Wangi (L)', 'Healthy & Special Coffee', 39000],

            // Signature Blend & Ready To Drink
            ['Red Bliss', 'Signature Blend & RTD', 28000],
            ['Like Biscuits', 'Signature Blend & RTD', 28000],
            ['Better Sweet', 'Signature Blend & RTD', 28000],
            ['One Sweet Day', 'Signature Blend & RTD', 29000],
            ['Island In The Sun', 'Signature Blend & RTD', 29000],
            ['Cold Black', 'Signature Blend & RTD', 30000],

            // Filter Coffee & Kopi Tiam
            ['IDN Coffee (V60/Japanese)', 'Filter & Kopi Tiam', 25000],
            ['Butter Coffee Hot', 'Filter & Kopi Tiam', 25000],
            ['Filter Kerinci', 'Filter & Kopi Tiam', 25000],
            ['Filter Haruman', 'Filter & Kopi Tiam', 25000],
            ['Filter Bali Kintamani', 'Filter & Kopi Tiam', 25000],
            ['Seasonal Coffee', 'Filter & Kopi Tiam', 30000],

            // Non Coffee
            ['Chocolate (Hot)', 'Non Coffee', 18000],
            ['Chocolate (R)', 'Non Coffee', 20000],
            ['Chocolate (L)', 'Non Coffee', 24000],
            ['Matcha (Hot)', 'Non Coffee', 20000],
            ['Matcha (R)', 'Non Coffee', 24000],
            ['Matcha (L)', 'Non Coffee', 28000],
            ['Klepon (Hot/R)', 'Non Coffee', 20000],
            ['Klepon (L)', 'Non Coffee', 25000],
            ['Velvety (Hot/R)', 'Non Coffee', 20000],
            ['Velvety (L)', 'Non Coffee', 25000],
            ['Strawberry Juice', 'Non Coffee', 24000],
            ['Strawberry Spark', 'Non Coffee', 25000],
            ['Manggo Spark', 'Non Coffee', 25000],
            ['Strawberry Smoothie', 'Non Coffee', 30000],
            ['Watermelon Lychee', 'Non Coffee', 30000],

            // Mocktail & Artisan Tea
            ['Kombucha Dragon', 'Mocktail & Artisan Tea', 23000],
            ['Kombucha Strawberry', 'Mocktail & Artisan Tea', 23000],
            ['Kombucha Lavender', 'Mocktail & Artisan Tea', 23000],
            ['Luicy Smell', 'Mocktail & Artisan Tea', 25000],
            ['Cherry City', 'Mocktail & Artisan Tea', 25000],
            ['Sip and Savor', 'Mocktail & Artisan Tea', 25000],
            ['Mango Pekoe', 'Mocktail & Artisan Tea', 25000],
            ['English Breakfast', 'Mocktail & Artisan Tea', 25000],
            ['Berry Paradise', 'Mocktail & Artisan Tea', 25000],
            ['Himawari', 'Mocktail & Artisan Tea', 28000],
            ['Nirmala', 'Mocktail & Artisan Tea', 28000],
            ['Pina Mont Blanc', 'Mocktail & Artisan Tea', 30000],

            // Noodle
            ['Spicy Chicken Noodle', 'Noodle', 20000],
            ['Yamie Chili Oil', 'Noodle', 22000],
            ['Yamie Manis/Gurih Bakso', 'Noodle', 22000],
            ['Yamie Manis/Gurih Pangsit', 'Noodle', 22000],
            ['Yamie Ayam Pedas', 'Noodle', 22000],
            ['Spicy Beef Noodle', 'Noodle', 23000],
            ['Kwetiau Ayam', 'Noodle', 29000],
            ['Kwetiau Sapi', 'Noodle', 35000],

            // Main Course
            ['Gultik Koat', 'Main Course', 19000],
            ['Rice Bowl Chicken Spicy Sauce', 'Main Course', 23000],
            ['Nasi Goreng Chicken', 'Main Course', 26000],
            ['Rice Bowl Beef Bulgogi', 'Main Course', 26000],
            ['Ayam Geprek Sambal Koat', 'Main Course', 27000],
            ['Ayam Geprek Sambal Matah', 'Main Course', 27000],
            ['Tuna Dabu', 'Main Course', 27000],
            ['Rice Bowl Chicken Sambal Matah', 'Main Course', 27000],
            ['Sate Taichan', 'Main Course', 28000],
            ['Nasi Goreng Kampung', 'Main Course', 28000],
            ['Rice Bowl Chicken Saus Tartar', 'Main Course', 29000],
            ['Nasi Goreng Beef', 'Main Course', 30000],
            ['Rice Bowl Beef Sambal Matah', 'Main Course', 30000],
            ['Nasi Goreng Sapi Rempah', 'Main Course', 37000],
            ['Nasi Udang Oseng Bawang', 'Main Course', 37000],
            ['Penang Kwetiau', 'Main Course', 40000],

            // Snack & Bites
            ['Mendoan', 'Snack & Bites', 14000],
            ['Pisang Nangka Goreng Madu Hitam', 'Snack & Bites', 15000],
            ['Onion Ring', 'Snack & Bites', 15000],
            ['French Fries', 'Snack & Bites', 16000],
            ['Dimsum', 'Snack & Bites', 17000],
            ['Tahu Bakso', 'Snack & Bites', 17000],
            ['Corn Ribs', 'Snack & Bites', 17000],
            ['Lumpia Kulit Tahu', 'Snack & Bites', 18000],
            ['Bakso Bakar', 'Snack & Bites', 18000],
            ['Rondo Royal', 'Snack & Bites', 18000],
            ['Tahu Cabai Bawang', 'Snack & Bites', 18000],
            ['Tempe Goreng', 'Snack & Bites', 18000],
            ['Jamur Crispy', 'Snack & Bites', 18000],
            ['Bakwan Jagung', 'Snack & Bites', 18000],
            ['Kripik Opak', 'Snack & Bites', 18000],
            ['Lumpia Rebung', 'Snack & Bites', 20000],
            ['Cheese Fries', 'Snack & Bites', 20000],
            ['Chicken Wings', 'Snack & Bites', 22000],
            ['Mix Platter', 'Snack & Bites', 22000],
            ['Dimsum Mentai', 'Snack & Bites', 24000],
            ['Dimsum Carbonara', 'Snack & Bites', 25000],
            ['Chicken Cutlet', 'Snack & Bites', 30000],
            ['Chicken Wings Tortilla', 'Snack & Bites', 34000],
            ['Koat Platter', 'Snack & Bites', 34000],

            // Sweet Bites
            ['Pisang Goreng Ori', 'Sweet Bites', 18000],
            ['Pisang Gimbol', 'Sweet Bites', 20000],
            ['Gemblong Koat', 'Sweet Bites', 20000],
            ['Gabin Koat', 'Sweet Bites', 20000],
            ['Bola-Bola Ubi', 'Sweet Bites', 20000],
            ['Sweet Sharing', 'Sweet Bites', 22000],
            ['Onde Onde', 'Sweet Bites', 22000],
            ['Churros', 'Sweet Bites', 25000],

            // Bundling
            ['One Sweet Day + Bakwan Jagung', 'Bundling', 42000],
            ['Espresso Tonic + French Fries', 'Bundling', 45000],
            ['Nirmala + Rice Bowl Beef Sambal Matah', 'Bundling', 51000],
            ['Espresso Tonic + Chicken Wings Tortilla', 'Bundling', 60000],

            // Additional & Add Ons
            ['Ice Cube', 'Additional & Add Ons', 2000],
            ['Sambal Koat', 'Additional & Add Ons', 3000],
            ['Sambal Matah', 'Additional & Add Ons', 3000],
            ['Nasi Putih', 'Additional & Add Ons', 5000],
            ['Telur', 'Additional & Add Ons', 5000],
            ['Oat Milk', 'Additional & Add Ons', 7000],
            ['Mineral Water', 'Additional & Add Ons', 8000],
            ['Espresso (Add On)', 'Additional & Add Ons', 8000],
        ];
    }
}
