<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->unsignedSmallInteger('analytics_dead_days')->default(90);
            $t->unsignedInteger('analytics_fast_units')->default(30);
            $t->unsignedInteger('analytics_normal_units')->default(10);
        });
        Schema::table('sales', function (Blueprint $t) {
            $t->index(['company_id', 'store_id', 'sold_at'], 'sales_store_period');
            $t->index(['company_id', 'salesperson_id', 'sold_at'], 'sales_person_period');
            $t->index(['company_id', 'customer_id', 'sold_at'], 'sales_customer_period');
        });
        Schema::table('sale_returns', fn (Blueprint $t) => $t->index(['company_id', 'sale_id', 'returned_at'], 'returns_sale_period'));
        Schema::table('inventory_movements', fn (Blueprint $t) => $t->index(['company_id', 'product_variant_id', 'created_at'], 'inventory_variant_period'));
    }

    public function down(): void
    {
        Schema::table('inventory_movements', fn (Blueprint $t) => $t->dropIndex('inventory_variant_period'));
        Schema::table('sale_returns', fn (Blueprint $t) => $t->dropIndex('returns_sale_period'));
        Schema::table('sales', function (Blueprint $t) {
            $t->dropIndex('sales_store_period');
            $t->dropIndex('sales_person_period');
            $t->dropIndex('sales_customer_period');
        });
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn(['analytics_dead_days', 'analytics_fast_units', 'analytics_normal_units']));
    }
};
