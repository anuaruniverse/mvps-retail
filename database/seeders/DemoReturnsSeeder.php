<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use App\Services\SalesService;
use Illuminate\Database\Seeder;

class DemoReturnsSeeder extends Seeder
{
    public function run(DemoContext $d): array
    {
        $eligible = array_values(array_filter($d->events, fn ($e) => $e['scenario'] === 'background' && $e['date']->lt($d->end->subDays(3)) && ($e['store'] !== 2 || $e['date']->addDays(2)->lt($d->end->startOfMonth()->subMonth()))));
        $returns = [];
        for ($i = 0; $i < 75; $i++) {
            $event = $eligible[(int) floor($i * (count($eligible) - 1) / 75)];
            $returns[] = ['date' => $event['date']->addDays(2), 'return_key' => $d->key(), 'sale_key' => $event['key']];
        }

        return $returns;
    }

    public function execute(DemoContext $d, array $event): void
    {
        $sale = $d->sales[$event['sale_key']];
        app(SalesService::class)->returnItems($sale, ['request_key' => $event['return_key'], 'reason' => 'wrong_size', 'note' => 'DEMO: учебный возврат', 'items' => [['sale_item_id' => $sale->items()->firstOrFail()->id, 'quantity' => 1]]]);
    }
}
