<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SaleAttribution extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Marketing history is immutable.'));
        static::deleting(fn () => throw new \LogicException('Marketing history must be retained.'));
    }
}
