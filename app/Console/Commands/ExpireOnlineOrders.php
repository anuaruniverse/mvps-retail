<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\OnlineOrder;
use App\Services\OnlineOrderService;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

class ExpireOnlineOrders extends Command
{
    protected $signature = 'retail:expire-orders';

    protected $description = 'Освободить просроченные резервы интернет-магазинов';

    public function handle(TenantContext $context, OnlineOrderService $orders): int
    {
        $previous = $context->id();
        $count = 0;
        try {
            foreach (Company::withoutGlobalScopes()->select('id')->cursor() as $company) {
                $context->set($company->id);
                OnlineOrder::where('status', 'reserved')->where('expires_at', '<=', now())->chunkById(100, function ($batch) use ($orders, &$count) {
                    foreach ($batch as $order) {
                        $count += (int) $orders->expire($order);
                    }
                });
            }
        } finally {
            $previous === null ? $context->clear() : $context->set($previous);
        }
        $this->info('Освобождено резервов: '.$count);

        return self::SUCCESS;
    }
}
