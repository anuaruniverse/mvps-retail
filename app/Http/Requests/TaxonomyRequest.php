<?php

namespace App\Http\Requests;

use App\Models\Brand;
use App\Models\Category;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaxonomyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', $this->route('kind') === 'brands' ? Brand::class : Category::class);
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120', Rule::unique($this->route('kind'), 'name')->where('company_id', app(TenantContext::class)->id())->ignore($this->route('id'))], 'description' => ['nullable', 'string', 'max:3000'], 'status' => ['required', Rule::in(['active', 'archived'])]];
    }
}
