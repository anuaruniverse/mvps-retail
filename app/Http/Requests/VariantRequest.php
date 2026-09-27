<?php

namespace App\Http\Requests;

use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class VariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->id();
        $variant = $this->route('variant');
        $money = ['required', 'regex:/^\d{1,9}(?:[.,]\d{1,2})?$/D'];

        return [
            'sku' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/D', Rule::unique('product_variants', 'sku')->where('company_id', $tenant)->ignore($variant)],
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/D', Rule::unique('product_variants', 'barcode')->where('company_id', $tenant)->ignore($variant)],
            'size' => ['required', 'string', 'max:32', Rule::unique('product_variants', 'size')->where('product_id', $this->route('product')->id)->where('color', $this->input('color'))->ignore($variant)],
            'reorder_point' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'], 'safety_stock' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'], 'lead_time_days' => ['sometimes', 'required', 'integer', 'min:0', 'max:365'],
            'color' => ['required', 'string', 'max:64'], 'purchase_price' => $money, 'selling_price' => $money,
            'compare_price' => ['nullable', 'regex:/^\d{1,9}(?:[.,]\d{1,2})?$/D'], 'status' => ['required', Rule::in(['active', 'archived'])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('compare_price') && ! $validator->errors()->has('selling_price') && $this->filled('compare_price') && Money::minor((string) $this->input('compare_price')) < Money::minor((string) $this->input('selling_price'))) {
                $validator->errors()->add('compare_price', 'Цена до скидки должна быть не ниже цены продажи.');
            }
        }];
    }
}
