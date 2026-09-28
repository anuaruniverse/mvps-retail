<?php

namespace App\AI;

use App\Demo\DemoClock;
use App\Models\AiBrief;
use App\Models\Company;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use LogicException;

class DailyBriefService
{
    public function generate(Company $company): ?AiBrief
    {
        if (app(TenantContext::class)->id() !== $company->id) {
            throw new LogicException('A matching tenant is required.');
        }
        if ($company->is_demo || ! $company->ai_daily_brief) {
            return null;
        }
        $date = DemoClock::now($company)->subDay()->toDateString();

        return Cache::lock('ai-brief:'.$company->id.':'.$date, 180)->get(function () use ($company, $date) {
            if ($brief = AiBrief::where('brief_date', $date)->first()) {
                return $brief;
            }
            $context = app(BusinessContextBuilder::class)->build($company, 'profit', daily: true);
            $answer = app(BusinessCopilot::class)->answer($company, $context, useAi: true);

            return AiBrief::create(['brief_date' => $date, 'context' => $context, 'answer' => $answer]);
        }) ?: null;
    }
}
