<?php

namespace App\Http\Controllers;

use App\Http\Requests\VariantRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class VariantController extends Controller
{
    public function create(Product $product): View
    {
        Gate::authorize('update', $product);

        return view('catalog.variant', ['product' => $product, 'variant' => new ProductVariant]);
    }

    public function store(VariantRequest $request, Product $product, CatalogService $service): RedirectResponse
    {
        $service->saveVariant($product, $request->validated());

        return redirect()->route('products.show', $product)->with('status', 'Вариант добавлен.');
    }

    public function edit(Product $product, ProductVariant $variant): View
    {
        Gate::authorize('update', $variant);

        return view('catalog.variant', compact('product', 'variant'));
    }

    public function update(VariantRequest $request, Product $product, ProductVariant $variant, CatalogService $service): RedirectResponse
    {
        $service->saveVariant($product, $request->validated(), $variant);

        return redirect()->route('products.show', $product)->with('status', 'Вариант обновлён.');
    }
}
