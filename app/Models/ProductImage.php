<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImage extends Model
{
    use BelongsToCompany;

    protected $fillable = ['disk', 'path', 'thumbnail_path'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
