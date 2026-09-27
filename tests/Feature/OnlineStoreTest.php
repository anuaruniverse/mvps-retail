<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Storefront;
use App\Services\AuditService;
use App\Services\InventoryLocationService;
use App\Services\InventoryQueryService;
use App\Services\OnlineOrderService;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OnlineStoreTest extends FoundationTestCase
{
    private $owner;

    private $location;

    private $variant;

    private $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->member();
        $this->tenant();
        $this->location = app(InventoryLocationService::class)->save(['kind' => 'store', 'name' => 'Online fulfilment', 'status' => 'active']);
        $product = Product::create(['name' => 'Online shirt', 'slug' => 'online-shirt', 'sku_base' => 'ONLINE', 'status' => 'active']);
        $this->variant = $product->variants()->create(['sku' => 'ONLINE-L', 'size' => 'L', 'color' => 'Green', 'selling_price' => 300001, 'purchase_price' => 100001, 'status' => 'active']);
        $this->shop = Storefront::create(['slug' => 'test-shop', 'title' => 'Test boutique', 'enabled' => true, 'inventory_location_id' => $this->location->id, 'pickup_enabled' => true, 'delivery_enabled' => true, 'reservation_hours' => 24]);
        InventoryMovement::create(['inventory_location_id' => $this->location->id, 'product_variant_id' => $this->variant->id, 'type' => 'receipt', 'quantity' => 10, 'reserved_quantity' => 0, 'cost_total' => 1000010, 'created_at' => now()]);
        app(TenantContext::class)->clear();
    }

    private function tenant(): void
    {
        app(TenantContext::class)->set($this->owner->company_id);
    }

    private function data(array $extra = []): array
    {
        return array_replace(['request_key' => (string) Str::uuid(), 'customer_name' => 'Online buyer', 'phone' => '+77001234567', 'email' => 'buyer@example.test', 'delivery_type' => 'pickup', 'payment_method' => 'kaspi'], $extra);
    }

    private function place(int $qty = 2, array $extra = []): OnlineOrder
    {
        $this->tenant();

        return app(OnlineOrderService::class)->place($this->shop, [$this->variant->id => ['quantity' => $qty, 'unit_price' => $this->variant->selling_price]], $this->data($extra), hash('sha256', 'test-session'));
    }

    private function balance(): array
    {
        $this->tenant();

        return app(InventoryQueryService::class)->balance($this->location->id, $this->variant->id);
    }

    public function test_guest_checkout_uses_server_prices_and_retries_without_duplicating_reserve(): void
    {
        $this->get('/shop/test-shop')->assertOk()->assertSee('Online shirt')->assertDontSee('purchase_price');
        $this->get('/shop/test-shop/products/'.$this->variant->product_id)->assertOk();
        $this->post('/shop/test-shop/cart', ['variant_id' => $this->variant->id, 'quantity' => 2, 'unit_price' => 1])->assertRedirect('/shop/test-shop/cart');
        $this->get('/shop/test-shop/cart')->assertOk();
        $this->get('/shop/test-shop/checkout')->assertOk();
        $data = $this->data(['total' => 1, 'company_id' => 999]);
        $response = $this->post('/shop/test-shop/checkout', $data)->assertSessionDoesntHaveErrors()->assertRedirect();
        $order = OnlineOrder::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(600002, $order->total);
        $this->assertSame(['on_hand' => 10, 'reserved' => 2, 'available' => 8], $this->balance());
        $this->get($response->headers->get('Location'))->assertOk()->assertDontSee('buyer@example.test')->assertDontSee('+77001234567')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post('/shop/test-shop/checkout', $data)->assertSessionDoesntHaveErrors()->assertRedirect();
        $this->assertDatabaseCount('online_orders', 1);
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'online_order_reserved', 'user_id' => null]);
    }

    public function test_cart_revalidates_stock_price_and_deleted_items_can_be_removed(): void
    {
        $this->post('/shop/test-shop/cart', ['variant_id' => $this->variant->id, 'quantity' => -1])->assertSessionHasErrors('quantity');
        $this->post('/shop/test-shop/cart', ['variant_id' => $this->variant->id, 'quantity' => 11])->assertSessionHasErrors('cart');
        $this->post('/shop/test-shop/cart', ['variant_id' => $this->variant->id, 'quantity' => 2])->assertSessionDoesntHaveErrors();
        $this->tenant();
        $this->variant->update(['selling_price' => 400001]);
        $this->post('/shop/test-shop/checkout', $this->data())->assertSessionHasErrors('cart');
        $this->get('/shop/test-shop/cart')->assertOk()->assertSee('Наличие или цена изменились');
        $this->patch('/shop/test-shop/cart/'.$this->variant->id, ['quantity' => 2])->assertSessionDoesntHaveErrors();
        $this->post('/shop/test-shop/checkout', $this->data())->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('online_orders', ['total' => 800002]);
        $this->post('/shop/test-shop/cart', ['variant_id' => $this->variant->id, 'quantity' => 1]);
        $this->tenant();
        $this->variant->delete();
        $this->get('/shop/test-shop/cart')->assertOk()->assertSee('Товар недоступен');
        $this->patch('/shop/test-shop/cart/'.$this->variant->id, ['quantity' => 0])->assertSessionDoesntHaveErrors();
    }

    public function test_public_tenant_does_not_use_logged_in_admin_and_cart_is_separate(): void
    {
        $other = $this->member();
        app(TenantContext::class)->set($other->company_id);
        $location = app(InventoryLocationService::class)->save(['kind' => 'store', 'name' => 'Other shop', 'status' => 'active']);
        Storefront::create(['slug' => 'other-shop', 'title' => 'Other boutique', 'enabled' => true, 'inventory_location_id' => $location->id]);
        $this->actingAs($other)->get('/shop/test-shop')->assertOk()->assertSee('Online shirt');
        $this->post('/shop/test-shop/cart', ['variant_id' => $this->variant->id, 'quantity' => 1])->assertSessionDoesntHaveErrors();
        $this->get('/shop/other-shop/cart')->assertOk()->assertSee('Корзина пока пуста');
        $this->post('/shop/other-shop/cart', ['variant_id' => $this->variant->id, 'quantity' => 1])->assertNotFound();
        $this->get('/shop/other-shop/products/'.$this->variant->product_id)->assertNotFound();
        $this->post('/shop/test-shop/checkout', $this->data())->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('audit_logs', ['company_id' => $this->owner->company_id, 'action' => 'online_order_reserved', 'user_id' => null]);
        $order = OnlineOrder::withoutGlobalScopes()->firstOrFail();
        $this->get('/shop/other-shop/orders/'.$order->public_token)->assertNotFound();
        $this->get('/online-store/orders/'.$order->id)->assertNotFound();
        $this->assertNull(app(TenantContext::class)->id());
    }

    public function test_reserved_stock_blocks_pos_and_competing_orders_and_cancel_is_idempotent(): void
    {
        $order = $this->place(9);
        try {
            $this->place(2);
            $this->fail('Oversold');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cart', $e->errors());
        }
        $this->actingAs($this->owner)->post('/sales', ['request_key' => (string) Str::uuid(), 'inventory_location_id' => $this->location->id, 'salesperson_id' => $this->owner->id, 'discount' => '0', 'payment_method' => 'cash', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 2, 'expected_unit_price' => 300001]]])->assertSessionHasErrors();
        $this->post('/online-store/orders/'.$order->id.'/cancel')->assertSessionDoesntHaveErrors();
        $this->post('/online-store/orders/'.$order->id.'/cancel')->assertSessionDoesntHaveErrors();
        $this->assertSame(['on_hand' => 10, 'reserved' => 0, 'available' => 10], $this->balance());
        $this->assertSame(1000010, (int) InventoryMovement::sum('cost_total'));
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(1, InventoryMovement::where('type', 'reservation_release')->count());
    }

    public function test_fulfilment_keeps_price_and_campaign_and_does_not_overwrite_customer(): void
    {
        $this->tenant();
        $channel = MarketingChannel::create(['name' => 'Instagram', 'status' => 'active']);
        $campaign = MarketingCampaign::create(['channel_id' => $channel->id, 'name' => 'Launch', 'start_date' => now()->subDay()->toDateString(), 'status' => 'active', 'promo_code' => 'LAUNCH']);
        $customer = Customer::create(['name' => 'Existing verified name', 'phone' => '+77001234567', 'email' => 'existing@example.test', 'status' => 'active']);
        $order = $this->place(2, ['promo_code' => 'LAUNCH']);
        $this->variant->update(['selling_price' => 500001]);
        $campaign->update(['status' => 'archived']);
        $this->actingAs($this->owner)->post('/online-store/orders/'.$order->id.'/complete', ['confirm' => 1])->assertSessionDoesntHaveErrors();
        $this->post('/online-store/orders/'.$order->id.'/complete', ['confirm' => 1])->assertSessionDoesntHaveErrors();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseHas('sales', ['total' => 600002, 'cogs' => 200002, 'customer_id' => $customer->id]);
        $this->assertDatabaseHas('sale_attributions', ['campaign_id' => $campaign->id, 'method' => 'promo']);
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'name' => 'Existing verified name', 'email' => 'existing@example.test']);
        $this->assertSame(['on_hand' => 8, 'reserved' => 0, 'available' => 8], $this->balance());
        $this->tenant();
        $sale = Sale::firstOrFail();
        $this->post('/sales/'.$sale->id.'/returns', ['request_key' => (string) Str::uuid(), 'reason' => 'wrong_size', 'items' => [['sale_item_id' => $sale->items()->firstOrFail()->id, 'quantity' => 2]]])->assertSessionDoesntHaveErrors();
        $this->assertSame(10, $this->balance()['available']);
        $this->post('/online-store/orders/'.$order->id.'/cancel')->assertSessionHasErrors('order');
    }

    public function test_expired_fulfilment_commits_release_and_scheduler_works_across_tenants(): void
    {
        $order = $this->place();
        $this->travel(25)->hours();
        $this->actingAs($this->owner)->post('/online-store/orders/'.$order->id.'/complete', ['confirm' => 1])->assertSessionHasErrors('order');
        $this->assertDatabaseHas('online_orders', ['id' => $order->id, 'status' => 'expired']);
        $this->assertSame(0, $this->balance()['reserved']);
        $next = $this->place();
        $this->travel(25)->hours();
        app(TenantContext::class)->clear();
        $this->artisan('retail:expire-orders')->assertSuccessful();
        $this->assertNull(app(TenantContext::class)->id());
        $this->artisan('retail:expire-orders')->assertSuccessful();
        $this->assertDatabaseHas('online_orders', ['id' => $next->id, 'status' => 'expired']);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_failure_rolls_back_sale_customer_and_reserve_release(): void
    {
        $order = $this->place();
        $this->mock(AuditService::class, fn ($mock) => $mock->shouldReceive('record')->andThrow(new RuntimeException('audit failure')));
        $this->actingAs($this->owner);
        $this->tenant();
        try {
            app(OnlineOrderService::class)->complete($order, $this->owner->id);
            $this->fail('Expected failure');
        } catch (RuntimeException $e) {
            $this->assertSame('audit failure', $e->getMessage());
        }
        $this->assertDatabaseHas('online_orders', ['id' => $order->id, 'status' => 'reserved']);
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(2, $this->balance()['reserved']);
        $this->assertSame(0, InventoryMovement::where('type', 'reservation_release')->count());
    }

    public function test_order_token_survives_disabled_shop_and_inactive_location_can_release(): void
    {
        $order = $this->place();
        $this->shop->update(['enabled' => false]);
        $this->location->update(['status' => 'inactive']);
        $this->get('/shop/test-shop')->assertNotFound();
        $this->get('/shop/test-shop/orders/'.$order->public_token)->assertOk();
        $this->actingAs($this->owner)->post('/online-store/orders/'.$order->id.'/cancel')->assertSessionDoesntHaveErrors();
        $this->assertSame(0, $this->balance()['reserved']);
    }

    public function test_settings_permissions_and_demo_guard_and_tenant_validation(): void
    {
        $this->actingAs($this->owner);
        foreach (['/online-store', '/online-store/settings'] as $url) {
            $this->get($url)->assertOk();
        }
        $data = ['slug' => 'test-shop', 'title' => 'Updated', 'enabled' => true, 'pickup_enabled' => true, 'delivery_enabled' => false, 'inventory_location_id' => $this->location->id, 'reservation_hours' => 48];
        $this->patch('/online-store/settings', $data)->assertSessionDoesntHaveErrors();
        $this->patch('/online-store/settings', array_replace($data, ['slug' => 'new-slug']))->assertSessionHasErrors('slug');
        $this->patch('/online-store/settings', array_replace($data, ['inventory_location_id' => 9999]))->assertSessionHasErrors('inventory_location_id');
        $company = Company::withoutGlobalScopes()->findOrFail($this->owner->company_id);
        $this->actingAs($this->member('salesperson', $company))->get('/online-store')->assertForbidden();
        DB::table('companies')->where('id', $company->id)->update(['is_demo' => true]);
        $this->actingAs($this->owner->fresh())->patch('/online-store/settings', $data)->assertForbidden();
        $this->post('/shop/test-shop/checkout', $this->data())->assertForbidden();
    }

    public function test_checkout_validates_address_and_binds_idempotency_to_session(): void
    {
        $this->post('/shop/test-shop/cart', ['variant_id' => $this->variant->id, 'quantity' => 1]);
        $this->post('/shop/test-shop/checkout', $this->data(['delivery_type' => 'delivery']))->assertSessionHasErrors('address');
        $order = $this->place();
        try {
            app(OnlineOrderService::class)->place($this->shop, [], $this->data(['request_key' => $order->request_key]), hash('sha256', 'other'));
            $this->fail('Session leaked');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order', $e->errors());
        }
    }

    public function test_reservations_render_in_stock_history_for_owner_and_warehouse_role(): void
    {
        $order = $this->place();
        $this->actingAs($this->owner)->get('/inventory/movements')->assertOk()->assertSee('Онлайн-заказ #'.$order->id)->assertSee('Резерв +2');
        $company = Company::withoutGlobalScopes()->findOrFail($this->owner->company_id);
        $this->actingAs($this->member('warehouse', $company))->get('/inventory/movements')->assertOk()->assertDontSee(route('online.show', $order), false);
    }

    public function test_images_are_public_only_inside_enabled_shop_for_active_products(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('catalog/test.webp', 'test-image');
        $this->tenant();
        $image = $this->variant->product->images()->create(['disk' => 'local', 'path' => 'catalog/test.webp', 'thumbnail_path' => 'catalog/test.webp']);
        $this->get('/shop/test-shop/images/'.$image->id)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->tenant();
        $this->variant->product->update(['status' => 'archived']);
        $this->get('/shop/test-shop/images/'.$image->id)->assertNotFound();
        $this->tenant();
        $this->variant->product->update(['status' => 'active']);
        $this->shop->update(['enabled' => false]);
        $this->get('/shop/test-shop/images/'.$image->id)->assertNotFound();
    }

    public function test_first_last_touch_survive_checkout_and_fulfilment_records_utm(): void
    {
        $this->tenant();
        $channel = MarketingChannel::create(['name' => 'Google', 'status' => 'active']);
        $campaign = MarketingCampaign::create(['channel_id' => $channel->id, 'name' => 'Autumn', 'status' => 'active', 'start_date' => now()->subDay()->toDateString(), 'utm_source' => 'google', 'utm_medium' => 'paid', 'utm_campaign' => 'autumn']);
        $this->get('/shop/test-shop?utm_source=first');
        $this->get('/shop/test-shop?utm_source=google&utm_medium=paid&utm_campaign=autumn');
        $this->post('/shop/test-shop/cart', ['variant_id' => $this->variant->id, 'quantity' => 1]);
        $this->post('/shop/test-shop/checkout', $this->data())->assertSessionDoesntHaveErrors();
        $order = OnlineOrder::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('first', $order->first_touch['utm_source']);
        $this->assertSame('google', $order->last_touch['utm_source']);
        $this->assertSame($campaign->id, $order->attribution['campaign_id']);
        $this->actingAs($this->owner)->post('/online-store/orders/'.$order->id.'/complete', ['confirm' => 1])->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('marketing_touches', ['utm_campaign' => 'autumn', 'utm_source' => 'google']);
        // Replaying an old checkout must not erase a new cart revision.
        $this->post('/shop/test-shop/cart', ['variant_id' => $this->variant->id, 'quantity' => 3]);
        $this->post('/shop/test-shop/checkout', $this->data(['request_key' => $order->request_key]))->assertSessionDoesntHaveErrors();
        $this->get('/shop/test-shop/cart')->assertOk()->assertViewHas('rows', fn ($rows) => count($rows) === 1 && $rows[0]['quantity'] === 3);
    }

    public function test_snapshot_history_is_immutable_and_foreign_company_is_rejected_by_database(): void
    {
        $order = $this->place();
        try {
            $order->update(['total' => 1]);
            $this->fail('Snapshot changed');
        } catch (\LogicException $e) {
            $this->assertSame('Order snapshots are immutable.', $e->getMessage());
        }
        $order->refresh();
        try {
            $order->items->first()->update(['quantity' => 99]);
            $this->fail('Item changed');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
        app(TenantContext::class)->clear();
        $this->assertSame(0, OnlineOrder::count());
        $other = $this->member();
        try {
            DB::table('online_orders')->where('id', $order->id)->update(['company_id' => $other->company_id]);
            $this->fail('Tenant FK bypassed');
        } catch (QueryException $e) {
            $this->assertStringContainsString('FOREIGN KEY', $e->getMessage());
        }
    }
}
