<?php

namespace App\Http\Controllers;

use App\Enums\InventoryDocumentType;
use App\Http\Requests\InventoryDocumentRequest;
use App\Models\InventoryDocument;
use App\Models\InventoryLocation;
use App\Models\ProductVariant;
use App\Services\InventoryService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryDocumentController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', InventoryDocument::class);
        $data = $request->validate(['type' => ['nullable', Rule::enum(InventoryDocumentType::class)], 'status' => ['nullable', 'in:draft,posted,cancelled']]);

        return view('inventory.documents', ['documents' => InventoryDocument::with(['sourceLocation', 'destinationLocation'])->withCount('items')->when($data['type'] ?? null, fn ($q, $type) => $q->where('type', $type))->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->latest('id')->paginate(30)->withQueryString()]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', InventoryDocument::class);
        $data = $request->validate(['type' => ['nullable', Rule::enum(InventoryDocumentType::class)], 'q' => ['nullable', 'string', 'max:120']]);
        $type = InventoryDocumentType::from($data['type'] ?? 'receipt');
        $variants = ProductVariant::with('product')->whereHas('product')->when($type === InventoryDocumentType::Receipt, fn ($q) => $q->where('status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active')))->when($data['q'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->where('sku', 'like', '%'.$search.'%')->orWhere('barcode', $search)->orWhereHas('product', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))))->orderBy('sku')->limit(50)->get();
        // Rehydrate old selections without exposing or loading the whole catalogue.
        $initialItems = collect($request->old('items', []))->filter(fn ($item) => is_array($item))->take(100)->map(fn ($item) => ['product_variant_id' => is_scalar($item['product_variant_id'] ?? null) ? (string) $item['product_variant_id'] : '', 'quantity' => is_scalar($item['quantity'] ?? null) ? (string) $item['quantity'] : '1', 'purchase_price' => is_scalar($item['purchase_price'] ?? null) ? (string) $item['purchase_price'] : ''])->values()->all();
        $oldIds = collect($initialItems)->pluck('product_variant_id')->filter(fn ($id) => ctype_digit((string) $id))->take(100);
        $variants = $variants->merge(ProductVariant::with('product')->whereHas('product')->whereIn('id', $oldIds)->get());
        $variantOptions = $variants->map(fn ($variant) => ['id' => $variant->id, 'label' => $variant->product->name.' · '.$variant->size.' / '.$variant->color.' · '.$variant->sku, 'purchase_price' => Money::input($variant->purchase_price)])->values()->all();

        return view('inventory.document-form', ['initialItems' => $initialItems, 'variantOptions' => $variantOptions, 'type' => $type, 'variants' => $variants, 'locations' => InventoryLocation::where('status', 'active')->orderBy('name')->get()]);
    }

    public function store(InventoryDocumentRequest $request, InventoryService $service): RedirectResponse
    {
        return redirect()->route('stock-documents.show', $service->draft($request->validated()))->with('status', 'Черновик создан. Проверьте товары и подтвердите документ.');
    }

    public function show(InventoryDocument $document): View
    {
        Gate::authorize('view', $document);

        return view('inventory.document-show', ['document' => $document->load(['sourceLocation', 'destinationLocation', 'items.variant.product'])]);
    }

    public function post(InventoryDocument $document, InventoryService $service): RedirectResponse
    {
        Gate::authorize('update', $document);
        $service->post($document);

        return back()->with('status', 'Документ проведён. Остатки обновлены.');
    }

    public function cancel(InventoryDocument $document, InventoryService $service): RedirectResponse
    {
        Gate::authorize('update', $document);
        $service->cancel($document);

        return back()->with('status','Черновик отменён. Остатки не изменились.');
    }
}
