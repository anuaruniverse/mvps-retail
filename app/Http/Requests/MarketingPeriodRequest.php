<?php

namespace App\Http\Requests;

class MarketingPeriodRequest extends AnalyticsFilterRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('manage_marketing');
    }

    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['store']);
        $rules['store'] = ['prohibited'];

        return $rules;
    }
}
