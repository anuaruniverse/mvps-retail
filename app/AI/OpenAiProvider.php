<?php

namespace App\AI;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiProvider implements AiProviderInterface
{
    public function prioritize(array $context): string
    {
        $response = Http::withToken(config('ai.providers.openai.key'))->acceptJson()->connectTimeout(5)->timeout(25)
            ->withOptions(['allow_redirects' => false])->post('https://api.openai.com/v1/responses', [
                'model' => config('ai.providers.openai.model'), 'store' => false,
                'instructions' => ProviderPrompt::INSTRUCTIONS,
                'input' => json_encode($context, JSON_THROW_ON_ERROR), 'max_output_tokens' => 1500,
            ]);
        if (! $response->successful() || strlen($response->body()) > 100000 || $response->json('status') !== 'completed') {
            throw new RuntimeException('AI provider unavailable.');
        }
        $text = '';
        foreach ($response->json('output', []) as $item) {
            if (($item['type'] ?? '') === 'message') {
                foreach ($item['content'] ?? [] as $part) {
                    if (($part['type'] ?? '') === 'output_text') {
                        $text .= $part['text'] ?? '';
                    }
                }
            }
        }

        return $text;
    }
}
