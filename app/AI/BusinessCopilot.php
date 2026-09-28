<?php

namespace App\AI;

use App\Models\Company;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class BusinessCopilot
{
    public function configured(?string $provider): bool
    {
        return in_array($provider, ['openai', 'nvidia'], true)
            && filled(config('ai.providers.'.$provider.'.key')) && filled(config('ai.providers.'.$provider.'.model'));
    }

    public function answer(Company $company, array $context, bool $useAi = false): array
    {
        if (app(TenantContext::class)->id() !== $company->id) {
            throw new \LogicException('A matching tenant is required.');
        }
        $fallback = ['mode' => 'data', 'focus' => array_slice(array_column($context['facts'], 'id'), 0, 4), 'actions' => array_slice(array_column($context['actions'], 'id'), 0, 4), 'notice' => null];
        if (! $useAi || $company->is_demo || ! $company->ai_enabled || ! $this->configured($company->ai_provider)) {
            return $fallback;
        }
        // Tenant quotas include scheduled briefs; rejected/failed requests also count. No automatic retries.
        $key = 'ai-quota:'.$company->id.':'.now('UTC')->toDateString();

        return Cache::lock('ai-request:'.$company->id, 60)->get(function () use ($company, $context, $fallback, $key) {
            if (RateLimiter::tooManyAttempts($key, 50)) {
                return array_replace($fallback, ['notice' => 'Дневной лимит AI исчерпан. Сводка по данным доступна.']);
            }
            RateLimiter::hit($key, 86400);
            try {
                $provider = app($company->ai_provider === 'openai' ? OpenAiProvider::class : NvidiaProvider::class);
                $raw = $provider->prioritize(app(BusinessContextBuilder::class)->forProvider($context));
                if (strlen($raw) > 10000) {
                    throw new \RuntimeException('Invalid response.');
                }
                $result = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
                if (! is_array($result) || array_diff(array_keys($result), ['focus', 'actions'])) {
                    throw new \RuntimeException('Invalid response.');
                }
                foreach (['focus' => 'facts', 'actions' => 'actions'] as $key => $source) {
                    $ids = $result[$key] ?? null;
                    if (! is_array($ids) || ! array_is_list($ids) || count($ids) > 4) {
                        throw new \RuntimeException('Invalid response.');
                    }
                    foreach ($ids as $id) {
                        if (! is_string($id) || ! in_array($id, array_column($context[$source], 'id'), true)) {
                            throw new \RuntimeException('Unknown evidence.');
                        }
                    }
                    if (count(array_unique($ids)) !== count($ids)) {
                        throw new \RuntimeException('Duplicate evidence.');
                    }
                }

                return $result + ['mode' => $company->ai_provider, 'notice' => null];
            } catch (Throwable) {
                // Never report an HTTP exception: it may contain credentials, input or provider content.
                return array_replace($fallback, ['notice' => 'AI не дал проверяемого ответа. Показана сводка по данным.']);
            }
        }) ?: array_replace($fallback, ['notice' => 'AI уже обрабатывает запрос компании. Показана сводка по данным.']);
    }
}
