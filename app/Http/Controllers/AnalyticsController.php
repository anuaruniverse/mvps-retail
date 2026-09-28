<?php

namespace App\Http\Controllers;

use App\Demo\DemoClock;
use App\Http\Requests\AnalyticsFilterRequest;
use App\Http\Requests\AnalyticsSettingsRequest;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Store;
use App\Services\AuditService;
use App\Services\BusinessAnalyticsService;
use App\Services\MarketingAnalyticsService;
use App\Support\AnalyticsPeriod;
use App\Support\IntegerMoney;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AnalyticsController extends Controller
{
    private function period(AnalyticsFilterRequest $request): AnalyticsPeriod
    {
        $data = $request->validated();
        $timezone = $request->user()->company->timezone;
        $today = DemoClock::now($request->user()->company);

        return new AnalyticsPeriod($data['from'] ?? $today->subDays(29)->toDateString(), $data['to'] ?? $today->toDateString(), $timezone, isset($data['store']) ? (int) $data['store'] : null, $today->utc());
    }

    private function common(AnalyticsFilterRequest $request): array
    {
        $period = $this->period($request);
        $stores = Store::orderBy('name')->limit(200)->get(['id', 'name']);
        if ($period->store) {
            $stores = $stores->merge(Store::whereKey($period->store)->get(['id', 'name']));
        }

        return ['hasSampleData' => AuditLog::where('action', 'sample_data_loaded')->exists(), 'period' => $period, 'company' => Company::findOrFail($request->user()->company_id), 'stores' => $stores];
    }

    public function dashboard(AnalyticsFilterRequest $request, BusinessAnalyticsService $analytics)
    {
        $data = DB::transaction(function () use ($request, $analytics) {
            $data = $this->common($request);
            $p = $data['period'];
            $company = $data['company'];
            $data['summary'] = $analytics->summary($p);
            $data['marketing'] = app(MarketingAnalyticsService::class)->summary(new AnalyticsPeriod($p->from, $p->to, $p->timezone, null, $p->asOf));
            $data['previous'] = $analytics->summary($p->previous());
            $data['customers'] = $analytics->customerCounts($p);
            $data['stock'] = $analytics->stockSummary($p);
            $data['lowCount'] = $analytics->lowStock($p)->count();
            $data['deadCount'] = $analytics->deadStock($p, $company)->count();
            $data['low'] = $analytics->lowStock($p)->orderBy('available')->orderBy('sku')->limit(5)->get();
            $data['dead'] = $analytics->deadStock($p, $company)->orderByDesc('stock_value')->orderBy('sku')->limit(5)->get();
            $data['top'] = $analytics->products($p, $company)->where(fn ($q) => $q->where('units_sold', '>', 0)->orWhere('units_returned', '>', 0))->orderByDesc('profit')->orderBy('sku')->limit(5)->get();
            $data['daily'] = $analytics->daily($p);
            $monthly = [];
            foreach ($data['daily'] as $day) {
                $month = substr($day['date'], 0, 7);
                $monthly[$month] ??= ['date' => $month, 'label' => substr($month, 5, 2).'.'.substr($month, 0, 4), 'revenue' => 0, 'profit' => 0, 'transactions' => 0];
                foreach (['revenue', 'profit', 'transactions'] as $key) {
                    $monthly[$month][$key] = IntegerMoney::add($monthly[$month][$key], $day[$key]);
                }
            }
            foreach ($monthly as &$month) {
                $month['average'] = $month['transactions'] ? intdiv($month['revenue'], $month['transactions']) : null;
            } unset($month);
            $data['monthly'] = array_values($monthly);
            $today = $p->asOf->timezone($p->timezone)->startOfDay();
            $make = fn ($from, $to) => new AnalyticsPeriod($from->toDateString(), $to->toDateString(), $p->timezone, $p->store, $p->asOf);
            $priorMonth = $today->subMonthNoOverflow();
            $comparisons = [
                'Сегодня / вчера' => [$make($today, $today), $make($today->subDay(), $today->subDay())],
                'Последние 7 дней / предыдущие 7' => [$make($today->subDays(6), $today), $make($today->subDays(13), $today->subDays(7))],
                'Месяц / тот же срок прошлого месяца' => [$make($today->startOfMonth(), $today), $make($priorMonth->startOfMonth(), $priorMonth)],
                'Сегодня / тот же день недели' => [$make($today, $today), $make($today->subWeek(), $today->subWeek())],
            ];
            $data['comparisons'] = [];
            foreach ($comparisons as $label => [$current,$previous]) {
                $data['comparisons'][] = ['label' => $label, 'current' => $analytics->summary($current), 'previous' => $analytics->summary($previous), 'dates' => $current->from.' — '.$current->to.' / '.$previous->from.' — '.$previous->to];
            }

            return $data;
        });

        return view('dashboard', $data);
    }

    public function products(AnalyticsFilterRequest $request, BusinessAnalyticsService $analytics)
    {
        $data = DB::transaction(function () use ($request, $analytics) {
            $data = $this->common($request);
            $data['rows'] = $analytics->products($data['period'], $data['company'], ($request->validated('q') ?? ''), $request->validated('classification'))->orderByDesc('revenue')->orderBy('sku')->paginate(30)->withQueryString();

            return $data;
        });

        return view('analytics.products', $data);
    }

    public function stock(AnalyticsFilterRequest $request, BusinessAnalyticsService $analytics)
    {
        $mode = $request->routeIs('analytics.low') ? 'low' : 'dead';
        $data = DB::transaction(function () use ($request, $analytics, $mode) {
            $data = $this->common($request);
            $p = $data['period'];
            $company = $data['company'];
            $query = $mode === 'low' ? $analytics->lowStock($p, ($request->validated('q') ?? '')) : $analytics->deadStock($p, $company, ($request->validated('q') ?? ''));
            $data['rows'] = $query->orderByDesc('stock_value')->orderBy('sku')->paginate(30)->withQueryString();
            $data['mode'] = $mode;

            return $data;
        });

        return view('analytics.stock', $data);
    }

    public function stores(AnalyticsFilterRequest $request, BusinessAnalyticsService $analytics)
    {
        $data = DB::transaction(function () use ($request, $analytics) {
            $data = $this->common($request);
            $data['rows'] = $analytics->stores($data['period'], $data['company'])->orderByDesc('revenue')->orderBy('stores.name')->paginate(30)->withQueryString();

            return $data;
        });

        return view('analytics.stores', $data);
    }

    public function store(AnalyticsFilterRequest $request, Store $store, BusinessAnalyticsService $analytics)
    {
        $data = DB::transaction(function () use ($request, $store, $analytics) {
            $data = $this->common($request);
            $p = $data['period'];
            $p = new AnalyticsPeriod($p->from, $p->to, $p->timezone, $store->id, $p->asOf);
            $data['period'] = $p;
            $data['store'] = $store;
            $data['stores'] = collect([$store]);
            $data['summary'] = $analytics->summary($p);
            $data['previous'] = $analytics->summary($p->previous());
            $data['stock'] = $analytics->stockSummary($p);
            $data['top'] = $analytics->products($p, $data['company'])->where(fn ($q) => $q->where('units_sold', '>', 0)->orWhere('units_returned', '>', 0))->orderByDesc('profit')->orderBy('sku')->limit(10)->get();
            $data['people'] = $analytics->employees($p)->where(fn ($q) => $q->where('activity.transactions', '>', 0)->orWhere('activity.units_returned', '>', 0))->orderByDesc('revenue')->limit(10)->get();

            return $data;
        });

        return view('analytics.store', $data);
    }

    public function employees(AnalyticsFilterRequest $request, BusinessAnalyticsService $analytics)
    {
        $data = DB::transaction(function () use ($request, $analytics) {
            $data = $this->common($request);
            $data['rows'] = $analytics->employees($data['period'])->orderByDesc('revenue')->orderBy('users.name')->paginate(30)->withQueryString();

            return $data;
        });

        return view('analytics.employees', $data);
    }

    public function dimensions(AnalyticsFilterRequest $request, BusinessAnalyticsService $analytics)
    {
        $dimension = $request->routeIs('analytics.sizes') ? 'size' : 'color';
        $data = DB::transaction(function () use ($request, $analytics, $dimension) {
            $data = $this->common($request);
            $data['dimension'] = $dimension;
            $data['totalUnits'] = $analytics->summary($data['period'])['units_sold'];
            $data['rows'] = $analytics->dimensions($data['period'], $dimension)->orderByDesc('units_sold')->orderBy('keys.dimension')->paginate(30)->withQueryString();

            return $data;
        });

        return view('analytics.dimensions', $data);
    }

    public function settings()
    {
        $company = auth()->user()->company;
        Gate::authorize('view', $company);

        return view('analytics.settings', compact('company'));
    }

    public function updateSettings(AnalyticsSettingsRequest $request, AuditService $audit)
    {
        DB::transaction(function () use ($request, $audit) {
            $company = Company::whereKey($request->user()->company_id)->lockForUpdate()->firstOrFail();
            $fields = array_keys($request->validated());
            $before = $company->only($fields);
            $company->update($request->validated());
            $audit->record('analytics_settings_updated', $company, $before, $company->only($fields));
        });

        return back()->with('status', 'Пороги аналитики сохранены.');
    }
}
