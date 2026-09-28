<?php

namespace Tests\Feature;

use App\DataTransfer\ExportBuilder;
use App\DataTransfer\ImportEngine;
use App\DataTransfer\TabularFile;
use App\DataTransfer\TransferSchema;
use App\Models\Customer;
use App\Models\DataImport;
use App\Models\InventoryMovement;
use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Models\Product;
use App\Models\Sale;
use App\Services\AuditService;
use App\Services\BusinessAnalyticsService;
use App\Services\InventoryLocationService;
use App\Services\SalesService;
use App\Support\AnalyticsPeriod;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DataTransferTest extends FoundationTestCase
{
    private $owner;

    private $company;

    private $location;

    private $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-09-28 10:00:00', 'UTC'));
        $this->owner = $this->member();
        app(TenantContext::class)->set($this->owner->company_id);
        $this->company = $this->owner->company;
        $this->actingAs($this->owner);
        $this->location = app(InventoryLocationService::class)->save(['kind' => 'store', 'name' => 'Import Store', 'status' => 'active']);
        $p = Product::create(['name' => 'Test shirt', 'sku_base' => 'SHIRT', 'slug' => 'test-shirt', 'status' => 'active']);
        $this->variant = $p->variants()->create(['sku' => 'SHIRT-M', 'size' => 'M', 'color' => 'Black', 'selling_price' => 100000, 'purchase_price' => 40000, 'status' => 'active']);
    }

    private function tenant(): void
    {
        app(TenantContext::class)->set($this->owner->company_id);
    }

    private function batch(string $kind, array $rows): DataImport
    {
        $this->tenant();
        $headers = array_keys($rows[0]);

        return DataImport::create(['kind' => $kind, 'created_by' => $this->owner->id, 'filename' => 'test.csv', 'expires_at' => now()->addDay(), 'payload' => ['headers' => $headers, 'rows' => array_map(fn ($r, $i) => ['line' => $i + 2, 'cells' => array_map(fn ($v) => (string) ($v ?? ''), array_values($r))], $rows, array_keys($rows)), 'skipped' => 0], 'mapping' => array_flip($headers)]);
    }

    private function validateBatch(DataImport $batch)
    {
        return $this->post(route('transfer.validate', $batch), ['mapping' => $batch->mapping])->assertRedirect(route('transfer.show', $batch));
    }

    private function import(string $kind, array $rows): DataImport
    {
        $batch = $this->batch($kind, $rows);
        $this->validateBatch($batch)->assertSessionDoesntHaveErrors();
        $this->tenant();
        $batch->refresh();
        $this->assertSame('validated', $batch->status, json_encode($batch->result));
        $this->post(route('transfer.confirm', $batch), ['confirm' => 1])->assertRedirect(route('transfer.show', $batch))->assertSessionDoesntHaveErrors();
        $this->tenant();

        return $batch->fresh();
    }

    private function productRow(array $extra = []): array
    {
        return array_replace(['sku_base' => 'NEW', 'name' => 'New shirt', 'sku' => 'NEW-M', 'size' => 'M', 'color' => 'Green', 'purchase_price' => '5000.25', 'selling_price' => '10000', 'barcode' => '00000123'], $extra);
    }

    private function saleRow(array $extra = []): array
    {
        return array_replace(['external_id' => 'legacy-1', 'sold_at' => '2026-09-15 12:00:00', 'location_id' => $this->location->id, 'salesperson_id' => $this->owner->id, 'customer_id' => '', 'sku' => 'SHIRT-M', 'quantity' => 3, 'unit_price' => '1000.01', 'unit_cost' => '400.01', 'discount' => '0.02', 'payment_method' => 'cash', 'campaign_id' => ''], $extra);
    }

    public function test_upload_mapping_preview_has_no_business_side_effects_and_payload_is_encrypted(): void
    {
        $file = UploadedFile::fake()->createWithContent('customers.csv', "Client number;Full name;Email\nsource-01;Anna;anna@example.test\n");
        $this->post('/data-transfer/imports', ['kind' => 'customers', 'file' => $file])->assertRedirect();
        $this->tenant();
        $batch = DataImport::firstOrFail();
        $this->assertStringNotContainsString('anna@example.test', DB::table('data_imports')->value('payload'));
        $this->get(route('transfer.show', $batch))->assertOk()->assertSee('Anna');
        $this->post(route('transfer.validate', $batch), ['mapping' => ['external_id' => 0, 'name' => 1, 'email' => 2]])->assertSessionDoesntHaveErrors();
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('import_records', 0);
        $this->get(route('transfer.show', $batch))->assertOk()->assertSee('Подтвердите импорт');
        $this->post(route('transfer.confirm', $batch), ['confirm' => 1])->assertSessionDoesntHaveErrors();
        $this->tenant();
        $this->assertNull($batch->fresh()->payload);
        $this->assertDatabaseHas('customers', ['company_id' => $this->company->id, 'email' => 'anna@example.test']);
        $this->post(route('transfer.confirm', $batch), ['confirm' => 1])->assertSessionDoesntHaveErrors();
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_product_import_adds_variants_and_duplicate_files_do_not_overwrite_prices(): void
    {
        $rows = [$this->productRow(), $this->productRow(['sku' => 'NEW-L', 'size' => 'L', 'barcode' => '00000124'])];
        $batch = $this->import('products', $rows);
        $this->assertSame(2, $batch->result['imported']);
        $this->assertDatabaseHas('product_variants', ['sku' => 'NEW-M', 'barcode' => '00000123', 'purchase_price' => 500025]);
        $second = $this->import('products', array_reverse($rows));
        $this->assertSame(0, $second->result['imported']);
        $this->assertSame(2, $second->result['duplicated']);
        $changed = $this->batch('products', [$this->productRow(['selling_price' => '1'])]);
        $this->validateBatch($changed);
        $this->tenant();
        $this->assertSame(1, $changed->fresh()->result['invalid']);
        $this->assertDatabaseHas('product_variants', ['sku' => 'NEW-M', 'selling_price' => 1000000]);
    }

    public function test_invalid_rows_block_entire_file_and_mapping_cannot_forge_tenant(): void
    {
        $batch = $this->batch('products', [$this->productRow(), $this->productRow(['sku' => 'BAD', 'size' => 'L', 'selling_price' => '-20', 'barcode' => '999'])]);
        $this->validateBatch($batch);
        $this->tenant();
        $this->assertSame(1, $batch->fresh()->result['invalid']);
        $this->post(route('transfer.confirm', $batch), ['confirm' => 1])->assertSessionHasErrors('import');
        $this->assertDatabaseMissing('products', ['sku_base' => 'NEW']);
        $this->post(route('transfer.validate', $batch), ['mapping' => ['company_id' => 0]])->assertSessionHasErrors('import');
        $this->post(route('transfer.validate', $batch), ['mapping' => ['sku' => 999]])->assertSessionHasErrors('import');
    }

    public function test_inventory_is_posted_once_and_existing_history_rejects_new_opening_balance(): void
    {
        $row = ['external_id' => 'opening-1', 'location_id' => $this->location->id, 'sku' => 'SHIRT-M', 'quantity' => 5, 'unit_cost' => '123.45'];
        $batch = $this->import('inventory', [$row]);
        $this->assertSame(1, $batch->result['imported']);
        $this->assertDatabaseHas('inventory_movements', ['quantity' => 5, 'cost_total' => 61725, 'type' => 'receipt']);
        $this->assertDatabaseHas('inventory_documents', ['status' => 'posted']);
        $again = $this->import('inventory', [$row]);
        $this->assertSame(1, $again->result['duplicated']);
        $this->assertDatabaseCount('inventory_movements', 1);
        $bad = $this->batch('inventory', [array_replace($row, ['external_id' => 'opening-2'])]);
        $this->validateBatch($bad);
        $this->tenant();
        $this->assertSame(1, $bad->fresh()->result['invalid']);
    }

    public function test_confirmation_revalidates_stale_stock_and_rolls_back_all_rows(): void
    {
        $this->import('products', [$this->productRow()]);
        $rows = [['external_id' => 'a', 'location_id' => $this->location->id, 'sku' => 'NEW-M', 'quantity' => 5, 'unit_cost' => '10'], ['external_id' => 'b', 'location_id' => $this->location->id, 'sku' => 'SHIRT-M', 'quantity' => 5, 'unit_cost' => '20']];
        $batch = $this->batch('inventory', $rows);
        $this->validateBatch($batch);
        $this->tenant();
        InventoryMovement::create(['inventory_location_id' => $this->location->id, 'product_variant_id' => $this->variant->id, 'type' => 'receipt', 'quantity' => 1, 'reserved_quantity' => 0, 'cost_total' => 40000, 'created_at' => now()]);
        $this->post(route('transfer.confirm', $batch), ['confirm' => 1])->assertSessionHasErrors('import');
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseMissing('import_records', ['kind' => 'inventory']);
    }

    public function test_historical_sales_keep_date_cost_discounts_and_do_not_decrement_stock(): void
    {
        $customer = Customer::create(['name' => 'History customer', 'status' => 'active']);
        $batch = $this->import('sales', [$this->saleRow(['customer_id' => $customer->id])]);
        $sale = Sale::firstOrFail();
        $this->assertTrue($sale->is_historical_import);
        $this->assertSame('2026-09-15 07:00:00', $sale->sold_at->format('Y-m-d H:i:s'));
        $this->assertSame(300001, (int) $sale->total);
        $this->assertSame(120003, (int) $sale->cogs);
        $this->assertSame(179998, (int) $sale->gross_profit);
        $this->assertDatabaseCount('inventory_movements', 0);
        $summary = app(BusinessAnalyticsService::class)->summary(new AnalyticsPeriod('2026-09-15', '2026-09-15', 'Asia/Almaty'));
        $this->assertSame(300001, $summary['revenue']);
        $again = $this->import('sales', [$this->saleRow(['customer_id' => $customer->id])]);
        $this->assertSame(1, $again->result['duplicated']);
        $this->assertDatabaseCount('sales', 1);
        app(SalesService::class)->returnItems($sale, ['request_key' => (string) Str::uuid(), 'reason' => 'other', 'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 3]]]);
        $this->assertDatabaseHas('inventory_movements', ['quantity' => 3, 'cost_total' => 120003, 'type' => 'return']);
    }

    public function test_sale_lines_group_into_one_check_and_conflicting_headers_fail(): void
    {
        $this->import('products', [$this->productRow()]);
        $rows = [$this->saleRow(), $this->saleRow(['sku' => 'NEW-M', 'quantity' => 1])];
        $this->import('sales', $rows);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_items', 2);
        $bad = $this->batch('sales', [$this->saleRow(['external_id' => 'bad']), $this->saleRow(['external_id' => 'bad', 'sku' => 'NEW-M', 'payment_method' => 'card'])]);
        $this->validateBatch($bad);
        $this->tenant();
        $this->assertSame(2, $bad->fresh()->result['invalid']);
    }

    public function test_customers_duplicate_contacts_are_not_overwritten_and_spends_are_idempotent(): void
    {
        Customer::create(['name' => 'Original', 'email' => 'same@example.test', 'status' => 'active']);
        $batch = $this->import('customers', [['external_id' => 'c-1', 'name' => 'Renamed', 'email' => 'same@example.test']]);
        $this->assertSame(1, $batch->result['duplicated']);
        $this->assertDatabaseHas('customers', ['name' => 'Original']);
        $channel = MarketingChannel::create(['name' => 'Ads', 'status' => 'active']);
        $campaign = MarketingCampaign::create(['name' => 'September', 'channel_id' => $channel->id, 'start_date' => '2026-09-01', 'status' => 'active']);
        $row = ['external_id' => 'cost-1', 'spent_on' => '2026-09-15', 'channel_id' => $channel->id, 'campaign_id' => $campaign->id, 'amount' => '1200.25', 'note' => 'From old system'];
        $this->import('marketing_spend', [$row]);
        $this->import('marketing_spend', [$row]);
        $this->assertDatabaseCount('marketing_spends', 1);
        $this->assertDatabaseHas('marketing_spends', ['amount' => 120025]);
    }

    public function test_tenant_permissions_and_demo_protection_cover_all_actions(): void
    {
        $batch = $this->batch('customers', [['external_id' => 'private', 'name' => 'Private name']]);
        $other = $this->member();
        $this->actingAs($other)->get(route('transfer.show', $batch))->assertNotFound();
        $this->post(route('transfer.validate', $batch), ['mapping' => $batch->mapping])->assertNotFound();
        $this->post(route('transfer.confirm', $batch), ['confirm' => 1])->assertNotFound();
        $seller = $this->member('salesperson');
        $this->actingAs($seller)->get('/data-transfer/export?kind=profit&format=csv')->assertForbidden();
        $this->get('/data-transfer/templates/products.xlsx')->assertForbidden();
        $this->post('/data-transfer/imports', ['kind' => 'products', 'file' => UploadedFile::fake()->createWithContent('a.csv', "sku\nA\n")])->assertForbidden();
        $this->tenant();
        $this->company->forceFill(['is_demo' => true])->save();
        $this->actingAs($this->owner)->get('/data-transfer')->assertOk();
        $this->post('/data-transfer/imports')->assertForbidden();
        $this->post(route('transfer.confirm', $batch), ['confirm' => 1])->assertForbidden();
        $this->get('/data-transfer/export?kind=products&format=csv')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_foreign_ids_and_future_sales_are_invalid(): void
    {
        $other = $this->member();
        $bad = $this->batch('sales', [$this->saleRow(['salesperson_id' => $other->id]), $this->saleRow(['external_id' => 'future', 'sold_at' => '2030-01-01 00:00:00'])]);
        $this->validateBatch($bad);
        $this->tenant();
        $this->assertSame(2, $bad->fresh()->result['invalid']);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_expired_preview_is_blocked_and_pruned_without_losing_import_history(): void
    {
        $batch = $this->batch('customers', [['external_id' => 'x', 'name' => 'Private']]);
        $this->validateBatch($batch);
        $this->tenant();
        $batch->update(['expires_at' => now()->subMinute()]);
        $this->post(route('transfer.confirm', $batch), ['confirm' => 1])->assertSessionHasErrors('import');
        $this->artisan('retail:prune-imports')->assertSuccessful();
        $this->tenant();
        $this->assertNull($batch->fresh()->payload);
        $this->assertSame('expired', $batch->fresh()->status);
        $this->get(route('transfer.show', $batch))->assertOk()->assertDontSee('Private');
    }

    public function test_all_exports_and_templates_are_downloadable_and_tenant_scoped(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $other = $this->member();
        app(TenantContext::class)->set($other->company_id);
        Customer::create(['name' => 'FOREIGN SECRET', 'status' => 'active']);
        foreach (array_keys(ExportBuilder::TYPES) as $kind) {
            $response = $this->get('/data-transfer/export?kind='.$kind.'&format=csv');
            $response->assertOk();
            $content = file_get_contents($response->baseResponse->getFile()->getPathname());
            $this->assertStringNotContainsString('FOREIGN SECRET', $content);
            unlink($response->baseResponse->getFile()->getPathname());
        }
        foreach (array_keys(TransferSchema::TYPES) as $kind) {
            $response = $this->get('/data-transfer/templates/'.$kind.'.xlsx')->assertOk();
            $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx)->load($response->baseResponse->getFile()->getPathname());
            $this->assertSame(array_keys(TransferSchema::FIELDS[$kind]), $book->getActiveSheet()->toArray()[0]);
            $book->disconnectWorksheets();
            unlink($response->baseResponse->getFile()->getPathname());
        }
    }

    public function test_csv_and_xlsx_are_formula_safe_and_keep_leading_zeroes(): void
    {
        $files = app(TabularFile::class);
        $path = tempnam(sys_get_temp_dir(), 'sheet-');
        try {
            $files->write($path, 'csv', ['name'], [['=HYPERLINK("https://example.test")'], [' +SUM(1,2)']]);
            $this->assertStringContainsString("'=HYPERLINK", file_get_contents($path));
            $this->assertStringContainsString("' +SUM", file_get_contents($path));
            $files->write($path, 'xlsx', ['sku', 'name', 'amount'], [['000123', '=1+1', '12.34']]);
            $file = new UploadedFile($path, 'sheet.xlsx', null, null, true);
            $parsed = $files->read($file);
            $this->assertSame(['000123', '=1+1', '12.34'], $parsed['rows'][0]['cells']);
            $check = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx)->load($path);
            $this->assertSame('n', $check->getActiveSheet()->getCell('C2')->getDataType());
            $this->assertSame('s', $check->getActiveSheet()->getCell('A2')->getDataType());
            $check->disconnectWorksheets();
            $book = new Spreadsheet;
            $book->getActiveSheet()->setCellValue('A1', 'name')->setCellValue('A2', '=1+1');
            (new Xlsx($book))->save($path);
            $book->disconnectWorksheets();
            $this->expectException(ValidationException::class);
            $files->read($file);
        } finally {
            @unlink($path);
        }
    }

    public function test_partial_failure_during_commit_rolls_back_previous_rows_and_audit(): void
    {
        $batch = $this->batch('customers', [['external_id' => 'one', 'name' => 'First'], ['external_id' => 'two', 'name' => 'Second']]);
        $this->validateBatch($batch);
        $this->tenant();
        $audit = \Mockery::mock(AuditService::class);
        $audit->shouldReceive('record')->once()->andThrow(new \RuntimeException('Simulated failure'));
        $this->app->instance(AuditService::class, $audit);
        try {
            app(ImportEngine::class)->confirm($batch->fresh());
            $this->fail('Failure not raised');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated failure', $e->getMessage());
        }
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('import_records', 0);
        $this->assertSame('validated', $batch->fresh()->status);
        $this->assertNotNull($batch->fresh()->payload);
    }

    public function test_file_limits_duplicate_headers_and_external_workbook_links_are_rejected(): void
    {
        foreach (["name,name\na,b\n", "name\n".str_repeat("a\n", 1001), "name\n".str_repeat('x', 2001)] as $csv) {
            try {
                app(TabularFile::class)->read(UploadedFile::fake()->createWithContent('bad.csv', $csv));
                $this->fail('Invalid file accepted');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'external-');
        try {
            $zip = new \ZipArchive;
            $zip->open($path, \ZipArchive::OVERWRITE);
            $zip->addFromString('_rels/.rels', '<Relationships><Relationship TargetMode="External" Target="file:///private"/></Relationships>');
            $zip->close();
            $this->expectException(ValidationException::class);
            app(TabularFile::class)->read(new UploadedFile($path, 'bad.xlsx', null, null, true));
        } finally {
            @unlink($path);
        }
    }

    public function test_new_workbook_upload_round_trips_the_same_preview_workflow(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-');
        try {
            app(TabularFile::class)->write($path, 'xlsx', ['external_id', 'name', 'phone'], [['excel-01', 'Excel customer', '+77001234567']]);
            $this->post('/data-transfer/imports', ['kind' => 'customers', 'file' => new UploadedFile($path, 'customers.xlsx', null, null, true)])->assertRedirect();
            $this->tenant();
            $batch = DataImport::latest('id')->firstOrFail();
            $this->validateBatch($batch)->assertSessionDoesntHaveErrors();
            $this->post(route('transfer.confirm', $batch), ['confirm' => 1])->assertSessionDoesntHaveErrors();
            $this->assertDatabaseHas('customers', ['name' => 'Excel customer', 'phone' => '+77001234567']);
        } finally {
            @unlink($path);
        }
    }

    public function test_historical_attribution_uses_sale_chronology_not_file_order(): void
    {
        $customer = Customer::create(['name' => 'Chronology', 'status' => 'active']);
        $channel = MarketingChannel::create(['name' => 'Ads', 'status' => 'active']);
        $first = MarketingCampaign::create(['name' => 'First campaign', 'channel_id' => $channel->id, 'start_date' => '2026-09-01', 'status' => 'active']);
        $last = MarketingCampaign::create(['name' => 'Last campaign', 'channel_id' => $channel->id, 'start_date' => '2026-09-01', 'status' => 'active']);
        $this->import('sales', [
            $this->saleRow(['external_id' => 'later', 'customer_id' => $customer->id, 'campaign_id' => $last->id, 'sold_at' => '2026-09-20 12:00:00']),
            $this->saleRow(['external_id' => 'earlier', 'customer_id' => $customer->id, 'campaign_id' => $first->id, 'sold_at' => '2026-09-10 12:00:00']),
        ]);
        $this->assertSame('First campaign', $customer->fresh()->first_campaign);
        $this->assertSame('Last campaign', $customer->fresh()->last_campaign);
        $this->assertDatabaseCount('sale_attributions',2);
    }
}
