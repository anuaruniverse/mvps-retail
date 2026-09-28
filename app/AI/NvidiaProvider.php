<?php

namespace App\AI;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class NvidiaProvider implements AiProviderInterface
{
    public function prioritize(array $context): string
    {
        $response = Http::withToken(config('ai.providers.nvidia.key'))->acceptJson()->connectTimeout(5)->timeout(25)
            ->withOptions(['allow_redirects' => false])->post('https://integrate.api.nvidia.com/v1/chat/completions', [
                'model' => config('ai.providers.nvidia.model'), 'stream' => false, 'max_tokens' => 1500,
                'messages' => [
                    ['role' => 'system', 'content' => ProviderPrompt::INSTRUCTIONS],
                    ['role' => 'user', 'content' => json_encode($context, JSON_THROW_ON_ERROR)],
                ],
            ]);
        if (! $response->successful() || strlen($response->body()) > 100000 || $response->json('choices.0.finish_reason') !== 'stop') {
            throw new RuntimeException('AI provider unavailable.');
        }

        return (string) $response->json('choices.0.message.content', '');
    }
}
