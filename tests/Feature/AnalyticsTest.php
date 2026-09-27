<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Services\AuditService;
use App\Services\BusinessAnalyticsService;
use App\Services\InventoryLocationService;
use App\Support\AnalyticsPeriod;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class AnalyticsTest extends FoundationTestCase
{
    private $owner;

    private $location;

    private $variant;

    private $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-09-28 12:00:00', 'UTC'));
        $this->owner = $this->member();
        app(TenantContext::class)->set($this->owner->company_id);
        $this->location = app(InventoryLocationService::class)->save(['kind' => 'store', 'name' => 'Analytics shop', 'status' => 'active']);
        $product = Product::create(['name' => 'Analytics polo', 'slug' => 'analytics-polo', 'sku_base' => 'AP', 'status' => 'active']);
        $this->variant = $product->variants()->create(['sku' => 'AP-L', 'size' => 'L', 'color' => 'Black', 'purchase_price' => 100001, 'selling_price' => 300001, 'status' => 'active', 'reorder_point' => 2]);
        $this->customer = Customer::create(['name' => 'Analytics customer', 'status' => 'active']);
        app(TenantContext::class)->clear();
        $this->actingAs($this->owner);
    }

    private function receipt(int $quantity = 10, $location = null): void
    {
        $this->post('/inventory/documents', ['type' => 'receipt', 'source_location_id' => ($location ?? $this->location)->id, 'document_date' => now()->toDateString(), 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => $quantity, 'purchase_price' => '1000.01']]])->assertSessionDoesntHaveErrors();
        $id = DB::table('inventory_documents')->max('id');
        $this->post('/inventory/documents/'.$id.'/post')->assertSessionDoesntHaveErrors();
    }

    private function sell(int $quantity = 2): Sale
    {
        $this->post('/sales', ['request_key' => (string) Str::uuid(), 'inventory_location_id' => $this->location->id, 'salesperson_id' => $this->owner->id, 'customer_id' => $this->customer->id, 'discount' => '0.01', 'payment_method' => 'cash', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => $quantity, 'expected_unit_price' => 300001]]])->assertSessionDoesntHaveErrors();

        return Sale::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function refund(Sale $sale, int $quantity = 1): void
    {
        $this->post('/sales/'.$sale->id.'/returns', ['request_key' => (string) Str::uuid(), 'reason' => 'wrong_size', 'items' => [['sale_item_id' => DB::table('sale_items')->where('sale_id', $sale->id)->value('id'), 'quantity' => $quantity]]])->assertSessionDoesntHaveErrors();
    }

    private function period(string $from = '2026-09-28', string $to = '2026-09-28', ?int $store = null): AnalyticsPeriod
    {
        app(TenantContext::class)->set($this->owner->company_id);

        return new AnalyticsPeriod($from, $to, 'Asia/Almaty', $store);
    }

    public function test_empty_reports_render_and_null_average_does_not_break_charts(): void
    {
        foreach (['/dashboard', '/analytics/products', '/analytics/stores', '/analytics/stores/'.$this->location->store_id, '/analytics/employees', '/analytics/low-stock', '/analytics/dead-stock', '/analytics/sizes', '/analytics/colors', '/analytics/settings'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/dashboard')->assertViewHas('summary', fn ($r) => $r['revenue'] === 0 && $r['transactions'] === 0)->assertViewHas('daily', fn ($rows) => count($rows) === 30 && $rows[0]['average'] === null);
    }

    public function test_returns_use_event_date_and_reconcile_across_every_report(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-27 12:00:00', 'UTC'));
        $this->receipt();
        $sale = $this->sell();
        $this->travelTo(CarbonImmutable::parse('2026-09-28 12:00:00', 'UTC'));
        $this->refund($sale);
        $a = app(BusinessAnalyticsService::class);
        $p = $this->period();
        $today = $a->summary($p);
        $this->assertSame(-300000, $today['revenue']);
        $this->assertSame(-100001, $today['cogs']);
        $this->assertSame(-199999, $today['profit']);
        $this->assertSame(0, $today['transactions']);
        $this->assertNull($a->daily($p)[0]['average']);
        $both = $this->period('2026-09-27', '2026-09-28');
        $summary = $a->summary($both);
        $this->assertSame(300001, $summary['revenue']);
        $this->assertSame(100001, $summary['cogs']);
        $this->assertSame(200000, $summary['profit']);
        $this->assertSame(1, $summary['transactions']);
        $this->assertSame(9, $a->stockSummary($both)['stock']);
        $company = Company::findOrFail($this->owner->company_id);
        foreach ([$a->products($both, $company)->first(), $a->stores($both, $company)->first(), $a->employees($both)->where('users.id', $this->owner->id)->first(), $a->dimensions($both, 'size')->first(), $a->dimensions($both, 'color')->first()] as $row) {
            $this->assertSame(300001, (int) $row->revenue);
            $this->assertSame(200000, (int) $row->profit);
            $this->assertSame(2, (int) $row->units_sold);
            $this->assertSame(1, (int) $row->units_returned);
        }
        $this->assertSame($summary['revenue'], array_sum(array_column($a->daily($both), 'revenue')));
        $this->assertSame(['new' => 1, 'repeat' => 0], $a->customerCounts($both));
        $this->sell(1);
        $this->assertSame(['new' => 0, 'repeat' => 1], $a->customerCounts($this->period()));
        app(TenantContext::class)->clear();
        $this->get('/analytics/stores/'.$this->location->store_id.'?from=2026-09-28&to=2026-09-28')->assertOk();
    }

    public function test_multiline_sale_is_one_transaction_and_return_rounding_is_exact(): void
    {
        $this->receipt();
        app(TenantContext::class)->set($this->owner->company_id);
        $second = $this->variant->product->variants()->create(['sku' => 'AP-M', 'size' => 'M', 'color' => 'White', 'purchase_price' => 100001, 'selling_price' => 300001, 'status' => 'active']);
        app(TenantContext::class)->clear();
        $this->post('/inventory/documents', ['type' => 'receipt', 'source_location_id' => $this->location->id, 'document_date' => '2026-09-28', 'items' => [['product_variant_id' => $second->id, 'quantity' => 1, 'purchase_price' => '1000.01']]])->assertSessionDoesntHaveErrors();
        $this->post('/inventory/documents/'.DB::table('inventory_documents')->max('id').'/post')->assertSessionDoesntHaveErrors();
        $this->post('/sales', ['request_key' => (string) Str::uuid(), 'inventory_location_id' => $this->location->id, 'salesperson_id' => $this->owner->id, 'discount' => '0.01', 'payment_method' => 'cash', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 2, 'expected_unit_price' => 300001], ['product_variant_id' => $second->id, 'quantity' => 1, 'expected_unit_price' => 300001]]])->assertSessionDoesntHaveErrors();
        $a = app(BusinessAnalyticsService::class);
        $p = $this->period();
        $this->assertSame(1, $a->summary($p)['transactions']);
        $this->assertSame(900002, $a->summary($p)['revenue']);
        $sale = Sale::firstOrFail();
        $this->refund($sale);
        $this->refund($sale);
        $this->period();
        $this->assertSame(1, $a->summary($p)['transactions']);
        $this->assertSame(300001, $a->summary($p)['revenue']);
        $this->assertSame(100001, $a->summary($p)['cogs']);
    }

    public function test_local_midnight_boundaries_and_historical_timezone_transition(): void
    {
        $this->receipt();
        $sale = $this->sell(1);
        $a = app(BusinessAnalyticsService::class);
        $p = $this->period();
        foreach (['2026-09-27 18:59:59' => 0, '2026-09-27 19:00:00' => 1, '2026-09-28 18:59:59' => 1, '2026-09-28 19:00:00' => 0] as $time => $expected) {
            DB::table('sales')->where('id', $sale->id)->update(['sold_at' => $time]);
            $this->assertSame($expected, $a->summary($p)['transactions']);
            $this->assertSame($expected, $a->daily($p)[0]['transactions']);
        }
        $p = $this->period('2024-02-29', '2024-03-01');
        $this->assertSame('2024-02-28 18:00:00', $p->start->format('Y-m-d H:i:s'));
        $this->assertSame('2024-03-01 19:00:00', $p->end->format('Y-m-d H:i:s'));
        foreach (['2024-02-29 17:59:59' => 0, '2024-02-29 18:00:00' => 0, '2024-02-29 19:00:00' => 1] as $time => $index) {
            DB::table('sales')->where('id', $sale->id)->update(['sold_at' => $time]);
            $rows = $a->daily($p);
            $this->assertSame(1, $rows[$index]['transactions']);
            $this->assertSame(1, array_sum(array_column($rows, 'transactions')));
        }
    }

    public function test_low_stock_includes_empty_shop_even_with_warehouse_surplus(): void
    {
        app(TenantContext::class)->set($this->owner->company_id);
        $warehouse = app(InventoryLocationService::class)->save(['kind' => 'warehouse', 'name' => 'Surplus', 'status' => 'active']);
        app(TenantContext::class)->clear();
        $this->receipt(100, $warehouse);
        $a = app(BusinessAnalyticsService::class);
        $p = $this->period();
        $rows = $a->lowStock($p)->get();
        $this->assertCount(1, $rows);
        $this->assertSame($this->location->id, (int) $rows[0]->location_id);
        $this->assertSame(0, (int) $rows[0]->available);
        $this->variant->update(['reorder_point' => 0]);
        $this->assertSame(0, $a->lowStock($p)->count());
        $this->variant->update(['reorder_point' => 2, 'status' => 'archived']);
        $this->assertSame(0, $a->lowStock($p)->count());
    }

    public function test_internal_transfers_do_not_inflate_company_sell_through_supply(): void
    {
        app(TenantContext::class)->set($this->owner->company_id);
        $warehouse = app(InventoryLocationService::class)->save(['kind' => 'warehouse', 'name' => 'Transfer warehouse', 'status' => 'active']);
        app(TenantContext::class)->clear();
        $this->receipt(10, $warehouse);
        $this->post('/inventory/documents', ['type' => 'transfer', 'source_location_id' => $warehouse->id, 'destination_location_id' => $this->location->id, 'document_date' => '2026-09-28', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 3]]])->assertSessionDoesntHaveErrors();
        $this->post('/inventory/documents/'.DB::table('inventory_documents')->max('id').'/post')->assertSessionDoesntHaveErrors();
        $a = app(BusinessAnalyticsService::class);
        $p = $this->period();
        $company = Company::findOrFail($this->owner->company_id);
        $this->assertSame(10, (int) $a->products($p, $company)->first()->supply);
        $this->assertSame(3, (int) $a->products($this->period('2026-09-28', '2026-09-28', $this->location->store_id), $company)->first()->supply);
    }

    public function test_dead_stock_age_and_classification_preserve_archived_inventory(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-05-01 12:00:00', 'UTC'));
        $this->receipt();
        $this->travelTo(CarbonImmutable::parse('2026-09-28 12:00:00', 'UTC'));
        $a = app(BusinessAnalyticsService::class);
        $p = $this->period();
        $company = Company::findOrFail($this->owner->company_id);
        $this->assertSame(1, $a->deadStock($p, $company)->count());
        $this->assertSame('DEAD', $a->products($p, $company)->first()->classification);
        $this->sell(2);
        $this->period();
        $this->assertSame(0, $a->deadStock($p, $company)->count());
        $this->assertSame('FAST', $a->products($p, $company)->first()->classification);
        $this->assertSame(10, (int) $a->products($p, $company)->first()->supply);
        $this->variant->update(['status' => 'archived']);
        $this->travelTo(CarbonImmutable::parse('2027-02-01 12:00:00', 'UTC'));
        $p = $this->period('2027-02-01', '2027-02-01');
        $this->assertSame(1, $a->deadStock($p, $company)->count());
        $this->assertSame(800008, (int) $a->deadStock($p, $company)->first()->stock_value);
        $this->refund(Sale::firstOrFail());
        $this->period('2027-02-01', '2027-02-01');
        $this->assertSame(1, $a->deadStock($p, $company)->count());
    }

    public function test_stockout_observations_use_daily_balances_and_include_current_instant(): void
    {
        DB::table('product_variants')->where('id', $this->variant->id)->update(['created_at' => '2026-09-24 00:00:00']);
        $this->travelTo(CarbonImmutable::parse('2026-09-26 12:00:00', 'UTC'));
        $this->receipt(1);
        $this->travelTo(CarbonImmutable::parse('2026-09-27 12:00:00', 'UTC'));
        $this->sell(1);
        $this->travelTo(CarbonImmutable::parse('2026-09-28 12:00:00', 'UTC'));
        $a = app(BusinessAnalyticsService::class);
        $row = $a->dimensions($this->period('2026-09-25', '2026-09-28'), 'size')->first();
        $this->assertSame(4, (int) $row->sku_days);
        $this->assertSame(3, (int) $row->stockout_days);
        $this->receipt(1);
        $row = $a->dimensions($this->period('2026-09-25', '2026-09-28'), 'size')->first();
        $this->assertSame(2, (int) $row->stockout_days);
        $this->assertSame(1, (int) $row->on_hand);
    }

    public function test_tenant_isolation_fail_closed_and_foreign_store_rejection(): void
    {
        $this->receipt();
        $this->sell();
        $other = $this->member();
        $this->actingAs($other);
        $this->get('/dashboard')->assertViewHas('summary', fn ($r) => $r['revenue'] === 0);
        foreach (['products', 'stores', 'employees', 'sizes', 'colors', 'low-stock', 'dead-stock'] as $page) {
            $this->get('/analytics/'.$page)->assertOk()->assertDontSee('Analytics polo')->assertDontSee('Analytics shop')->assertDontSee($this->owner->name);
        }
        $this->get('/analytics/stores/'.$this->location->store_id)->assertNotFound();
        $this->getJson('/analytics/products?store='.$this->location->store_id)->assertUnprocessable();
        $a = app(BusinessAnalyticsService::class);
        $p = new AnalyticsPeriod('2026-09-28', '2026-09-28', 'Asia/Almaty');
        app(TenantContext::class)->clear();
        $company = Company::withoutGlobalScopes()->findOrFail($this->owner->company_id);
        $this->assertSame(0, $a->summary($p)['revenue']);
        $this->assertSame(0, $a->stockSummary($p)['stock']);
        foreach ([$a->products($p, $company), $a->stores($p, $company), $a->employees($p), $a->lowStock($p), $a->deadStock($p, $company), $a->dimensions($p, 'size')] as $query) {
            $this->assertSame(0, $query->count());
        }
    }

    public function test_filters_reject_invalid_and_unbounded_periods_and_paginate(): void
    {
        foreach (['from=2026-09-29&to=2026-09-29', 'from=2026-09-28&to=2026-09-27', 'from=2024-01-01&to=2026-09-28', 'from=bad&to=2026-09-28', 'from=2026-09-28', 'q[]=bad', 'classification=FAKE'] as $query) {
            $this->getJson('/analytics/products?'.$query)->assertUnprocessable();
        }
        $this->get('/analytics/products?q=&store=&classification=')->assertOk();
        $this->get('/analytics/sizes?from=2025-09-28&to=2026-09-28')->assertOk();
        $this->period();
        for ($i = 0; $i < 31; $i++) {
            $this->variant->product->variants()->create(['sku' => 'PAGE-'.$i, 'size' => 'S'.$i, 'color' => 'Black', 'purchase_price' => 100, 'selling_price' => 200, 'status' => 'active']);
        }
        app(TenantContext::class)->clear();
        $this->get('/analytics/products')->assertViewHas('rows', fn ($r) => $r->total() === 32 && $r->count() === 30);
        $this->get('/analytics/products?page=2')->assertViewHas('rows', fn ($r) => $r->count() === 2);
    }

    public function test_settings_permissions_validation_demo_and_atomic_audit(): void
    {
        $values = ['analytics_dead_days' => 60, 'analytics_fast_units' => 20, 'analytics_normal_units' => 5];
        $this->patch('/analytics/settings', $values)->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('companies', ['id' => $this->owner->company_id] + $values);
        $this->assertDatabaseHas('audit_logs', ['company_id' => $this->owner->company_id, 'action' => 'analytics_settings_updated']);
        $this->patch('/analytics/settings', array_replace($values, ['analytics_normal_units' => 21]))->assertSessionHasErrors('analytics_normal_units');
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('audit failure'));
        $this->patch('/analytics/settings', array_replace($values, ['analytics_dead_days' => 61]))->assertStatus(500);
        $this->assertDatabaseHas('companies', ['id' => $this->owner->company_id, 'analytics_dead_days' => 60]);
        $this->app->forgetInstance(AuditService::class);
        $company = Company::withoutGlobalScopes()->findOrFail($this->owner->company_id);
        $this->actingAs($this->member('manager', $company))->patch('/analytics/settings', $values)->assertForbidden();
        $this->actingAs($this->member('salesperson', $company))->get('/analytics/products')->assertForbidden();
        $demo = Company::factory()->create(['is_demo' => true]);
        $this->actingAs($this->member('owner', $demo))->get('/analytics/settings')->assertOk();
        $this->patch('/analytics/settings', $values)->assertForbidden();
    }
}
