<?php

namespace App\Http\Requests;

use App\Enums\InventoryDocumentType;
use App\Models\InventoryDocument;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InventoryDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', InventoryDocument::class);
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->id();
        $type = $this->input('type');
        $quantity = match ($type) {
            'count' => ['required', 'integer', 'min:0', 'max:1000000'],'adjustment' => ['required', 'integer', 'min:-1000000', 'max:1000000', 'not_in:0'],default => ['required', 'integer', 'min:1', 'max:1000000']
        };

        return ['type' => ['required', Rule::enum(InventoryDocumentType::class)], 'source_location_id' => ['required', 'integer', Rule::exists('inventory_locations', 'id')->where('company_id', $tenant)->where('status', 'active')], 'destination_location_id' => ['exclude_unless:type,transfer', 'required', 'integer', 'different:source_location_id', Rule::exists('inventory_locations', 'id')->where('company_id', $tenant)->where('status', 'active')],
            'document_date' => ['required', 'date_format:Y-m-d'], 'supplier' => ['exclude_unless:type,receipt', 'nullable', 'string', 'max:160'], 'reason' => ['exclude_unless:type,write_off', 'required', Rule::in(['damaged', 'lost', 'expired', 'defect', 'other'])], 'note' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*' => ['array:product_variant_id,quantity,purchase_price'], 'items.*.product_variant_id' => ['required', 'integer', 'distinct', Rule::exists('product_variants', 'id')->where('company_id', $tenant)->whereNull('deleted_at')], 'items.*.quantity' => $quantity, 'items.*.purchase_price' => [$type === 'receipt' ? 'required' : 'nullable', 'regex:/^\d{1,9}(?:[.,]\d{1,2})?$/D']];
    }
}
