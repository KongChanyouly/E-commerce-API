<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Admin User',
                'password' => Hash::make('password123'),
                'role' => 'admin',
                'phone' => '012345678',
                'address' => 'Phnom Penh, Cambodia',
            ]
        );

        User::updateOrCreate(
            ['email' => 'customer@example.com'],
            [
                'name' => 'Customer User',
                'password' => Hash::make('password123'),
                'role' => 'customer',
                'phone' => '098765432',
                'address' => 'Chamkar Mon, Phnom Penh',
            ]
        );

        $categories = [
            [
                'name' => 'Beverages',
                'description' => 'Soft drinks, energy drinks, coffee, and tea',
            ],
            [
                'name' => 'Snacks',
                'description' => 'Chips, biscuits, and ready-to-eat snacks',
            ],
            [
                'name' => 'Electronics',
                'description' => 'Phones, accessories, and audio gear',
            ],
            [
                'name' => 'Fashion',
                'description' => 'Clothing, shoes, and everyday wear',
            ],
        ];

        $categoryMap = [];
        foreach ($categories as $cat) {
            $slug = Str::slug($cat['name']);
            $model = Category::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $cat['name'],
                    'description' => $cat['description'],
                    'is_active' => true,
                ]
            );
            $categoryMap[$cat['name']] = $model->id;
        }

        $products = [
            [
                'category_id' => $categoryMap['Beverages'],
                'name' => 'Sting Energy Drink',
                'sku' => 'BEV-STING-001',
                'description' => 'Refreshing strawberry flavor energy drink 330ml',
                'price' => 1.50,
                'qty' => 20,
            ],
            [
                'category_id' => $categoryMap['Beverages'],
                'name' => 'Iced Latte Bottle',
                'sku' => 'BEV-LATTE-002',
                'description' => 'Smooth arabica coffee latte 250ml',
                'price' => 2.25,
                'qty' => 35,
            ],
            [
                'category_id' => $categoryMap['Snacks'],
                'name' => 'Crispy Seaweed Pack',
                'sku' => 'SNK-SEAWEED-001',
                'description' => 'Roasted seaweed snack original flavor',
                'price' => 1.20,
                'qty' => 50,
            ],
            [
                'category_id' => $categoryMap['Electronics'],
                'name' => 'Wireless Earbuds Pro',
                'sku' => 'ELC-EARBUDS-001',
                'description' => 'Bluetooth 5.3 noise-cancelling earbuds',
                'price' => 39.99,
                'qty' => 15,
            ],
            [
                'category_id' => $categoryMap['Electronics'],
                'name' => 'USB-C Fast Charger 30W',
                'sku' => 'ELC-CHARGER-002',
                'description' => 'Compact PD fast wall charger',
                'price' => 14.50,
                'qty' => 25,
            ],
            [
                'category_id' => $categoryMap['Fashion'],
                'name' => 'Classic Cotton T-Shirt',
                'sku' => 'FSH-TSHIRT-001',
                'description' => '100% combed cotton unisex t-shirt',
                'price' => 12.00,
                'qty' => 40,
            ],
        ];

        foreach ($products as $prod) {
            $slug = Str::slug($prod['name']);
            Product::updateOrCreate(
                ['slug' => $slug],
                [
                    'category_id' => $prod['category_id'],
                    'name' => $prod['name'],
                    'sku' => $prod['sku'],
                    'description' => $prod['description'],
                    'price' => $prod['price'],
                    'qty' => $prod['qty'],
                    'is_active' => true,
                ]
            );
        }
    }
}
