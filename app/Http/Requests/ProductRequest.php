<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('product') ? $this->user()->can('update', $this->route('product')) : $this->user()->can('create', Product::class);
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->id();

        return [
            'name' => ['required', 'string', 'max:160'], 'sku_base' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/D', Rule::unique('products', 'sku_base')->where('company_id', $tenant)->ignore($this->route('product'))],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('company_id', $tenant)],
            'brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')->where('company_id', $tenant)],
            'description' => ['nullable', 'string', 'max:5000'], 'season' => ['nullable', 'string', 'max:80'], 'collection' => ['nullable', 'string', 'max:120'], 'supplier' => ['nullable', 'string', 'max:160'], 'status' => ['required', Rule::in(['active', 'draft', 'archived'])],
        ];
    }
}
