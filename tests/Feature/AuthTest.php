<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthTest extends FoundationTestCase
{
    public function test_registration_creates_company_and_owner_without_accepting_privileges(): void
    {
        $this->post('/register', ['name' => 'Анна', 'company_name' => 'Fashion', 'email' => 'anna@example.test', 'password' => 'RetailPass123', 'password_confirmation' => 'RetailPass123', 'is_super_admin' => true, 'role_id' => 6, 'company_id' => 999])->assertRedirect('/workspace');
        $user = User::where('email', 'anna@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->is_super_admin);
        $this->assertSame('owner', $user->role->name);
        $this->assertTrue(Hash::check('RetailPass123', $user->password));
        $this->assertDatabaseHas('companies', ['id' => $user->company_id, 'name' => 'Fashion']);
        $this->get('/workspace')->assertOk()->assertSee('Fashion');
    }

    public function test_login_and_logout(): void
    {
        $user = $this->member();
        $user->update(['password' => 'RetailPass123']);
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'RetailPass123'])->assertRedirect('/workspace');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_invalid_registration_leaves_no_company(): void
    {
        $this->post('/register', ['email' => 'invalid', 'password' => 'short'])->assertSessionHasErrors();
        $this->assertDatabaseCount('companies', 0);
    }

    public function test_guests_are_redirected(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'none@example.test', 'password' => 'wrong'])->assertStatus(302);
        }
        $this->post('/login', ['email' => 'none@example.test', 'password' => 'wrong'])->assertStatus(429);
    }
}
