<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaleRequest;
use App\Http\Requests\SaleReturnRequest;
use App\Models\Customer;
use App\Models\InventoryLocation;
use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Services\InventoryQueryService;
use App\Services\SalesService;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SalesController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Sale::class);
        $data = $request->validate(['store' => ['nullable', 'integer', Rule::exists('stores', 'id')->where('company_id', app(TenantContext::class)->id())]]);

        return view('sales.index', ['sales' => Sale::with(['store', 'customer', 'salesperson'])->withSum('returns', 'amount')->when($data['store'] ?? null, fn ($q, $id) => $q->where('store_id', $id))->latest('id')->paginate(30)->withQueryString()]);
    }

    public function create(Request $request)
    {
        Gate::authorize('viewAny', Sale::class);
        $locations = InventoryLocation::where('kind', 'store')->where('status', 'active')->orderBy('name')->get();
        $old = collect($request->old('items', []))->filter(fn ($row) => is_array($row))->take(100);
        $variants = ProductVariant::with('product')->where('status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'))->orderBy('sku')->limit(30)->get();
        $variants = $variants->merge(ProductVariant::with('product')->whereHas('product')->whereIn('id', $old->pluck('product_variant_id')->filter(fn ($id) => is_scalar($id) && ctype_digit((string) $id)))->get());
        $initial = $old->map(fn ($row) => ['product_variant_id' => is_scalar($row['product_variant_id'] ?? null) ? (string) $row['product_variant_id'] : '', 'quantity' => is_scalar($row['quantity'] ?? null) ? (string) $row['quantity'] : '1'])->values()->all();
        $people = User::where('company_id', app(TenantContext::class)->id())->whereHas('role.permissions', fn ($q) => $q->where('permissions.name', 'manage_sales'))->orderBy('name')->limit(100)->get(['id', 'name']);

        return view('sales.pos', ['locations' => $locations, 'people' => $people, 'variants' => $variants->map(fn ($v) => $this->option($v))->values()->all(), 'initialItems' => $initial, 'requestKey' => $this->requestKey($request), 'campaigns' => MarketingCampaign::where('status', 'active')->orderBy('name')->limit(200)->get(), 'channels' => MarketingChannel::where('status', 'active')->orderBy('name')->limit(200)->get()]);
    }

    private function requestKey(Request $request): string
    {
        $old = $request->old('request_key');

        return is_string($old) && Str::isUuid($old) ? $old : Str::uuid()->toString();
    }

    private function option(ProductVariant $variant): array
    {
        return ['id' => $variant->id, 'label' => $variant->product->name.' · '.$variant->size.' / '.$variant->color.' · '.$variant->sku, 'unit_price' => (string) $variant->selling_price, 'available' => isset($variant->available) ? (int) $variant->available : null];
    }

    public function lookup(Request $request, InventoryQueryService $queries)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'location' => ['required', 'integer', Rule::exists('inventory_locations', 'id')->where('company_id', app(TenantContext::class)->id())->where('kind', 'store')->where('status', 'active')], 'exact' => ['nullable', 'boolean'], 'selected' => ['nullable', 'array', 'max:100'], 'selected.*' => ['integer', 'distinct']]);
        $q = $queries->variants((int) $data['location'])->where('product_variants.status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'));
        if ($data['exact'] ?? false) {
            $code = $data['q'] ?? '';
            $variant = $code === '' ? null : ((clone $q)->where('barcode', $code)->first() ?? (clone $q)->where('sku', $code)->first());

            return response()->json(['variants' => $variant ? [$this->option($variant)] : []]);
        }
        $selected = (clone $q)->whereIn('product_variants.id', $data['selected'] ?? [])->limit(100)->get();
        $search = $data['q'] ?? '';
        $q->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('sku', 'like', '%'.$search.'%')->orWhere('barcode', $search)->orWhereHas('product', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))));

        return response()->json(['variants' => $q->orderBy('sku')->limit(30)->get()->merge($selected)->map(fn ($v) => $this->option($v))->values()]);
    }

    public function customers(Request $request)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'selected' => ['nullable', 'integer']]);
        $q = Customer::where('status', 'active');
        $search = $data['q'] ?? '';
        $q->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')));
        $customers = $q->orderBy('name')->limit(20)->get(['id', 'name', 'phone']);
        if (! empty($data['selected'])) {
            $customers = $customers->merge(Customer::where('status', 'active')->whereKey($data['selected'])->get(['id', 'name', 'phone']));
        }

        return response()->json(['customers' => $customers->values()]);
    }

    public function store(SaleRequest $request, SalesService $service)
    {
        return redirect()->route('sales.show', $service->complete($request->validated()))->with('status', 'Продажа оформлена. Остатки и прибыль обновлены.');
    }

    public function show(Sale $sale)
    {
        Gate::authorize('view', $sale);

        return view('sales.show', ['sale' => $sale->load(['store', 'customer', 'salesperson', 'items.returnItems', 'returns.items.saleItem', 'attribution'])]);
    }

    public function returnForm(Sale $sale, Request $request)
    {
        Gate::authorize('view', $sale);
        Gate::authorize('create', SaleReturn::class);

        return view('sales.return', ['sale' => $sale->load('items.returnItems'), 'requestKey' => $this->requestKey($request), 'campaigns' => MarketingCampaign::where('status', 'active')->orderBy('name')->limit(200)->get(), 'channels' => MarketingChannel::where('status', 'active')->orderBy('name')->limit(200)->get()]);
    }

    public function returnStore(Sale $sale, SaleReturnRequest $request, SalesService $service)
    {
        Gate::authorize('view', $sale);
        $service->returnItems($sale, $request->validated());

        return redirect()->route('sales.show', $sale)->with('status', 'Возврат оформлен. Товар возвращён в магазин исходной продажи.');
    }
}
