<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\InventoryDocument;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\AuditService;
use App\Services\InventoryLocationService;
use App\Services\InventoryQueryService;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class InventoryTest extends FoundationTestCase
{
    private $owner;

    private InventoryLocation $source;

    private InventoryLocation $destination;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->member();
        app(TenantContext::class)->set($this->owner->company_id);
        $service = app(InventoryLocationService::class);
        $this->source = $service->save(['kind' => 'warehouse', 'name' => 'Центральный склад', 'status' => 'active']);
        $this->destination = $service->save(['kind' => 'store', 'name' => 'MEGA Silk Way', 'status' => 'active']);
        $product = Product::create(['name' => 'Essential Polo', 'slug' => 'polo', 'sku_base' => 'POLO', 'status' => 'active']);
        $this->variant = $product->variants()->create(['sku' => 'POLO-XL', 'barcode' => '00000123', 'size' => 'XL', 'color' => 'Black', 'purchase_price' => 100000, 'selling_price' => 300000, 'status' => 'active', 'reorder_point' => 5]);
        app(TenantContext::class)->clear();
        $this->actingAs($this->owner);
    }

    private function draft(string $type, int $quantity, array $extra = []): InventoryDocument
    {
        $data = ['type' => $type, 'source_location_id' => $this->source->id, 'document_date' => '2026-09-28', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => $quantity, 'purchase_price' => '1000,01']]];
        $this->post('/inventory/documents', array_replace($data, $extra))->assertRedirect();

        return InventoryDocument::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function confirm(InventoryDocument $document): void
    {
        $this->post('/inventory/documents/'.$document->id.'/post')->assertRedirect()->assertSessionDoesntHaveErrors();
    }

    private function balance(InventoryLocation $location): array
    {
        app(TenantContext::class)->set($this->owner->company_id);
        try {
            return app(InventoryQueryService::class)->balance($location->id, $this->variant->id);
        } finally {
            app(TenantContext::class)->clear();
        }
    }

    private function receipt(int $quantity): void
    {
        $this->confirm($this->draft('receipt', $quantity));
    }

    public function test_receipt_only_changes_stock_after_confirmation_and_retries_are_idempotent(): void
    {
        $doc = $this->draft('receipt', 10);
        $this->assertSame(0, $this->balance($this->source)['available']);
        $this->confirm($doc);
        $this->confirm($doc);
        $this->assertSame(['on_hand' => 10, 'reserved' => 0, 'available' => 10], $this->balance($this->source));
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'receipt', 'quantity' => 10, 'unit_cost' => 100001]);
        $this->assertDatabaseHas('inventory_documents', ['id' => $doc->id, 'status' => 'posted', 'posted_by' => $this->owner->id]);
        $this->get('/inventory')->assertOk()->assertSee('POLO-XL');
        $this->get('/inventory/movements')->assertOk();
        $this->get('/inventory/documents')->assertOk();
        $this->get('/inventory/documents/'.$doc->id)->assertOk();
    }

    public function test_transfer_balances_both_locations_in_one_transaction(): void
    {
        $this->receipt(10);
        $transfer = $this->draft('transfer', 4, ['destination_location_id' => $this->destination->id]);
        $this->confirm($transfer);
        $this->confirm($transfer);
        $this->assertSame(6, $this->balance($this->source)['on_hand']);
        $this->assertSame(4, $this->balance($this->destination)['on_hand']);
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertSame(0, (int) DB::table('inventory_movements')->whereIn('type', ['transfer_in', 'transfer_out'])->sum('quantity'));
    }

    public function test_insufficient_stock_blocks_transfer_without_partial_movements(): void
    {
        $this->receipt(2);
        $doc = $this->draft('transfer', 3, ['destination_location_id' => $this->destination->id]);
        $this->post('/inventory/documents/'.$doc->id.'/post')->assertSessionHasErrors('document');
        $this->assertSame(2, $this->balance($this->source)['available']);
        $this->assertSame(0, $this->balance($this->destination)['available']);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventory_documents', ['id' => $doc->id, 'status' => 'draft']);
    }

    public function test_count_uses_expected_snapshot_and_zero_difference_does_not_add_movements(): void
    {
        $this->receipt(10);
        $doc = $this->draft('count', 7);
        $this->assertDatabaseHas('inventory_document_items', ['inventory_document_id' => $doc->id, 'expected_quantity' => 10, 'quantity' => 7]);
        $this->confirm($doc);
        $this->assertSame(7, $this->balance($this->source)['on_hand']);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'adjustment', 'quantity' => -3]);
        $same = $this->draft('count', 7);
        $this->confirm($same);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_count_refuses_stale_snapshot_even_when_net_quantity_is_unchanged(): void
    {
        $this->receipt(10);
        $count = $this->draft('count', 7);
        $this->confirm($this->draft('adjustment', 1));
        $this->confirm($this->draft('adjustment', -1));
        $this->post('/inventory/documents/'.$count->id.'/post')->assertSessionHasErrors('document');
        $this->assertSame(10, $this->balance($this->source)['on_hand']);
    }

    public function test_adjustments_and_writeoffs_never_produce_negative_stock(): void
    {
        $this->receipt(10);
        $this->confirm($this->draft('adjustment', 2));
        $this->confirm($this->draft('write_off', 3, ['reason' => 'damaged']));
        $this->assertSame(9, $this->balance($this->source)['on_hand']);
        $doc = $this->draft('adjustment', -10);
        $this->post('/inventory/documents/'.$doc->id.'/post')->assertSessionHasErrors('document');
        $this->assertSame(9, $this->balance($this->source)['on_hand']);
    }

    public function test_cancelled_draft_is_idempotent_and_cannot_be_confirmed(): void
    {
        $doc = $this->draft('receipt', 10);
        $url = '/inventory/documents/'.$doc->id;
        $this->post($url.'/cancel')->assertRedirect();
        $this->post($url.'/cancel')->assertRedirect();
        $this->post($url.'/post')->assertSessionHasErrors('document');
        $this->assertDatabaseCount('inventory_movements', 0);
        $posted = $this->draft('receipt', 2);
        $this->confirm($posted);
        $this->post('/inventory/documents/'.$posted->id.'/cancel')->assertSessionHasErrors('document');
        $this->assertSame(2, $this->balance($this->source)['on_hand']);
    }

    public function test_warehouse_role_can_use_inventory_and_salesperson_cannot(): void
    {
        $warehouse = $this->member('warehouse');
        $this->actingAs($warehouse)->get('/inventory')->assertOk();
        $this->get('/inventory/documents/create')->assertOk();
        $this->actingAs($this->member('salesperson'))->get('/inventory')->assertForbidden();
        $this->post('/inventory/documents', [])->assertForbidden();
    }

    public function test_cross_company_documents_locations_variants_and_manager_are_blocked(): void
    {
        $other = $this->member();
        $foreign = $this->member();
        $this->actingAs($other)->get('/inventory/locations/'.$this->source->id.'/edit')->assertNotFound();
        $this->post('/inventory/documents', ['type' => 'receipt', 'source_location_id' => $this->source->id, 'document_date' => '2026-09-28', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 1, 'purchase_price' => '1']]])->assertSessionHasErrors(['source_location_id', 'items.0.product_variant_id']);
        $this->post('/inventory/locations', ['kind' => 'store', 'name' => 'Other', 'status' => 'active', 'manager_id' => $foreign->id])->assertSessionHasErrors('manager_id');
        $this->get('/inventory?location='.$this->source->id)->assertSessionHasErrors('location');
        $this->actingAs($this->owner);
        $doc = $this->draft('receipt', 1);
        $this->actingAs($other)->get('/inventory/documents/'.$doc->id)->assertNotFound();
        $this->post('/inventory/documents/'.$doc->id.'/post')->assertNotFound();
        $this->post('/inventory/documents/'.$doc->id.'/cancel')->assertNotFound();
        $this->getJson('/inventory/lookup?q=00000123&type=receipt')->assertOk()->assertJson(['variant' => null]);
    }

    public function test_posting_rolls_back_all_movements_and_status_if_audit_fails(): void
    {
        $doc = $this->draft('receipt', 10);
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('Simulated failure'));
        $this->post('/inventory/documents/'.$doc->id.'/post')->assertStatus(500);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('inventory_documents', ['id' => $doc->id, 'status' => 'draft']);
    }

    public function test_multi_item_transfer_rolls_back_first_line_if_second_has_no_stock(): void
    {
        $this->receipt(10);
        app(TenantContext::class)->set($this->owner->company_id);
        $second = $this->variant->product->variants()->create(['sku' => 'POLO-L', 'size' => 'L', 'color' => 'Black', 'purchase_price' => 100000, 'selling_price' => 300000]);
        app(TenantContext::class)->clear();
        $doc = $this->draft('transfer', 1, ['destination_location_id' => $this->destination->id, 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 1], ['product_variant_id' => $second->id, 'quantity' => 1]]]);
        $this->post('/inventory/documents/'.$doc->id.'/post')->assertSessionHasErrors('document');
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertSame(10, $this->balance($this->source)['on_hand']);
    }

    public function test_input_validation_duplicate_lines_zero_negative_and_same_location(): void
    {
        $data = ['type' => 'transfer', 'source_location_id' => $this->source->id, 'destination_location_id' => $this->source->id, 'document_date' => 'bad', 'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 0], ['product_variant_id' => $this->variant->id, 'quantity' => -1]]];
        $this->post('/inventory/documents', $data)->assertSessionHasErrors(['destination_location_id', 'document_date', 'items.0.quantity', 'items.0.product_variant_id']);
        $this->post('/inventory/documents', array_replace($data, ['type' => 'write_off', 'document_date' => '2026-09-28']))->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('inventory_documents', 0);
    }

    public function test_inactive_location_and_archived_receipt_variant_are_blocked_at_post(): void
    {
        $doc = $this->draft('receipt', 1);
        app(TenantContext::class)->set($this->owner->company_id);
        $this->source->update(['status' => 'inactive']);
        app(TenantContext::class)->clear();
        $this->post('/inventory/documents/'.$doc->id.'/post')->assertSessionHasErrors('source_location_id');
        app(TenantContext::class)->set($this->owner->company_id);
        $this->source->update(['status' => 'active']);
        $this->variant->update(['status' => 'archived']);
        app(TenantContext::class)->clear();
        $this->post('/inventory/documents/'.$doc->id.'/post')->assertSessionHasErrors('document');
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_location_forms_defaults_scan_and_low_stock_include_zero_balance(): void
    {
        $this->get('/inventory/locations')->assertOk();
        $this->get('/inventory/locations/create')->assertOk();
        $this->get('/inventory/locations/'.$this->source->id.'/edit')->assertOk();
        $this->put('/inventory/locations/'.$this->source->id, ['kind' => 'warehouse', 'name' => 'Новый склад', 'status' => 'active', 'address' => 'Astana'])->assertRedirect();
        $this->assertDatabaseHas('warehouses', ['id' => $this->source->warehouse_id, 'name' => 'Новый склад']);
        $this->getJson('/inventory/lookup?q=00000123&type=receipt')->assertJsonPath('variant.id', $this->variant->id)->assertJsonPath('variant.purchase_price', '1000.00');
        $this->get('/inventory?low=1')->assertOk()->assertSee('POLO-XL');
        $this->receipt(6);
        $this->get('/inventory?low=1')->assertOk()->assertDontSee('POLO-XL');
        foreach (['receipt', 'transfer', 'count', 'adjustment', 'write_off'] as $type) {
            $this->get('/inventory/documents/create?type='.$type)->assertOk();
        }
    }

    public function test_movements_cannot_be_edited_or_deleted_through_models(): void
    {
        $this->receipt(1);
        app(TenantContext::class)->set($this->owner->company_id);
        $movement = InventoryMovement::firstOrFail();
        try {
            $movement->update(['quantity' => 99]);
            $this->fail('Ledger should be immutable');
        } catch (LogicException $error) {
            $this->assertStringContainsString('immutable', $error->getMessage());
        }
        try {
            $movement->delete();
            $this->fail('Ledger should be immutable');
        } catch (LogicException $error) {
            $this->assertStringContainsString('immutable', $error->getMessage());
        }
        app(TenantContext::class)->clear();
        $this->assertSame(1, $this->balance($this->source)['on_hand']);
    }

    public function test_demo_cannot_mutate_inventory(): void
    {
        $company = Company::factory()->create(['is_demo' => true]);
        $user = $this->member('owner', $company);
        $this->actingAs($user)->get('/inventory')->assertOk();
        $this->post('/inventory/locations', ['kind' => 'store', 'name' => 'Attempt', 'status' => 'active'])->assertForbidden();
        $this->post('/inventory/documents', [])->assertForbidden();
    }

    public function test_finalized_document_and_item_history_cannot_be_rewritten(): void
    {
        $doc = $this->draft('receipt', 3);
        $this->confirm($doc);
        app(TenantContext::class)->set($this->owner->company_id);
        try {
            $doc = InventoryDocument::findOrFail($doc->id);
            $item = $doc->items()->firstOrFail();
            foreach ([fn () => $doc->update(['status' => 'draft']), fn () => $doc->delete(), fn () => $item->update(['quantity' => 99]), fn () => $item->delete()] as $mutation) {
                try {
                    $mutation();
                    $this->fail('Inventory history must not be rewritten');
                } catch (LogicException $error) {
                    $this->assertNotEmpty($error->getMessage());
                }
            }
        } finally {
            app(TenantContext::class)->clear();
        }
        $this->assertDatabaseHas('inventory_documents', ['id' => $doc->id, 'status' => 'posted']);
        $this->assertDatabaseHas('inventory_document_items', ['id' => $item->id, 'quantity' => 3]);
        $this->assertSame(3, $this->balance($this->source)['on_hand']);
    }

    public function test_database_rejects_foreign_tenant_document_actor_even_without_validation(): void
    {
        $doc = $this->draft('receipt', 1);
        $other = $this->member();
        $this->expectException(QueryException::class);
        DB::table('inventory_documents')->where('id', $doc->id)->update(['posted_by' => $other->id]);
    }
}
