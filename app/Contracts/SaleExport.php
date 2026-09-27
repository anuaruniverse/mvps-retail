<?php

namespace App\Contracts;

use App\Models\Sale;

interface SaleExport
{
    public function payload(Sale $sale): array;
}
