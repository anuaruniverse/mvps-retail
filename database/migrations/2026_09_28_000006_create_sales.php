<?php

use App\Support\IntegerMoney;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->string('name', 120);
            $t->string('phone', 30)->nullable();
            $t->string('email')->nullable();
            $t->date('birthday')->nullable();
            $t->string('gender', 20)->nullable();
            foreach (['first_source', 'last_source', 'first_campaign', 'last_campaign'] as $field) {
                $t->string($field, 160)->nullable();
            }
            $t->string('status', 20)->default('active');
            $t->timestamps();
            $t->unique(['id', 'company_id']);
            $t->index(['company_id', 'name']);
            $t->unique(['company_id', 'phone']);
            $t->unique(['company_id', 'email']);
        });
        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->uuid('request_key');
            $t->unsignedBigInteger('store_id');
            $t->unsignedBigInteger('inventory_location_id');
            $t->unsignedBigInteger('salesperson_id');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('customer_id')->nullable();
            foreach (['store_id' => 'stores', 'inventory_location_id' => 'inventory_locations', 'salesperson_id' => 'users', 'created_by' => 'users', 'customer_id' => 'customers'] as $field => $target) {
                $t->foreign([$field, 'company_id'])->references(['id', 'company_id'])->on($target)->restrictOnDelete();
            }
            // Marketing models arrive in Phase 5. Text is explicitly manual, not attributed campaign revenue.
            $t->unsignedBigInteger('campaign_id')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->string('marketing_source', 160)->nullable();
            $t->string('campaign_label', 160)->nullable();
            $t->string('promo_code', 80)->nullable();
            foreach (['subtotal', 'discount', 'total', 'cogs'] as $field) {
                $t->unsignedBigInteger($field);
            }
            $t->bigInteger('gross_profit');
            $t->string('payment_method', 20);
            $t->string('status', 20)->default('completed');
            $t->timestamp('sold_at');
            $t->timestamps();
            $t->unique(['id', 'company_id']);
            $t->unique(['company_id', 'request_key']);
            $t->index(['company_id', 'sold_at']);
        });
        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('sale_id');
            $t->unsignedBigInteger('product_variant_id');
            $t->foreign(['sale_id', 'company_id'])->references(['id', 'company_id'])->on('sales')->restrictOnDelete();
            $t->foreign(['product_variant_id', 'company_id'])->references(['id', 'company_id'])->on('product_variants')->restrictOnDelete();
            $t->string('product_name');
            $t->string('sku', 120);
            $t->string('size', 50);
            $t->string('color', 80);
            $t->unsignedInteger('quantity');
            foreach (['unit_price', 'discount', 'cost_basis', 'cogs', 'total'] as $field) {
                $t->unsignedBigInteger($field);
            }
            $t->bigInteger('gross_profit');
            $t->unique(['id', 'company_id']);
            $t->unique(['sale_id', 'product_variant_id']);
        });
        Schema::create('sale_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('sale_id');
            $t->unsignedBigInteger('created_by');
            $t->foreign(['sale_id', 'company_id'])->references(['id', 'company_id'])->on('sales')->restrictOnDelete();
            $t->foreign(['created_by', 'company_id'])->references(['id', 'company_id'])->on('users')->restrictOnDelete();
            $t->uuid('request_key');
            $t->string('reason', 40);
            $t->text('note')->nullable();
            $t->unsignedBigInteger('amount');
            $t->unsignedBigInteger('cogs');
            $t->bigInteger('gross_profit');
            $t->string('status', 20)->default('completed');
            $t->timestamp('returned_at');
            $t->timestamps();
            $t->unique(['id', 'company_id']);
            $t->unique(['company_id', 'request_key']);
            $t->index(['company_id', 'returned_at']);
        });
        Schema::create('sale_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('sale_return_id');
            $t->unsignedBigInteger('sale_item_id');
            $t->foreign(['sale_return_id', 'company_id'])->references(['id', 'company_id'])->on('sale_returns')->restrictOnDelete();
            $t->foreign(['sale_item_id', 'company_id'])->references(['id', 'company_id'])->on('sale_items')->restrictOnDelete();
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('amount');
            $t->unsignedBigInteger('cogs');
            $t->bigInteger('gross_profit');
            $t->unique(['id', 'company_id']);
            $t->unique(['sale_return_id', 'sale_item_id']);
        });
        Schema::table('inventory_movements', function (Blueprint $t) {
            $t->dropForeign(DB::getDriverName() === 'sqlite' ? ['inventory_document_item_id', 'company_id'] : 'inventory_movements_item_fk');
        });
        Schema::table('inventory_movements', function (Blueprint $t) {
            $t->unsignedBigInteger('inventory_document_item_id')->nullable()->change();
        });
        Schema::table('inventory_movements', function (Blueprint $t) {
            $t->foreign(['inventory_document_item_id', 'company_id'], 'inventory_movements_item_fk')->references(['id', 'company_id'])->on('inventory_document_items')->restrictOnDelete();
            $t->bigInteger('cost_total')->default(0);
            $t->unsignedBigInteger('sale_item_id')->nullable();
            $t->unsignedBigInteger('sale_return_item_id')->nullable();
            $t->foreign(['sale_item_id', 'company_id'])->references(['id', 'company_id'])->on('sale_items')->restrictOnDelete();
            $t->foreign(['sale_return_item_id', 'company_id'], 'inventory_return_item_fk')->references(['id', 'company_id'])->on('sale_return_items')->restrictOnDelete();
            $t->unique(['sale_item_id', 'type'], 'inventory_sale_once');
            $t->unique(['sale_return_item_id', 'type'], 'inventory_return_once');
        });
        // Upgrade historical Phase 2 quantities without changing them. Initial positive adjustments
        // without receipt cost use the current catalogue purchase price, documented as an estimate.
        $balances = [];
        $transfers = [];
        DB::table('inventory_movements as m')->join('product_variants as v', 'v.id', '=', 'm.product_variant_id')
            ->select('m.*', 'v.purchase_price as fallback_cost')->orderBy('m.id')->chunkById(500, function ($rows) use (&$balances, &$transfers) {
                foreach ($rows as $m) {
                    $key = $m->inventory_location_id.':'.$m->product_variant_id;
                    [$stock,$value] = $balances[$key] ?? [0, 0];
                    $quantity = (int) $m->quantity;
                    $cost = 0;
                    if ($quantity < 0) {
                        if ($stock < -$quantity) {
                            throw new RuntimeException('Historical ledger has negative inventory.');
                        }
                        $cost = -IntegerMoney::portion($value, -$quantity, $stock);
                        if ($m->type === 'transfer_out') {
                            $transfers[$m->inventory_document_item_id] = -$cost;
                        }
                    } elseif ($quantity > 0) {
                        if ($m->type === 'transfer_in') {
                            if (! array_key_exists($m->inventory_document_item_id, $transfers)) {
                                throw new RuntimeException('Missing historical transfer cost.');
                            }
                            $cost = $transfers[$m->inventory_document_item_id];
                            unset($transfers[$m->inventory_document_item_id]);
                        } else {
                            $unit = $m->unit_cost ?? ($stock ? intdiv($value, $stock) : $m->fallback_cost);
                            $cost = IntegerMoney::multiply((int) $unit, $quantity);
                        }
                    }
                    $balances[$key] = [IntegerMoney::add($stock, $quantity), IntegerMoney::add($value, $cost)];
                    DB::table('inventory_movements')->where('id', $m->id)->update(['cost_total' => $cost]);
                }
            }, 'm.id', 'id');
    }

    public function down(): void
    {
        // A sale/return ledger cannot be represented by the Phase 2 schema.
        throw new RuntimeException('Sales history must be retained. Restore a verified backup instead of rolling back this migration.');
    }
};
