<?php

namespace Tests\Feature;

use App\Contracts\SaleExport;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InventoryDocument;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\AuditService;
use App\Services\CustomerMetricsService;
use App\Services\InventoryLocationService;
use App\Services\InventoryQueryService;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SalesTest extends FoundationTestCase
{
    private $owner;

    private InventoryLocation $store;

    private InventoryLocation $warehouse;

    private ProductVariant $variant;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->member();
        app(TenantContext::class)->set($this->owner->company_id);
        $this->store = app(InventoryLocationService::class)->save(['kind' => 'store', 'name' => 'MEGA', 'status' => 'active']);
        $this->warehouse = app(InventoryLocationService::class)->save(['kind' => 'warehouse', 'name' => 'Warehouse', 'status' => 'active']);
        $p = Product::create(['name' => 'Polo', 'slug' => 'polo', 'sku_base' => 'POLO', 'status' => 'active']);
        $this->variant = $p->variants()->create(['sku' => 'POLO-L', 'barcode' => '000123', 'size' => 'L', 'color' => 'Black', 'selling_price' => 300001, 'purchase_price' => 999999, 'status' => 'active']);
        $this->customer = Customer::create(['name' => 'Тестовый покупатель', 'phone' => '+70000000000', 'status' => 'active']);
        app(TenantContext::class)->clear();
        $this->actingAs($this->owner);
    }

    private function receipt(int $quantity = 10, string $cost = '1000.01', ?InventoryLocation $location = null): void
    {
        $this->post('/inventory/documents', ['type' => 'receipt', 'source_location_id' => ($location ?? $this->store)->id, 'document_date' => '2026-09-28', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => $quantity, 'purchase_price' => $cost]]])->assertRedirect()->assertSessionDoesntHaveErrors();
        $doc = InventoryDocument::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->post('/inventory/documents/'.$doc->id.'/post')->assertRedirect()->assertSessionDoesntHaveErrors();
    }

    private function data(int $quantity = 2, array $extra = []): array
    {
        return array_replace(['request_key' => Str::uuid()->toString(), 'inventory_location_id' => $this->store->id, 'salesperson_id' => $this->owner->id, 'customer_id' => $this->customer->id, 'discount' => '0.01', 'payment_method' => 'kaspi', 'marketing_source' => 'Instagram', 'campaign_label' => 'Manual campaign', 'promo_code' => 'POLO', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => $quantity, 'expected_unit_price' => $this->variant->selling_price]]], $extra);
    }

    private function sell(int $quantity = 2, array $extra = []): Sale
    {
        $this->post('/sales', $this->data($quantity, $extra))->assertRedirect()->assertSessionDoesntHaveErrors();

        return Sale::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function balance(?InventoryLocation $location = null): array
    {
        app(TenantContext::class)->set($this->owner->company_id);
        try {
            return app(InventoryQueryService::class)->balance(($location ?? $this->store)->id, $this->variant->id);
        } finally {
            app(TenantContext::class)->clear();
        }
    }

    private function returnData(Sale $sale, int $quantity = 1, array $extra = []): array
    {
        $item = DB::table('sale_items')->where('sale_id', $sale->id)->first();

        return array_replace(['request_key' => Str::uuid()->toString(), 'reason' => 'wrong_size', 'items' => [['sale_item_id' => $item->id, 'quantity' => $quantity]]], $extra);
    }

    public function test_sale_totals_cost_profit_stock_snapshots_and_retry(): void
    {
        $this->receipt();
        $data = $this->data();
        $this->post('/sales', $data)->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->post('/sales', $data)->assertRedirect()->assertSessionDoesntHaveErrors();
        $sale = Sale::withoutGlobalScopes()->firstOrFail();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'subtotal' => 600002, 'discount' => 1, 'total' => 600001, 'cogs' => 200002, 'gross_profit' => 399999, 'created_by' => $this->owner->id]);
        $this->assertDatabaseHas('sale_items', ['sale_id' => $sale->id, 'quantity' => 2, 'unit_price' => 300001, 'discount' => 1, 'cogs' => 200002, 'total' => 600001, 'gross_profit' => 399999]);
        $this->assertSame(8, $this->balance()['available']);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'sale', 'quantity' => -2, 'cost_total' => -200002]);
        $this->get('/sales')->assertOk();
        $this->get('/sales/'.$sale->id)->assertOk()->assertSee('Polo');
        $this->get('/inventory/movements')->assertOk()->assertSee('Продажа');
        app(TenantContext::class)->set($this->owner->company_id);
        $this->variant->update(['selling_price' => 1, 'purchase_price' => 1]);
        $this->variant->product->update(['name' => 'Renamed']);
        $payload = app(SaleExport::class)->payload(Sale::findOrFail($sale->id));
        app(TenantContext::class)->clear();
        $this->assertFalse($payload['fiscal']);
        $this->assertSame(600001, $payload['total']);
        $this->assertSame(300001, $payload['items'][0]['unit_price']);
        $this->get('/sales/'.$sale->id)->assertSee('Polo')->assertDontSee('Renamed');
    }

    public function test_weighted_cost_uses_receipts_and_transfer_carries_exact_value(): void
    {
        $this->receipt(3, '1000.01', $this->warehouse);
        $this->receipt(2, '2000.00', $this->warehouse);
        $this->post('/inventory/documents', ['type' => 'transfer', 'source_location_id' => $this->warehouse->id, 'destination_location_id' => $this->store->id, 'document_date' => '2026-09-28', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 5]]])->assertRedirect();
        $doc = InventoryDocument::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->post('/inventory/documents/'.$doc->id.'/post')->assertSessionDoesntHaveErrors();
        $sale = $this->sell(5);
        $this->assertSame(700003, $sale->cogs);
        $this->assertSame(0, $this->balance()['on_hand']);
        $this->assertSame(0, (int) DB::table('inventory_movements')->sum('cost_total'));
        $this->assertSame(0, $this->balance($this->warehouse)['on_hand']);
    }

    public function test_partial_returns_refund_original_discounted_amount_and_cost_exactly(): void
    {
        $this->receipt(3, '1000.01');
        $sale = $this->sell(3, ['discount' => '0.02']);
        $first = $this->returnData($sale);
        $this->post('/sales/'.$sale->id.'/returns', $first)->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->post('/sales/'.$sale->id.'/returns', $first)->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->assertDatabaseCount('sale_returns', 1);
        $this->assertSame(1, $this->balance()['on_hand']);
        app(TenantContext::class)->set($this->owner->company_id);
        $this->variant->update(['purchase_price' => 1, 'selling_price' => 1, 'status' => 'archived']);
        app(TenantContext::class)->clear();
        foreach ([1, 1] as $quantity) {
            $this->post('/sales/'.$sale->id.'/returns', $this->returnData($sale, $quantity))->assertRedirect()->assertSessionDoesntHaveErrors();
        }
        $this->assertSame($sale->total, (int) DB::table('sale_returns')->sum('amount'));
        $this->assertSame($sale->cogs, (int) DB::table('sale_returns')->sum('cogs'));
        $this->assertSame($sale->gross_profit, (int) DB::table('sale_returns')->sum('gross_profit'));
        $this->assertSame(3, $this->balance()['on_hand']);
        $this->post('/sales/'.$sale->id.'/returns', $this->returnData($sale))->assertSessionHasErrors('items.0.quantity');
        $this->get('/sales/'.$sale->id.'/returns/create')->assertOk();
        $this->get('/sales/'.$sale->id)->assertOk()->assertSee('Возвраты');
        $this->get('/inventory/movements')->assertOk()->assertSee('Возврат');
    }

    public function test_no_stock_over_discount_changed_price_or_archived_product_cannot_sell(): void
    {
        $this->post('/sales', $this->data())->assertSessionHasErrors('document');
        $this->receipt(1);
        $this->post('/sales', $this->data(2))->assertSessionHasErrors('document');
        $this->post('/sales', $this->data(1, ['discount' => '4000']))->assertSessionHasErrors('discount');
        $data = $this->data(1);
        $data['items'][0]['expected_unit_price'] = 1;
        $this->post('/sales', $data)->assertSessionHasErrors('items.0.expected_unit_price');
        app(TenantContext::class)->set($this->owner->company_id);
        $this->variant->update(['status' => 'archived']);
        app(TenantContext::class)->clear();
        $this->post('/sales', $this->data(1))->assertSessionHasErrors('items.0.product_variant_id');
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(1, $this->balance()['on_hand']);
    }

    public function test_failed_audit_rolls_back_sale_stock_customer_and_return(): void
    {
        $this->receipt();
        $data = $this->data();
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('audit'));
        $this->post('/sales', $data)->assertStatus(500);
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(10, $this->balance()['on_hand']);
        $this->assertDatabaseHas('customers', ['id' => $this->customer->id, 'first_source' => null]);
        $this->app->forgetInstance(AuditService::class);
        $sale = $this->sell();
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('audit'));
        $this->post('/sales/'.$sale->id.'/returns', $this->returnData($sale))->assertStatus(500);
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertSame(8, $this->balance()['on_hand']);
    }

    public function test_cross_tenant_ids_urls_scanner_customers_and_returns_are_blocked(): void
    {
        $this->receipt();
        $sale = $this->sell();
        $other = $this->member();
        $this->actingAs($other);
        $this->get('/sales/'.$sale->id)->assertNotFound();
        $this->get('/sales/'.$sale->id.'/returns/create')->assertNotFound();
        $this->post('/sales/'.$sale->id.'/returns', $this->returnData($sale))->assertNotFound();
        $this->get('/customers/'.$this->customer->id)->assertNotFound();
        $this->getJson('/pos/lookup?location='.$this->store->id.'&q=000123&exact=1')->assertUnprocessable();
        $this->getJson('/pos/customers?q=Тестовый')->assertJson(['customers' => []]);
        $this->post('/sales', $this->data())->assertSessionHasErrors(['inventory_location_id', 'salesperson_id', 'customer_id', 'items.0.product_variant_id']);
        $this->actingAs($this->owner);
        $another = $this->sell(1);
        $wrong = $this->returnData($another);
        $this->post('/sales/'.$sale->id.'/returns', $wrong)->assertSessionHasErrors('items.0.sale_item_id');
    }

    public function test_permissions_demo_and_exact_scanner_work_without_catalog_access(): void
    {
        $this->receipt();
        $seller = $this->member('salesperson', Company::find($this->owner->company_id) ?? Company::withoutGlobalScopes()->findOrFail($this->owner->company_id));
        $this->actingAs($seller)->get('/pos')->assertOk();
        $this->get('/products')->assertForbidden();
        $this->getJson('/pos/lookup?location='.$this->store->id.'&q=000123&exact=1')->assertOk()->assertJsonPath('variants.0.id', $this->variant->id)->assertJsonPath('variants.0.available', 10);
        $this->getJson('/pos/lookup?location='.$this->store->id.'&q=123&exact=1')->assertJson(['variants' => []]);
        $this->sell(1, ['salesperson_id' => $seller->id]);
        $this->actingAs($this->member('warehouse'))->get('/pos')->assertForbidden();
        $demo = Company::factory()->create(['is_demo' => true]);
        $this->actingAs($this->member('owner', $demo));
        $this->get('/pos')->assertOk();
        $this->post('/sales', $this->data())->assertForbidden();
        $this->post('/customers', ['name' => 'Demo', 'status' => 'active'])->assertForbidden();
    }

    public function test_customer_crud_net_metrics_and_manual_sources(): void
    {
        $this->post('/customers', ['name' => 'Новый клиент', 'email' => 'customer@example.test', 'status' => 'active', 'birthday' => '2000-01-01'])->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->post('/customers', ['name' => 'Duplicate', 'email' => 'customer@example.test', 'status' => 'active'])->assertSessionHasErrors('email');
        $this->get('/customers')->assertOk()->assertSee('Новый клиент');
        $this->get('/customers/create')->assertOk();
        $this->get('/customers/'.$this->customer->id.'/edit')->assertOk();
        $this->receipt();
        $sale = $this->sell(2);
        $this->sell(1, ['marketing_source' => null, 'campaign_label' => null]);
        $this->post('/sales/'.$sale->id.'/returns', $this->returnData($sale))->assertSessionDoesntHaveErrors();
        app(TenantContext::class)->set($this->owner->company_id);
        $metrics = app(CustomerMetricsService::class)->metrics($this->customer->fresh());
        $this->assertSame(2, $metrics['purchases']);
        $this->assertSame(600001, $metrics['revenue']);
        $this->assertSame(399999, $metrics['profit']);
        $this->assertSame('Instagram', $this->customer->fresh()->first_source);
        $this->assertSame('Instagram', $this->customer->fresh()->last_source);
        app(TenantContext::class)->clear();
        $this->get('/customers/'.$this->customer->id)->assertOk()->assertSee('Повторный');
        $this->patch('/customers/'.$this->customer->id, ['name' => 'Archived', 'status' => 'archived'])->assertRedirect();
        $this->post('/sales', $this->data(1))->assertSessionHasErrors('customer_id');
        $this->assertDatabaseCount('customers', 2);
    }

    public function test_multi_line_discounts_and_full_returns_sum_to_header(): void
    {
        $this->receipt(3);
        app(TenantContext::class)->set($this->owner->company_id);
        $second = $this->variant->product->variants()->create(['sku' => 'POLO-M', 'size' => 'M', 'color' => 'Black', 'selling_price' => 100002, 'purchase_price' => 0, 'status' => 'active']);
        app(TenantContext::class)->clear();
        $this->post('/inventory/documents', ['type' => 'receipt', 'source_location_id' => $this->store->id, 'document_date' => '2026-09-28', 'items' => [['product_variant_id' => $second->id, 'quantity' => 1, 'purchase_price' => '100']]])->assertRedirect();
        $doc = InventoryDocument::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->post('/inventory/documents/'.$doc->id.'/post')->assertSessionDoesntHaveErrors();
        $data = $this->data(1, ['discount' => '0.03']);
        $data['items'][] = ['product_variant_id' => $second->id, 'quantity' => 1, 'expected_unit_price' => $second->selling_price];
        $this->post('/sales', $data)->assertRedirect()->assertSessionDoesntHaveErrors();
        $sale = Sale::withoutGlobalScopes()->firstOrFail();
        $items = DB::table('sale_items')->get();
        $this->assertSame(3, (int) $items->sum('discount'));
        $this->assertSame($sale->total, (int) $items->sum('total'));
        $this->assertSame($sale->gross_profit, (int) $items->sum('gross_profit'));
        $return = $this->returnData($sale, 1, ['items' => $items->map(fn ($i) => ['sale_item_id' => $i->id, 'quantity' => 1])->all()]);
        $this->post('/sales/'.$sale->id.'/returns', $return)->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->assertSame($sale->total, (int) DB::table('sale_returns')->sum('amount'));
    }

    public function test_invalid_inputs_and_zero_return_do_not_create_history(): void
    {
        $this->receipt();
        $data = $this->data(1);
        $data['items'][] = $data['items'][0];
        $data['discount'] = '0.001';
        $data['payment_method'] = 'bitcoin';
        $this->post('/sales', $data)->assertSessionHasErrors(['items.0.product_variant_id', 'discount', 'payment_method']);
        $this->assertDatabaseCount('sales', 0);
        $sale = $this->sell(1);
        $this->post('/sales/'.$sale->id.'/returns', $this->returnData($sale, 0))->assertSessionHasErrors('items');
        $this->post('/sales/'.$sale->id.'/returns', $this->returnData($sale, 1, ['reason' => 'unknown']))->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('sale_returns', 0);
    }

    public function test_sale_and_return_history_is_immutable_and_database_actor_is_tenant_bound(): void
    {
        $this->receipt();
        $sale = $this->sell(1);
        $this->post('/sales/'.$sale->id.'/returns', $this->returnData($sale))->assertSessionDoesntHaveErrors();
        app(TenantContext::class)->set($this->owner->company_id);
        $return = SaleReturn::firstOrFail();
        foreach ([Sale::findOrFail($sale->id), $sale->items()->firstOrFail(), $return, $return->items()->firstOrFail()] as $record) {
            foreach ([fn () => $record->update(['cogs' => $record->cogs + 1]), fn () => $record->delete()] as $mutation) {
                try {
                    $mutation();
                    $this->fail('Financial history must be retained');
                } catch (\LogicException $error) {
                    $this->assertNotEmpty($error->getMessage());
                }
            }
        }
        app(TenantContext::class)->clear();
        $other = $this->member();
        try {
            DB::table('sales')->where('id', $sale->id)->update(['created_by' => $other->id]);
            $this->fail('Foreign actor must be rejected');
        } catch (QueryException $error) {
            $this->assertNotEmpty($error->getMessage());
        }
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'created_by' => $this->owner->id, 'cogs' => $sale->cogs]);
    }

    public function test_reserved_quantity_is_not_available_to_pos(): void
    {
        $this->receipt(2);
        $item = DB::table('inventory_document_items')->first();
        app(TenantContext::class)->set($this->owner->company_id);
        InventoryMovement::create(['inventory_location_id' => $this->store->id, 'product_variant_id' => $this->variant->id, 'inventory_document_item_id' => $item->id, 'type' => 'reservation', 'quantity' => 0, 'reserved_quantity' => 1, 'cost_total' => 0, 'created_at' => now()]);
        app(TenantContext::class)->clear();
        $this->post('/sales', $this->data(2))->assertSessionHasErrors('document');
        $this->assertSame(['on_hand' => 2, 'reserved' => 1, 'available' => 1], $this->balance());
        $this->sell(1);
        $this->assertSame(0, $this->balance()['available']);
    }

    public function test_pos_refresh_retains_selected_variant_outside_search_results_with_current_stock(): void
    {
        $this->receipt(2);
        $this->getJson('/pos/lookup?location='.$this->store->id.'&q=no-match&selected[]='.$this->variant->id)->assertOk()->assertJsonPath('variants.0.id', $this->variant->id)->assertJsonPath('variants.0.available', 2);
        $this->sell(1);
        $this->getJson('/pos/lookup?location='.$this->store->id.'&q=no-match&selected[]='.$this->variant->id)->assertJsonPath('variants.0.available', 1);
    }

    public function test_invalid_array_fields_can_be_corrected_without_breaking_forms(): void
    {
        $data = $this->data(1);
        foreach (['inventory_location_id', 'customer_id', 'discount', 'promo_code', 'request_key'] as $field) {
            $data[$field] = ['invalid'];
        }
        $this->from('/pos')->post('/sales', $data)->assertSessionHasErrors();
        $this->get('/pos')->assertOk()->assertSee('Проверьте данные');
        $this->from('/customers/create')->post('/customers', ['name' => ['invalid'], 'email' => ['invalid'], 'status' => 'active'])->assertSessionHasErrors();
        $this->get('/customers/create')->assertOk();
        $this->assertDatabaseCount('sales', 0);
    }
}
