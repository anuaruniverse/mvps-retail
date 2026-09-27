<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\OnlineOrder;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Support\IntegerMoney;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesService
{
    public function __construct(private InventoryLockService $locks, private InventoryValuationService $valuation, private AuditService $audit) {}

    public function complete(array $data, ?OnlineOrder $onlineOrder = null): Sale
    {
        return DB::transaction(function () use ($data, $onlineOrder) {
            // All stock readers run after the location lock, including in MySQL repeatable-read.
            $this->locks->lock([(int) $data['inventory_location_id']]);
            $existing = Sale::where('request_key', $data['request_key'])->lockForUpdate()->first();
            if ($existing) {
                if ($onlineOrder && $onlineOrder->sale_id !== $existing->id) {
                    throw ValidationException::withMessages(['order' => 'Ключ продажи занят. Заказ сохранён в резерве.']);
                }

                return $existing;
            }
            $location = InventoryLocation::with('store')->findOrFail($data['inventory_location_id']);
            if ($location->kind !== 'store' || $location->store?->status !== 'active') {
                throw ValidationException::withMessages(['inventory_location_id' => 'Продажу можно оформить только в активном магазине.']);
            }
            $person = User::where('company_id', Auth::user()->company_id)->find($data['salesperson_id']);
            if (! $person || ! $person->hasPermission('manage_sales')) {
                throw ValidationException::withMessages(['salesperson_id' => 'Выберите сотрудника с правом продаж.']);
            }
            $customer = empty($data['customer_id']) ? null : Customer::where('status', 'active')->lockForUpdate()->find($data['customer_id']);
            if (! empty($data['customer_id']) && ! $customer) {
                throw ValidationException::withMessages(['customer_id' => 'Покупатель недоступен.']);
            }
            $attribution = $onlineOrder?->attribution ?? app(MarketingAttributionService::class)->resolve($data);
            $rows = [];
            $subtotals = [];
            $variants = ProductVariant::with('product')->whereIn('id', array_column($data['items'], 'product_variant_id'))->get()->keyBy('id');
            foreach ($data['items'] as $i => $input) {
                $v = $variants->get($input['product_variant_id']);
                if (! $v || $v->status !== 'active' || $v->product?->status !== 'active') {
                    throw ValidationException::withMessages(['items.'.$i.'.product_variant_id' => 'Товар недоступен.']);
                }
                $orderItem = $onlineOrder?->items->firstWhere('product_variant_id', $v->id);
                $unitPrice = $orderItem?->unit_price ?? $v->selling_price;
                if ((int) $input['expected_unit_price'] !== $unitPrice) {
                    throw ValidationException::withMessages(['items.'.$i.'.expected_unit_price' => 'Цена товара изменилась. Проверьте обновлённую корзину и оформите продажу снова.']);
                }
                $quantity = (int) $input['quantity'];
                $subtotal = IntegerMoney::multiply($unitPrice, $quantity);
                $cost = $this->valuation->outgoingCost($location->id, $v->id, $quantity);
                $subtotals[] = $subtotal;
                $rows[] = ['product_variant_id' => $v->id, 'product_name' => $orderItem?->product_name ?? $v->product->name, 'sku' => $orderItem?->sku ?? $v->sku, 'size' => $orderItem?->size ?? $v->size, 'color' => $orderItem?->color ?? $v->color, 'quantity' => $quantity, 'unit_price' => $unitPrice, 'cost_basis' => intdiv($cost, $quantity), 'cogs' => $cost, 'total' => $subtotal];
            }
            $subtotal = array_reduce($subtotals, fn ($sum, $value) => IntegerMoney::add($sum, $value), 0);
            $discount = Money::minor($data['discount'] ?? '0');
            if ($discount > $subtotal) {
                throw ValidationException::withMessages(['discount' => 'Скидка не может превышать сумму товаров.']);
            }
            $discounts = IntegerMoney::discounts($subtotals, $discount);
            $cogs = array_reduce($rows, fn ($sum, $row) => IntegerMoney::add($sum, $row['cogs']), 0);
            $sale = Sale::create(['request_key' => $data['request_key'], 'store_id' => $location->store_id, 'inventory_location_id' => $location->id, 'salesperson_id' => $person->id, 'created_by' => Auth::id(), 'customer_id' => $customer?->id, 'subtotal' => $subtotal, 'discount' => $discount, 'total' => $subtotal - $discount, 'cogs' => $cogs, 'gross_profit' => $subtotal - $discount - $cogs, 'payment_method' => $data['payment_method'], 'marketing_source' => $data['marketing_source'] ?? null, 'campaign_label' => $data['campaign_label'] ?? null, 'promo_code' => $data['promo_code'] ?? null, 'campaign_id' => $attribution['campaign_id'], 'source_id' => $attribution['channel_id'], 'status' => 'completed', 'sold_at' => now()]);
            foreach ($rows as $i => $row) {
                $row['discount'] = $discounts[$i];
                $row['total'] -= $row['discount'];
                $row['gross_profit'] = $row['total'] - $row['cogs'];
                $item = $sale->items()->create($row);
                InventoryMovement::create(['inventory_location_id' => $location->id, 'product_variant_id' => $item->product_variant_id, 'sale_item_id' => $item->id, 'type' => 'sale', 'quantity' => -$item->quantity, 'reserved_quantity' => 0, 'cost_total' => -$item->cogs, 'created_at' => now()]);
            }
            app(MarketingAttributionService::class)->record($sale, $attribution);
            if ($customer) {
                $source = $attribution['channel_name'] ?? $sale->marketing_source;
                $campaign = $attribution['campaign_name'] ?? $sale->campaign_label;
                $customer->update(['first_source' => $customer->first_source ?? $source, 'last_source' => $source ?? $customer->last_source, 'first_campaign' => $customer->first_campaign ?? $campaign, 'last_campaign' => $campaign ?? $customer->last_campaign]);
            }
            $this->audit->record('sale_completed', $sale, [], ['total' => $sale->total, 'cogs' => $sale->cogs, 'location_id' => $location->id]);

            return $sale;
        }, 3);
    }

    public function returnItems(Sale $sale, array $data): SaleReturn
    {
        return DB::transaction(function () use ($sale, $data) {
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $this->locks->lock([$sale->inventory_location_id]);
            $existing = SaleReturn::where('request_key', $data['request_key'])->lockForUpdate()->first();
            if ($existing) {
                if ($existing->sale_id !== $sale->id) {
                    throw ValidationException::withMessages(['request_key' => 'Этот запрос относится к другой продаже.']);
                }

                return $existing;
            }
            $items = $sale->items()->with('returnItems')->get()->keyBy('id');
            $rows = [];
            foreach ($data['items'] as $i => $input) {
                $item = $items->get($input['sale_item_id']);
                if (! $item) {
                    throw ValidationException::withMessages(['items.'.$i.'.sale_item_id' => 'Позиция не принадлежит продаже.']);
                }
                $quantity = (int) $input['quantity'];
                if ($quantity === 0) {
                    continue;
                }
                $returned = (int) $item->returnItems->sum('quantity');
                if ($quantity < 1 || $returned + $quantity > $item->quantity) {
                    throw ValidationException::withMessages(['items.'.$i.'.quantity' => 'Количество превышает оставшееся для возврата.']);
                }
                // Cumulative allocation guarantees a full refund equals the original discounted line,
                // including rounding, regardless of how partial returns were split.
                $amount = IntegerMoney::portion($item->total, $returned + $quantity, $item->quantity) - (int) $item->returnItems->sum('amount');
                $cost = IntegerMoney::portion($item->cogs, $returned + $quantity, $item->quantity) - (int) $item->returnItems->sum('cogs');
                $rows[] = ['sale_item_id' => $item->id, 'quantity' => $quantity, 'amount' => $amount, 'cogs' => $cost, 'gross_profit' => $amount - $cost, 'variant_id' => $item->product_variant_id];
            }
            if (! $rows) {
                throw ValidationException::withMessages(['items' => 'Укажите хотя бы один товар для возврата.']);
            }
            $amount = array_reduce($rows, fn ($sum, $row) => IntegerMoney::add($sum, $row['amount']), 0);
            $cost = array_reduce($rows, fn ($sum, $row) => IntegerMoney::add($sum, $row['cogs']), 0);
            $return = SaleReturn::create(['sale_id' => $sale->id, 'created_by' => Auth::id(), 'request_key' => $data['request_key'], 'reason' => $data['reason'], 'note' => $data['note'] ?? null, 'amount' => $amount, 'cogs' => $cost, 'gross_profit' => $amount - $cost, 'status' => 'completed', 'returned_at' => now()]);
            foreach ($rows as $row) {
                $variant = $row['variant_id'];
                unset($row['variant_id']);
                $item = $return->items()->create($row);
                InventoryMovement::create(['inventory_location_id' => $sale->inventory_location_id, 'product_variant_id' => $variant, 'sale_return_item_id' => $item->id, 'type' => 'return', 'quantity' => $item->quantity, 'reserved_quantity' => 0, 'cost_total' => $item->cogs, 'created_at' => now()]);
            }
            $this->audit->record('sale_return_completed', $return, [], ['sale_id' => $sale->id, 'amount' => $amount, 'cogs' => $cost]);

            return $return;
        }, 3);
    }
}
