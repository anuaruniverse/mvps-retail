<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Models\MarketingSpend;
use App\Models\MarketingTouch;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleAttribution;
use App\Services\AuditService;
use App\Services\InventoryLocationService;
use App\Services\MarketingAnalyticsService;
use App\Support\AnalyticsNumbers;
use App\Support\AnalyticsPeriod;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class MarketingTest extends FoundationTestCase
{
    private $owner;

    private $location;

    private $variant;

    private $customer;

    private $channel;

    private $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-09-28 12:00:00', 'UTC'));
        $this->owner = $this->member();
        app(TenantContext::class)->set($this->owner->company_id);
        $this->location = app(InventoryLocationService::class)->save(['kind' => 'store', 'name' => 'Marketing shop', 'status' => 'active']);
        $product = Product::create(['name' => 'Marketing polo', 'slug' => 'mp', 'sku_base' => 'MP', 'status' => 'active']);
        $this->variant = $product->variants()->create(['sku' => 'MP-L', 'size' => 'L', 'color' => 'Black', 'selling_price' => 300001, 'purchase_price' => 100001, 'status' => 'active']);
        $this->customer = Customer::create(['name' => 'Marketing buyer', 'status' => 'active']);
        $this->channel = MarketingChannel::create(['name' => 'Instagram', 'status' => 'active']);
        $this->campaign = MarketingCampaign::create(['channel_id' => $this->channel->id, 'name' => 'September', 'start_date' => '2026-09-01', 'status' => 'active', 'promo_code' => 'SEPT', 'utm_source' => 'instagram', 'utm_medium' => 'paid', 'utm_campaign' => 'september']);
        app(TenantContext::class)->clear();
        $this->actingAs($this->owner);
        $this->post('/inventory/documents', ['type' => 'receipt', 'source_location_id' => $this->location->id, 'document_date' => '2026-09-28', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 100, 'purchase_price' => '1000.01']]])->assertSessionDoesntHaveErrors();
        $this->post('/inventory/documents/'.DB::table('inventory_documents')->max('id').'/post')->assertSessionDoesntHaveErrors();
    }

    private function sale(array $extra = []): Sale
    {
        $data = array_replace(['request_key' => (string) Str::uuid(), 'inventory_location_id' => $this->location->id, 'salesperson_id' => $this->owner->id, 'customer_id' => $this->customer->id, 'discount' => '0.01', 'payment_method' => 'cash', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 2, 'expected_unit_price' => 300001]]], $extra);
        $this->post('/sales', $data)->assertSessionDoesntHaveErrors()->assertRedirect();

        return Sale::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function spend(array $extra = []): array
    {
        return array_replace(['request_key' => (string) Str::uuid(), 'channel_id' => $this->channel->id, 'campaign_id' => $this->campaign->id, 'spent_on' => '2026-09-28', 'amount' => '1000.00'], $extra);
    }

    private function period(): AnalyticsPeriod
    {
        app(TenantContext::class)->set($this->owner->company_id);

        return new AnalyticsPeriod('2026-09-28', '2026-09-28', 'Asia/Almaty');
    }

    public function test_marketing_pages_render_and_marketer_can_access_without_dashboard_permission(): void
    {
        foreach (['/marketing', '/marketing/channels', '/marketing/campaigns', '/marketing/spends', '/marketing/campaigns/'.$this->campaign->id.'/edit', '/marketing/channels/'.$this->channel->id.'/edit', '/pos'] as $url) {
            $this->get($url)->assertOk();
        }
        $company = Company::withoutGlobalScopes()->findOrFail($this->owner->company_id);
        $this->actingAs($this->member('marketing', $company))->get('/marketing')->assertOk();
        $this->get('/dashboard')->assertForbidden();
        $this->actingAs($this->member('salesperson', $company))->get('/marketing')->assertForbidden();
        $this->get('/pos')->assertOk();
    }

    public function test_promo_manual_channel_and_exact_utm_are_attributed_unknown_text_is_not(): void
    {
        $sale = $this->sale(['promo_code' => 'sept']);
        $this->assertDatabaseHas('sale_attributions', ['sale_id' => $sale->id, 'campaign_id' => $this->campaign->id, 'method' => 'promo']);
        $utm = $this->sale(['utm_source' => 'Instagram', 'utm_medium' => 'Paid', 'utm_campaign' => 'September', 'utm_content' => 'story']);
        $this->assertDatabaseHas('sale_attributions', ['sale_id' => $utm->id, 'method' => 'utm']);
        $this->assertDatabaseCount('marketing_touches', 1);
        $this->assertDatabaseHas('customers', ['id' => $this->customer->id, 'first_source' => 'Instagram', 'first_campaign' => 'September']);
        $manual = $this->sale(['campaign_id' => $this->campaign->id]);
        $this->assertDatabaseHas('sale_attributions', ['sale_id' => $manual->id, 'method' => 'manual_campaign']);
        $channel = $this->sale(['channel_id' => $this->channel->id]);
        $this->assertDatabaseHas('sale_attributions', ['sale_id' => $channel->id, 'method' => 'manual_channel', 'campaign_id' => null]);
        $unknown = $this->sale(['marketing_source' => 'Instagram', 'campaign_label' => 'September', 'promo_code' => 'UNKNOWN', 'utm_source' => 'wrong', 'utm_campaign' => 'september']);
        $this->assertDatabaseHas('sale_attributions', ['sale_id' => $unknown->id, 'method' => 'unknown', 'channel_id' => null]);
        $summary = app(MarketingAnalyticsService::class)->summary($this->period());
        $this->assertSame(4, $summary['orders']);
        $this->assertSame(600001, $summary['unattributed_revenue']);
        $this->assertSame(1, $summary['new_customers']);
        $this->assertSame(1800003, $summary['repeat_revenue']);
        app(TenantContext::class)->clear();
        $this->get('/customers/'.$this->customer->id)->assertOk()->assertSee('story');
    }

    public function test_cost_returns_roas_cac_marketing_profit_and_ltv_are_exact(): void
    {
        $sale = $this->sale(['campaign_id' => $this->campaign->id]);
        $this->sale(['campaign_id' => $this->campaign->id]);
        $data = $this->spend();
        $this->post('/marketing/spends', $data)->assertSessionDoesntHaveErrors();
        $this->post('/marketing/spends', $data)->assertSessionDoesntHaveErrors();
        $this->assertDatabaseCount('marketing_spends', 1);
        $this->post('/sales/'.$sale->id.'/returns', ['request_key' => (string) Str::uuid(), 'reason' => 'wrong_size', 'items' => [['sale_item_id' => DB::table('sale_items')->where('sale_id', $sale->id)->value('id'), 'quantity' => 1]]])->assertSessionDoesntHaveErrors();
        $a = app(MarketingAnalyticsService::class);
        $p = $this->period();
        $r = $a->summary($p);
        $this->assertSame(900002, $r['revenue']);
        $this->assertSame(300003, $r['cogs']);
        $this->assertSame(599999, $r['profit']);
        $this->assertSame(499999, $r['marketing_profit']);
        $this->assertSame(100000, $r['spend']);
        $this->assertSame(1, $r['new_customers']);
        $this->assertSame(900, AnalyticsNumbers::ratio($r['revenue'], $r['spend'], 100));
        $this->assertSame(2, $r['orders']);
        $this->assertSame(1, $r['customers']);
        $this->assertSame(600001, $r['repeat_revenue']);
        foreach (['campaigns', 'channels'] as $kind) {
            $row = $a->report($p, $kind)->first();
            $this->assertSame(900002, (int) $row->revenue);
            $this->assertSame(900002, (int) $row->ltv_value);
            $this->assertSame(1, (int) $row->customers);
            $this->assertSame(100000, (int) $row->spend);
        }
        $this->travelTo(CarbonImmutable::parse('2026-09-29 12:00:00', 'UTC'));
        $this->post('/sales/'.$sale->id.'/returns', ['request_key' => (string) Str::uuid(), 'reason' => 'wrong_size', 'items' => [['sale_item_id' => DB::table('sale_items')->where('sale_id', $sale->id)->value('id'), 'quantity' => 1]]])->assertSessionDoesntHaveErrors();
        $this->period();
        $tomorrow = new AnalyticsPeriod('2026-09-29', '2026-09-29', 'Asia/Almaty');
        $r = $a->summary($tomorrow);
        $this->assertSame(-300001, $r['revenue']);
        $this->assertSame(0, $r['orders']);
        $this->assertSame(0, $r['new_customers']);
        $this->assertSame(-200000, $r['marketing_profit']);
    }

    public function test_campaign_crud_normalization_archive_snapshot_and_defaults_preserve_history(): void
    {
        $this->post('/marketing/channels/defaults')->assertRedirect();
        $this->post('/marketing/channels/defaults')->assertRedirect();
        $this->assertDatabaseCount('marketing_channels', 9);
        $this->post('/marketing/campaigns', ['channel_id' => $this->channel->id, 'name' => 'New', 'start_date' => '2026-09-01', 'status' => 'active', 'promo_code' => ' new ', 'utm_campaign' => ' New-Campaign '])->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('marketing_campaigns', ['promo_code' => 'NEW', 'utm_campaign' => 'new-campaign']);
        $sale = $this->sale(['promo_code' => 'SEPT']);
        $this->patch('/marketing/campaigns/'.$this->campaign->id, ['channel_id' => $this->channel->id, 'name' => 'Renamed', 'start_date' => '2026-09-01', 'status' => 'archived'])->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('sale_attributions', ['sale_id' => $sale->id, 'campaign_name' => 'September']);
        $new = $this->sale(['promo_code' => 'SEPT']);
        $this->assertDatabaseHas('sale_attributions', ['sale_id' => $new->id, 'method' => 'unknown']);
        $this->period();
        $this->assertSame(600001, (int) app(MarketingAnalyticsService::class)->report($this->period(), 'campaigns')->where('marketing_campaigns.id', $this->campaign->id)->first()->revenue);
    }

    public function test_conflicting_inactive_and_foreign_campaign_inputs_do_not_change_stock(): void
    {
        $base = ['request_key' => (string) Str::uuid(), 'inventory_location_id' => $this->location->id, 'salesperson_id' => $this->owner->id, 'discount' => '0', 'payment_method' => 'cash', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 1, 'expected_unit_price' => 300001]]];
        app(TenantContext::class)->set($this->owner->company_id);
        $channel = MarketingChannel::create(['name' => 'Direct', 'status' => 'active']);
        $campaign = MarketingCampaign::create(['channel_id' => $channel->id, 'name' => 'Other', 'start_date' => '2026-09-01', 'status' => 'active']);
        app(TenantContext::class)->clear();
        $this->post('/sales', $base + ['promo_code' => 'SEPT', 'campaign_id' => $campaign->id])->assertSessionHasErrors('promo_code');
        $this->post('/sales', $base + ['campaign_id' => $this->campaign->id, 'channel_id' => $channel->id])->assertSessionHasErrors('channel_id');
        $this->post('/marketing/spends', $this->spend(['channel_id' => $channel->id]))->assertSessionHasErrors('channel_id');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('marketing_spends', 0);
        $other = $this->member();
        $this->actingAs($other)->get('/marketing/campaigns/'.$this->campaign->id.'/edit')->assertNotFound();
        $this->post('/marketing/spends', $this->spend())->assertSessionHasErrors(['channel_id', 'campaign_id']);
        $this->post('/marketing/attributions', ['sale_id' => 999, 'campaign_id' => $this->campaign->id])->assertSessionHasErrors();
        $this->get('/marketing')->assertOk()->assertDontSee('September')->assertDontSee('Instagram');
        app(TenantContext::class)->clear();
        $a = app(MarketingAnalyticsService::class);
        $p = new AnalyticsPeriod('2026-09-28', '2026-09-28', 'Asia/Almaty');
        $this->assertSame(0, $a->summary($p)['revenue']);
        $this->assertSame(0, $a->report($p, 'campaigns')->count());
    }

    public function test_marketing_writes_are_atomic_demo_protected_and_history_immutable(): void
    {
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new RuntimeException('audit'));
        $this->post('/marketing/spends', $this->spend())->assertStatus(500);
        $this->assertDatabaseCount('marketing_spends', 0);
        $this->app->forgetInstance(AuditService::class);
        $sale = $this->sale(['campaign_id' => $this->campaign->id]);
        $this->post('/marketing/spends', $this->spend())->assertRedirect();
        $this->period();
        foreach ([SaleAttribution::firstOrFail(), MarketingSpend::firstOrFail()] as $record) {
            try {
                $record->update(['created_by' => $this->owner->id + 1]);
                $this->fail('Update allowed');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('immutable', $e->getMessage());
            }
        }
        app(TenantContext::class)->clear();
        $demo = Company::factory()->create(['is_demo' => true]);
        $this->actingAs($this->member('owner', $demo))->get('/marketing')->assertOk();
        $this->post('/marketing/channels', ['name' => 'Demo', 'status' => 'active'])->assertForbidden();
        $this->post('/marketing/channels/defaults')->assertForbidden();
        $this->post('/marketing/spends', $this->spend())->assertForbidden();
        $this->post('/marketing/spends/import')->assertForbidden();
    }

    public function test_csv_is_exact_idempotent_validated_and_all_or_nothing(): void
    {
        $header = "spent_on,channel_id,campaign_id,amount,note\n";
        $row = "2026-09-28,{$this->channel->id},{$this->campaign->id},1234.56,CSV sample\n";
        for ($i = 0; $i < 2; $i++) {
            $this->post('/marketing/spends/import', ['file' => UploadedFile::fake()->createWithContent('spend.csv', $header.$row)])->assertSessionDoesntHaveErrors()->assertRedirect();
        }
        $this->assertDatabaseCount('marketing_spends', 1);
        $this->assertDatabaseHas('marketing_spends', ['amount' => 123456]);
        $this->post('/marketing/spends/import', ['file' => UploadedFile::fake()->createWithContent('bad.csv', $header.$row."2026-09-28,999,,10,bad\n")])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('marketing_spends', 1);
        $this->post('/marketing/spends/import', ['file' => UploadedFile::fake()->createWithContent('bad.csv', "wrong\n")])->assertSessionHasErrors('file');
        $this->getJson('/marketing?store='.$this->location->store_id)->assertUnprocessable();
    }

    public function test_explicit_legacy_confirmation_does_not_rewrite_money_and_cannot_be_repeated(): void
    {
        $sale = $this->sale();
        // Simulates a sale made before the attribution migration; production history is never deleted.
        DB::table('sale_attributions')->where('sale_id', $sale->id)->delete();
        $before = DB::table('sales')->where('id', $sale->id)->first();
        $this->post('/marketing/attributions', ['sale_id' => $sale->id, 'campaign_id' => $this->campaign->id])->assertSessionDoesntHaveErrors();
        $this->post('/marketing/attributions', ['sale_id' => $sale->id, 'campaign_id' => $this->campaign->id])->assertSessionHasErrors('sale_id');
        $this->assertEquals($before, DB::table('sales')->where('id', $sale->id)->first());
        $this->assertDatabaseHas('sale_attributions', ['sale_id' => $sale->id, 'method' => 'confirmed_history']);
    }

    public function test_first_and_last_utm_touch_do_not_automatically_attribute_repeat_sales(): void
    {
        $this->sale(['utm_source' => 'instagram', 'utm_medium' => 'paid', 'utm_campaign' => 'september', 'utm_content' => 'first']);
        $this->travelTo(CarbonImmutable::parse('2026-09-28 13:00:00', 'UTC'));
        $this->sale(['utm_source' => 'instagram', 'utm_medium' => 'paid', 'utm_campaign' => 'september', 'utm_content' => 'last']);
        $unknown = $this->sale();
        $this->assertDatabaseHas('sale_attributions', ['sale_id' => $unknown->id, 'method' => 'unknown']);
        $this->period();
        $this->assertSame('first', MarketingTouch::orderBy('touched_at')->firstOrFail()->utm_content);
        $this->assertSame('last', MarketingTouch::orderByDesc('touched_at')->firstOrFail()->utm_content);
        app(TenantContext::class)->clear();
        $this->get('/customers/'.$this->customer->id)->assertSee('first')->assertSee('last');
        $this->post('/sales', ['campaign_id' => ['bad']])->assertSessionHasErrors('campaign_id');
        $this->get('/pos')->assertOk();
    }

    public function test_campaign_date_limits_zero_spend_and_channel_only_cost_are_explicit(): void
    {
        $this->post('/marketing/campaigns', ['channel_id' => $this->channel->id, 'name' => 'Invalid dates', 'start_date' => '2026-10-01', 'end_date' => '2026-09-01', 'status' => 'active'])->assertSessionHasErrors('end_date');
        $this->period();
        $this->campaign->update(['end_date' => '2026-09-27']);
        app(TenantContext::class)->clear();
        $this->sale(['promo_code' => 'SEPT']);
        $r = app(MarketingAnalyticsService::class)->summary($this->period());
        $this->assertSame(0, $r['revenue']);
        $this->assertSame(600001, $r['unattributed_revenue']);
        $this->assertNull(AnalyticsNumbers::ratio($r['revenue'], $r['spend'], 100));
        app(TenantContext::class)->clear();
        $this->post('/marketing/spends', $this->spend(['campaign_id' => null, 'amount' => '100.01']))->assertSessionDoesntHaveErrors();
        $r = app(MarketingAnalyticsService::class)->summary($this->period());
        $this->assertSame(10001, $r['spend']);
        $this->assertSame(-10001, $r['marketing_profit']);
        $a = app(MarketingAnalyticsService::class);
        $this->assertSame(10001, (int) $a->report($this->period(), 'channels')->first()->spend);
        $this->assertSame(0, (int) $a->report($this->period(), 'campaigns')->first()->spend);
    }
}
