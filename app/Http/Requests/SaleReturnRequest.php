<?php

namespace App\Http\Requests;

use App\Models\SaleReturn;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaleReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', SaleReturn::class);
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->id();

        return ['request_key' => ['required', 'uuid'], 'reason' => ['required', Rule::in(['wrong_size', 'customer_changed_mind', 'defect', 'exchange', 'other'])], 'note' => ['nullable', 'string', 'max:2000'], 'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*' => ['array:sale_item_id,quantity'], 'items.*.sale_item_id' => ['required', 'integer', 'distinct', Rule::exists('sale_items', 'id')->where('company_id', $tenant)->where('sale_id', $this->route('sale')->id)], 'items.*.quantity' => ['required', 'integer', 'min:0', 'max:10000']];
    }
}
