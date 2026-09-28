<?php

namespace App\Models;

use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'legal_name', 'bin', 'country', 'city', 'currency', 'timezone', 'logo', 'phone', 'email', 'analytics_dead_days', 'analytics_fast_units', 'analytics_normal_units'];

    protected function casts(): array
    {
        return ['ai_enabled' => 'boolean', 'ai_daily_brief' => 'boolean', 'is_demo' => 'boolean', 'analytics_dead_days' => 'integer', 'analytics_fast_units' => 'integer', 'analytics_normal_units' => 'integer'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query): void {
            $id = app(TenantContext::class)->id();
            $id === null ? $query->whereRaw('1 = 0') : $query->whereKey($id);
        });
    }
}
