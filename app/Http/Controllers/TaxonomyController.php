<?php

namespace App\Http\Controllers;

use App\Http\Requests\TaxonomyRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Services\CatalogSetupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TaxonomyController extends Controller
{
    private function model(string $kind): string
    {
        return $kind === 'brands' ? Brand::class : Category::class;
    }

    public function index(string $kind): View
    {
        Gate::authorize('viewAny', $this->model($kind));

        return view('catalog.taxonomy', ['kind' => $kind, 'items' => $this->model($kind)::orderBy('name')->paginate(30)]);
    }

    public function store(TaxonomyRequest $request, string $kind): RedirectResponse
    {
        $this->model($kind)::create($request->validated());

        return back()->with('status', 'Запись добавлена.');
    }

    public function edit(string $kind, int $id): View
    {
        $item = $this->model($kind)::findOrFail($id);
        Gate::authorize('update', $item);

        return view('catalog.taxonomy-edit', compact('kind', 'item'));
    }

    public function update(TaxonomyRequest $request, string $kind, int $id): RedirectResponse
    {
        $item = $this->model($kind)::findOrFail($id);
        Gate::authorize('update', $item);
        $item->update($request->validated());

        return redirect()->route('taxonomy.index', $kind)->with('status', 'Запись обновлена.');
    }

    public function defaults(CatalogSetupService $service): RedirectResponse
    {
        Gate::authorize('create', Category::class);
        $service->categories();

        return back()->with('status', 'Стандартные категории добавлены. Существующие записи сохранены.');
    }
}
