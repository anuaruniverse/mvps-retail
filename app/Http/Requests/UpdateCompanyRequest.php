<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('company'));
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:160'], 'legal_name' => ['nullable', 'string', 'max:255'], 'bin' => ['nullable', 'digits:12'], 'city' => ['nullable', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email', 'max:254']];
    }
}
