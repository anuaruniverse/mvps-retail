<?php

namespace App\Http\Requests;

use App\Models\Sale;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Sale::class);
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->id();

        return ['request_key' => ['required', 'uuid'], 'inventory_location_id' => ['required', 'integer', Rule::exists('inventory_locations', 'id')->where('company_id', $tenant)->where('kind', 'store')->where('status', 'active')],
            'salesperson_id' => ['required', 'integer', Rule::exists('users', 'id')->where('company_id', $tenant)], 'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', $tenant)->where('status', 'active')],
            'payment_method' => ['required', Rule::in(['cash', 'card', 'kaspi', 'bank_transfer'])], 'discount' => ['required', 'regex:/^\d{1,9}(?:[.,]\d{1,2})?$/D'],
            'marketing_source' => ['nullable', 'string', 'max:160'], 'campaign_label' => ['nullable', 'string', 'max:160'], 'promo_code' => ['nullable', 'string', 'max:80'],
            'campaign_id' => ['nullable', 'integer', Rule::exists('marketing_campaigns', 'id')->where('company_id', $tenant)],
            'channel_id' => ['nullable', 'integer', Rule::exists('marketing_channels', 'id')->where('company_id', $tenant)],
            'utm_source' => ['nullable', 'string', 'max:160'], 'utm_medium' => ['nullable', 'string', 'max:160'], 'utm_campaign' => ['nullable', 'string', 'max:160'], 'utm_content' => ['nullable', 'string', 'max:160'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*' => ['array:product_variant_id,quantity,expected_unit_price'], 'items.*.product_variant_id' => ['required', 'integer', 'distinct', Rule::exists('product_variants', 'id')->where('company_id', $tenant)->whereNull('deleted_at')], 'items.*.expected_unit_price' => ['required', 'integer', 'min:0', 'max:99999999999'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000']];
    }
}
