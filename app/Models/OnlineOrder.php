<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class OnlineOrder extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['total' => 'integer', 'expires_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'attribution' => 'array', 'first_touch' => 'array', 'last_touch' => 'array'];
    }

    public function items()
    {
        return $this->hasMany(OnlineOrderItem::class);
    }

    public function location()
    {
        return $this->belongsTo(InventoryLocation::class, 'inventory_location_id');
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    protected static function booted(): void
    {
        static::updating(function (OnlineOrder $order) {
            foreach (array_keys($order->getDirty()) as $field) {
                if (! in_array($field, ['status', 'closed_at', 'sale_id', 'customer_id', 'updated_at'])) {
                    throw new \LogicException('Order snapshots are immutable.');
                }
            }
        });
        static::deleting(fn () => throw new \LogicException('Order history must be retained.'));
    }
}
