<?php

namespace App\Services;

use App\Models\InventoryLocation;
use Illuminate\Validation\ValidationException;

class InventoryLockService
{
    public function lock(array $ids, bool $requireActive = true): void
    {
        $ids = array_values(array_unique(array_filter($ids)));
        sort($ids);
        $locations = InventoryLocation::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($locations->count() !== count($ids) || ($requireActive && $locations->contains(fn ($location) => $location->status !== 'active'))) {
            throw ValidationException::withMessages(['source_location_id' => 'Магазин или склад недоступен.']);
        }
    }
}
