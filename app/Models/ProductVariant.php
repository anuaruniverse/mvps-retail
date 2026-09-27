<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use BelongsToCompany, SoftDeletes;

    protected $fillable = ['sku', 'barcode', 'size', 'color', 'purchase_price', 'selling_price', 'compare_price', 'status', 'reorder_point', 'safety_stock', 'lead_time_days'];

    protected function casts(): array
    {
        return ['purchase_price' => 'integer', 'selling_price' => 'integer', 'compare_price' => 'integer', 'reorder_point' => 'integer', 'safety_stock' => 'integer', 'lead_time_days' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
