<?php

namespace App\Http\Requests;

use App\Demo\DemoClock;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AnalyticsFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('view_dashboard');
    }

    public function rules(): array
    {
        $today = DemoClock::now($this->user()->company)->format('Y-m-d');

        return ['from' => ['nullable', 'required_with:to', 'date_format:Y-m-d', 'before_or_equal:'.$today], 'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today],
            'store' => ['nullable', 'integer', Rule::exists('stores', 'id')->where('company_id', app(TenantContext::class)->id())],
            'q' => ['nullable', 'string', 'max:120'], 'classification' => ['nullable', Rule::in(['FAST', 'NORMAL', 'SLOW', 'DEAD'])]];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('from') || $validator->errors()->has('to')) {
                return;
            }
            if ($this->filled('from') && $this->filled('to') && CarbonImmutable::parse($this->input('from'))->diffInDays(CarbonImmutable::parse($this->input('to'))) > 365) {
                $validator->errors()->add('to', 'Период не должен превышать 366 дней.');
            }
        }];
    }
}
