<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;

class InventoryQueryService
{
    public function balance(int $location, int $variant): array
    {
        $total = InventoryMovement::where('inventory_location_id', $location)->where('product_variant_id', $variant)->selectRaw('COALESCE(SUM(quantity),0) as on_hand, COALESCE(SUM(reserved_quantity),0) as reserved')->first();

        return ['on_hand' => (int) $total->on_hand, 'reserved' => (int) $total->reserved, 'available' => (int) $total->on_hand - (int) $total->reserved];
    }

    public function variants(?int $location = null, string $search = '', bool $lowOnly = false): Builder
    {
        $sums = InventoryMovement::select('product_variant_id')->selectRaw('SUM(quantity) as on_hand, SUM(reserved_quantity) as reserved')->when($location, fn ($q) => $q->where('inventory_location_id', $location))->groupBy('product_variant_id');

        return ProductVariant::with('product')->whereHas('product')->leftJoinSub($sums, 'stock', fn ($join) => $join->on('stock.product_variant_id', '=', 'product_variants.id'))
            ->select('product_variants.*')->selectRaw('COALESCE(stock.on_hand,0) as on_hand, COALESCE(stock.reserved,0) as reserved, COALESCE(stock.on_hand,0)-COALESCE(stock.reserved,0) as available')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('sku', 'like', '%'.$search.'%')->orWhere('barcode', $search)->orWhereHas('product', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))))
            ->when($lowOnly, fn ($q) => $q->where('product_variants.status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'))->where('reorder_point', '>', 0)->whereRaw('COALESCE(stock.on_hand,0)-COALESCE(stock.reserved,0) <= product_variants.reorder_point'));
    }
}
