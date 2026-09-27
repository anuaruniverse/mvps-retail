<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class MarketingChannel extends Model
{
    use BelongsToCompany;

    protected $fillable = ['name', 'status'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('Archive marketing records instead of deleting history.'));
    }
}
