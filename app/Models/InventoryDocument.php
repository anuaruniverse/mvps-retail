<?php

namespace App\Models;

use App\Enums\InventoryDocumentType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryDocument extends Model
{
    use BelongsToCompany;

    protected $fillable = ['type', 'status', 'source_location_id', 'destination_location_id', 'document_date', 'supplier', 'reason', 'note', 'snapshot_movement_id', 'created_by', 'posted_by', 'posted_at', 'cancelled_at'];

    protected static function booted(): void
    {
        static::updating(function (InventoryDocument $document): void {
            if ($document->getOriginal('status') !== 'draft') {
                throw new \LogicException('Finalized inventory documents are immutable.');
            }
        });
        static::deleting(fn () => throw new \LogicException('Inventory document history must be retained.'));
    }

    protected function casts(): array
    {
        return ['type' => InventoryDocumentType::class, 'document_date' => 'date', 'posted_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryDocumentItem::class);
    }

    public function sourceLocation(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'source_location_id');
    }

    public function destinationLocation(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'destination_location_id');
    }
}
