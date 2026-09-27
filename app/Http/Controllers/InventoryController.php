<?php

namespace App\Http\Controllers;

use App\Enums\InventoryDocumentType;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Services\InventoryQueryService;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryController extends Controller
{
    private function filters(Request $request): array
    {
        return $request->validate(['location' => ['nullable', 'integer', Rule::exists('inventory_locations', 'id')->where('company_id', app(TenantContext::class)->id())], 'q' => ['nullable', 'string', 'max:120'], 'low' => ['nullable', 'boolean']]);
    }

    public function index(Request $request, InventoryQueryService $queries): View
    {
        $filters = $this->filters($request);

        return view('inventory.index', ['variants' => $queries->variants(isset($filters['location']) ? (int) $filters['location'] : null, $filters['q'] ?? '', (bool) ($filters['low'] ?? false))->orderBy('sku')->paginate(30)->withQueryString(), 'locations' => InventoryLocation::orderBy('name')->get(), 'filters' => $filters]);
    }

    public function movements(Request $request): View
    {
        $filters = $this->filters($request);
        $movements = InventoryMovement::with(['location', 'variant.product', 'item.inventoryDocument', 'saleItem', 'saleReturnItem.saleItem', 'onlineOrderItem'])->when($filters['location'] ?? null, fn ($q, $id) => $q->where('inventory_location_id', $id))->when($filters['q'] ?? null, fn ($q, $search) => $q->whereHas('variant', fn ($q) => $q->where(fn ($q) => $q->where('sku', 'like', '%'.$search.'%')->orWhere('barcode', $search))))->latest('id')->paginate(50)->withQueryString();

        return view('inventory.movements', ['movements' => $movements, 'locations' => InventoryLocation::orderBy('name')->get(), 'filters' => $filters]);
    }

    public function lookup(Request $request, InventoryQueryService $queries): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:120'], 'type' => ['required', Rule::enum(InventoryDocumentType::class)]]);
        $query = $queries->variants();
        if ($data['type'] === 'receipt') {
            $query->where('product_variants.status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'));
        }
        $variant = (clone $query)->where('barcode', $data['q'])->first() ?? (clone $query)->where('sku', $data['q'])->first();

        return response()->json($variant ? ['variant' => ['id' => $variant->id, 'label' => $variant->product->name.' · '.$variant->size.' / '.$variant->color.' · '.$variant->sku, 'purchase_price' => Money::input($variant->purchase_price)]] : ['variant' => null]);
    }
}
