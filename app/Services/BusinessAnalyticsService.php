<?php

namespace App\Services;

use App\Models\Company;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use App\Models\Store;
use App\Models\User;
use App\Support\AnalyticsPeriod;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class BusinessAnalyticsService
{
    private function saleLines()
    {
        return SaleItem::query()->join('sales as s', fn ($join) => $join->on('s.id', '=', 'sale_items.sale_id')->on('s.company_id', '=', 'sale_items.company_id'))->where('s.status', 'completed');
    }

    public function events(AnalyticsPeriod $period): Builder
    {
        $sales = $this->saleLines()->where('s.sold_at', '>=', $period->start)->where('s.sold_at', '<', $period->end)
            ->when($period->store, fn ($q) => $q->where('s.store_id', $period->store))
            ->selectRaw("s.id as sale_id, s.store_id, s.salesperson_id, s.customer_id, sale_items.product_variant_id, sale_items.size, sale_items.color, s.sold_at as event_at, 'sale' as kind, sale_items.quantity as units_sold, 0 as units_returned, sale_items.total as revenue, sale_items.cogs, sale_items.gross_profit as profit, sale_items.discount, 0 as refunded");
        $returns = SaleReturnItem::query()
            ->join('sale_returns as r', fn ($j) => $j->on('r.id', '=', 'sale_return_items.sale_return_id')->on('r.company_id', '=', 'sale_return_items.company_id'))
            ->join('sale_items as i', fn ($j) => $j->on('i.id', '=', 'sale_return_items.sale_item_id')->on('i.company_id', '=', 'sale_return_items.company_id'))
            ->join('sales as s', fn ($j) => $j->on('s.id', '=', 'r.sale_id')->on('s.id', '=', 'i.sale_id')->on('s.company_id', '=', 'r.company_id'))
            ->where('r.status', 'completed')->where('s.status', 'completed')->where('r.returned_at', '>=', $period->start)->where('r.returned_at', '<', $period->end)
            ->when($period->store, fn ($q) => $q->where('s.store_id', $period->store))
            ->selectRaw("s.id as sale_id, s.store_id, s.salesperson_id, s.customer_id, i.product_variant_id, i.size, i.color, r.returned_at as event_at, 'return' as kind, 0 as units_sold, sale_return_items.quantity as units_returned, -sale_return_items.amount as revenue, -sale_return_items.cogs as cogs, -sale_return_items.gross_profit as profit, 0 as discount, sale_return_items.amount as refunded");

        return DB::query()->fromSub($sales->toBase()->unionAll($returns->toBase()), 'events');
    }

    private function totalsExpression(): string
    {
        return "COALESCE(SUM(revenue),0) as revenue, COALESCE(SUM(cogs),0) as cogs, COALESCE(SUM(profit),0) as profit, COALESCE(SUM(units_sold),0) as units_sold, COALESCE(SUM(units_returned),0) as units_returned, COALESCE(SUM(discount),0) as discount, COALESCE(SUM(refunded),0) as refunded, COUNT(DISTINCT CASE WHEN kind='sale' THEN sale_id END) as transactions";
    }

    public function summary(AnalyticsPeriod $period): array
    {
        $row = (array) $this->events($period)->selectRaw($this->totalsExpression())->first();

        return array_map(fn ($v) => (int) $v, $row);
    }

    private function grouped(AnalyticsPeriod $period, string $column): Builder
    {
        return $this->events($period)->select($column)->selectRaw($this->totalsExpression())->groupBy($column);
    }

    public function customerCounts(AnalyticsPeriod $period): array
    {
        $first = Sale::whereNotNull('customer_id')->where('sold_at', '<=', $period->asOf)->select('customer_id')->selectRaw('MIN(sold_at) as first_sale')->groupBy('customer_id');
        $row = Sale::joinSub($first, 'firsts', fn ($j) => $j->on('firsts.customer_id', '=', 'sales.customer_id'))
            ->where('sold_at', '>=', $period->start)->where('sold_at', '<', $period->end)->when($period->store, fn ($q) => $q->where('store_id', $period->store))
            ->selectRaw('COUNT(DISTINCT CASE WHEN firsts.first_sale >= ? THEN sales.customer_id END) as new_customers, COUNT(DISTINCT CASE WHEN firsts.first_sale < ? THEN sales.customer_id END) as repeat_customers', [$period->start, $period->start])->first();

        return ['new' => (int) $row->new_customers, 'repeat' => (int) $row->repeat_customers];
    }

    private function movements(AnalyticsPeriod $period)
    {
        return InventoryMovement::where('inventory_movements.created_at', '<=', $period->asOf)->when($period->store, fn ($q) => $q->whereHas('location', fn ($q) => $q->where('store_id', $period->store)));
    }

    public function stockSummary(AnalyticsPeriod $period): array
    {
        $row = $this->movements($period)->selectRaw('COALESCE(SUM(quantity),0) as stock, COALESCE(SUM(reserved_quantity),0) as reserved, COALESCE(SUM(cost_total),0) as stock_value')->first();

        return ['stock' => (int) $row->stock, 'reserved' => (int) $row->reserved, 'stock_value' => (int) $row->stock_value];
    }

    private function stockByVariant(AnalyticsPeriod $period)
    {
        return $this->movements($period)->select('product_variant_id')
            ->selectRaw("SUM(quantity) as on_hand, SUM(reserved_quantity) as reserved, SUM(cost_total) as stock_value, MIN(CASE WHEN quantity>0 THEN created_at END) as first_stock_at, SUM(CASE WHEN created_at < ? THEN quantity ELSE 0 END) as opening_stock, SUM(CASE WHEN created_at >= ? AND created_at < ? AND quantity>0 AND type<>'return' AND (type<>'transfer_in' OR ?) THEN quantity ELSE 0 END) as inbound", [$period->start, $period->start, $period->end, (int) ($period->store !== null)])
            ->groupBy('product_variant_id');
    }

    private function lastSales(AnalyticsPeriod $period, bool $byLocation = false)
    {
        $query = $this->saleLines()->where('s.sold_at', '<=', $period->asOf)->when($period->store, fn ($q) => $q->where('s.store_id', $period->store))->select('sale_items.product_variant_id')->selectRaw('MAX(s.sold_at) as last_sale_at')->groupBy('sale_items.product_variant_id');
        if ($byLocation) {
            $query->addSelect('s.inventory_location_id')->groupBy('s.inventory_location_id');
        }

        return $query;
    }

    public function products(AnalyticsPeriod $period, Company $company, string $search = '', ?string $classification = null): Builder
    {
        $query = ProductVariant::join('products as p', fn ($j) => $j->on('p.id', '=', 'product_variants.product_id')->on('p.company_id', '=', 'product_variants.company_id'))
            ->whereNull('p.deleted_at')
            ->leftJoin('categories as cat', fn ($j) => $j->on('cat.id', '=', 'p.category_id')->on('cat.company_id', '=', 'p.company_id'))
            ->leftJoinSub($this->grouped($period, 'product_variant_id'), 'activity', fn ($j) => $j->on('activity.product_variant_id', '=', 'product_variants.id'))
            ->leftJoinSub($this->stockByVariant($period), 'stock', fn ($j) => $j->on('stock.product_variant_id', '=', 'product_variants.id'))
            ->leftJoinSub($this->lastSales($period), 'lasts', fn ($j) => $j->on('lasts.product_variant_id', '=', 'product_variants.id'))
            ->select('product_variants.id', 'product_variants.product_id', 'product_variants.sku', 'product_variants.size', 'product_variants.color', 'product_variants.status', 'product_variants.selling_price', 'p.name as product_name', 'cat.name as category_name', 'lasts.last_sale_at', 'stock.first_stock_at')
            ->selectRaw('COALESCE(stock.on_hand,0) as on_hand, COALESCE(stock.reserved,0) as reserved, COALESCE(stock.on_hand,0)-COALESCE(stock.reserved,0) as available, COALESCE(stock.stock_value,0) as stock_value, COALESCE(stock.opening_stock,0)+COALESCE(stock.inbound,0) as supply');
        foreach (['revenue', 'cogs', 'profit', 'units_sold', 'units_returned', 'transactions'] as $field) {
            $query->selectRaw('COALESCE(activity.'.$field.',0) as '.$field);
        }
        $query->selectRaw('COALESCE(activity.units_sold,0)-COALESCE(activity.units_returned,0) as net_units')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('product_variants.sku', 'like', '%'.$search.'%')->orWhere('p.name', 'like', '%'.$search.'%')));
        $metrics = DB::query()->fromSub($query, 'metrics')->select('metrics.*')->selectRaw("CASE WHEN on_hand>0 AND COALESCE(last_sale_at,first_stock_at) <= ? THEN 'DEAD' WHEN net_units*30 >= ? THEN 'FAST' WHEN net_units*30 >= ? THEN 'NORMAL' ELSE 'SLOW' END as classification", [$period->asOf->subDays($company->analytics_dead_days), $company->analytics_fast_units * $period->days, $company->analytics_normal_units * $period->days]);

        return DB::query()->fromSub($metrics, 'products_report')->when($classification, fn ($q) => $q->where('classification', $classification));
    }

    private function stockPairs(AnalyticsPeriod $period): Builder
    {
        $variants = ProductVariant::join('products as p', fn ($j) => $j->on('p.id', '=', 'product_variants.product_id')->on('p.company_id', '=', 'product_variants.company_id'))->whereNull('p.deleted_at')
            ->select('product_variants.id', 'product_variants.sku', 'product_variants.size', 'product_variants.color', 'product_variants.status', 'product_variants.reorder_point', 'product_variants.safety_stock', 'product_variants.lead_time_days', 'product_variants.selling_price', 'p.name as product_name', 'p.status as product_status');
        $stock = $this->movements($period)->select('inventory_location_id', 'product_variant_id')->selectRaw('SUM(quantity) as on_hand, SUM(reserved_quantity) as reserved, SUM(cost_total) as stock_value, MIN(CASE WHEN quantity>0 THEN created_at END) as first_stock_at')->groupBy('inventory_location_id', 'product_variant_id');
        $query = InventoryLocation::crossJoinSub($variants, 'v')
            ->leftJoinSub($stock, 'stock', fn ($j) => $j->on('stock.inventory_location_id', '=', 'inventory_locations.id')->on('stock.product_variant_id', '=', 'v.id'))
            ->leftJoinSub($this->lastSales($period, true), 'local_sales', fn ($j) => $j->on('local_sales.inventory_location_id', '=', 'inventory_locations.id')->on('local_sales.product_variant_id', '=', 'v.id'))
            ->leftJoinSub($this->lastSales($period), 'global_sales', fn ($j) => $j->on('global_sales.product_variant_id', '=', 'v.id'))
            ->when($period->store, fn ($q) => $q->where('inventory_locations.store_id', $period->store))
            ->select('v.*', 'inventory_locations.id as location_id', 'inventory_locations.name as location_name', 'inventory_locations.kind', 'inventory_locations.status as location_status', 'inventory_locations.store_id', 'stock.first_stock_at')
            ->selectRaw("COALESCE(stock.on_hand,0) as on_hand, COALESCE(stock.reserved,0) as reserved, COALESCE(stock.on_hand,0)-COALESCE(stock.reserved,0) as available, COALESCE(stock.stock_value,0) as stock_value, CASE WHEN inventory_locations.kind='store' THEN local_sales.last_sale_at ELSE global_sales.last_sale_at END as last_sale_at");

        return DB::query()->fromSub($query, 'stock_pairs');
    }

    public function lowStock(AnalyticsPeriod $period, string $search = ''): Builder
    {
        return $this->stockPairs($period)->where('location_status', 'active')->where('status', 'active')->where('product_status', 'active')->where('reorder_point', '>', 0)->whereColumn('available', '<=', 'reorder_point')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('sku', 'like', '%'.$search.'%')->orWhere('product_name', 'like', '%'.$search.'%')));
    }

    public function deadStock(AnalyticsPeriod $period, Company $company, string $search = ''): Builder
    {
        return $this->stockPairs($period)->where('on_hand', '>', 0)->whereRaw('COALESCE(last_sale_at,first_stock_at) <= ?', [$period->asOf->subDays($company->analytics_dead_days)])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('sku', 'like', '%'.$search.'%')->orWhere('product_name', 'like', '%'.$search.'%')));
    }

    public function stores(AnalyticsPeriod $period, Company $company)
    {
        $stock = InventoryMovement::join('inventory_locations as l', fn ($j) => $j->on('l.id', '=', 'inventory_movements.inventory_location_id')->on('l.company_id', '=', 'inventory_movements.company_id'))
            ->where('inventory_movements.created_at', '<=', $period->asOf)->whereNotNull('l.store_id')->select('l.store_id')->selectRaw('SUM(cost_total) as stock_value')->groupBy('l.store_id');
        $dead = $this->deadStock($period, $company)->whereNotNull('store_id')->select('store_id')->selectRaw('COUNT(*) as dead_positions')->groupBy('store_id');
        $query = Store::leftJoinSub($this->grouped($period, 'store_id'), 'store_now', fn ($j) => $j->on('store_now.store_id', '=', 'stores.id'))
            ->leftJoinSub($this->grouped($period->previous(), 'store_id'), 'store_previous', fn ($j) => $j->on('store_previous.store_id', '=', 'stores.id'))
            ->leftJoinSub($stock, 'stock', fn ($j) => $j->on('stock.store_id', '=', 'stores.id'))
            ->leftJoinSub($dead, 'dead', fn ($j) => $j->on('dead.store_id', '=', 'stores.id'))
            ->select('stores.*')->selectRaw('COALESCE(stock.stock_value,0) as stock_value, COALESCE(store_previous.revenue,0) as previous_revenue, COALESCE(dead.dead_positions,0) as dead_positions')
            ->when($period->store, fn ($q) => $q->where('stores.id', $period->store));
        foreach (['revenue', 'cogs', 'profit', 'transactions', 'units_sold', 'units_returned', 'discount', 'refunded'] as $field) {
            $query->selectRaw('COALESCE(store_now.'.$field.',0) as '.$field);
        }

        return $query;
    }

    public function employees(AnalyticsPeriod $period)
    {
        $tenant = app(TenantContext::class)->id() ?? 0;
        $query = User::where('users.company_id', $tenant)->where(fn ($q) => $q->whereHas('role.permissions', fn ($q) => $q->where('permissions.name', 'manage_sales'))->orWhereExists(fn ($q) => $q->selectRaw('1')->from('sales')->whereColumn('sales.salesperson_id', 'users.id')->where('sales.company_id', $tenant)))
            ->leftJoinSub($this->grouped($period, 'salesperson_id'), 'activity', fn ($j) => $j->on('activity.salesperson_id', '=', 'users.id'))->select('users.id', 'users.name');
        foreach (['revenue', 'cogs', 'profit', 'transactions', 'units_sold', 'units_returned', 'discount', 'refunded'] as $field) {
            $query->selectRaw('COALESCE(activity.'.$field.',0) as '.$field);
        }

        return $query;
    }

    private function stockoutDays(AnalyticsPeriod $period, string $dimension): Builder
    {
        $calendar = null;
        for ($day = CarbonImmutable::parse($period->from, $period->timezone); $day->toDateString() <= $period->to; $day = $day->addDay()) {
            $cut = $day->addDay()->utc()->min($period->asOf);
            $date = DB::query()->selectRaw('? as cutoff, ? as inclusive', [$cut->format('Y-m-d H:i:s'), (int) $cut->equalTo($period->asOf)]);
            if ($calendar === null) {
                $calendar = $date;
            } else {
                $calendar->unionAll($date);
            }
        }
        $movements = $this->movements($period)->select('product_variant_id', 'quantity', 'reserved_quantity', 'created_at');
        $balances = ProductVariant::where('product_variants.status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'))
            ->crossJoinSub($calendar, 'calendar')
            ->where(fn ($q) => $q->whereColumn('product_variants.created_at', '<', 'calendar.cutoff')->orWhere(fn ($q) => $q->where('calendar.inclusive', 1)->whereColumn('product_variants.created_at', '=', 'calendar.cutoff')))
            ->leftJoinSub($movements, 'm', fn ($j) => $j->on('m.product_variant_id', '=', 'product_variants.id')->where(fn ($q) => $q->whereColumn('m.created_at', '<', 'calendar.cutoff')->orWhere(fn ($q) => $q->where('calendar.inclusive', 1)->whereColumn('m.created_at', '=', 'calendar.cutoff'))))
            ->selectRaw('product_variants.'.$dimension.' as dimension, product_variants.id, calendar.cutoff, COALESCE(SUM(m.quantity),0)-COALESCE(SUM(m.reserved_quantity),0) as available')
            ->groupBy('product_variants.'.$dimension, 'product_variants.id', 'calendar.cutoff');

        return DB::query()->fromSub($balances, 'observations')->select('dimension')->selectRaw('COUNT(*) as sku_days, SUM(CASE WHEN available<=0 THEN 1 ELSE 0 END) as stockout_days')->groupBy('dimension');
    }

    public function dimensions(AnalyticsPeriod $period, string $dimension): Builder
    {
        if (! in_array($dimension, ['size', 'color'], true)) {
            throw new \InvalidArgumentException('Unknown dimension');
        }
        $stock = $this->movements($period)->join('product_variants as v', fn ($j) => $j->on('v.id', '=', 'inventory_movements.product_variant_id')->on('v.company_id', '=', 'inventory_movements.company_id'))
            ->selectRaw('v.'.$dimension.' as dimension')->selectRaw('SUM(quantity) as on_hand, SUM(cost_total) as stock_value')->groupBy('v.'.$dimension);
        $activity = $this->events($period)->selectRaw($dimension.' as dimension')->selectRaw($this->totalsExpression())->groupBy($dimension);
        $outages = $this->stockoutDays($period, $dimension);
        $keys = DB::query()->fromSub($activity, 'a')->select('dimension')->union(DB::query()->fromSub($stock, 's')->select('dimension'))->union(DB::query()->fromSub($outages, 'o')->select('dimension'));

        return DB::query()->fromSub($keys, 'keys')->leftJoinSub($activity, 'activity', fn ($j) => $j->on('activity.dimension', '=', 'keys.dimension'))
            ->leftJoinSub($stock, 'stock', fn ($j) => $j->on('stock.dimension', '=', 'keys.dimension'))->leftJoinSub($outages, 'outages', fn ($j) => $j->on('outages.dimension', '=', 'keys.dimension'))->select('keys.dimension')
            ->selectRaw('COALESCE(activity.units_sold,0) as units_sold, COALESCE(activity.units_returned,0) as units_returned, COALESCE(activity.revenue,0) as revenue, COALESCE(activity.profit,0) as profit, COALESCE(stock.on_hand,0) as on_hand, COALESCE(stock.stock_value,0) as stock_value, COALESCE(outages.sku_days,0) as sku_days, COALESCE(outages.stockout_days,0) as stockout_days');
    }

    public function daily(AnalyticsPeriod $period): array
    {
        $expression = $period->dayExpression(DB::getDriverName());
        $rows = $this->events($period)->selectRaw($expression.' as day')->selectRaw($this->totalsExpression())->groupByRaw($expression)->orderBy('day')->get()->keyBy('day');
        $days = [];
        for ($day = CarbonImmutable::parse($period->from, $period->timezone); $day->toDateString() <= $period->to; $day = $day->addDay()) {
            $row = $rows->get($day->toDateString());
            $revenue = (int) ($row->revenue ?? 0);
            $transactions = (int) ($row->transactions ?? 0);
            $days[] = ['date' => $day->toDateString(), 'label' => $day->format('d.m'), 'revenue' => $revenue, 'profit' => (int) ($row->profit ?? 0), 'transactions' => $transactions, 'average' => $transactions ? intdiv($revenue, $transactions) : null];
        }

        return $days;
    }
}
