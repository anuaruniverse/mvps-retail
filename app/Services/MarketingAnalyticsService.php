<?php

namespace App\Services;

use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Models\MarketingSpend;
use App\Models\Sale;
use App\Models\SaleAttribution;
use App\Models\SaleReturn;
use App\Support\AnalyticsPeriod;
use Illuminate\Support\Facades\DB;

class MarketingAnalyticsService
{
    private function facts(AnalyticsPeriod $p)
    {
        $firsts = Sale::whereNotNull('customer_id')->where('status', 'completed')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('sales as earlier')->whereColumn('earlier.company_id', 'sales.company_id')->whereColumn('earlier.customer_id', 'sales.customer_id')->where('earlier.status', 'completed')->where(fn ($q) => $q->whereColumn('earlier.sold_at', '<', 'sales.sold_at')->orWhere(fn ($q) => $q->whereColumn('earlier.sold_at', '=', 'sales.sold_at')->whereColumn('earlier.id', '<', 'sales.id'))))->select('id');

        return app(BusinessAnalyticsService::class)->events($p)
            ->leftJoinSub(SaleAttribution::select('sale_id', 'channel_id', 'campaign_id'), 'attribution', fn ($j) => $j->on('attribution.sale_id', '=', 'events.sale_id'))
            ->leftJoinSub($firsts, 'firsts', fn ($j) => $j->on('firsts.id', '=', 'events.sale_id'));
    }

    private function totals(): string
    {
        return "COALESCE(SUM(events.revenue),0) as revenue, COALESCE(SUM(events.cogs),0) as cogs, COALESCE(SUM(events.profit),0) as profit, COUNT(DISTINCT CASE WHEN kind='sale' THEN events.sale_id END) as orders, COUNT(DISTINCT CASE WHEN kind='sale' THEN customer_id END) as customers, COUNT(DISTINCT CASE WHEN kind='sale' AND firsts.id IS NOT NULL THEN customer_id END) as new_customers, COALESCE(SUM(CASE WHEN customer_id IS NOT NULL AND firsts.id IS NULL THEN events.revenue ELSE 0 END),0) as repeat_revenue";
    }

    private function spend(AnalyticsPeriod $p)
    {
        return MarketingSpend::whereBetween('spent_on', [$p->from, $p->to]);
    }

    public function summary(AnalyticsPeriod $p): array
    {
        $attributed = (array) $this->facts($p)->whereNotNull('attribution.channel_id')->selectRaw($this->totals())->first();
        $attributed = array_map(fn ($v) => (int) $v, $attributed);
        $attributed['spend'] = (int) $this->spend($p)->sum('amount');
        $attributed['unattributed_revenue'] = app(BusinessAnalyticsService::class)->summary($p)['revenue'] - $attributed['revenue'];
        $attributed['marketing_profit'] = $attributed['profit'] - $attributed['spend'];

        return $attributed;
    }

    public function report(AnalyticsPeriod $p, string $kind)
    {
        if (! in_array($kind, ['campaigns', 'channels'], true)) {
            throw new \InvalidArgumentException('Unknown marketing report');
        }
        $column = $kind === 'campaigns' ? 'campaign_id' : 'channel_id';
        $activity = $this->facts($p)->select('attribution.'.$column)->selectRaw($this->totals())->groupBy('attribution.'.$column);
        $spend = $this->spend($p)->select($column)->selectRaw('SUM(amount) as spend')->groupBy($column);
        // Lifetime value of the distinct customers who bought through this group in this period.
        $cohort = $this->facts($p)->where('kind', 'sale')->whereNotNull('customer_id')->select('attribution.'.$column, 'customer_id')->distinct();
        $lifetimeSales = Sale::whereNotNull('customer_id')->where('sold_at', '<=', $p->asOf)->where('status', 'completed')->select('customer_id')->selectRaw('SUM(total) as revenue')->groupBy('customer_id');
        $lifetimeReturns = SaleReturn::join('sales as s', fn ($j) => $j->on('s.id', '=', 'sale_returns.sale_id')->on('s.company_id', '=', 'sale_returns.company_id'))->where('returned_at', '<=', $p->asOf)->where('sale_returns.status', 'completed')->select('s.customer_id')->selectRaw('SUM(amount) as amount')->groupBy('s.customer_id');
        $ltv = DB::query()->fromSub($cohort, 'cohort')->leftJoinSub($lifetimeSales, 'ls', fn ($j) => $j->on('ls.customer_id', '=', 'cohort.customer_id'))->leftJoinSub($lifetimeReturns, 'lr', fn ($j) => $j->on('lr.customer_id', '=', 'cohort.customer_id'))->select('cohort.'.$column)->selectRaw('SUM(COALESCE(ls.revenue,0)-COALESCE(lr.amount,0)) as ltv_value')->groupBy('cohort.'.$column);
        $model = $kind === 'campaigns' ? MarketingCampaign::query() : MarketingChannel::query();
        $table = $model->getModel()->getTable();
        $q = $model->leftJoinSub($activity, 'activity', fn ($j) => $j->on('activity.'.$column, '=', $table.'.id'))->leftJoinSub($spend, 'spend', fn ($j) => $j->on('spend.'.$column, '=', $table.'.id'))->leftJoinSub($ltv, 'ltv', fn ($j) => $j->on('ltv.'.$column, '=', $table.'.id'))->select($table.'.*')->selectRaw('COALESCE(spend.spend,0) as spend, COALESCE(ltv.ltv_value,0) as ltv_value');
        foreach (['revenue', 'cogs', 'profit', 'orders', 'customers', 'new_customers', 'repeat_revenue'] as $field) {
            $q->selectRaw('COALESCE(activity.'.$field.',0) as '.$field);
        }
        if ($kind === 'campaigns') {
            $q->with('channel');
        }

        return $q;
    }
}
