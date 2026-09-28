<?php

namespace App\DataTransfer;

use App\Demo\DemoClock;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Models\MarketingSpend;
use App\Models\ProductVariant;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\BusinessAnalyticsService;
use App\Services\MarketingAnalyticsService;
use App\Support\AnalyticsPeriod;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ExportBuilder
{
    public const TYPES = [
        'products' => ['Каталог и SKU', 'manage_products'], 'inventory' => ['Текущие остатки', 'manage_inventory'],
        'customers' => ['Клиенты', 'manage_customers'], 'sales' => ['Продажи по строкам', 'manage_sales'],
        'marketing_spend' => ['Расходы на маркетинг', 'manage_marketing'],
        'profit' => ['Выручка и прибыль по дням', 'view_dashboard'], 'product_performance' => ['Эффективность товаров', 'view_dashboard'],
        'dead_stock' => ['Залежавшиеся остатки', 'view_dashboard'], 'stores' => ['Магазины', 'view_dashboard'],
        'employees' => ['Продавцы', 'view_dashboard'], 'marketing' => ['Результаты кампаний', 'manage_marketing'],
        'locations' => ['Справочник магазинов и складов', 'manage_inventory|manage_sales'], 'categories' => ['Справочник категорий', 'manage_products'],
        'brands' => ['Справочник брендов', 'manage_products'], 'salespeople' => ['Справочник продавцов', 'manage_sales'],
        'channels' => ['Справочник каналов', 'manage_marketing'], 'campaigns' => ['Справочник кампаний', 'manage_marketing'],
    ];

    public function authorize(string $kind): void
    {
        abort_unless(isset(self::TYPES[$kind]), 404);
        abort_unless(Auth::user() && (int) Auth::user()->company_id === app(TenantContext::class)->id() && self::allowed(self::TYPES[$kind][1]), 403);
    }

    public static function allowed(string $permissions): bool
    {
        foreach (explode('|', $permissions) as $permission) {
            if (Auth::user()?->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    public function build(string $kind, string $from, string $to): array
    {
        $this->authorize($kind);
        $company = Auth::user()->company;
        $period = new AnalyticsPeriod($from, $to, $company->timezone, asOf: DemoClock::now($company)->utc());
        $analytics = app(BusinessAnalyticsService::class);
        $money = fn ($v) => Money::input((int) $v);
        $rows = match ($kind) {
            'products' => ProductVariant::with('product')->whereHas('product')->orderBy('id')->limit(10001)->get()->map(fn ($v) => ['id' => $v->id, 'sku_base' => $v->product->sku_base, 'name' => $v->product->name, 'sku' => $v->sku, 'size' => $v->size, 'color' => $v->color, 'purchase_price' => $money($v->purchase_price), 'selling_price' => $money($v->selling_price), 'barcode' => $v->barcode, 'category_id' => $v->product->category_id, 'brand_id' => $v->product->brand_id, 'season' => $v->product->season, 'reorder_point' => $v->reorder_point, 'safety_stock' => $v->safety_stock, 'lead_time_days' => $v->lead_time_days, 'status' => $v->status])->all(),
            'inventory' => $this->inventory(),
            'customers' => Customer::orderBy('id')->limit(10001)->get(['id', 'name', 'phone', 'email', 'birthday', 'gender', 'status'])->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'phone' => $r->phone, 'email' => $r->email, 'birthday' => $r->birthday?->format('Y-m-d'), 'gender' => $r->gender, 'status' => $r->status])->all(),
            'sales' => $this->sales($period),
            'marketing_spend' => MarketingSpend::whereBetween('spent_on', [$from, $to])->orderBy('id')->limit(10001)->get()->map(fn ($r) => ['id' => $r->id, 'spent_on' => $r->spent_on, 'channel_id' => $r->channel_id, 'campaign_id' => $r->campaign_id, 'amount' => $money($r->amount), 'note' => $r->note])->all(),
            'profit' => $analytics->daily($period),
            'product_performance' => $analytics->products($period, $company)->orderBy('id')->limit(10001)->get()->map(fn ($r) => ['sku' => $r->sku, 'name' => $r->product_name, 'revenue' => $money($r->revenue), 'cogs' => $money($r->cogs), 'gross_profit' => $money($r->profit), 'units_sold' => $r->units_sold, 'units_returned' => $r->units_returned, 'available' => $r->available, 'classification' => $r->classification])->all(),
            'dead_stock' => $analytics->deadStock($period, $company)->orderByDesc('stock_value')->limit(10001)->get()->map(fn ($r) => ['sku' => $r->sku, 'location_id' => $r->location_id, 'location' => $r->location_name, 'on_hand' => $r->on_hand, 'reserved' => $r->reserved, 'stock_value' => $money($r->stock_value), 'last_sale_at' => $r->last_sale_at])->all(),
            'stores' => $analytics->stores($period, $company)->orderBy('stores.id')->limit(10001)->get()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'revenue' => $money($r->revenue), 'gross_profit' => $money($r->profit), 'transactions' => $r->transactions, 'stock_value' => $money($r->stock_value)])->all(),
            'employees' => $analytics->employees($period)->orderBy('users.id')->limit(10001)->get()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'revenue' => $money($r->revenue), 'gross_profit' => $money($r->profit), 'transactions' => $r->transactions, 'discount' => $money($r->discount)])->all(),
            'marketing' => app(MarketingAnalyticsService::class)->report($period, 'campaigns')->orderBy('marketing_campaigns.id')->limit(10001)->get()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'revenue' => $money($r->revenue), 'gross_profit' => $money($r->profit), 'spend' => $money($r->spend), 'marketing_profit' => $money($r->profit - $r->spend), 'orders' => $r->orders])->all(),
            'locations' => InventoryLocation::orderBy('id')->limit(10001)->get(['id', 'name', 'kind', 'status'])->toArray(),
            'categories' => Category::orderBy('id')->limit(10001)->get(['id', 'name'])->toArray(),
            'brands' => Brand::orderBy('id')->limit(10001)->get(['id', 'name'])->toArray(),
            'salespeople' => User::where('company_id', app(TenantContext::class)->id())->whereHas('role.permissions', fn ($q) => $q->where('permissions.name', 'manage_sales'))->orderBy('id')->limit(10001)->get(['id', 'name'])->toArray(),
            'channels' => MarketingChannel::orderBy('id')->limit(10001)->get(['id', 'name', 'status'])->toArray(),
            'campaigns' => MarketingCampaign::orderBy('id')->limit(10001)->get(['id', 'channel_id', 'name', 'start_date', 'end_date', 'status'])->toArray(),
        };
        if (count($rows) > 10000) {
            throw ValidationException::withMessages(['export' => 'Выгрузка превышает 10 000 строк. Для отчёта сократите период; большой справочник выгружайте через администратора.']);
        }
        if ($kind === 'profit') {
            $rows = array_map(fn ($r) => ['date' => $r['date'], 'revenue' => $money($r['revenue']), 'gross_profit' => $money($r['profit']), 'transactions' => $r['transactions'], 'average_check' => $r['average'] === null ? '' : $money($r['average'])], $rows);
        }
        $headers = $rows ? array_keys($rows[0]) : $this->emptyHeaders($kind);

        return ['headers' => $headers, 'rows' => array_map('array_values', $rows)];
    }

    private function inventory(): array
    {
        return InventoryMovement::join('inventory_locations as l', fn ($j) => $j->on('l.id', '=', 'inventory_movements.inventory_location_id')->on('l.company_id', '=', 'inventory_movements.company_id'))
            ->join('product_variants as v', fn ($j) => $j->on('v.id', '=', 'inventory_movements.product_variant_id')->on('v.company_id', '=', 'inventory_movements.company_id'))
            ->select('l.id as location_id', 'l.name as location', 'v.sku')
            ->selectRaw('SUM(quantity) as on_hand, SUM(reserved_quantity) as reserved, SUM(quantity)-SUM(reserved_quantity) as available, SUM(cost_total) as stock_value')
            ->groupBy('l.id', 'l.name', 'v.sku')->orderBy('l.id')->orderBy('v.sku')->limit(10001)->get()->map(fn ($r) => ['location_id' => $r->location_id, 'location' => $r->location, 'sku' => $r->sku, 'on_hand' => $r->on_hand, 'reserved' => $r->reserved, 'available' => $r->available, 'stock_value' => Money::input((int) $r->stock_value)])->all();
    }

    private function sales(AnalyticsPeriod $p): array
    {
        return SaleItem::join('sales as s', fn ($j) => $j->on('s.id', '=', 'sale_items.sale_id')->on('s.company_id', '=', 'sale_items.company_id'))->where('s.sold_at', '>=', $p->start)->where('s.sold_at', '<', $p->end)->orderBy('s.id')->orderBy('sale_items.id')->limit(10001)->get(['sale_items.*', 's.sold_at', 's.inventory_location_id', 's.salesperson_id', 's.customer_id', 's.payment_method', 's.is_historical_import'])->map(fn ($r) => ['sale_id' => $r->sale_id, 'sold_at' => CarbonImmutable::parse($r->sold_at, 'UTC')->timezone($p->timezone)->format('Y-m-d H:i:s'), 'location_id' => $r->inventory_location_id, 'salesperson_id' => $r->salesperson_id, 'customer_id' => $r->customer_id, 'sku' => $r->sku, 'quantity' => $r->quantity, 'unit_price' => Money::input($r->unit_price), 'discount' => Money::input($r->discount), 'total' => Money::input($r->total), 'cogs' => Money::input($r->cogs), 'gross_profit' => Money::input($r->gross_profit), 'payment_method' => $r->payment_method, 'historical_import' => (int) $r->is_historical_import])->all();
    }

    private function emptyHeaders(string $kind): array
    {
        return match ($kind) {
            'products' => ['id', ...array_keys(TransferSchema::FIELDS['products']), 'status'],
            'inventory' => ['location_id', 'location', 'sku', 'on_hand', 'reserved', 'available', 'stock_value'],
            'customers' => ['id', 'name', 'phone', 'email', 'birthday', 'gender', 'status'],
            'sales' => ['sale_id', 'sold_at', 'location_id', 'salesperson_id', 'customer_id', 'sku', 'quantity', 'unit_price', 'discount', 'total', 'cogs', 'gross_profit', 'payment_method', 'historical_import'],
            'marketing_spend' => ['id', 'spent_on', 'channel_id', 'campaign_id', 'amount', 'note'],
            'profit' => ['date', 'revenue', 'gross_profit', 'transactions', 'average_check'],
            'product_performance' => ['sku', 'name', 'revenue', 'cogs', 'gross_profit', 'units_sold', 'units_returned', 'available', 'classification'],
            'dead_stock' => ['sku', 'location_id', 'location', 'on_hand', 'reserved', 'stock_value', 'last_sale_at'],
            'stores' => ['id', 'name', 'revenue', 'gross_profit', 'transactions', 'stock_value'],
            'employees' => ['id', 'name', 'revenue', 'gross_profit', 'transactions', 'discount'],
            'marketing' => ['id', 'name', 'revenue', 'gross_profit', 'spend', 'marketing_profit', 'orders'],
            'locations' => ['id', 'name', 'kind', 'status'],'campaigns' => ['id', 'channel_id', 'name', 'start_date', 'end_date', 'status'],'channels' => ['id', 'name', 'status'],default => ['id', 'name'],
        };
    }
}
