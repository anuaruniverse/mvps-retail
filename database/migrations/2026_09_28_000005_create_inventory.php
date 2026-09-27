<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->unique(['id', 'company_id']));
        foreach (['stores', 'warehouses'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('company_id')->constrained()->restrictOnDelete();
                $table->string('name', 120);
                $table->string('address')->nullable();
                $table->string('status', 20)->default('active');
                if ($name === 'stores') {
                    $table->string('phone', 30)->nullable();
                    $table->unsignedBigInteger('manager_id')->nullable();
                    $table->foreign(['manager_id', 'company_id'])->references(['id', 'company_id'])->on('users')->restrictOnDelete();
                }
                $table->timestamps();
                $table->unique(['company_id', 'name']);
                $table->unique(['id', 'company_id']);
            });
        }
        Schema::create('inventory_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('kind', 20);
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('store_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->foreign(['store_id', 'company_id'])->references(['id', 'company_id'])->on('stores')->restrictOnDelete();
            $table->foreign(['warehouse_id', 'company_id'])->references(['id', 'company_id'])->on('warehouses')->restrictOnDelete();
            $table->unique(['company_id', 'store_id']);
            $table->unique(['company_id', 'warehouse_id']);
            $table->unique(['id', 'company_id']);
            $table->timestamps();
        });
        Schema::create('inventory_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('source_location_id');
            $table->unsignedBigInteger('destination_location_id')->nullable();
            foreach (['source_location_id', 'destination_location_id'] as $key) {
                $table->foreign([$key, 'company_id'])->references(['id', 'company_id'])->on('inventory_locations')->restrictOnDelete();
            }
            $table->date('document_date');
            $table->string('supplier', 160)->nullable();
            $table->string('reason', 40)->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('snapshot_movement_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            foreach (['created_by', 'posted_by'] as $key) {
                $table->foreign([$key, 'company_id'])->references(['id', 'company_id'])->on('users')->restrictOnDelete();
            }
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['id', 'company_id']);
            $table->index(['company_id', 'type', 'status', 'document_date'], 'inventory_docs_listing');
        });
        Schema::create('inventory_document_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('inventory_document_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->foreign(['inventory_document_id', 'company_id'], 'inventory_items_document_fk')->references(['id', 'company_id'])->on('inventory_documents')->restrictOnDelete();
            $table->foreign(['product_variant_id', 'company_id'])->references(['id', 'company_id'])->on('product_variants')->restrictOnDelete();
            $table->integer('quantity');
            $table->bigInteger('expected_quantity')->nullable();
            $table->unsignedBigInteger('unit_cost')->nullable();
            $table->unique(['inventory_document_id', 'product_variant_id'], 'inventory_items_variant_unique');
            $table->unique(['id', 'company_id']);
            $table->timestamps();
        });
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('inventory_location_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('inventory_document_item_id');
            $table->foreign(['inventory_location_id', 'company_id'])->references(['id', 'company_id'])->on('inventory_locations')->restrictOnDelete();
            $table->foreign(['product_variant_id', 'company_id'])->references(['id', 'company_id'])->on('product_variants')->restrictOnDelete();
            $table->foreign(['inventory_document_item_id', 'company_id'], 'inventory_movements_item_fk')->references(['id', 'company_id'])->on('inventory_document_items')->restrictOnDelete();
            $table->string('type', 30);
            $table->bigInteger('quantity');
            $table->bigInteger('reserved_quantity')->default(0);
            $table->unsignedBigInteger('unit_cost')->nullable();
            $table->timestamp('created_at');
            $table->unique(['inventory_document_item_id', 'inventory_location_id', 'type'], 'inventory_movement_once');
            $table->index(['company_id', 'inventory_location_id', 'product_variant_id'], 'inventory_balance_lookup');
            $table->index(['company_id', 'product_variant_id']);
            $table->index(['company_id', 'created_at']);
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->unsignedInteger('reorder_point')->default(0);
            $table->unsignedInteger('safety_stock')->default(0);
            $table->unsignedSmallInteger('lead_time_days')->default(7);
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn(['reorder_point', 'safety_stock', 'lead_time_days']);
        });
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventory_document_items');
        Schema::dropIfExists('inventory_documents');
        Schema::dropIfExists('inventory_locations');
        Schema::dropIfExists('stores');
        Schema::dropIfExists('warehouses');
        Schema::table('users', fn (Blueprint $table) => $table->dropUnique(['id', 'company_id']));
    }
};
