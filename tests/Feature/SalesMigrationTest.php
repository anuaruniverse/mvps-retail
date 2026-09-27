<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesMigrationTest extends TestCase
{
    public function test_upgrade_preserves_existing_quantities_and_reconstructs_transfer_cost(): void
    {
        $original = DB::getDefaultConnection();
        config(['database.connections.sales_upgrade' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::setDefaultConnection('sales_upgrade');
        Schema::clearResolvedInstance('db.schema');
        try {
            $files = glob(database_path('migrations/*.php'));
            sort($files);
            foreach ($files as $file) {
                if (basename($file) < '2026_09_28_000006_create_sales.php') {
                    (require $file)->up();
                }
            }
            DB::table('companies')->insert(['id' => 1, 'name' => 'Upgrade test']);
            DB::table('warehouses')->insert(['id' => 1, 'company_id' => 1, 'name' => 'Warehouse']);
            DB::table('stores')->insert(['id' => 1, 'company_id' => 1, 'name' => 'Store']);
            DB::table('inventory_locations')->insert([['id' => 1, 'company_id' => 1, 'name' => 'Warehouse', 'kind' => 'warehouse', 'warehouse_id' => 1, 'store_id' => null], ['id' => 2, 'company_id' => 1, 'name' => 'Store', 'kind' => 'store', 'warehouse_id' => null, 'store_id' => 1]]);
            DB::table('products')->insert(['id' => 1, 'company_id' => 1, 'name' => 'Polo', 'slug' => 'polo', 'sku_base' => 'POLO']);
            DB::table('product_variants')->insert(['id' => 1, 'company_id' => 1, 'product_id' => 1, 'sku' => 'POLO-L', 'size' => 'L', 'color' => 'Black', 'purchase_price' => 999999, 'selling_price' => 300001]);
            $operations = [['receipt', 1, 3, 100001], ['receipt', 1, 2, 200000], ['transfer_out', 1, -4, null], ['transfer_in', 2, 4, null], ['write_off', 2, -1, null], ['adjustment', 2, 1, null]];
            foreach ($operations as $i => [$type,$location,$quantity,$unit]) {
                $docId = $type === 'transfer_in' ? 3 : $i + 1;
                if ($type !== 'transfer_in') {
                    DB::table('inventory_documents')->insert(['id' => $docId, 'company_id' => 1, 'source_location_id' => $location, 'type' => str_starts_with($type, 'transfer') ? 'transfer' : $type, 'status' => 'posted', 'document_date' => '2026-09-28']);
                    DB::table('inventory_document_items')->insert(['id' => $docId, 'company_id' => 1, 'inventory_document_id' => $docId, 'product_variant_id' => 1, 'quantity' => abs($quantity), 'unit_cost' => $unit]);
                }
                DB::table('inventory_movements')->insert(['id' => $i + 1, 'company_id' => 1, 'inventory_location_id' => $location, 'product_variant_id' => 1, 'inventory_document_item_id' => $docId, 'type' => $type, 'quantity' => $quantity, 'unit_cost' => $unit, 'created_at' => '2026-09-28 00:00:00']);
            }
            $before = DB::table('inventory_movements')->orderBy('id')->pluck('quantity')->all();
            (require database_path('migrations/2026_09_28_000006_create_sales.php'))->up();
            $this->assertSame($before, DB::table('inventory_movements')->orderBy('id')->pluck('quantity')->all());
            $this->assertSame([300003, 400000, -560002, 560002, -140000, 140000], DB::table('inventory_movements')->orderBy('id')->pluck('cost_total')->all());
            $this->assertSame(1, (int) DB::table('inventory_movements')->where('inventory_location_id', 1)->sum('quantity'));
            $this->assertSame(4, (int) DB::table('inventory_movements')->where('inventory_location_id', 2)->sum('quantity'));
            $this->assertTrue(Schema::hasTable('sales'));
            $this->expectException(QueryException::class);
            DB::table('inventory_movements')->where('id', 1)->update(['inventory_document_item_id' => 999999]);
        } finally {
            DB::setDefaultConnection($original);
            DB::purge('sales_upgrade');
            Schema::clearResolvedInstance('db.schema');
        }
    }
}
