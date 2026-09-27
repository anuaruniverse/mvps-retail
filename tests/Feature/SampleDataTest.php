<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\InventoryMovement;
use App\Models\OnlineOrder;
use App\Models\Sale;
use App\Services\AuditService;
use App\Services\BusinessAnalyticsService;
use App\Support\AnalyticsPeriod;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use RuntimeException;

class SampleDataTest extends FoundationTestCase
{
    public function test_sample_data_populates_real_reports_is_tenant_scoped_and_repeatable(): void
    {
        $owner = $this->member();
        $other = $this->member();
        $this->travelTo(CarbonImmutable::parse('2026-09-28 12:00:00', 'UTC'));
        $this->artisan('retail:sample-data', ['company' => $owner->company_id])->assertSuccessful();
        $this->assertNull(app(TenantContext::class)->id());
        $this->assertSame('2026-09-28 12:00:00', now()->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('sales', 240);
        $this->assertDatabaseCount('sale_returns', 8);
        $this->assertDatabaseCount('product_variants', 36);
        $this->assertDatabaseCount('customers', 16);
        $this->artisan('retail:sample-data', ['company' => $owner->company_id])->assertSuccessful();
        $this->assertDatabaseCount('sales', 240);
        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertViewHas('summary', fn ($r) => $r['transactions'] === 120 && $r['revenue'] > 0 && $r['profit'] > 0)->assertViewHas('lowCount', fn ($n) => $n > 0)->assertViewHas('deadCount', fn ($n) => $n > 0);
        app(TenantContext::class)->set($owner->company_id);
        $a = app(BusinessAnalyticsService::class);
        $p = new AnalyticsPeriod('2026-08-30', '2026-09-28', 'Asia/Almaty');
        $company = Company::findOrFail($owner->company_id);
        $this->assertSame($a->summary($p)['revenue'], (int) $a->products($p, $company)->sum('revenue'));
        $this->assertSame($a->summary($p)['profit'], (int) $a->stores($p, $company)->get()->sum('profit'));
        $this->assertSame(0, InventoryMovement::select('inventory_location_id', 'product_variant_id')->selectRaw('SUM(quantity) as on_hand')->groupBy('inventory_location_id', 'product_variant_id')->havingRaw('SUM(quantity)<0')->get()->count());
        $this->assertGreaterThanOrEqual(0, (int) Sale::sum('cogs'));
        app(TenantContext::class)->clear();
        $this->actingAs($other)->get('/dashboard')->assertViewHas('summary', fn ($r) => $r['transactions'] === 0);
        $this->artisan('retail:sample-data', ['company' => $other->company_id])->assertSuccessful();
        $this->assertDatabaseCount('sales', 480);
    }

    public function test_sample_data_is_local_only_and_a_failed_load_rolls_back_every_record(): void
    {
        $owner = $this->member();
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('retail:sample-data', ['company' => $owner->company_id])->assertFailed();
        $this->assertDatabaseCount('products', 0);
        $this->app->detectEnvironment(fn () => 'testing');
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new RuntimeException('audit unavailable'));
        $this->artisan('retail:sample-data', ['company' => $owner->company_id])->assertFailed();
        foreach (['products', 'product_variants', 'inventory_locations', 'inventory_documents', 'inventory_movements', 'sales', 'customers', 'audit_logs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertNull(app(TenantContext::class)->id());
    }

    public function test_sample_marketing_populates_confirmed_campaigns_without_duplicate_loads(): void
    {
        $owner = $this->member();
        $this->artisan('retail:sample-data', ['company' => $owner->company_id])->assertSuccessful();
        $this->artisan('retail:sample-marketing', ['company' => $owner->company_id])->assertSuccessful();
        $this->artisan('retail:sample-marketing', ['company' => $owner->company_id])->assertSuccessful();
        $this->assertDatabaseCount('marketing_campaigns', 3);
        $this->assertDatabaseCount('marketing_spends', 6);
        $this->assertDatabaseCount('sales', 258);
        $this->assertDatabaseCount('sale_returns', 11);
        $this->actingAs($owner)->get('/marketing')->assertOk()->assertViewHas('summary', fn ($r) => $r['orders'] === 18 && $r['new_customers'] === 9 && $r['spend'] === 24000000 && $r['revenue'] > 0 && $r['unattributed_revenue'] > 0);
        $this->assertNull(app(TenantContext::class)->id());
    }

    public function test_sample_storefront_creates_real_orders_once_and_refuses_production(): void
    {
        $owner = $this->member();
        $this->artisan('retail:sample-data', ['company' => $owner->company_id])->assertSuccessful();
        $this->artisan('retail:sample-storefront', ['company' => $owner->company_id])->assertSuccessful();
        $this->artisan('retail:sample-storefront', ['company' => $owner->company_id])->assertSuccessful();
        $this->assertNull(app(TenantContext::class)->id());
        $this->assertDatabaseCount('storefronts', 1);
        $this->assertDatabaseCount('online_orders', 4);
        $this->assertDatabaseCount('sales', 241);
        app(TenantContext::class)->set($owner->company_id);
        $this->assertSame(2, OnlineOrder::where('status', 'reserved')->count());
        $this->assertSame(2, (int) InventoryMovement::sum('reserved_quantity'));
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('retail:sample-storefront', ['company' => $owner->company_id])->assertFailed();
        $this->assertDatabaseCount('online_orders', 4);
    }
}
