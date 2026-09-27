<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('customer') ? $this->user()->can('update', $this->route('customer')) : $this->user()->can('create', Customer::class);
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->id();
        $id = $this->route('customer')?->id;

        return ['name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()-]{6,30}$/', Rule::unique('customers')->where('company_id', $tenant)->ignore($id)], 'email' => ['nullable', 'email', 'max:255', Rule::unique('customers')->where('company_id', $tenant)->ignore($id)], 'birthday' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'gender' => ['nullable', Rule::in(['female', 'male', 'unspecified'])], 'status' => ['required', Rule::in(['active', 'archived'])]];
    }
}
