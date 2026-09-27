<?php

namespace App\Services;

use App\Contracts\SaleExport;
use App\Models\Sale;

class NonFiscalSaleExport implements SaleExport
{
    public function payload(Sale $sale): array
    {
        $sale->load('items');

        return ['schema_version' => 1, 'fiscal' => false, 'currency' => 'KZT', 'money_unit' => 'minor', 'sale_id' => $sale->id, 'sold_at' => $sale->sold_at->toIso8601String(), 'total' => $sale->total, 'discount' => $sale->discount, 'items' => $sale->items->map(fn ($item) => ['sku' => $item->sku, 'quantity' => $item->quantity, 'unit_price' => $item->unit_price, 'discount' => $item->discount, 'total' => $item->total])->all()];
    }
}
