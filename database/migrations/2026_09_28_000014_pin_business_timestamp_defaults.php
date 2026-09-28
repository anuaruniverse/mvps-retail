<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MariaDB with explicit_defaults_for_timestamp=OFF otherwise adds
        // ON UPDATE CURRENT_TIMESTAMP to the first non-null TIMESTAMP column.
        // An explicit default removes that implicit update without rewriting
        // existing event dates or deadlines.
        foreach ([
            'audit_logs' => 'created_at',
            'inventory_movements' => 'created_at',
            'sales' => 'sold_at',
            'sale_returns' => 'returned_at',
            'sale_attributions' => 'created_at',
            'marketing_touches' => 'touched_at',
            'online_orders' => 'expires_at',
            'data_imports' => 'expires_at',
        ] as $table => $column) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->timestamp($column)->useCurrent()->change());
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Do not restore automatic mutation of business timestamps. Use a forward migration.');
    }
};
