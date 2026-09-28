<?php

namespace App\Console\Commands;

use App\AI\BusinessCopilot;
use App\AI\OpenAiProvider;
use Illuminate\Console\Command;
use Throwable;

class CheckOpenAi extends Command
{
    protected $signature = 'retail:check-openai {--live : Send one billable request containing only synthetic test metrics}';

    protected $description = 'Check OpenAI setup without revealing secrets or sending company data';

    public function handle(BusinessCopilot $copilot, OpenAiProvider $provider): int
    {
        if (! $copilot->configured('openai')) {
            $this->error('OpenAI is not configured: set OPENAI_API_KEY and OPENAI_MODEL privately, then refresh the configuration cache.');

            return self::FAILURE;
        }
        if (! $this->option('live')) {
            $this->info('Configuration present. No network request made. Use --live for one billable synthetic check.');

            return self::SUCCESS;
        }
        // No DB reads, tenant identifiers, names, contacts, questions or business records.
        $context = [
            'intent' => 'profit', 'currency' => 'KZT', 'money_unit' => 'minor',
            'facts' => [['id' => 'f1', 'metrics' => ['gross_profit' => 20000, 'previous_gross_profit' => 10000]]],
            'actions' => [['id' => 'a1', 'code' => 'compare', 'fact' => 'f1']],
        ];
        try {
            $raw = $provider->prioritize($context);
            if (strlen($raw) > 10000) {
                throw new \RuntimeException;
            }
            $result = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            if (! is_array($result) || array_diff(array_keys($result), ['focus', 'actions'])) {
                throw new \RuntimeException;
            }
            foreach (['focus' => 'f1', 'actions' => 'a1'] as $field => $allowed) {
                $ids = $result[$field] ?? null;
                if (! is_array($ids) || ! array_is_list($ids) || count($ids) > 1 || ($ids && $ids[0] !== $allowed)) {
                    throw new \RuntimeException;
                }
            }
        } catch (Throwable) {
            // Never expose provider payload, headers, credentials or exception text.
            $this->error('OpenAI check failed. Verify model access, account quota and HTTPS connectivity. No company settings were changed.');

            return self::FAILURE;
        }
        $this->info('PASS: OpenAI returned a valid decision for synthetic data. No company settings or business records were changed.');

        return self::SUCCESS;
    }
}
