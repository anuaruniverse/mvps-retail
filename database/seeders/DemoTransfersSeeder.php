<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use App\Services\InventoryService;
use Illuminate\Database\Seeder;

class DemoTransfersSeeder extends Seeder
{
    public function run(DemoContext $d, int $month): void
    {
        $generic = collect(array_slice($d->variants, 14))->flatten(1)->keyBy('id');
        $date = $d->start->addMonths($month);
        $needs = [[], [], []];
        foreach ($d->events as $event) {
            if ($event['date']->format('Y-m') !== $date->format('Y-m')) {
                continue;
            }
            foreach ($event['items'] as $item) {
                $id = $item['product_variant_id'];
                if ($generic->has($id)) {
                    $needs[$event['store']][$id] = ($needs[$event['store']][$id] ?? 0) + $item['quantity'];
                }
            }
        }
        $total = [];
        foreach ($needs as $rows) {
            foreach ($rows as $id => $qty) {
                $total[$id] = ($total[$id] ?? 0) + $qty;
            }
        }
        $d->at($date->setTime(8, 0));
        foreach (array_chunk($total, max(1, (int) ceil(count($total) / 3)), true) as $chunk) {
            $d->receipt(3, $chunk);
        }
        foreach ($needs as $store => $rows) {
            foreach (array_chunk($rows, max(1, (int) ceil(count($rows) / 10)), true) as $chunk) {
                $items = [];
                foreach ($chunk as $id => $qty) {
                    $items[] = ['product_variant_id' => $id, 'quantity' => $qty];
                }
                $service = app(InventoryService::class);
                $doc = $service->draft(['type' => 'transfer', 'source_location_id' => $d->locations[3]->id, 'destination_location_id' => $d->locations[$store]->id, 'document_date' => $date->toDateString(), 'note' => 'DEMO: пополнение магазина', 'items' => $items]);
                $service->post($doc);
            }
        }
    }
}
