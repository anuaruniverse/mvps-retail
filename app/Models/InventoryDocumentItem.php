<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryDocumentItem extends Model
{
    use BelongsToCompany;

    protected $fillable = ['product_variant_id', 'quantity', 'expected_quantity', 'unit_cost'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Inventory document items are immutable.'));
        static::deleting(fn () => throw new \LogicException('Inventory document history must be retained.'));
    }

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'expected_quantity' => 'integer', 'unit_cost' => 'integer'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function inventoryDocument(): BelongsTo
    {
        return $this->belongsTo(InventoryDocument::class);
    }
}
