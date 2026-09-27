<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InventoryLocation;
use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\User;
use App\Services\AuditService;
use App\Services\MarketingAttributionService;
use App\Services\MarketingSpendService;
use App\Services\SalesService;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LoadSampleMarketing extends Command
{
    protected $signature = 'retail:sample-marketing {company}';

    protected $description = 'Добавить вымышленные кампании, расходы и атрибуцию к локальным тестовым данным';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Только local/testing.');

            return self::FAILURE;
        }
        $company = Company::withoutGlobalScopes()->find($this->argument('company'));
        $owner = $company ? User::where('company_id', $company->id)->whereHas('role', fn ($q) => $q->where('name', 'owner'))->first() : null;
        if (! $owner || $company->is_demo) {
            $this->error('Нужна обычная компания с владельцем.');

            return self::FAILURE;
        }
        $context = app(TenantContext::class);
        $previousTenant = $context->id();
        $previousUser = Auth::user();
        try {
            $context->set($company->id);
            Auth::setUser($owner);
            $loaded = DB::transaction(function () use ($company, $owner) {
                Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
                if (AuditLog::where('action', 'sample_marketing_loaded')->exists()) {
                    return false;
                }
                $locations = InventoryLocation::where('kind', 'store')->where('name', 'like', '[ТЕСТ]%')->orderBy('id')->get();
                $variants = ProductVariant::where('sku', 'like', 'SAMPLE-0-%')->orderBy('id')->get();
                if ($locations->count() < 2 || $variants->count() < 6) {
                    throw new \RuntimeException('Сначала загрузите retail:sample-data.');
                }
                $campaigns = [];
                $today = now($company->timezone);
                foreach (['Instagram', 'Google', 'Influencer'] as $i => $name) {
                    $channel = MarketingChannel::create(['name' => $name.' [ТЕСТ-МАРКЕТИНГ]', 'status' => 'active']);
                    $campaign = MarketingCampaign::create(['channel_id' => $channel->id, 'name' => ['Осенняя коллекция', 'Поиск: базовая одежда', 'Обзор коллекции'][$i].' [ТЕСТ]', 'start_date' => $today->copy()->subDays(140)->toDateString(), 'status' => 'active', 'utm_source' => strtolower($name), 'utm_medium' => 'paid', 'utm_campaign' => 'sample-marketing-'.$i, 'promo_code' => 'SAMPLE-MKT-'.$i]);
                    $campaigns[] = $campaign;
                    foreach ([0, 7] as $days) {
                        app(MarketingSpendService::class)->create(['request_key' => (string) Str::uuid(), 'channel_id' => $channel->id, 'campaign_id' => $campaign->id, 'spent_on' => $today->copy()->subDays($days)->toDateString(), 'amount' => (string) (20000 + 20000 * $i), 'note' => '[ТЕСТ] Вымышленный расход, без рекламного API.']);
                    }
                }
                $legacy = Sale::where('campaign_label', 'Учебные продажи')->whereHas('items', fn ($q) => $q->where('sku', 'like', 'SAMPLE-%'))->whereDoesntHave('attribution')->latest('id')->limit(60)->get();
                foreach ($legacy as $i => $sale) {
                    app(MarketingAttributionService::class)->confirmHistorical($sale, $campaigns[$i % 3]->id);
                }
                foreach ($campaigns as $i => $campaign) {
                    for ($j = 0; $j < 3; $j++) {
                        $customer = Customer::create(['name' => 'Покупатель рекламы '.$i.'-'.$j.' [ТЕСТ]', 'status' => 'active']);
                        for ($n = 0; $n < 2; $n++) {
                            $variant = $variants[($i + $j) % 6];
                            $source = $i === 0 ? ['promo_code' => $campaign->promo_code] : ($i === 1 ? ['utm_source' => $campaign->utm_source, 'utm_medium' => 'paid', 'utm_campaign' => $campaign->utm_campaign, 'utm_content' => 'sample-link'] : ['campaign_id' => $campaign->id]);
                            $sale = app(SalesService::class)->complete($source + ['request_key' => (string) Str::uuid(), 'inventory_location_id' => $locations[($i + $j) % 2]->id, 'salesperson_id' => $owner->id, 'customer_id' => $customer->id, 'discount' => '0', 'payment_method' => 'kaspi', 'campaign_label' => '[ТЕСТ] Маркетинговые продажи', 'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'expected_unit_price' => $variant->selling_price]]]);
                            if ($n === 1 && $j === 0) {
                                app(SalesService::class)->returnItems($sale, ['request_key' => (string) Str::uuid(), 'reason' => 'wrong_size', 'note' => '[ТЕСТ] Возврат рекламы', 'items' => [['sale_item_id' => $sale->items()->firstOrFail()->id, 'quantity' => 1]]]);
                            }
                        }
                    }
                }
                app(AuditService::class)->record('sample_marketing_loaded', $company, [], ['fictional' => true, 'campaigns' => 3, 'spends' => 6, 'legacy_confirmed' => $legacy->count(), 'new_sales' => 18, 'returns' => 3]);

                return true;
            }, 3);
            $this->info($loaded ? 'В «'.$company->name.'» добавлены 3 тестовые кампании, 6 расходов, 18 продаж и 3 возврата.' : 'Тестовый маркетинг уже загружен.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            report($e);
            $this->error('Загрузка отменена: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            $previousTenant === null ? $context->clear() : $context->set($previousTenant);
            $previousUser ? Auth::setUser($previousUser) : Auth::forgetUser();
        }
    }
}
