<?php

namespace App\Http\Requests;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarketingWriteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('manage_marketing') && ! $this->user()->company->is_demo;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('promo_code'))) {
            $this->merge(['promo_code' => strtoupper(trim($this->input('promo_code')))]);
        }
        foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => strtolower(trim($this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->id();
        $exists = fn ($table) => Rule::exists($table, 'id')->where('company_id', $tenant);
        if ($this->routeIs('marketing.spend.store')) {
            return [
                'request_key' => ['required', 'uuid'], 'channel_id' => ['required', 'integer', $exists('marketing_channels')], 'campaign_id' => ['nullable', 'integer', $exists('marketing_campaigns')],
                'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now($this->user()->company->timezone)->toDateString()],
                'amount' => ['required', 'regex:/^\d{1,9}(?:[.,]\d{1,2})?$/D'], 'note' => ['nullable', 'string', 'max:500']];
        }
        if ($this->routeIs('marketing.attribution.store')) {
            return ['sale_id' => ['required', 'integer', $exists('sales')], 'campaign_id' => ['required', 'integer', $exists('marketing_campaigns')]];
        }
        $kind = $this->route('kind');
        $rules = ['name' => ['required', 'string', 'max:'.($kind === 'channels' ? 120 : 160)], 'status' => ['required', Rule::in(['active', 'archived'])]];
        if ($kind === 'channels') {
            $rules['name'][] = Rule::unique('marketing_channels', 'name')->where('company_id', $tenant)->ignore($this->route('record'));
        } else {
            $rules += ['channel_id' => ['required', 'integer', $exists('marketing_channels')], 'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
                'utm_source' => ['nullable', 'string', 'max:160'], 'utm_medium' => ['nullable', 'string', 'max:160'], 'utm_campaign' => ['nullable', 'string', 'max:160', Rule::unique('marketing_campaigns', 'utm_campaign')->where('company_id', $tenant)->ignore($this->route('record'))],
                'promo_code' => ['nullable', 'string', 'max:80', Rule::unique('marketing_campaigns', 'promo_code')->where('company_id', $tenant)->ignore($this->route('record'))]];
        }

        return $rules;
    }
}
