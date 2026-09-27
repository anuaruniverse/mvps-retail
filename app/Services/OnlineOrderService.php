<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\OnlineOrder;
use App\Models\ProductVariant;
use App\Models\Storefront;
use App\Support\IntegerMoney;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OnlineOrderService
{
    public function __construct(private InventoryLockService $locks, private InventoryQueryService $stock, private AuditService $audit) {}

    public function place(Storefront $shop, array $cart, array $data, string $sessionHash, array $first = [], array $last = []): OnlineOrder
    {
        return DB::transaction(function () use ($shop, $cart, $data, $sessionHash, $first, $last) {
            $company = Company::whereKey($shop->company_id)->lockForUpdate()->firstOrFail();
            $shop = Storefront::whereKey($shop->id)->lockForUpdate()->firstOrFail();
            if (! $shop->enabled || $company->is_demo || $company->status !== 'active') {
                throw ValidationException::withMessages(['order' => 'Приём заказов недоступен.']);
            }
            $existing = OnlineOrder::where('request_key', $data['request_key'])->lockForUpdate()->first();
            if ($existing) {
                if ($existing->session_hash !== $sessionHash || $existing->storefront_id !== $shop->id) {
                    throw ValidationException::withMessages(['order' => 'Обновите страницу оформления заказа.']);
                }

                return $existing;
            }
            $this->locks->lock([$shop->inventory_location_id]);
            if ($shop->location->kind !== 'store' || $shop->location->store?->status !== 'active') {
                throw ValidationException::withMessages(['order' => 'Магазин выдачи недоступен.']);
            }
            if (! $cart || count($cart) > 50) {
                throw ValidationException::withMessages(['cart' => 'Добавьте от 1 до 50 вариантов в корзину.']);
            }
            if (($data['delivery_type'] === 'pickup' && ! $shop->pickup_enabled) || ($data['delivery_type'] === 'delivery' && ! $shop->delivery_enabled)) {
                throw ValidationException::withMessages(['delivery_type' => 'Этот способ получения недоступен.']);
            }
            $variants = ProductVariant::with('product')->where('status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'))->whereIn('id', array_keys($cart))->get()->keyBy('id');
            $rows = [];
            $total = 0;
            foreach ($cart as $id => $line) {
                $variant = $variants->get($id);
                $quantity = (int) $line['quantity'];
                if (! $variant || $quantity < 1 || $quantity > 100 || $this->stock->balance($shop->inventory_location_id, (int) $id)['available'] < $quantity) {
                    throw ValidationException::withMessages(['cart' => 'Товар закончился или количество изменилось. Проверьте корзину.']);
                }
                if ((int) $line['unit_price'] !== $variant->selling_price) {
                    throw ValidationException::withMessages(['cart' => 'Цена изменилась. Подтвердите новую цену в корзине.']);
                }
                $sum = IntegerMoney::multiply($variant->selling_price, $quantity);
                $total = IntegerMoney::add($total, $sum);
                $rows[] = ['product_variant_id' => $variant->id, 'product_name' => $variant->product->name, 'sku' => $variant->sku, 'size' => $variant->size, 'color' => $variant->color, 'quantity' => $quantity, 'unit_price' => $variant->selling_price, 'total' => $sum];
            }
            $source = app(MarketingAttributionService::class)->resolve(['promo_code' => $data['promo_code'] ?? null] + $last, now($company->timezone)->toDateString());
            $order = OnlineOrder::create(['storefront_id' => $shop->id, 'inventory_location_id' => $shop->inventory_location_id, 'request_key' => $data['request_key'], 'session_hash' => $sessionHash, 'public_token' => Str::random(64), 'status' => 'reserved', 'expires_at' => now()->addHours($shop->reservation_hours), 'customer_name' => $data['customer_name'], 'phone' => $data['phone'], 'email' => $data['email'] ?? null, 'delivery_type' => $data['delivery_type'], 'address' => $data['delivery_type'] === 'delivery' ? $data['address'] : null, 'note' => $data['note'] ?? null, 'payment_method' => $data['payment_method'], 'total' => $total, 'attribution' => $source, 'first_touch' => $first, 'last_touch' => $last, 'promo_code' => $data['promo_code'] ?? null]);
            foreach ($rows as $row) {
                $item = $order->items()->create($row);
                InventoryMovement::create(['inventory_location_id' => $order->inventory_location_id, 'product_variant_id' => $item->product_variant_id, 'online_order_item_id' => $item->id, 'type' => 'reservation', 'quantity' => 0, 'reserved_quantity' => $item->quantity, 'cost_total' => 0, 'created_at' => now()]);
            }
            $this->audit->record('online_order_reserved', $order, [], ['total' => $total, 'expires_at' => $order->expires_at->toIso8601String()], public: true);

            return $order;
        }, 3);
    }

    private function release(OnlineOrder $order, string $status, bool $public): void
    {
        $this->locks->lock([$order->inventory_location_id], requireActive: false);
        foreach ($order->items as $item) {
            InventoryMovement::create(['inventory_location_id' => $order->inventory_location_id, 'product_variant_id' => $item->product_variant_id, 'online_order_item_id' => $item->id, 'type' => 'reservation_release', 'quantity' => 0, 'reserved_quantity' => -$item->quantity, 'cost_total' => 0, 'created_at' => now()]);
        }
        $order->update(['status' => $status, 'closed_at' => now()]);
        $this->audit->record('online_order_'.$status, $order, ['status' => 'reserved'], ['status' => $status], public: $public);
    }

    public function cancel(OnlineOrder $order): OnlineOrder
    {
        return DB::transaction(function () use ($order) {
            $order = OnlineOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (in_array($order->status, ['cancelled', 'expired'])) {
                return $order;
            }
            if ($order->status !== 'reserved') {
                throw ValidationException::withMessages(['order' => 'Выполненный заказ отменяется через возврат продажи.']);
            }
            $this->release($order, $order->expires_at->isPast() ? 'expired' : 'cancelled', false);

            return $order;
        }, 3);
    }

    public function expire(OnlineOrder $order): bool
    {
        return DB::transaction(function () use ($order) {
            $order = OnlineOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'reserved' || $order->expires_at->isFuture()) {
                return false;
            }
            $this->release($order, 'expired', true);

            return true;
        }, 3);
    }

    public function complete(OnlineOrder $order, int $salesperson): OnlineOrder
    {
        $result = DB::transaction(function () use ($order, $salesperson) {
            Company::whereKey($order->company_id)->lockForUpdate()->firstOrFail();
            $order = OnlineOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status === 'completed') {
                return $order;
            }
            if ($order->status !== 'reserved') {
                throw ValidationException::withMessages(['order' => 'Резерв заказа уже закрыт.']);
            }
            if (! $order->expires_at->isFuture()) {
                $this->release($order, 'expired', false);

                return null;
            }
            $this->locks->lock([$order->inventory_location_id]);
            $customer = Customer::where('phone', $order->phone)->lockForUpdate()->first();
            if ($customer && $customer->status !== 'active') {
                throw ValidationException::withMessages(['order' => 'Покупатель в архиве. Восстановите его в разделе клиентов или отмените заказ.']);
            }
            if (! $customer) {
                $customer = Customer::create(['name' => $order->customer_name, 'phone' => $order->phone, 'email' => $order->email && ! Customer::where('email', $order->email)->exists() ? $order->email : null, 'status' => 'active']);
            }
            // Release and sale are one transaction: another writer cannot consume the released stock.
            $this->release($order, 'completed', false);
            // The sale service uses the confirmed order price and source snapshots.
            $sale = app(SalesService::class)->complete(['request_key' => $order->request_key, 'inventory_location_id' => $order->inventory_location_id, 'salesperson_id' => $salesperson, 'customer_id' => $customer->id, 'discount' => '0', 'payment_method' => $order->payment_method, 'promo_code' => $order->promo_code, 'items' => $order->items->map(fn ($item) => ['product_variant_id' => $item->product_variant_id, 'quantity' => $item->quantity, 'expected_unit_price' => $item->unit_price])->all()], $order);
            $order->update(['sale_id' => $sale->id, 'customer_id' => $customer->id]);

            return $order;
        }, 3);
        if (! $result) {
            throw ValidationException::withMessages(['order' => 'Срок резерва истёк. Товары освобождены.']);
        }

        return $result;
    }
}
