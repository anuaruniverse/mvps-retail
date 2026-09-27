<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefronts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->unique()->constrained()->restrictOnDelete();
            $t->string('slug', 80)->unique();
            $t->string('title', 120);
            $t->text('description')->nullable();
            $t->unsignedBigInteger('inventory_location_id');
            $t->foreign(['inventory_location_id', 'company_id'])->references(['id', 'company_id'])->on('inventory_locations')->restrictOnDelete();
            $t->boolean('enabled')->default(false);
            $t->boolean('pickup_enabled')->default(true);
            $t->boolean('delivery_enabled')->default(true);
            $t->unsignedSmallInteger('reservation_hours')->default(24);
            $t->string('contact_phone', 30)->nullable();
            $t->string('pickup_instructions', 500)->nullable();
            $t->timestamps();
            $t->unique(['id', 'company_id']);
        });
        Schema::create('online_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('storefront_id');
            $t->unsignedBigInteger('inventory_location_id');
            $t->unsignedBigInteger('sale_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            foreach (['storefront_id' => 'storefronts', 'inventory_location_id' => 'inventory_locations', 'sale_id' => 'sales', 'customer_id' => 'customers'] as $field => $table) {
                $t->foreign([$field, 'company_id'])->references(['id', 'company_id'])->on($table)->restrictOnDelete();
            }
            $t->uuid('request_key');
            $t->string('session_hash', 64);
            $t->string('public_token', 64)->unique();
            $t->string('status', 20)->default('reserved');
            $t->timestamp('expires_at');
            $t->timestamp('closed_at')->nullable();
            $t->string('customer_name', 120);
            $t->string('phone', 30);
            $t->string('email')->nullable();
            $t->string('delivery_type', 20);
            $t->string('address', 500)->nullable();
            $t->string('note', 500)->nullable();
            $t->string('payment_method', 20);
            $t->unsignedBigInteger('total');
            $t->json('attribution');
            $t->json('first_touch')->nullable();
            $t->json('last_touch')->nullable();
            $t->string('promo_code', 80)->nullable();
            $t->timestamps();
            $t->unique(['id', 'company_id']);
            $t->unique(['company_id', 'request_key']);
            $t->unique(['company_id', 'sale_id']);
            $t->index(['company_id', 'status', 'expires_at']);
        });
        Schema::create('online_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('online_order_id');
            $t->unsignedBigInteger('product_variant_id');
            foreach (['online_order_id' => 'online_orders', 'product_variant_id' => 'product_variants'] as $field => $table) {
                $t->foreign([$field, 'company_id'])->references(['id', 'company_id'])->on($table)->restrictOnDelete();
            }
            $t->string('product_name');
            $t->string('sku', 120);
            $t->string('size', 50);
            $t->string('color', 80);
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_price');
            $t->unsignedBigInteger('total');
            $t->unique(['id', 'company_id']);
            $t->unique(['online_order_id', 'product_variant_id']);
        });
        Schema::table('inventory_movements', function (Blueprint $t) {
            $t->unsignedBigInteger('online_order_item_id')->nullable();
            $t->foreign(['online_order_item_id', 'company_id'], 'movement_order_item_fk')->references(['id', 'company_id'])->on('online_order_items')->restrictOnDelete();
            $t->unique(['online_order_item_id', 'type'], 'order_reservation_once');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Order history must be retained. Restore a verified backup instead.');
    }
};
