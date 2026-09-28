<?php

namespace Tests\Feature;

use App\Demo\DemoReset;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class DemoSecurityTest extends FoundationTestCase
{
    private function managedDemo()
    {
        $owner = $this->member();
        $company = Company::withoutGlobalScopes()->findOrFail($owner->company_id);
        $company->is_demo = true;
        $company->save();
        DB::table('demo_instances')->where('id', 1)->update(['company_id' => $company->id, 'starts_on' => '2026-04-01', 'ends_on' => '2026-09-30', 'version' => DemoSeeder::VERSION]);

        return $owner;
    }

    public function test_public_entry_uses_only_explicit_demo_and_rotates_session(): void
    {
        $this->get('/demo')->assertOk()->assertSee('Демо ещё не подготовлено');
        $this->post('/demo')->assertRedirect('/demo');
        $other = $this->member();
        $owner = $this->managedDemo();
        $this->actingAs($other)->withSession(['private-real-data' => 'do-not-carry-over', 'url.intended' => '/companies/'.$other->company_id.'/settings']);
        $this->get('/demo')->assertOk()->assertSee('Войти в Demo');
        $this->post('/demo', ['company_id' => $other->company_id, 'user_id' => $other->id])->assertRedirect('/demo/scenarios')->assertSessionMissing('private-real-data')->assertSessionMissing('url.intended');
        $this->assertAuthenticatedAs($owner);
        $this->assertFalse(auth()->user()->is_super_admin);
        $this->get('/companies/'.$other->company_id.'/settings')->assertNotFound();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_all_demo_domain_writes_are_blocked_before_binding_or_validation(): void
    {
        $owner = $this->managedDemo();
        $this->actingAs($owner);
        foreach (['/sales', '/inventory/documents', '/products', '/customers', '/marketing/channels/defaults', '/marketing/spends', '/marketing/attributions', '/online-store/orders/999/complete', '/online-store/orders/999/cancel', '/products/999/images'] as $url) {
            $this->post($url)->assertForbidden();
        }
        foreach (['/companies/'.$owner->company_id, '/analytics/settings', '/online-store/settings', '/products/999', '/customers/999'] as $url) {
            $this->patch($url)->assertForbidden();
        }
        $this->delete('/products/999')->assertForbidden();
        $this->get('/admin/demo')->assertForbidden();
        $this->post('/admin/demo/rebuild')->assertForbidden();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->get('/dashboard')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_reset_cannot_target_real_company_or_unregistered_demo(): void
    {
        $real = $this->member();
        $owner = $this->managedDemo();
        try {
            DB::transaction(fn () => app(DemoReset::class)->deleteManagedTenant($real->company_id));
            $this->fail('Real tenant deleted');
        } catch (LogicException) {
            $this->assertDatabaseHas('companies', ['id' => $real->company_id]);
        }
        DB::table('demo_instances')->where('id', 1)->update(['company_id' => $real->company_id]);
        try {
            app(DemoSeeder::class)->run(reset: true);
            $this->fail('Forged pointer reset real tenant');
        } catch (LogicException) {
            $this->assertDatabaseHas('users', ['id' => $real->id]);
        }
        $this->post('/demo')->assertRedirect('/demo');
        $this->assertDatabaseHas('companies', ['id' => $owner->company_id]);
    }

    public function test_only_superadmin_can_manage_demo_and_stale_reset_is_rejected(): void
    {
        $owner = $this->managedDemo();
        $regular = $this->member();
        $this->actingAs($regular)->get('/admin/demo')->assertForbidden();
        $this->post('/admin/demo/rebuild')->assertForbidden();
        $admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($admin)->get('/admin/demo')->assertOk();
        $this->post('/admin/demo/rebuild', ['company_id' => $owner->company_id + 100, 'ends_on' => '2026-09-30', 'seed' => 1, 'confirmation' => 'RESET DEMO'])->assertStatus(409);
        $this->post('/admin/demo/rebuild', ['company_id' => $owner->company_id, 'ends_on' => '2026-09-29', 'seed' => 1, 'confirmation' => 'RESET DEMO'])->assertSessionHasErrors('ends_on');
        $this->assertDatabaseHas('demo_instances', ['company_id' => $owner->company_id]);
    }
}
