<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', 'integer'], 'status' => ['nullable', 'in:active,draft,archived']]);
        $q = $filters['q'] ?? '';
        $products = Product::with(['category', 'brand', 'primaryImage'])->withCount('variants')
            ->when($q !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')->orWhere('sku_base', 'like', '%'.$q.'%')->orWhereHas('variants', fn ($query) => $query->where('sku', 'like', '%'.$q.'%')->orWhere('barcode', $q))))
            ->when($filters['category'] ?? null, fn ($query, $id) => $query->where('category_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))->latest()->paginate(20)->withQueryString();

        return view('catalog.index', ['products' => $products, 'categories' => Category::orderBy('name')->get(), 'filters' => $filters]);
    }

    public function create(): View
    {
        Gate::authorize('create', Product::class);

        return $this->form(new Product);
    }

    public function store(ProductRequest $request, CatalogService $service): RedirectResponse
    {
        return redirect()->route('products.show', $service->saveProduct($request->validated()))->with('status', 'Товар создан. Добавьте размеры и цвета.');
    }

    public function show(Product $product): View
    {
        Gate::authorize('view', $product);

        return view('catalog.show', ['product' => $product->load(['brand', 'category', 'variants', 'images'])]);
    }

    public function edit(Product $product): View
    {
        Gate::authorize('update', $product);

        return $this->form($product);
    }

    public function update(ProductRequest $request, Product $product, CatalogService $service): RedirectResponse
    {
        $service->saveProduct($request->validated(), $product);

        return redirect()->route('products.show', $product)->with('status', 'Товар обновлён.');
    }

    public function destroy(Product $product, CatalogService $service): RedirectResponse
    {
        Gate::authorize('delete', $product);
        $service->archive($product);

        return back()->with('status', 'Товар архивирован. История сохранена.');
    }

    private function form(Product $product): View
    {
        return view('catalog.form', ['product' => $product, 'brands' => Brand::orderBy('name')->get(), 'categories' => Category::orderBy('name')->get()]);
    }
}
