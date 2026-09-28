<?php

namespace App\Demo;

use App\Models\Company;
use App\Services\InventoryService;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Mutable build state exists only within the offline, transactional seeder. */
class DemoContext
{
    public Company $company;

    public array $users = [];

    public array $locations = [];

    public array $products = [];

    public array $variants = [];

    public array $customers = [];

    public array $campaigns = [];

    public array $events = [];

    public array $sales = [];

    public Randomizer $random;

    private int $sequence = 0;

    public function __construct(public CarbonImmutable $start, public CarbonImmutable $end, public int $seed)
    {
        $this->random = new Randomizer(new Mt19937($seed));
    }

    public function at(CarbonImmutable $date): void
    {
        Carbon::setTestNow($date->utc());
        CarbonImmutable::setTestNow($date->utc());
    }

    public function key(): string
    {
        $hash = hash('sha256', $this->seed.':'.++$this->sequence);

        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-a'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
    }

    public function event(CarbonImmutable $date, int $store, array $items, ?int $customer = null, ?int $campaign = null, int $person = 0, int $discount = 0, string $scenario = 'background'): void
    {
        $this->events[] = compact('date', 'store', 'items', 'customer', 'campaign', 'person', 'discount', 'scenario') + ['key' => $this->key()];
    }

    public function item(int $model, int $size, int $quantity = 1): array
    {
        $v = $this->variants[$model][$size];

        return ['product_variant_id' => $v->id, 'quantity' => $quantity, 'expected_unit_price' => $v->selling_price];
    }

    public function receipt(int $location, array $quantities): void
    {
        $byId = collect($this->variants)->flatten(1)->keyBy('id');
        $items = [];
        foreach ($quantities as $id => $qty) {
            if ($qty > 0) {
                $items[] = ['product_variant_id' => $id, 'quantity' => $qty, 'purchase_price' => Money::input($byId[$id]->purchase_price)];
            }
        }
        if (! $items) {
            return;
        }
        $service = app(InventoryService::class);
        $doc = $service->draft(['type' => 'receipt', 'source_location_id' => $this->locations[$location]->id, 'document_date' => now()->toDateString(), 'supplier' => 'Demo Supply · вымышленный поставщик', 'note' => 'DEMO: учебный приход', 'items' => $items]);
        $service->post($doc);
    }
}
