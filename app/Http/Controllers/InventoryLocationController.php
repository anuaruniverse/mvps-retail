<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryLocationRequest;
use App\Models\InventoryLocation;
use App\Models\User;
use App\Services\InventoryLocationService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class InventoryLocationController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', InventoryLocation::class);

        return view('inventory.locations', ['locations' => InventoryLocation::with(['store', 'warehouse'])->orderBy('name')->paginate(30)]);
    }

    public function create(): View
    {
        Gate::authorize('create', InventoryLocation::class);

        return $this->form(new InventoryLocation);
    }

    public function store(InventoryLocationRequest $request, InventoryLocationService $service): RedirectResponse
    {
        $service->save($request->validated());

        return redirect()->route('locations.index')->with('status', 'Магазин или склад создан.');
    }

    public function edit(InventoryLocation $location): View
    {
        Gate::authorize('update', $location);

        return $this->form($location);
    }

    public function update(InventoryLocationRequest $request, InventoryLocation $location, InventoryLocationService $service): RedirectResponse
    {
        $service->save($request->validated(), $location);

        return redirect()->route('locations.index')->with('status', 'Данные обновлены.');
    }

    private function form(InventoryLocation $location): View
    {
        return view('inventory.location-form', ['location' => $location, 'managers' => User::where('company_id', app(TenantContext::class)->id())->orderBy('name')->limit(100)->get(['id', 'name'])]);
    }
}
