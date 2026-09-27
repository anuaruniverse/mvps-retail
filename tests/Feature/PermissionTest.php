<?php

namespace Tests\Feature;

class PermissionTest extends FoundationTestCase
{
    public function test_salesperson_has_workspace_but_no_finance_or_settings_access(): void
    {
        $user = $this->member('salesperson');
        $this->actingAs($user)->get('/workspace')->assertOk();
        $this->get('/dashboard')->assertForbidden();
        $this->get('/companies/'.$user->company_id.'/settings')->assertForbidden();
        $this->assertTrue($user->hasPermission('manage_sales'));
        $this->assertFalse($user->hasPermission('view_finance'));
    }

    public function test_permissions_can_be_revoked_without_changing_role_name(): void
    {
        $user = $this->member();
        $this->actingAs($user)->get('/dashboard')->assertOk();
        $user->role->permissions()->detach();
        $this->get('/dashboard')->assertForbidden();
    }

    public function test_manager_can_view_dashboard_but_not_change_settings(): void
    {
        $user = $this->member('manager');
        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->patch('/companies/'.$user->company_id, ['name' => 'Changed'])->assertForbidden();
    }
}
