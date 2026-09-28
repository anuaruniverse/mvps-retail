<?php

namespace Database\Factories;

use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Requires an explicit TenantContext; never creates a real tenant implicitly. */
class StoreFactory extends Factory
{
    protected $model = Store::class;

    public function definition(): array
    {
        return ['name' => 'Demo store '.fake()->unique()->numerify('####'), 'status' => 'active'];
    }
}
