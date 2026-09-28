<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAiCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['ai.providers.openai' => ['key' => 'secret-probe-key', 'model' => 'test-model']]);
    }

    public function test_configuration_check_never_sends_a_request(): void
    {
        $this->assertSame(0, Artisan::call('retail:check-openai'));
        $this->assertStringNotContainsString('secret-probe-key', Artisan::output());
        Http::assertNothingSent();
        config(['ai.providers.openai.key' => '']);
        $this->assertSame(1, Artisan::call('retail:check-openai', ['--live' => true]));
        Http::assertNothingSent();
    }

    public function test_explicit_live_check_only_sends_synthetic_metrics_once(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{"focus":["f1"],"actions":["a1"]}']]]]])]);
        $this->assertSame(0, Artisan::call('retail:check-openai', ['--live' => true]));
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.openai.com/v1/responses' && $r['store'] === false
            && json_decode($r['input'], true)['facts'] === [['id' => 'f1', 'metrics' => ['gross_profit' => 20000, 'previous_gross_profit' => 10000]]]);
    }

    public function test_provider_failures_and_untrusted_ids_fail_without_exposing_payload(): void
    {
        foreach (['{"focus":["invented-secret"],"actions":[]}', '{"focus":[],"actions":[],"text":"secret-probe-key"}', '{"focus":["f1","f1"],"actions":[]}'] as $raw) {
            Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $raw]]]]])]);
            $this->assertSame(1, Artisan::call('retail:check-openai', ['--live' => true]));
            $this->assertStringNotContainsString('secret-probe-key', Artisan::output());
            $this->assertStringNotContainsString('invented-secret', Artisan::output());
        }
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'secret-probe-key'], 401)]);
        $this->assertSame(1, Artisan::call('retail:check-openai', ['--live' => true]));
        $this->assertStringNotContainsString('secret-probe-key', Artisan::output());
    }
}
