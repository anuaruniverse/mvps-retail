<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use App\Support\Money;
use Database\Factories\SaleFactory;
use Illuminate\Database\Seeder;

class DemoSalesSeeder extends Seeder
{
    public function run(DemoContext $d): void
    {
        $calendar = [];
        for ($day = $d->start; $day->lte($d->end); $day = $day->addDay()) {
            $weight = $day->isWeekend() ? 15 : 8;
            if ($day->day >= 25) {
                $weight += 4;
            }
            if (in_array($day->month, [5, 9])) {
                $weight += 3;
            }
            for ($i = 0; $i < $weight; $i++) {
                $calendar[] = $day;
            }
        }
        $count = 2500 - count($d->events);
        // Stable, balanced customers: most get 1–3 visits; selected Google customers get six.
        $identified = 0;
        for ($i = 0; $i < $count; $i++) {
            $day = $calendar[$d->random->getInt(0, count($calendar) - 1)];
            $store = $day->lt($d->end->startOfMonth()->subMonth()) ? $i % 3 : $i % 2;
            $model = $d->random->getInt(14, 149);
            $size = [2, 3, 2, 3, 1, 2, 3, 0, 4, 1][$i % 10];
            $items = [$d->item($model, $size)];
            if ($i % 2 === 0) {
                $items[] = $d->item(14 + (($model - 14 + 1) % 136), $size);
            }
            $customer = $i % 10 < 7 ? 30 + ($identified++ % 570) : null;
            $d->event($day->setTime(10 + $i % 8, $i % 60), $store, $items, $customer, $i % 10 < 6 ? 4 + ($i % 7) : null, 3, $i % 9 === 0 ? 50000 : 0);
        }
        usort($d->events, fn ($a, $b) => ($a['date']->getTimestamp() <=> $b['date']->getTimestamp()) ?: strcmp($a['key'], $b['key']));
    }

    public function execute(DemoContext $d, array $event): void
    {
        $data = ['request_key' => $event['key'], 'inventory_location_id' => $d->locations[$event['store']]->id, 'salesperson_id' => $d->users[$event['person']]->id, 'customer_id' => $event['customer'] === null ? null : $d->customers[$event['customer']]->id, 'discount' => Money::input($event['discount']), 'payment_method' => ['cash', 'card', 'kaspi'][hexdec(substr($event['key'], 0, 2)) % 3], 'campaign_label' => 'DEMO '.$event['scenario'], 'items' => $event['items']];
        if ($event['campaign'] !== null) {
            $data['campaign_id'] = $d->campaigns[$event['campaign']]->id;
        }
        $d->sales[$event['key']] = app(SaleFactory::class)->create($data);
    }
}
