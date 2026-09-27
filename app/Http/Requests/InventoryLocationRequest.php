<?php

namespace App\Http\Requests;

use App\Models\InventoryLocation;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InventoryLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('location') ? $this->user()->can('update', $this->route('location')) : $this->user()->can('create', InventoryLocation::class);
    }

    public function rules(): array
    {
        $location = $this->route('location');
        $kind = $location?->kind ?? $this->input('kind');
        $table = $kind === 'store' ? 'stores' : 'warehouses';

        return ['kind' => ['required', Rule::in($location ? [$location->kind] : ['store', 'warehouse'])], 'name' => ['required', 'string', 'max:120', Rule::unique($table, 'name')->where('company_id', app(TenantContext::class)->id())->ignore($location ? ($kind === 'store' ? $location->store_id : $location->warehouse_id) : null)], 'address' => ['nullable', 'string', 'max:255'], 'phone' => ['exclude_unless:kind,store', 'nullable', 'string', 'max:30'], 'manager_id' => ['exclude_unless:kind,store', 'nullable', 'integer', Rule::exists('users', 'id')->where('company_id', app(TenantContext::class)->id())], 'status' => ['required', Rule::in(['active', 'inactive'])]];
    }
}
