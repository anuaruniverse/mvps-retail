<?php

namespace App\Services;

use App\Models\InventoryLocation;
use Illuminate\Validation\ValidationException;

class InventoryLockService
{
    public function lock(array $ids): void
    {
        $ids = array_values(array_unique(array_filter($ids)));
        sort($ids);
        $locations = InventoryLocation::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($locations->count() !== count($ids) || $locations->contains(fn ($location) => $location->status !== 'active')) {
            throw ValidationException::withMessages(['source_location_id' => 'Магазин или склад недоступен.']);
        }
    }
}
