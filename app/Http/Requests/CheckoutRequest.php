<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! Company::findOrFail($this->attributes->get('storefront')->company_id)->is_demo;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => preg_replace('/[ ()-]/', '', $this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        return [
            'request_key' => ['required', 'uuid'], 'customer_name' => ['required', 'string', 'max:120'], 'phone' => ['required', 'string', 'regex:/^\+?[0-9]{10,15}$/D'], 'email' => ['nullable', 'email', 'max:255'],
            'delivery_type' => ['required', Rule::in(['pickup', 'delivery'])], 'address' => ['nullable', 'required_if:delivery_type,delivery', 'string', 'max:500'], 'note' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['required', Rule::in(['cash', 'card', 'kaspi'])], 'promo_code' => ['nullable', 'string', 'max:80'],
        ];
    }
}
