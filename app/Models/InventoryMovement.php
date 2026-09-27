<?php

namespace App\Models;

use App\Enums\InventoryMovementType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventoryMovement extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['inventory_location_id', 'product_variant_id', 'inventory_document_item_id', 'sale_item_id', 'sale_return_item_id', 'online_order_item_id', 'type', 'quantity', 'reserved_quantity', 'unit_cost', 'cost_total', 'created_at'];

    protected function casts(): array
    {
        return ['type' => InventoryMovementType::class, 'quantity' => 'integer', 'reserved_quantity' => 'integer', 'unit_cost' => 'integer', 'cost_total' => 'integer', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (InventoryMovement $movement): void {
            $quantity = (int) $movement->quantity;
            $reserved = (int) ($movement->reserved_quantity ?? 0);
            $valid = match ($movement->type) {
                InventoryMovementType::Receipt, InventoryMovementType::Return, InventoryMovementType::TransferIn => $quantity > 0 && $reserved === 0,
                InventoryMovementType::Sale, InventoryMovementType::WriteOff, InventoryMovementType::TransferOut => $quantity < 0 && $reserved === 0,
                InventoryMovementType::Adjustment => $quantity !== 0 && $reserved === 0,
                InventoryMovementType::Reservation => $quantity === 0 && $reserved > 0,
                InventoryMovementType::ReservationRelease => $quantity === 0 && $reserved < 0,
            };
            if (! $valid) {
                throw new LogicException('Invalid inventory movement direction.');
            }
        });
        static::updating(fn () => throw new LogicException('Inventory movements are immutable.'));
        static::deleting(fn () => throw new LogicException('Inventory movements are immutable.'));
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'inventory_location_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryDocumentItem::class, 'inventory_document_item_id');
    }

    public function onlineOrderItem(): BelongsTo
    {
        return $this->belongsTo(OnlineOrderItem::class);
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    public function saleReturnItem(): BelongsTo
    {
        return $this->belongsTo(SaleReturnItem::class);
    }
}
