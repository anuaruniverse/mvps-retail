<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use App\Models\Storefront;
use App\Services\InventoryLocationService;
use Illuminate\Database\Seeder;

class DemoInventorySeeder extends Seeder
{
    public function run(DemoContext $d): void
    {
        foreach (['MEGA Silk Way', 'Keruen', 'Abu Dhabi Plaza', 'Central Warehouse'] as $i => $name) {
            $d->locations[$i] = app(InventoryLocationService::class)->save(['kind' => $i === 3 ? 'warehouse' : 'store', 'name' => $name, 'address' => 'DEMO · вымышленная торговая точка, Astana', 'status' => 'active']);
        }
        $generic = collect(array_slice($d->variants, 14))->flatten(1)->keyBy('id');
        foreach ([0, 1, 2, 3] as $location) {
            foreach ($generic->chunk(136) as $chunk) {
                $d->receipt($location, $chunk->mapWithKeys(fn ($v) => [$v->id => $location === 3 ? 10 : 2])->all());
            }
        }
        $needed = [[], [], []];
        foreach ($d->events as $event) {
            foreach ($event['items'] as $item) {
                $id = $item['product_variant_id'];
                if (! $generic->has($id)) {
                    $needed[$event['store']][$id] = ($needed[$event['store']][$id] ?? 0) + $item['quantity'];
                }
            }
        }
        foreach ($needed as $store => $rows) {
            foreach ($rows as $id => $qty) {
                $needed[$store][$id] += 5;
            }
        }
        foreach ([15, 30, 2, 0, 15] as $size => $left) {
            $needed[0][$d->variants[0][$size]->id] = [4, 12, 24, 24, 6][$size] * 6 + $left;
        }
        $needed[0][$d->variants[1][2]->id] = 40;
        $needed[0][$d->variants[2][3]->id] = 11;
        $needed[1][$d->variants[2][3]->id] = 12;
        foreach ([20, 15, 2, 1, 20] as $size => $left) {
            $needed[0][$d->variants[6][$size]->id] = [2, 8, 35, 40, 3][$size] + $left;
        }
        $needed[0][$d->variants[7][3]->id] = 20;
        foreach ($needed as $store => $rows) {
            $d->receipt($store, $rows);
        }
        Storefront::create(['slug' => 'mvps-demo', 'title' => 'MVPs Demo Fashion', 'description' => 'Учебная коллекция. Все товары, покупатели и операции вымышлены. Витрина доступна для просмотра; реальные заказы не принимаются.', 'inventory_location_id' => $d->locations[0]->id, 'enabled' => true, 'pickup_enabled' => true, 'delivery_enabled' => false, 'reservation_hours' => 24, 'pickup_instructions' => 'DEMO · получение товара не производится']);
    }
}
