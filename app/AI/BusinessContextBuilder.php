<?php

namespace App\AI;

use App\Demo\DemoClock;
use App\Models\Company;
use App\Models\ProductVariant;
use App\Services\BusinessAnalyticsService;
use App\Services\MarketingAnalyticsService;
use App\Services\RecommendationService;
use App\Support\AnalyticsPeriod;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;

class BusinessContextBuilder
{
    public function __construct(private BusinessAnalyticsService $analytics, private MarketingAnalyticsService $marketing, private RecommendationService $rules) {}

    public function build(Company $company, string $intent, bool $daily = false): array
    {
        if (app(TenantContext::class)->id() !== $company->id) {
            throw new LogicException('A matching tenant is required.');
        }

        return DB::transaction(function () use ($company, $intent, $daily) {
            $now = DemoClock::now($company);
            $to = $now->subDay();
            $from = $daily ? $to : $to->subDays(29);
            $period = new AnalyticsPeriod($from->toDateString(), $to->toDateString(), $company->timezone, asOf: $now->utc());
            $current = $this->analytics->summary($period);
            $previous = $this->analytics->summary($period->previous());
            $facts = [];
            $actions = [];
            $add = function (string $label, string $text, array $metrics) use (&$facts): string {
                $id = 'f'.(count($facts) + 1);
                $facts[] = compact('id', 'label', 'text', 'metrics');

                return $id;
            };
            $action = function (string $code, string $text, string $fact, string $route) use (&$actions): void {
                $actions[] = ['id' => 'a'.(count($actions) + 1), 'code' => $code, 'text' => $text, 'fact' => $fact, 'route' => $route];
            };
            $add('Выручка', Money::format($current['revenue']), ['revenue' => $current['revenue'], 'previous_revenue' => $previous['revenue']]);
            $profit = $add('Валовая прибыль', Money::format($current['profit']), ['gross_profit' => $current['profit'], 'previous_gross_profit' => $previous['profit']]);
            $add('Чеки и возвраты', $current['transactions'].' чеков · возвраты '.Money::format($current['refunded']), ['transactions' => $current['transactions'], 'refunded' => $current['refunded']]);
            $delta = $current['profit'] - $previous['profit'];
            $explanation = 'Валовая прибыль '.($delta < 0 ? 'снизилась на ' : 'выросла на ').Money::format(abs($delta)).' относительно предыдущего равного периода. Это выручка за вычетом себестоимости, с учётом возвратов, до расходов бизнеса.';
            if ($delta === 0) {
                $explanation = 'Валовая прибыль не изменилась относительно предыдущего равного периода. При отсутствии операций выводов о динамике недостаточно.';
            }
            if ($intent === 'profit' || $daily) {
                $add('Из чего складывается изменение', 'Выручка: '.Money::format($current['revenue'] - $previous['revenue']).' · себестоимость: '.Money::format($current['cogs'] - $previous['cogs']), ['revenue_delta' => $current['revenue'] - $previous['revenue'], 'cogs_delta' => $current['cogs'] - $previous['cogs'], 'profit_delta' => $delta]);
                if ($current['transactions'] || $previous['transactions']) {
                    $action('compare', 'Сравните продажи, себестоимость и возвраты в отчёте. Эти данные показывают вклад в изменение прибыли, но не доказывают его причину.', $profit, 'dashboard');
                }
            }
            if (in_array($intent, ['stores', 'employees'], true) || $daily) {
                $employees = $intent === 'employees';
                $rows = $employees ? $this->analytics->employees($period)->orderByDesc('profit')->orderBy('users.id')->limit(8)->get() : $this->analytics->stores($period, $company)->orderBy('profit')->orderBy('stores.id')->limit(8)->get();
                foreach ($rows as $row) {
                    $metrics = ['revenue' => (int) $row->revenue, 'gross_profit' => (int) $row->profit, 'transactions' => (int) $row->transactions, 'discount' => (int) $row->discount];
                    if (! $employees) {
                        $metrics['previous_revenue'] = (int) $row->previous_revenue;
                    }
                    $id = $add($row->name, 'Выручка '.Money::format($row->revenue).' · валовая прибыль '.Money::format($row->profit).' · '.$row->transactions.' чеков', $metrics);
                    if (! $employees && $row->revenue < $row->previous_revenue) {
                        $action('store_decline', 'Проверьте снижение выручки: '.$row->name.'. Сравните число чеков, ассортимент и остатки.', $id, 'analytics.stores');
                    }
                }
                if (! $daily) {
                    $explanation = $employees ? 'До восьми продавцов упорядочены по валовой прибыли, от большей к меньшей. На результат влияют ассортимент, скидки, возвраты и число смен.' : 'До восьми магазинов упорядочены по валовой прибыли, от меньшей к большей. Аренда и другие операционные расходы здесь не учтены.';
                }
            }
            if ($intent === 'marketing' || $daily) {
                $rows = $this->marketing->report($period, 'campaigns')->whereRaw('(COALESCE(activity.orders,0) > 0 OR COALESCE(spend.spend,0) > 0 OR COALESCE(activity.profit,0) <> 0)')->orderByRaw('(COALESCE(activity.profit,0) - COALESCE(spend.spend,0)) ASC')->orderBy('id')->limit(8)->get();
                foreach ($rows as $row) {
                    $net = (int) $row->profit - (int) $row->spend;
                    $id = $add($row->name, 'Выручка '.Money::format($row->revenue).' · реклама '.Money::format($row->spend).' · прибыль после рекламы '.Money::format($net), ['revenue' => (int) $row->revenue, 'gross_profit' => (int) $row->profit, 'spend' => (int) $row->spend, 'marketing_profit' => $net]);
                    if ($net < 0) {
                        $action('marketing_loss', 'Проверьте расходы и атрибуцию кампании «'.$row->name.'» перед изменением бюджета.', $id, 'marketing.index');
                    }
                }
                if (! $daily) {
                    $explanation = 'До восьми кампаний упорядочены по прибыли после рекламы, от меньшей к большей. Учитываются только продажи с привязанным источником; это не чистая прибыль бизнеса.';
                }
            }
            if (in_array($intent, ['reorder', 'transfer', 'discount', 'dead'], true)) {
                $types = match ($intent) {
                    'reorder' => ['REORDER'], 'transfer' => ['TRANSFER'], 'discount' => ['DISCOUNT'], default => ['DEAD_STOCK']
                };
                $top = collect();
                $count = 0;
                $rank = in_array($intent, ['reorder', 'transfer'], true) ? 'quantity' : 'stock_value';
                ProductVariant::with('product')->where('status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'))->chunkById(200, function ($variants) use ($company, $now, $types, $rank, &$top, &$count) {
                    $rows = collect($this->rules->evaluate($variants, $company, $now->utc())['suggestions'])->whereIn('type', $types);
                    $count += $rows->count();
                    $top = $top->concat($rows)->sortByDesc($rank)->take(8);
                });
                foreach ($top as $row) {
                    $detail = $row['name'].' · '.$row['sku'].' · '.$row['location'];
                    $text = 'Доступно '.$row['available'].' · продано за 30 полных дней '.$row['net'].' · стоимость остатка '.Money::format($row['stock_value']);
                    $id = $add($detail, $text, array_intersect_key($row, array_flip(['type', 'available', 'net', 'stock_value', 'quantity', 'discount', 'target', 'age'])));
                    $proposal = RecommendationService::TYPES[$row['type']].': '.$detail;
                    if ($row['quantity'] > 0) {
                        $proposal .= ' · '.$row['quantity'].' шт.';
                    }
                    if ($row['source']) {
                        $proposal .= ' из '.$row['source'];
                    }
                    if ($row['discount']) {
                        $proposal .= ' · '.$row['discount'].'%';
                    }
                    $action(strtolower($row['type']), rtrim($proposal, '.').'. '.$row['reason'], $id, 'recommendations.index');
                }
                $explanation = $count ? 'Найдено рекомендаций: '.$count.'. Показаны до восьми '.($rank === 'quantity' ? 'с наибольшим дефицитом' : 'с наибольшей стоимостью остатка').'. Спрос рассчитан за 30 полных дней, остатки — на момент среза. Все действия требуют вашей проверки.' : 'По текущим остаткам и спросу подходящих рекомендаций нет. Проверьте историю продаж и пороги SKU.';
            }
            if ($daily) {
                $low = $this->analytics->lowStock($period)->count();
                $dead = $this->analytics->deadStock($period, $company);
                $stock = $this->analytics->stockSummary($period);
                $id = $add('Склад на момент среза', 'Низкий остаток: '.$low.' позиций · залежавшихся: '.(clone $dead)->count().' · заморожено '.Money::format((int) (clone $dead)->sum('stock_value')), ['low_stock_positions' => $low, 'dead_stock_positions' => (clone $dead)->count(), 'dead_stock_value' => (int) (clone $dead)->sum('stock_value'), 'stock_value' => $stock['stock_value']]);
                if ($low) {
                    $action('check_stock', 'Проверьте низкие остатки и возможность перемещения перед закупкой.', $id, 'recommendations.index');
                }
                if ((clone $dead)->count()) {
                    $action('check_dead', 'Разберите залежавшийся ассортимент и оцените уценку.', $id, 'analytics.dead');
                }
            }

            return ['intent' => $daily ? 'daily' : $intent, 'from' => $period->from, 'to' => $period->to, 'as_of' => $now->toIso8601String(), 'timezone' => $company->timezone, 'currency' => $company->currency, 'money_unit' => 'minor', 'facts' => $facts, 'actions' => $actions, 'explanation' => $explanation];
        });
    }

    // An explicit allowlist prevents contact details, names, IDs and raw questions leaving the app.
    public function forProvider(array $context): array
    {
        return array_intersect_key($context, array_flip(['intent', 'from', 'to', 'as_of', 'timezone', 'currency', 'money_unit'])) + [
            'facts' => array_map(fn ($f) => ['id' => $f['id'], 'metrics' => $f['metrics']], $context['facts']),
            'actions' => array_map(fn ($a) => ['id' => $a['id'], 'code' => $a['code'], 'fact' => $a['fact']], $context['actions']),
        ];
    }
}
