<?php

namespace App\DataTransfer;

use App\Models\Customer;
use App\Models\InventoryLocation;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Services\AuditService;
use App\Services\MarketingAttributionService;
use App\Support\IntegerMoney;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Historical accounting snapshot: current physical stock is imported independently. */
class HistoricalSalesImporter
{
    public function create(array $rows): Sale
    {
        if (! DB::transactionLevel()) {
            throw new \LogicException('Import must be transactional.');
        }
        $first = $rows[0];
        $date = CarbonImmutable::parse($first['sold_at'], Auth::user()->company->timezone);
        $attribution = app(MarketingAttributionService::class)->resolve(['campaign_id' => $first['campaign_id']], $date->toDateString());
        $location = InventoryLocation::findOrFail($first['location_id']);
        $items = [];
        $subtotal = 0;
        $discount = 0;
        $cogs = 0;
        foreach ($rows as $r) {
            $variant = ProductVariant::with('product')->where('sku', $r['sku'])->firstOrFail();
            $price = Money::minor($r['unit_price']);
            $cost = Money::minor($r['unit_cost']);
            $quantity = (int) $r['quantity'];
            $lineSubtotal = IntegerMoney::multiply($price, $quantity);
            $lineDiscount = Money::minor($r['discount']);
            $lineCogs = IntegerMoney::multiply($cost, $quantity);
            $subtotal = IntegerMoney::add($subtotal, $lineSubtotal);
            $discount = IntegerMoney::add($discount, $lineDiscount);
            $cogs = IntegerMoney::add($cogs, $lineCogs);
            $items[] = ['product_variant_id' => $variant->id, 'product_name' => $variant->product->name, 'sku' => $variant->sku, 'size' => $variant->size, 'color' => $variant->color, 'quantity' => $quantity, 'unit_price' => $price, 'cost_basis' => $cost, 'discount' => $lineDiscount, 'cogs' => $lineCogs, 'total' => $lineSubtotal - $lineDiscount, 'gross_profit' => $lineSubtotal - $lineDiscount - $lineCogs];
        }
        $sale = Sale::create(['request_key' => ImportEngine::requestKey('sales', $first['external_id']), 'store_id' => $location->store_id, 'inventory_location_id' => $location->id, 'salesperson_id' => (int) $first['salesperson_id'], 'created_by' => Auth::id(), 'customer_id' => $first['customer_id'], 'subtotal' => $subtotal, 'discount' => $discount, 'total' => $subtotal - $discount, 'cogs' => $cogs, 'gross_profit' => $subtotal - $discount - $cogs, 'payment_method' => $first['payment_method'], 'campaign_id' => $attribution['campaign_id'], 'source_id' => $attribution['channel_id'], 'status' => 'completed', 'sold_at' => $date->utc(), 'is_historical_import' => true]);
        foreach ($items as $item) {
            $sale->items()->create($item);
        }
        app(MarketingAttributionService::class)->record($sale, $attribution);
        if ($sale->customer_id) {
            $customer = Customer::whereKey($sale->customer_id)->lockForUpdate()->firstOrFail();
            $history = Sale::with('attribution')->where('customer_id', $customer->id)->where('status', 'completed');
            $earliest = (clone $history)->orderBy('sold_at')->orderBy('id')->first();
            $latest = (clone $history)->orderByDesc('sold_at')->orderByDesc('id')->first();
            $customer->update([
                'first_source' => $earliest->attribution?->channel_name ?? $earliest->marketing_source,
                'last_source' => $latest->attribution?->channel_name ?? $latest->marketing_source,
                'first_campaign' => $earliest->attribution?->campaign_name ?? $earliest->campaign_label,
                'last_campaign' => $latest->attribution?->campaign_name ?? $latest->campaign_label,
            ]);
        }
        app(AuditService::class)->record('historical_sale_imported', $sale, [], ['total' => $sale->total, 'cogs' => $sale->cogs, 'stock_effect' => false]);

        return $sale;
    }
}
