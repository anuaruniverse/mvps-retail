<?php

namespace App\Services;

use App\Enums\InventoryDocumentType as DocumentType;
use App\Enums\InventoryMovementType as MovementType;
use App\Models\InventoryDocument;
use App\Models\InventoryDocumentItem;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Support\IntegerMoney;
use App\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(private InventoryQueryService $queries, private AuditService $audit, private InventoryLockService $locks, private InventoryValuationService $valuation) {}

    // Location locks serialize every movement writer. Acquire all locations in ID order.
    private function locations(int $source, ?int $destination = null): void
    {
        $this->locks->lock([$source, $destination]);
        if ($destination === $source) {
            throw ValidationException::withMessages(['destination_location_id' => 'Выберите другой магазин или склад.']);
        }
    }

    public function draft(array $data): InventoryDocument
    {
        return DB::transaction(function () use ($data): InventoryDocument {
            $type = DocumentType::from($data['type']);
            $source = (int) $data['source_location_id'];
            $destination = $type === DocumentType::Transfer ? (int) $data['destination_location_id'] : null;
            $this->locations($source, $destination);
            $fields = Arr::only($data, ['type', 'document_date', 'supplier', 'reason', 'note']);
            $fields += ['source_location_id' => $source, 'destination_location_id' => $destination, 'created_by' => Auth::id(), 'status' => 'draft'];
            if ($type === DocumentType::Count) {
                $fields['snapshot_movement_id'] = (int) (InventoryMovement::where('inventory_location_id', $source)->max('id') ?? 0);
            }
            $document = InventoryDocument::create($fields);
            $variants = ProductVariant::with('product')->whereIn('id', array_column($data['items'], 'product_variant_id'))->get()->keyBy('id');
            foreach ($data['items'] as $index => $item) {
                $variant = $variants->get($item['product_variant_id']);
                if (! $variant || ! $variant->product || ($type === DocumentType::Receipt && ($variant->status !== 'active' || $variant->product->status !== 'active'))) {
                    throw ValidationException::withMessages(['items.'.$index.'.product_variant_id' => 'Вариант товара недоступен для этой операции.']);
                }
                $document->items()->create(['product_variant_id' => $variant->id, 'quantity' => (int) $item['quantity'], 'unit_cost' => $type === DocumentType::Receipt ? Money::minor((string) $item['purchase_price']) : null, 'expected_quantity' => $type === DocumentType::Count ? $this->queries->balance($source, $variant->id)['on_hand'] : null]);
            }

            return $document;
        }, 3);
    }

    public function post(InventoryDocument $document): InventoryDocument
    {
        return DB::transaction(function () use ($document): InventoryDocument {
            $document = InventoryDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($document->status === 'posted') {
                return $document;
            }
            if ($document->status !== 'draft') {
                throw ValidationException::withMessages(['document' => 'Отменённый документ нельзя провести.']);
            }
            $this->locations($document->source_location_id, $document->destination_location_id);
            // Read items and aggregates only AFTER obtaining the location locks (MySQL repeatable read).
            $items = $document->items()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['document' => 'В документе нет товаров.']);
            }
            if ($document->type === DocumentType::Count && (int) (InventoryMovement::where('inventory_location_id', $document->source_location_id)->max('id') ?? 0) !== (int) $document->snapshot_movement_id) {
                throw ValidationException::withMessages(['document' => 'Остатки изменились после начала подсчёта. Отмените черновик и создайте новую инвентаризацию.']);
            }
            foreach ($items as $item) {
                match ($document->type) {
                    DocumentType::Receipt => $this->receipt($document, $item),
                    DocumentType::Transfer => $this->transfer($document, $item),
                    DocumentType::Count => $this->change($document, $item, $item->quantity - $item->expected_quantity, MovementType::Adjustment),
                    DocumentType::Adjustment => $this->change($document, $item, $item->quantity, MovementType::Adjustment),
                    DocumentType::WriteOff => $this->change($document, $item, -$item->quantity, MovementType::WriteOff),
                };
            }
            $document->update(['status' => 'posted', 'posted_at' => now(), 'posted_by' => Auth::id()]);
            $this->audit->record('inventory_document_posted', $document, ['status' => 'draft'], ['status' => 'posted', 'type' => $document->type->value]);

            return $document;
        }, 3);
    }

    private function receipt(InventoryDocument $document, InventoryDocumentItem $item): void
    {
        $variant = ProductVariant::with('product')->findOrFail($item->product_variant_id);
        if ($variant->status !== 'active' || $variant->product?->status !== 'active') {
            throw ValidationException::withMessages(['document' => 'Архивный товар нельзя принимать.']);
        }
        $this->change($document, $item, $item->quantity, MovementType::Receipt);
    }

    private function transfer(InventoryDocument $document, InventoryDocumentItem $item): void
    {
        $cost = $this->valuation->outgoingCost($document->source_location_id, $item->product_variant_id, $item->quantity);
        $this->change($document, $item, -$item->quantity, MovementType::TransferOut);
        $this->movement($document->destination_location_id, $item, $item->quantity, MovementType::TransferIn, $cost);
    }

    private function change(InventoryDocument $document, InventoryDocumentItem $item, int $quantity, MovementType $type): void
    {
        if ($quantity === 0) {
            return;
        }
        $balance = $this->queries->balance($document->source_location_id, $item->product_variant_id);
        if ($balance['available'] + $quantity < 0) {
            throw ValidationException::withMessages(['document' => 'Недостаточно доступного остатка для SKU #'.$item->product_variant_id.'. Доступно: '.$balance['available']]);
        }
        $this->movement($document->source_location_id, $item, $quantity, $type);
    }

    private function movement(int $location, InventoryDocumentItem $item, int $quantity, MovementType $type, ?int $cost = null): void
    {
        if ($cost === null) {
            if ($quantity < 0) {
                $cost = -$this->valuation->outgoingCost($location, $item->product_variant_id, -$quantity);
            } else {
                $unit = $item->unit_cost;
                if ($unit === null) {
                    $balance = InventoryMovement::where('inventory_location_id', $location)->where('product_variant_id', $item->product_variant_id)->selectRaw('COALESCE(SUM(quantity),0) as stock, COALESCE(SUM(cost_total),0) as value')->first();
                    $unit = $balance->stock > 0 ? intdiv((int) $balance->value, (int) $balance->stock) : ProductVariant::findOrFail($item->product_variant_id)->purchase_price;
                }
                $cost = IntegerMoney::multiply($unit, $quantity);
            }
        }
        InventoryMovement::create(['inventory_location_id' => $location, 'product_variant_id' => $item->product_variant_id, 'inventory_document_item_id' => $item->id, 'type' => $type, 'quantity' => $quantity, 'reserved_quantity' => 0, 'unit_cost' => $item->unit_cost, 'cost_total' => $cost, 'created_at' => now()]);
    }

    public function cancel(InventoryDocument $document): InventoryDocument
    {
        return DB::transaction(function () use ($document): InventoryDocument {
            $document = InventoryDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($document->status === 'cancelled') {
                return $document;
            }
            if ($document->status !== 'draft') {
                throw ValidationException::withMessages(['document' => 'Проведённый документ нельзя отменить. Создайте компенсирующую операцию.']);
            }
            $document->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $this->audit->record('inventory_document_cancelled', $document, ['status' => 'draft'], ['status' => 'cancelled']);

            return $document;
        }, 3);
    }
}
