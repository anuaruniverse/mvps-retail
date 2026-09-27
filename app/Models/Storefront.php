<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Storefront extends Model
{
    use BelongsToCompany;

    protected $fillable = ['slug', 'title', 'description', 'inventory_location_id', 'enabled', 'pickup_enabled', 'delivery_enabled', 'reservation_hours', 'contact_phone', 'pickup_instructions'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'pickup_enabled' => 'boolean', 'delivery_enabled' => 'boolean', 'reservation_hours' => 'integer'];
    }

    public function location()
    {
        return $this->belongsTo(InventoryLocation::class, 'inventory_location_id');
    }
}
