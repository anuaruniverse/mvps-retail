<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use App\Models\Customer;
use Illuminate\Database\Seeder;

class DemoCustomersSeeder extends Seeder
{
    public function run(DemoContext $d): void
    {
        for ($i = 0; $i < 600; $i++) {
            $d->customers[$i] = Customer::create(['name' => 'Demo покупатель '.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'email' => 'buyer-'.($i + 1).'@example.test', 'status' => 'active']);
        }
    }
}
