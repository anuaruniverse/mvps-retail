<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\Customer;
use App\Models\MarketingTouch;
use App\Services\AuditService;
use App\Services\CustomerMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Customer::class);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', 'in:active,archived']]);

        return view('customers.index', ['customers' => Customer::when($data['q'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->withCount('sales')->orderBy('name')->paginate(30)->withQueryString()]);
    }

    public function create()
    {
        Gate::authorize('create', Customer::class);

        return view('customers.form', ['customer' => new Customer(['status' => 'active'])]);
    }

    public function store(CustomerRequest $request, AuditService $audit)
    {
        $customer = DB::transaction(function () use ($request, $audit) {
            $customer = Customer::create($request->validated());
            $audit->record('customer_created', $customer, [], ['status' => $customer->status]);

            return $customer;
        });

        return redirect()->route('customers.show', $customer)->with('status', 'Покупатель добавлен.');
    }

    public function show(Customer $customer, CustomerMetricsService $metrics)
    {
        Gate::authorize('view', $customer);

        return view('customers.show', ['customer' => $customer, 'metrics' => $metrics->metrics($customer), 'firstTouch' => MarketingTouch::where('customer_id', $customer->id)->orderBy('touched_at')->orderBy('id')->first(), 'lastTouch' => MarketingTouch::where('customer_id', $customer->id)->orderByDesc('touched_at')->orderByDesc('id')->first(), 'sales' => $customer->sales()->with('store')->withSum('returns', 'amount')->latest('id')->paginate(20)]);
    }

    public function edit(Customer $customer)
    {
        Gate::authorize('update', $customer);

        return view('customers.form', compact('customer'));
    }

    public function update(CustomerRequest $request, Customer $customer, AuditService $audit)
    {
        DB::transaction(function () use ($request, $customer, $audit) {
            $before = ['status' => $customer->status];
            $customer->update($request->validated());
            $audit->record('customer_updated', $customer, $before, ['status' => $customer->status]);
        });

        return redirect()->route('customers.show', $customer)->with('status', 'Покупатель сохранён.');
    }
}
