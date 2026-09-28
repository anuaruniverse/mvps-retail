<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;

class ProductionHardeningTest extends FoundationTestCase
{
    public function test_sensitive_pages_have_security_and_private_cache_headers(): void
    {
        $this->get('/login')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeaderMissing('Strict-Transport-Security');
        $this->actingAs($this->member())->get('/workspace')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
    }

    public function test_https_production_sets_hsts_but_http_does_not(): void
    {
        $this->app->instance('env', 'production');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_menu_permission_queries_are_bounded_and_revocation_is_seen_next_request(): void
    {
        $owner = $this->member();
        DB::enableQueryLog();
        $this->actingAs($owner)->get('/workspace')->assertOk()->assertSee('ИИ-помощник');
        $queries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], '"permissions"'));
        $this->assertLessThanOrEqual(2, $queries->count());
        DB::disableQueryLog();
        $owner->role->permissions()->detach();
        $this->get('/ai')->assertForbidden();
    }

    public function test_ai_reads_do_not_exhaust_the_question_quota(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        for ($i = 0; $i < 6; $i++) {
            $this->get('/ai')->assertOk();
        }
        for ($i = 0; $i < 5; $i++) {
            $this->post('/ai', ['question' => 'Почему изменилась прибыль?'])->assertOk();
        }
        $this->post('/ai', ['question' => 'Почему изменилась прибыль?'])->assertTooManyRequests();
        $this->get('/ai')->assertOk();
    }

    public function test_staff_without_dashboard_permission_keeps_operational_landing(): void
    {
        $staff = $this->member('salesperson');
        $staff->update(['password' => 'RetailPass123']);
        $this->post('/login', ['email' => $staff->email, 'password' => 'RetailPass123'])->assertRedirect('/workspace');
        $this->get('/workspace')->assertOk()->assertDontSee('Спросить ИИ-помощника');
        $this->get('/ai')->assertForbidden();
    }

    public function test_production_check_fails_for_local_configuration_without_exposing_secrets(): void
    {
        config(['app.key' => 'sensitive-key-do-not-print', 'app.debug' => true]);
        $this->artisan('retail:check-production')
            ->expectsOutput('FAIL  Debug disabled')
            ->expectsOutput('PASS  Application key configured')
            ->assertExitCode(1);
    }
}
