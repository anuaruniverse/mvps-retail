<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Services\InventoryLocationService;
use App\Services\RecommendationService;
use App\Services\SalesService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecommendationTest extends FoundationTestCase
{
    private $owner;

    private $location;

    private $variant;

    private CarbonImmutable $asOf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->asOf = CarbonImmutable::parse('2026-09-28 12:00:00', 'UTC');
        $this->travelTo($this->asOf);
        $this->owner = $this->member();
        $this->tenant();
        $this->owner->company->update(['analytics_dead_days' => 60, 'timezone' => 'Asia/Almaty']);
        $this->location = $this->location('Main');
        $product = Product::create(['name' => 'Recommendation shirt', 'slug' => 'recommendation-shirt', 'sku_base' => 'REC', 'status' => 'active']);
        $this->variant = $product->variants()->create(['sku' => 'REC-M', 'size' => 'M', 'color' => 'Green', 'purchase_price' => 50000, 'selling_price' => 100000, 'lead_time_days' => 7, 'safety_stock' => 2, 'status' => 'active']);
        $this->actingAs($this->owner);
    }

    private function tenant(): void
    {
        app(TenantContext::class)->set($this->owner->company_id);
    }

    private function location(string $name, string $kind = 'store')
    {
        return app(InventoryLocationService::class)->save(['kind' => $kind, 'name' => $name, 'status' => 'active']);
    }

    private function receipt(int $quantity, $location = null, int $unitCost = 50000, int $days = 90): void
    {
        $this->tenant();
        InventoryMovement::create(['inventory_location_id' => ($location ?? $this->location)->id, 'product_variant_id' => $this->variant->id, 'type' => 'receipt', 'quantity' => $quantity, 'reserved_quantity' => 0, 'cost_total' => $quantity * $unitCost, 'created_at' => $this->asOf->subDays($days)]);
    }

    private function sell(int $quantity, $location = null, ?CarbonImmutable $date = null): Sale
    {
        $this->tenant();
        $this->travelTo($date ?? $this->asOf->subDay());
        $sale = app(SalesService::class)->complete(['request_key' => (string) Str::uuid(), 'inventory_location_id' => ($location ?? $this->location)->id, 'salesperson_id' => $this->owner->id, 'payment_method' => 'cash', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => $quantity, 'expected_unit_price' => $this->variant->selling_price]]]);
        $this->travelTo($this->asOf);

        return $sale;
    }

    private function evaluate(?string $type = null)
    {
        $this->tenant();
        $rows = collect(app(RecommendationService::class)->evaluate(collect([$this->variant->fresh('product')]), $this->owner->company->fresh(), $this->asOf)['suggestions']);

        return $type ? $rows->where('type', $type)->values() : $rows;
    }

    public function test_reorder_uses_ceiling_and_never_orders_without_demand(): void
    {
        $this->assertCount(0, $this->evaluate());
        $this->receipt(32);
        $this->sell(31);
        $row = $this->evaluate('REORDER')->sole();
        $this->assertSame(10, $row['target']); // ceil(31 * 7 / 30) + 2
        $this->assertSame(9, $row['quantity']);
        $this->assertSame(1, $row['available']);
        $this->assertSame(31, $row['net']);
    }

    public function test_donor_capacity_is_allocated_once_strongest_receiver_first(): void
    {
        $second = $this->location('Second');
        $donor = $this->location('Warehouse', 'warehouse');
        $this->receipt(31);
        $this->sell(30);
        $this->receipt(16, $second);
        $this->sell(15, $second);
        $this->receipt(10, $donor);
        $transfer = $this->evaluate('TRANSFER')->sole();
        $this->assertSame($this->location->id, $transfer['location_id']);
        $this->assertSame($donor->id, $transfer['source_id']);
        $this->assertSame(8, $transfer['quantity']);
        $reorder = $this->evaluate('REORDER')->sole();
        $this->assertSame($second->id, $reorder['location_id']);
        $this->assertSame(5, $reorder['quantity']);
        $this->get('/recommendations?location='.$second->id.'&type=REORDER')->assertOk()->assertViewHas('suggestions', fn ($rows) => $rows->total() === 1 && $rows[0]['quantity'] === 5);
    }

    public function test_reserved_stock_and_own_safety_stock_are_not_promised_for_transfer(): void
    {
        $donor = $this->location('Donor');
        $this->receipt(31);
        $this->sell(30);
        $this->receipt(10, $donor);
        InventoryMovement::create(['inventory_location_id' => $donor->id, 'product_variant_id' => $this->variant->id, 'type' => 'reservation', 'quantity' => 0, 'reserved_quantity' => 4, 'cost_total' => 0, 'created_at' => $this->asOf]);
        $this->assertSame(4, $this->evaluate('TRANSFER')->sole()['quantity']);
        $this->assertSame(4, $this->evaluate('REORDER')->sole()['quantity']);
        $this->assertFalse($this->evaluate('DISCOUNT')->contains('location_id', $donor->id));
    }

    public function test_higher_demand_and_inactive_locations_cannot_supply_transfer(): void
    {
        $strong = $this->location('Strong');
        $inactive = $this->location('Inactive');
        $this->receipt(31);
        $this->sell(30);
        $this->receipt(80, $strong);
        $this->sell(40, $strong);
        $this->receipt(100, $inactive);
        $inactive->update(['status' => 'inactive']);
        $this->assertCount(0, $this->evaluate('TRANSFER'));
        $this->assertSame(8, $this->evaluate('REORDER')->sole()['quantity']);
    }

    public function test_window_uses_full_company_days_and_excludes_today_and_future(): void
    {
        $this->receipt(100);
        $this->sell(1, date: CarbonImmutable::parse('2026-08-28 18:59:59', 'UTC'));
        $this->sell(2, date: CarbonImmutable::parse('2026-08-28 19:00:00', 'UTC'));
        $this->sell(3, date: CarbonImmutable::parse('2026-09-27 18:59:59', 'UTC'));
        $this->sell(4, date: CarbonImmutable::parse('2026-09-27 19:00:00', 'UTC'));
        $this->sell(5, date: $this->asOf->addDay());
        $snapshot = app(RecommendationService::class)->evaluate(collect([$this->variant->load('product')]), $this->owner->company, $this->asOf);
        $this->assertSame('2026-08-29', $snapshot['from']);
        $this->assertSame('2026-09-27', $snapshot['to']);
        $row = collect($snapshot['suggestions'])->where('type', 'DO_NOT_REORDER')->sole();
        $this->assertSame(5, $row['net']);
        $this->assertSame(90, $row['available']);
        $this->assertSame(0, $row['age']);
    }

    public function test_returns_are_deducted_by_event_date_and_demand_never_becomes_negative(): void
    {
        $this->receipt(10);
        $sale = $this->sell(5, date: $this->asOf->subDays(40));
        $this->sell(2);
        $this->travelTo($this->asOf->subDay());
        $this->post('/sales/'.$sale->id.'/returns', ['request_key' => (string) Str::uuid(), 'reason' => 'wrong_size', 'items' => [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 5]]])->assertSessionDoesntHaveErrors();
        $this->travelTo($this->asOf);
        $row = $this->evaluate('DO_NOT_REORDER')->sole();
        $this->assertSame(2, $row['sold']);
        $this->assertSame(5, $row['returned']);
        $this->assertSame(0, $row['net']);
        $this->assertCount(0, $this->evaluate('REORDER'));
    }

    public function test_dead_stock_discount_respects_margin_floor_and_never_changes_prices_or_ledger(): void
    {
        $this->receipt(10, unitCost: 65000);
        $before = DB::table('inventory_movements')->get()->toJson();
        $this->assertSame(90, $this->evaluate('DEAD_STOCK')->sole()['age']);
        $discount = $this->evaluate('DISCOUNT')->sole();
        $this->assertSame(10, $discount['discount']); // 20% discount would leave <20% margin.
        $this->assertSame(90000, $discount['suggested_price']);
        $this->get('/recommendations')->assertOk()->assertSee('Рассмотреть скидку');
        $this->assertSame($before, DB::table('inventory_movements')->get()->toJson());
        $this->assertSame(100000, $this->variant->fresh()->selling_price);
        $this->assertDatabaseCount('inventory_documents', 0);
    }

    public function test_unknown_cost_and_insufficient_margin_do_not_propose_discount(): void
    {
        $this->receipt(10, unitCost: 0);
        $this->assertCount(0, $this->evaluate('DISCOUNT'));
        $expensive = $this->location('Expensive');
        $this->receipt(10, $expensive, 80000);
        $this->assertCount(0, $this->evaluate('DISCOUNT'));
        $this->assertCount(2, $this->evaluate('DEAD_STOCK'));
    }

    public function test_calendar_season_only_affects_recognized_seasons_and_old_stock(): void
    {
        $this->receipt(10, days: 40);
        $this->variant->product->update(['season' => 'Limited collection']);
        $this->assertSame(10, $this->evaluate('DISCOUNT')->sole()['discount']);
        $this->variant->product->update(['season' => 'Лето']);
        $this->assertSame(20, $this->evaluate('DISCOUNT')->sole()['discount']);
        $this->variant->product->update(['season' => 'Осень']);
        $this->assertSame(10, $this->evaluate('DISCOUNT')->sole()['discount']);
    }

    public function test_tenant_permissions_and_filters_fail_closed(): void
    {
        $this->receipt(10);
        $other = $this->member();
        app(TenantContext::class)->set($other->company_id);
        $foreign = $this->location('Foreign');
        $this->get('/recommendations?location='.$foreign->id)->assertSessionHasErrors('location');
        $this->get('/recommendations?type=INVALID')->assertSessionHasErrors('type');
        $this->actingAs($other)->get('/recommendations')->assertOk()->assertViewHas('suggestions', fn ($r) => $r->total() === 0);
        $cashier = $this->member('salesperson', Company::withoutGlobalScopes()->findOrFail($this->owner->company_id));
        $this->actingAs($cashier)->get('/recommendations')->assertForbidden();
        app(TenantContext::class)->clear();
        $this->assertCount(0, app(RecommendationService::class)->evaluate(collect([$this->variant->load('product')]), $this->owner->company, $this->asOf)['suggestions']);
    }

    public function test_global_pagination_counts_and_demo_read_access(): void
    {
        $this->receipt(10);
        $product = $this->variant->product;
        for ($i = 1; $i <= 7; $i++) {
            $this->variant = $product->variants()->create(['sku' => 'REC-'.$i, 'size' => 'Size '.$i, 'color' => 'Green', 'purchase_price' => 50000, 'selling_price' => 100000, 'status' => 'active']);
            $this->receipt(10);
        }
        $this->owner->company->update(['is_demo' => true]);
        $this->get('/recommendations')->assertOk()->assertViewHas('suggestions', fn ($rows) => $rows->total() === 24 && $rows->count() === 18)->assertViewHas('counts', fn ($c) => $c['DEAD_STOCK'] === 8 && $c['DISCOUNT'] === 8 && $c['DO_NOT_REORDER'] === 8);
        $this->get('/recommendations?page=2')->assertOk()->assertViewHas('suggestions', fn ($rows) => $rows->count() === 6);
        $this->get('/recommendations?type=DISCOUNT&q=REC-1')->assertOk()->assertViewHas('suggestions', fn ($rows) => $rows->total() === 1);
    }
}
