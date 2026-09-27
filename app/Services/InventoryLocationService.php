<?php

namespace App\Services;

use App\Models\InventoryLocation;
use App\Models\Store;
use App\Models\Warehouse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class InventoryLocationService
{
    public function save(array $data, ?InventoryLocation $location = null): InventoryLocation
    {
        return DB::transaction(function () use ($data, $location): InventoryLocation {
            if ($location) {
                $location = InventoryLocation::whereKey($location->id)->lockForUpdate()->firstOrFail();
                $kind = $location->kind;
                $model = $kind === 'store' ? $location->store : $location->warehouse;
                $model->update(Arr::only($data, $kind === 'store' ? ['name', 'address', 'phone', 'manager_id', 'status'] : ['name', 'address', 'status']));
                $location->update(Arr::only($data, ['name', 'status']));

                return $location;
            }
            $kind = $data['kind'];
            $model = $kind === 'store' ? Store::create(Arr::only($data, ['name', 'address', 'phone', 'manager_id', 'status'])) : Warehouse::create(Arr::only($data, ['name', 'address', 'status']));

            return InventoryLocation::create(['name' => $model->name, 'kind' => $kind, 'status' => $model->status, ($kind === 'store' ? 'store_id' : 'warehouse_id') => $model->id]);
        }, 3);
    }
}
