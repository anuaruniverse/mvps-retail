<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Requires an explicit TenantContext; never creates a real tenant implicitly. */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return ['name' => 'Demo customer', 'email' => fake()->unique()->uuid().'@example.test', 'status' => 'active'];
    }
}
