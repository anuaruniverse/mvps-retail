<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use App\Models\Company;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

class DemoCompanySeeder extends Seeder
{
    public function run(DemoContext $d): void
    {
        $d->company = new Company(['name' => 'MVPs Demo Fashion', 'city' => 'Astana', 'currency' => 'KZT', 'timezone' => 'Asia/Almaty', 'analytics_dead_days' => 90, 'analytics_fast_units' => 20, 'analytics_normal_units' => 8]);
        $d->company->forceFill(['is_demo' => true, 'status' => 'active'])->save();
        app(TenantContext::class)->set($d->company->id);
    }
}
