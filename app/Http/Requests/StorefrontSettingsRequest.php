<?php

namespace App\Http\Requests;

use App\Models\Storefront;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorefrontSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('manage_online_store') && ! $this->user()->company->is_demo;
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->id();

        return ['slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', Rule::unique('storefronts', 'slug')->ignore(Storefront::first()?->id)], 'title' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:2000'],
            'inventory_location_id' => ['required', 'integer', Rule::exists('inventory_locations', 'id')->where('company_id', $tenant)->where('status', 'active')->where('kind', 'store')],
            'enabled' => ['required', 'boolean'], 'pickup_enabled' => ['required', 'boolean'], 'delivery_enabled' => ['required', 'boolean'],
            'reservation_hours' => ['required', 'integer', 'min:1', 'max:168'], 'contact_phone' => ['nullable', 'string', 'max:30'], 'pickup_instructions' => ['nullable', 'string', 'max:500']];
    }

    public function after(): array
    {
        return [function ($v) {
            if (! $this->boolean('pickup_enabled') && ! $this->boolean('delivery_enabled')) {
                $v->errors()->add('pickup_enabled', 'Выберите хотя бы один способ получения.');
            }
        }];
    }
}
