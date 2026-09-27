<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorefrontSettingsRequest;
use App\Models\Company;
use App\Models\InventoryLocation;
use App\Models\OnlineOrder;
use App\Models\Storefront;
use App\Services\AuditService;
use App\Services\OnlineOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OnlineStoreController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['reserved', 'completed', 'cancelled', 'expired'])]]);
        $orders = OnlineOrder::with('location')->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->latest('id')->paginate(25)->withQueryString();

        return view('online.index', ['orders' => $orders, 'shop' => Storefront::first()]);
    }

    public function settings()
    {
        return view('online.settings', ['shop' => Storefront::first() ?? new Storefront(['pickup_enabled' => true, 'delivery_enabled' => true, 'reservation_hours' => 24]), 'locations' => InventoryLocation::where('kind', 'store')->where('status', 'active')->orderBy('name')->get()]);
    }

    public function save(StorefrontSettingsRequest $request, AuditService $audit)
    {
        DB::transaction(function () use ($request, $audit) {
            Company::whereKey($request->user()->company_id)->lockForUpdate()->firstOrFail();
            $shop = Storefront::first() ?? new Storefront;
            if ($shop->exists && $shop->slug !== $request->validated('slug')) {
                throw ValidationException::withMessages(['slug' => 'Адрес созданной витрины нельзя изменить: он используется в ссылках на заказы.']);
            }
            $before = $shop->exists ? $shop->getAttributes() : [];
            $shop->fill($request->validated())->save();
            $audit->record('storefront_settings_changed', $shop, $before, $shop->getAttributes());
        }, 3);

        return redirect()->route('online.settings')->with('status', 'Настройки витрины сохранены.');
    }

    public function show(OnlineOrder $order, OnlineOrderService $service)
    {
        $service->expire($order);
        $order->refresh()->load(['items', 'location', 'sale']);

        return view('online.show', compact('order'));
    }

    public function complete(Request $request, OnlineOrder $order, OnlineOrderService $service)
    {
        abort_if($request->user()->company->is_demo, 403);
        $request->validate(['confirm' => ['accepted']]);
        $service->complete($order, $request->user()->id);

        return back()->with('status', 'Заказ выдан, продажа проведена.');
    }

    public function cancel(Request $request, OnlineOrder $order, OnlineOrderService $service)
    {
        abort_if($request->user()->company->is_demo, 403);
        $service->cancel($order);

        return back()->with('status', 'Заказ закрыт. Резерв освобождён.');
    }
}
