<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Support\IntegerMoney;
use Illuminate\Validation\ValidationException;

class InventoryValuationService
{
    // Call only within a transaction after locking the affected locations.
    public function outgoingCost(int $location, int $variant, int $quantity): int
    {
        $total = InventoryMovement::where('inventory_location_id', $location)->where('product_variant_id', $variant)
            ->selectRaw('COALESCE(SUM(quantity),0) as on_hand, COALESCE(SUM(cost_total),0) as value, COALESCE(SUM(reserved_quantity),0) as reserved')->first();
        $stock = (int) $total->on_hand;
        if ($quantity < 1 || $stock - (int) $total->reserved < $quantity) {
            throw ValidationException::withMessages(['document' => 'Недостаточно доступного остатка для SKU #'.$variant.'.']);
        }

        return IntegerMoney::portion((int) $total->value, $quantity, $stock);
    }
}
