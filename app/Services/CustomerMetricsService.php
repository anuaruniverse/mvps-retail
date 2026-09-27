<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\SaleReturn;

class CustomerMetricsService
{
    public function metrics(Customer $customer): array
    {
        $sales = $customer->sales()->selectRaw('COUNT(*) as purchases, COALESCE(SUM(total),0) as revenue, COALESCE(SUM(gross_profit),0) as profit, MIN(sold_at) as first_purchase, MAX(sold_at) as last_purchase')->first();
        $returns = SaleReturn::whereHas('sale', fn ($q) => $q->where('customer_id', $customer->id))->selectRaw('COALESCE(SUM(amount),0) as refunded, COALESCE(SUM(gross_profit),0) as reversed_profit')->first();
        $revenue = (int) $sales->revenue - (int) $returns->refunded;

        return ['purchases' => (int) $sales->purchases, 'revenue' => $revenue, 'profit' => (int) $sales->profit - (int) $returns->reversed_profit, 'average' => (int) $sales->purchases ? intdiv($revenue, (int) $sales->purchases) : 0, 'first' => $sales->first_purchase, 'last' => $sales->last_purchase, 'segment' => (int) $sales->purchases > 1 ? 'Повторный' : 'Новый'];
    }
}
