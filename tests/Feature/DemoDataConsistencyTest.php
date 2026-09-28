<?php

namespace Tests\Feature;

use App\Demo\DemoClock;
use App\Demo\DemoInsights;
use App\Models\Company;
use App\Models\InventoryMovement;
use App\Models\Sale;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BusinessAnalyticsService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoDataConsistencyTest extends FoundationTestCase
{
    private function build(string $end = '2026-09-30'): Company
    {
        $id = app(DemoSeeder::class)->run($end);
        app(TenantContext::class)->set($id);

        return Company::findOrFail($id);
    }

    public function test_full_dataset_reconciles_ledger_money_and_all_ten_scenarios(): void
    {
        $company = $this->build();
        $this->assertTrue($company->is_demo);
        foreach (['products' => 150, 'product_variants' => 750, 'customers' => 600, 'sales' => 2500, 'sale_returns' => 75, 'marketing_campaigns' => 12, 'stores' => 3, 'warehouses' => 1] as $table => $count) {
            $this->assertSame($count, DB::table($table)->where('company_id', $company->id)->count(), $table);
        }
        $this->assertGreaterThanOrEqual(3000, DB::table('sale_items')->count());
        $this->assertGreaterThanOrEqual(30, DB::table('inventory_documents')->where('type', 'receipt')->count());
        $this->assertLessThanOrEqual(50, DB::table('inventory_documents')->where('type', 'receipt')->count());
        $this->assertGreaterThanOrEqual(100, DB::table('inventory_documents')->where('type', 'transfer')->count());
        $this->assertGreaterThanOrEqual(1500, Sale::whereNotNull('customer_id')->count());
        $this->assertLessThanOrEqual(1750, Sale::whereNotNull('customer_id')->count());
        $this->assertGreaterThan(900, DB::table('sale_attributions')->whereNull('channel_id')->count());
        $this->assertGreaterThan(1200, DB::table('sale_attributions')->whereNotNull('channel_id')->count());
        $this->assertSame('2026-04-01', CarbonImmutable::parse(Sale::min('sold_at'), 'UTC')->timezone('Asia/Almaty')->toDateString());
        $this->assertSame('2026-09-30', CarbonImmutable::parse(Sale::max('sold_at'), 'UTC')->timezone('Asia/Almaty')->toDateString());
        $this->assertSame(0, DB::table('sales as s')->joinSub(DB::table('sale_items')->select('sale_id')->selectRaw('SUM(total) as total, SUM(cogs) as cogs, SUM(gross_profit) as profit')->groupBy('sale_id'), 'i', 'i.sale_id', '=', 's.id')->where(fn ($q) => $q->whereColumn('s.total', '!=', 'i.total')->orWhereColumn('s.cogs', '!=', 'i.cogs')->orWhereColumn('s.gross_profit', '!=', 'i.profit'))->count());
        $balances = [];
        $costs = [];
        foreach (InventoryMovement::orderBy('created_at')->orderBy('id')->cursor() as $row) {
            $key = $row->inventory_location_id.':'.$row->product_variant_id;
            $balances[$key] = ($balances[$key] ?? 0) + $row->quantity;
            $costs[$key] = ($costs[$key] ?? 0) + $row->cost_total;
            $this->assertGreaterThanOrEqual(0, $balances[$key]);
            $this->assertGreaterThanOrEqual(0, $costs[$key]);
        }
        $this->assertSame(0, DB::table('inventory_movements')->whereIn('type', ['transfer_in', 'transfer_out'])->sum('quantity'));
        $this->assertSame(0, DB::table('inventory_movements')->whereIn('type', ['transfer_in', 'transfer_out'])->sum('cost_total'));
        $this->assertSame(-(int) DB::table('sales')->sum('cogs'), (int) DB::table('inventory_movements')->where('type', 'sale')->sum('cost_total'));
        $this->assertSame((int) DB::table('sale_returns')->sum('cogs'), (int) DB::table('inventory_movements')->where('type', 'return')->sum('cost_total'));
        $insights = app(DemoInsights::class)->read($company);
        $this->assertSame(70, (int) $insights['sizes']->sum('net_units')); // A
        $this->assertSame(0, (int) $insights['sizes']->firstWhere('size', 'XL')->available);
        $winter = $insights['balances'][$insights['products']['DEMO-001']->variants->firstWhere('size', 'L')->id];
        $this->assertSame(36, (int) $winter->stock); // B
        $this->assertSame(180000000, (int) $winter->value);
        $rules = collect($insights['recommendations']);
        foreach (['DEAD_STOCK', 'DISCOUNT', 'DO_NOT_REORDER'] as $type) {
            $this->assertTrue($rules->where('product_id', $insights['products']['DEMO-001']->id)->contains('type', $type));
        }
        $this->assertSame(5, $rules->where('product_id', $insights['products']['DEMO-002']->id)->where('type', 'TRANSFER')->sole()['quantity']); // C
        $this->assertTrue($rules->where('product_id', $insights['products']['DEMO-000']->id)->contains('type', 'REORDER'));
        $campaigns = $insights['marketing'];
        $this->assertSame(165000000, (int) $campaigns['demo-campaign-0']->revenue); // D
        $this->assertGreaterThan(0, $campaigns['demo-campaign-0']->profit - $campaigns['demo-campaign-0']->spend);
        $this->assertSame(40000000, (int) $campaigns['demo-campaign-1']->revenue); // E
        $this->assertLessThan(0, $campaigns['demo-campaign-1']->profit - $campaigns['demo-campaign-1']->spend);
        $ig = $campaigns['demo-campaign-2'];
        $google = $campaigns['demo-campaign-3'];
        $this->assertSame(18, (int) $ig->new_customers);
        $this->assertSame(12, (int) $google->new_customers);
        $this->assertGreaterThan($ig->spend / $ig->new_customers, $google->spend / $google->new_customers); // F
        $this->assertGreaterThan(3 * $ig->ltv_value / $ig->customers, $google->ltv_value / $google->customers);
        $a = $insights['employees']['Арман · DEMO'];
        $b = $insights['employees']['Данияр · DEMO'];
        $this->assertGreaterThan($b->revenue, $a->revenue);
        $this->assertLessThan($b->profit, $a->profit);
        $this->assertGreaterThan($b->discount, $a->discount); // G
        $this->assertGreaterThan($insights['curve']['S'], $insights['curve']['L']); // H
        $this->assertGreaterThan($insights['curve']['XXL'], $insights['curve']['XL']);
        $this->assertSame(20, (int) $insights['stockout']->transactions); // I
        $this->assertSame(0, (int) $insights['balances'][$insights['products']['DEMO-007']->variants->firstWhere('size', 'XL')->id]->stock);
        $this->assertSame(30, $insights['storeBefore']['transactions']);
        $this->assertSame(15, $insights['storeNow']['transactions']); // J
        $this->assertSame($insights['storeBefore']['revenue'] / 30, $insights['storeNow']['revenue'] / 15);
        $p = $insights['full'];
        $analytics = app(BusinessAnalyticsService::class);
        $this->assertSame((int) Sale::sum('total') - (int) DB::table('sale_returns')->sum('amount'), $analytics->summary($p)['revenue']);
        $this->assertSame($analytics->summary($p)['revenue'], array_sum(array_column($analytics->daily($p), 'revenue')));
        app(TenantContext::class)->clear();
        $this->post('/demo')->assertRedirect('/demo/scenarios');
        $this->get('/demo/scenarios')->assertOk()->assertSee('Оборот не равен прибыли.');
        $this->get('/dashboard')->assertOk()->assertViewHas('period', fn ($p) => $p->to === '2026-09-30' && $p->asOf->timezone('Asia/Almaty')->toDateString() === '2026-09-30');
        $this->get('/marketing?from=2026-04-01&to=2026-09-30')->assertOk();
        $this->get('/recommendations')->assertOk();
    }

    public function test_superadmin_build_is_audited_and_public_store_cannot_write(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($admin)->post('/admin/demo/rebuild', ['ends_on' => '2026-09-30', 'seed' => 20260401, 'confirmation' => 'RESET DEMO'])->assertRedirect('/admin/demo');
        $this->assertAuthenticatedAs($admin);
        $id = DB::table('demo_instances')->value('company_id');
        $this->assertDatabaseHas('audit_logs', ['company_id' => $id, 'user_id' => $admin->id, 'action' => 'demo_reset_by_admin']);
        $this->get('/shop/mvps-demo')->assertOk()->assertSee('Учебная витрина');
        $this->post('/shop/mvps-demo/cart', ['variant_id' => 1, 'quantity' => 1])->assertForbidden();
        $this->post('/shop/mvps-demo/checkout')->assertForbidden();
        $this->assertDatabaseCount('online_orders', 0);
        $this->assertNull(app(TenantContext::class)->id());
    }

    public function test_reset_is_deterministic_isolated_and_restores_context_and_clock(): void
    {
        $real = $this->member();
        $otherDemo = Company::factory()->create();
        $otherDemo->is_demo = true;
        $otherDemo->save();
        $frozen = CarbonImmutable::parse('2027-01-15 12:00:00', 'UTC');
        $this->travelTo($frozen);
        $this->actingAs($real);
        app(TenantContext::class)->set($real->company_id);
        $seeder = app(DemoSeeder::class);
        $id = $seeder->run();
        $this->assertSame($real->company_id, app(TenantContext::class)->id());
        $this->assertSame($real->id, Auth::id());
        $this->assertTrue($frozen->equalTo(now()));
        $fingerprint = fn ($id) => DB::table('sales')->where('company_id', $id)->select('request_key', 'sold_at', 'subtotal', 'discount', 'total', 'cogs')->orderBy('request_key')->get()->toJson();
        $before = $fingerprint($id);
        $otherSnapshot = DB::table('companies')->whereIn('id', [$real->company_id, $otherDemo->id])->get()->toJson();
        $this->assertSame($id, $seeder->run('2027-03-31')); // No accidental reload or date change.
        $replacement = $seeder->run('2026-09-30', true);
        $this->assertNotSame($id, $replacement);
        $this->assertSame($before, $fingerprint($replacement));
        $this->assertDatabaseMissing('companies', ['id' => $id]);
        $this->assertSame($otherSnapshot, DB::table('companies')->whereIn('id', [$real->company_id, $otherDemo->id])->get()->toJson());
        $this->assertSame($real->id, Auth::id());
        $this->assertSame($real->company_id, app(TenantContext::class)->id());
        $this->assertTrue($frozen->equalTo(now()));
        $this->artisan('retail:demo', ['--reset' => true])->assertFailed();
        $this->assertDatabaseHas('demo_instances', ['company_id' => $replacement]);
    }

    public function test_failed_reset_rolls_back_old_demo_and_shifted_dates_work(): void
    {
        $company = $this->build('2027-03-31');
        $this->assertSame('2026-10-01', DB::table('demo_instances')->value('starts_on'));
        $this->assertSame('2027-03-31', DemoClock::now($company)->toDateString());
        $before = DB::table('sales')->where('company_id', $company->id)->sum('total');
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new RuntimeException('Audit unavailable'));
        try {
            app(DemoSeeder::class)->run('2027-03-31', true);
            $this->fail('Reset must roll back');
        } catch (RuntimeException $e) {
            $this->assertSame('Audit unavailable', $e->getMessage());
        }
        $this->assertDatabaseHas('companies', ['id' => $company->id]);
        $this->assertDatabaseHas('demo_instances', ['company_id' => $company->id]);
        $this->assertSame($before, DB::table('sales')->where('company_id', $company->id)->sum('total'));
    }
}
