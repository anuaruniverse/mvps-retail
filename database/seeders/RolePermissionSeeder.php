<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = ['view_dashboard', 'manage_products', 'manage_inventory', 'manage_sales', 'manage_customers', 'manage_marketing', 'manage_employees', 'manage_online_store', 'view_finance', 'manage_settings'];
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $roles = [
            'owner' => ['Владелец', $permissions],
            'manager' => ['Управляющий', array_diff($permissions, ['manage_settings'])],
            'salesperson' => ['Продавец', ['manage_sales', 'manage_customers']],
            'warehouse' => ['Склад', ['manage_products', 'manage_inventory']],
            'marketing' => ['Маркетолог', ['manage_marketing', 'manage_customers']],
            'super_admin' => ['Super Admin', []],
        ];
        foreach ($roles as $name => [$label, $allowed]) {
            Role::firstOrCreate(['name' => $name], ['label' => $label])->permissions()->sync(Permission::whereIn('name', $allowed)->pluck('id'));
        }
    }
}
