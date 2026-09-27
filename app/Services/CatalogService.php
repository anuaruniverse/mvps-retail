<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogService
{
    public function __construct(private AuditService $audit) {}

    public function saveProduct(array $data, ?Product $product = null): Product
    {
        return DB::transaction(function () use ($data, $product): Product {
            if ($product) {
                $before = ['status' => $product->status];
                $product->update($data);
                if ($product->wasChanged('status')) {
                    $this->audit->record('product_status_change', $product, $before, ['status' => $product->status]);
                }

                return $product;
            }
            $data['slug'] = Str::limit(Str::slug($data['name']), 160, '').'-'.strtolower((string) Str::ulid());

            return Product::create($data);
        });
    }

    public function saveVariant(Product $product, array $data, ?ProductVariant $variant = null): ProductVariant
    {
        foreach (['purchase_price', 'selling_price', 'compare_price'] as $price) {
            $data[$price] = isset($data[$price]) && $data[$price] !== '' ? Money::minor((string) $data[$price]) : null;
        }

        return DB::transaction(function () use ($product, $data, $variant): ProductVariant {
            if ($variant) {
                abort_unless($variant->product_id === $product->id && $variant->company_id === $product->company_id, 404);
                $variant = ProductVariant::whereKey($variant->id)->lockForUpdate()->firstOrFail();
                $prices = ['purchase_price', 'selling_price', 'compare_price'];
                $before = $variant->only($prices);
                $variant->update($data);
                $after = $variant->only($prices);
                if ($before !== $after) {
                    $this->audit->record('price_change', $variant, $before, $after);
                }

                return $variant;
            }

            return $product->variants()->create($data);
        });
    }

    public function archive(Product $product): void
    {
        $this->saveProduct(['status' => 'archived'], $product);
    }
}
