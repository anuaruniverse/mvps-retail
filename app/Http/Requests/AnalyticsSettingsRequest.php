<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AnalyticsSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->user()->company);
    }

    public function rules(): array
    {
        return ['analytics_dead_days' => ['required', 'integer', 'min:1', 'max:730'], 'analytics_fast_units' => ['required', 'integer', 'min:1', 'max:1000000'], 'analytics_normal_units' => ['required', 'integer', 'min:1', 'max:1000000', 'lte:analytics_fast_units']];
    }
}
