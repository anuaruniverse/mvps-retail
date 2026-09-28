<?php

namespace Database\Factories;

use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Requires an explicit TenantContext; never creates a real tenant implicitly. */
class ProductVariantFactory extends Factory
{
    protected $model = ProductVariant::class;

    public function definition(): array
    {
        return ['product_id' => ProductFactory::new(), 'sku' => 'FACTORY-'.fake()->unique()->uuid(), 'size' => 'L', 'color' => 'Navy', 'purchase_price' => 1000000, 'selling_price' => 2400000, 'lead_time_days' => 7, 'safety_stock' => 2, 'status' => 'active'];
    }
}
