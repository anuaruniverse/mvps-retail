<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Requires an explicit TenantContext; never creates a real tenant implicitly. */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return ['name' => 'Demo product', 'slug' => fake()->unique()->uuid(), 'sku_base' => 'FACTORY-'.fake()->unique()->uuid(), 'status' => 'active'];
    }
}
