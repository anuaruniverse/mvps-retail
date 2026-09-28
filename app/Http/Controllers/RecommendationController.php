<?php

namespace App\Http\Controllers;

use App\Demo\DemoClock;
use App\Models\InventoryLocation;
use App\Models\ProductVariant;
use App\Services\RecommendationService;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RecommendationController extends Controller
{
    public function index(Request $request, RecommendationService $rules)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'type' => ['nullable', Rule::in(array_keys(RecommendationService::TYPES))], 'location' => ['nullable', 'integer', Rule::exists('inventory_locations', 'id')->where('company_id', app(TenantContext::class)->id())->where('status', 'active')], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $data = DB::transaction(function () use ($request, $filters, $rules) {
            $all = collect();
            $snapshot = $rules->evaluate(collect(), $request->user()->company, DemoClock::now($request->user()->company)->utc());
            $asOf = $snapshot['asOf'];
            ProductVariant::with('product')->where('status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'))->when($filters['q'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->where('sku', 'like', '%'.$search.'%')->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$search.'%'))))->chunkById(200, function ($variants) use ($rules, $request, $asOf, &$all) {
                $all = $all->concat($rules->evaluate($variants, $request->user()->company, $asOf)['suggestions']);
            });
            if ($filters['location'] ?? null) {
                $all = $all->filter(fn ($r) => $r['location_id'] === (int) $filters['location'] || $r['source_id'] === (int) $filters['location']);
            }
            $counts = $all->countBy('type');
            $priority = array_flip(array_keys(RecommendationService::TYPES));
            $filtered = $all->when($filters['type'] ?? null, fn ($rows, $type) => $rows->where('type', $type))->sort(fn ($a, $b) => ($priority[$a['type']] <=> $priority[$b['type']]) ?: ($b['stock_value'] <=> $a['stock_value']) ?: strcmp($a['sku'], $b['sku']) ?: ($a['location_id'] <=> $b['location_id']))->values();
            $page = (int) ($filters['page'] ?? 1);
            $suggestions = new LengthAwarePaginator($filtered->forPage($page, 18)->values(), $filtered->count(), 18, $page, ['path' => $request->url(), 'query' => $request->except('page')]);

            return compact('counts', 'suggestions') + $snapshot;
        });

        return view('recommendations.index', $data + ['filters' => $filters, 'types' => RecommendationService::TYPES, 'locations' => InventoryLocation::where('status', 'active')->orderBy('name')->get(), 'company' => $request->user()->company]);
    }
}
