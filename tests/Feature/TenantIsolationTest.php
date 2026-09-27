<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Tenancy\TenantContext;

class TenantIsolationTest extends FoundationTestCase
{
    public function test_owner_cannot_read_or_update_another_company_by_url_id(): void
    {
        $owner = $this->member();
        $other = Company::factory()->create(['name' => 'Private company']);
        $this->actingAs($owner)->get('/companies/'.$other->id.'/settings')->assertNotFound();
        $this->patch('/companies/'.$other->id, ['name' => 'Compromised'])->assertNotFound();
        $this->assertDatabaseHas('companies', ['id' => $other->id, 'name' => 'Private company']);
        $this->get('/companies/'.$owner->company_id.'/settings')->assertOk();
        $this->patch('/companies/'.$owner->company_id, ['name' => 'Updated', 'is_demo' => true, 'status' => 'suspended'])->assertRedirect();
        $this->assertDatabaseHas('companies', ['id' => $owner->company_id, 'name' => 'Updated', 'is_demo' => false, 'status' => 'active']);
    }

    public function test_queries_fail_closed_and_request_context_does_not_leak(): void
    {
        $owner = $this->member();
        $this->assertSame(0, Company::count());
        $this->actingAs($owner)->get('/workspace')->assertOk();
        $this->assertNull(app(TenantContext::class)->id());
        $this->assertSame(0, Company::count());
        $second = $this->member();
        $this->actingAs($second)->get('/workspace')->assertOk()->assertSee($second->name);
    }

    public function test_suspended_company_cannot_enter_workspace(): void
    {
        $company = Company::factory()->create(['status' => 'suspended']);
        $this->actingAs($this->member('owner', $company))->get('/workspace')->assertForbidden();
        $this->assertNull(app(TenantContext::class)->id());
    }

    public function test_demo_settings_cannot_be_modified(): void
    {
        $company = Company::factory()->create(['is_demo' => true]);
        $this->actingAs($this->member('owner', $company))->patch('/companies/'.$company->id, ['name' => 'Changed'])->assertForbidden();
    }
}
