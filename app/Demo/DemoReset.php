<?php

namespace App\Demo;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use LogicException;

class DemoReset
{
    public function deleteManagedTenant(int $companyId): void
    {
        if (! DB::transactionLevel() || ! DB::table('demo_instances')->where('id', 1)->where('company_id', $companyId)->exists() || ! Company::withoutGlobalScopes()->whereKey($companyId)->where('is_demo', true)->exists()) {
            throw new LogicException('Reset is restricted to the registered demo inside its locked transaction.');
        }
        // Explicit tenant predicates, FK-safe order. Never disable foreign keys or truncate tables.
        foreach (['import_records', 'data_imports', 'ai_briefs', 'inventory_movements', 'online_order_items', 'online_orders', 'storefronts', 'sale_return_items', 'sale_returns', 'sale_attributions', 'marketing_touches', 'sale_items', 'sales', 'marketing_spends', 'marketing_campaigns', 'marketing_channels', 'inventory_document_items', 'inventory_documents', 'product_images', 'product_variants', 'products', 'customers', 'inventory_locations', 'stores', 'warehouses', 'brands', 'categories', 'audit_logs', 'users'] as $table) {
            DB::table($table)->where('company_id', $companyId)->delete();
        }
        DB::table('demo_instances')->where('id', 1)->update(['company_id' => null]);
        DB::table('companies')->where('id', $companyId)->where('is_demo', true)->delete();
    }
}
