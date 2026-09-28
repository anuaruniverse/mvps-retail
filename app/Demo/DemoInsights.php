<?php

namespace App\Demo;

use App\Models\Company;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Services\BusinessAnalyticsService;
use App\Services\MarketingAnalyticsService;
use App\Services\RecommendationService;
use App\Support\AnalyticsPeriod;
use Illuminate\Support\Facades\DB;

class DemoInsights
{
    public function read(Company $company): array
    {
        $registry = DB::table('demo_instances')->where('id', 1)->where('company_id', $company->id)->first();
        abort_unless($company->is_demo && $registry, 404);
        $asOf = DemoClock::now($company);
        $month = new AnalyticsPeriod($asOf->startOfMonth()->toDateString(), $asOf->toDateString(), $company->timezone, null, $asOf->utc());
        $full = new AnalyticsPeriod($registry->starts_on, $registry->ends_on, $company->timezone, null, $asOf->utc());
        $products = Product::whereIn('sku_base', array_map(fn ($i) => 'DEMO-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), range(0, 13)))->with('variants.product')->get()->keyBy('sku_base');
        $balances = InventoryMovement::whereIn('product_variant_id', $products->flatMap(fn ($p) => $p->variants)->pluck('id'))->select('product_variant_id')->selectRaw('SUM(quantity) as stock, SUM(cost_total) as value')->groupBy('product_variant_id')->get()->keyBy('product_variant_id');
        $sizes = app(BusinessAnalyticsService::class)->products($month, $company, 'DEMO-000')->get();
        $marketing = app(MarketingAnalyticsService::class)->report($full, 'campaigns')->get()->keyBy('utm_campaign');
        $employees = app(BusinessAnalyticsService::class)->employees($month)->get()->keyBy('name');
        $slowStore = Store::where('name', 'Abu Dhabi Plaza')->firstOrFail();
        $current = new AnalyticsPeriod($month->from, $month->to, $month->timezone, $slowStore->id, $month->asOf);
        $priorEnd = $asOf->startOfMonth()->subDay();
        $prior = new AnalyticsPeriod($priorEnd->startOfMonth()->toDateString(), $priorEnd->toDateString(), $month->timezone, $slowStore->id, $month->asOf);
        $storeNow = app(BusinessAnalyticsService::class)->summary($current);
        $storeBefore = app(BusinessAnalyticsService::class)->summary($prior);
        $curve = SaleItem::join('sales as s', fn ($j) => $j->on('s.id', '=', 'sale_items.sale_id')->on('s.company_id', '=', 'sale_items.company_id'))->where('s.sold_at', '>=', $month->start)->where('s.sold_at', '<', $month->end)->where('s.campaign_label', 'DEMO H')->select('sale_items.size')->selectRaw('SUM(sale_items.quantity) as units')->groupBy('sale_items.size')->pluck('units', 'size');
        $recommendations = app(RecommendationService::class)->evaluate($products->flatMap(fn ($p) => $p->variants), $company, $asOf->utc())['suggestions'];
        $stockout = Sale::where('campaign_label', 'DEMO I')->selectRaw('COUNT(*) as transactions, MAX(sold_at) as last_sale')->first();

        return compact('registry', 'month', 'full', 'products', 'balances', 'sizes', 'marketing', 'employees', 'slowStore', 'storeNow', 'storeBefore', 'curve', 'stockout', 'recommendations') + ['counts' => ['products' => Product::count(), 'variants' => ProductVariant::count(), 'sales' => Sale::count(), 'customers' => Customer::count()]];
    }
}
