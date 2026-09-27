<?php

namespace App\Services;

use App\Models\Company;
use App\Models\MarketingCampaign;
use App\Models\MarketingSpend;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketingSpendService
{
    public function create(array $data): MarketingSpend
    {
        return DB::transaction(function () use ($data) {
            // Serialize retries on the tenant row, including databases without gap locks.
            Company::whereKey(Auth::user()->company_id)->lockForUpdate()->firstOrFail();
            if ($existing = MarketingSpend::where('request_key', $data['request_key'])->first()) {
                return $existing;
            }
            $campaign = empty($data['campaign_id']) ? null : MarketingCampaign::findOrFail($data['campaign_id']);
            if ($campaign && $campaign->channel_id !== (int) $data['channel_id']) {
                throw ValidationException::withMessages(['channel_id' => 'Канал расхода должен совпадать с кампанией.']);
            }
            $row = MarketingSpend::create(['channel_id' => $data['channel_id'], 'campaign_id' => $campaign?->id, 'created_by' => Auth::id(), 'spent_on' => $data['spent_on'], 'amount' => Money::minor($data['amount']), 'note' => $data['note'] ?? null, 'request_key' => $data['request_key']]);
            app(AuditService::class)->record('marketing_spend_created', $row, [], ['amount' => $row->amount, 'spent_on' => $row->spent_on]);

            return $row;
        }, 3);
    }
}
