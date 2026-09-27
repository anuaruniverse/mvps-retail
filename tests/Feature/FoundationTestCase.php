<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class FoundationTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    protected function member(string $role = 'owner', ?Company $company = null): User
    {
        $user = User::factory()->make();
        $user->company_id = ($company ?? Company::factory()->create())->id;
        $user->role_id = Role::where('name', $role)->firstOrFail()->id;
        $user->save();

        return $user;
    }
}
