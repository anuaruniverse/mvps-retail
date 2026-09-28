<?php

namespace Database\Factories;

use App\Models\Sale;
use App\Services\SalesService;

/** Financial fixtures must include stock valuation, lines, attribution and ledger atomically. */
class SaleFactory
{
    public function create(array $attributes): Sale
    {
        return app(SalesService::class)->complete($attributes);
    }
}
