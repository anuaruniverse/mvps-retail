<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

class DemoCatalogSeeder extends Seeder
{
    public function run(DemoContext $d): void
    {
        $brands = [];
        foreach (['Northline', 'Formen', 'Urban Republic', 'Avenue', 'Mason Club', 'NORD', 'Prime Wear', 'Everyday Man'] as $name) {
            $brands[] = Brand::create(['name' => $name, 'status' => 'active']);
        }
        $categories = [];
        foreach (['Футболки', 'Поло', 'Рубашки', 'Брюки', 'Худи', 'Куртки', 'Обувь', 'Аксессуары'] as $name) {
            $categories[] = Category::create(['name' => $name, 'status' => 'active']);
        }
        $special = [
            ['Essential Polo', 1, 24000, 10000], ['Urban Winter Jacket', 5, 90000, 50000], ['Transfer Oxford', 2, 28000, 12000],
            ['Everyday Shirt', 2, 20000, 9000], ['Studio Jacket', 5, 100000, 60000], ['Oxford Tailoring', 5, 80000, 30000],
            ['City Chino', 3, 26000, 11000], ['Popular Tee', 0, 18000, 7000], ['Slow Store Essentials', 1, 20000, 8000],
            ['Autumn Campaign Shirt', 2, 30000, 12000], ['Influencer Edit', 1, 20000, 14000], ['Instagram First Look', 2, 30000, 15000],
            ['Google Everyday', 1, 20000, 8000], ['Weekend Layer', 4, 30000, 14000],
        ];
        $base = [12000, 18000, 22000, 24000, 29000, 49000, 39000, 8000];
        for ($i = 0; $i < 150; $i++) {
            $category = $i % 8;
            $price = $base[$category] + ($i % 7) * 1000;
            $cost = intdiv($price * (35 + $i % 36), 100);
            $name = ['Essential Tee', 'Signature Polo', 'Oxford Shirt', 'City Trousers', 'Weekend Hoodie', 'Urban Jacket', 'Daily Sneakers', 'Everyday Accessory'][$category].' '.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);
            if (isset($special[$i])) {
                [$name, $category, $price, $cost] = $special[$i];
            }
            $product = Product::create(['name' => $name, 'slug' => 'demo-model-'.$i, 'sku_base' => 'DEMO-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'brand_id' => $brands[$i % 8]->id, 'category_id' => $categories[$category]->id, 'description' => 'Учебный товар MVPs Demo Fashion. Вымышленный ассортимент для изучения системы.', 'season' => $i === 1 ? 'Зима' : ($category === 5 ? 'Осень' : 'Всесезонный'), 'status' => 'active']);
            $d->products[$i] = $product;
            foreach ($category === 6 ? ($i % 2 ? ['41', '42', '43', '44', '45'] : ['40', '41', '42', '43', '44']) : ['S', 'M', 'L', 'XL', 'XXL'] as $j => $size) {
                $d->variants[$i][$j] = $product->variants()->create(['sku' => $product->sku_base.'-'.$size, 'size' => $size, 'color' => ['Black', 'White', 'Navy', 'Grey', 'Beige', 'Brown', 'Green'][$i % 7], 'purchase_price' => $cost * 100, 'selling_price' => $price * 100, 'status' => 'active', 'reorder_point' => 4, 'safety_stock' => 2, 'lead_time_days' => 7]);
            }
        }
    }
}
