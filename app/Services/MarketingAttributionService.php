<?php

namespace App\Services;

use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Models\MarketingTouch;
use App\Models\Sale;
use App\Models\SaleAttribution;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketingAttributionService
{
    public function resolve(array $data, ?string $date = null): array
    {
        $date ??= now(Auth::user()->company->timezone)->toDateString();
        $eligible = fn () => MarketingCampaign::where('status', 'active')->where('start_date', '<=', $date)->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $date))->whereHas('channel', fn ($q) => $q->where('status', 'active'));
        $promo = strtoupper(trim($data['promo_code'] ?? ''));
        $promoCampaign = $promo !== '' ? $eligible()->where('promo_code', $promo)->first() : null;
        $explicit = ! empty($data['campaign_id']) ? $eligible()->find($data['campaign_id']) : null;
        if (! empty($data['campaign_id']) && ! $explicit) {
            throw ValidationException::withMessages(['campaign_id' => 'Кампания неактивна или не действует на дату продажи.']);
        }
        if ($promoCampaign && $explicit && $promoCampaign->id !== $explicit->id) {
            throw ValidationException::withMessages(['promo_code' => 'Промокод относится к другой кампании.']);
        }
        $utm = null;
        if (! empty($data['utm_campaign'])) {
            $utm = $eligible()->where('utm_campaign', strtolower(trim($data['utm_campaign'])))->first();
            // Require all configured identifiers to agree; never guess by a free-form source name.
            foreach (['utm_source', 'utm_medium'] as $field) {
                if ($utm?->$field && strtolower(trim($data[$field] ?? '')) !== $utm->$field) {
                    $utm = null;
                }
            }
        }
        $campaign = $promoCampaign ?? $explicit ?? $utm;
        if ($campaign && $utm && $campaign->id !== $utm->id) {
            throw ValidationException::withMessages(['utm_campaign' => 'UTM и выбранная кампания противоречат друг другу.']);
        }
        $channel = ! empty($data['channel_id']) ? MarketingChannel::where('status', 'active')->find($data['channel_id']) : null;
        if (! empty($data['channel_id']) && ! $channel) {
            throw ValidationException::withMessages(['channel_id' => 'Канал недоступен.']);
        }
        if ($channel && $campaign && $channel->id !== $campaign->channel_id) {
            throw ValidationException::withMessages(['channel_id' => 'Канал не совпадает с кампанией.']);
        }
        $channel ??= $campaign?->channel;

        return ['channel_id' => $channel?->id, 'campaign_id' => $campaign?->id, 'channel_name' => $channel?->name, 'campaign_name' => $campaign?->name, 'method' => $promoCampaign ? 'promo' : ($explicit ? 'manual_campaign' : ($utm ? 'utm' : ($channel ? 'manual_channel' : 'unknown')))] + array_intersect_key($data, array_flip(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content']));
    }

    public function record(Sale $sale, array $resolved): void
    {
        SaleAttribution::create($resolved + ['sale_id' => $sale->id, 'created_by' => Auth::id(), 'created_at' => now()]);
        $utm = array_intersect_key($resolved, array_flip(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content']));
        if ($sale->customer_id && count(array_filter($utm, fn ($v) => $v !== null && $v !== ''))) {
            MarketingTouch::create($utm + ['customer_id' => $sale->customer_id, 'sale_id' => $sale->id, 'touched_at' => $sale->sold_at]);
        }
    }

    public function confirmHistorical(Sale $sale, int $campaignId): void
    {
        DB::transaction(function () use ($sale, $campaignId) {
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if (SaleAttribution::where('sale_id', $sale->id)->exists()) {
                throw ValidationException::withMessages(['sale_id' => 'Атрибуция уже зафиксирована и не может быть перезаписана.']);
            }
            $date = CarbonImmutable::parse($sale->sold_at)->timezone(Auth::user()->company->timezone)->toDateString();
            $resolved = $this->resolve(['campaign_id' => $campaignId], $date);
            $resolved['method'] = 'confirmed_history';
            $this->record($sale, $resolved);
            app(AuditService::class)->record('sale_attribution_confirmed', $sale, [], $resolved);
        }, 3);
    }
}
