<?php

namespace App\Console\Commands;

use App\AI\DailyBriefService;
use App\Models\Company;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class GenerateDailyBriefs extends Command
{
    protected $signature = 'retail:daily-briefs';

    protected $description = 'Generate yesterday’s brief once per company after 08:00 in its timezone';

    public function handle(DailyBriefService $service, TenantContext $tenant): int
    {
        $previous = $tenant->id();
        $failed = false;
        try {
            Company::withoutGlobalScopes()->where('status', 'active')->where('is_demo', false)->where('ai_daily_brief', true)->eachById(function ($company) use ($service, $tenant, &$failed) {
                try {
                    if (CarbonImmutable::now($company->timezone)->hour < 8) {
                        return;
                    }
                    $tenant->set($company->id);
                    $service->generate($company);
                } catch (Throwable) {
                    $failed = true;
                    $this->error('Daily brief failed for company #'.$company->id.'.');
                } finally {
                    $tenant->clear();
                }
            });
        } finally {
            $previous === null ? $tenant->clear() : $tenant->set($previous);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
