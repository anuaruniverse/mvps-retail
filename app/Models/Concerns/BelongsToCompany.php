<?php

namespace App\Models\Concerns;

use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query): void {
            $id = app(TenantContext::class)->id();
            $id === null ? $query->whereRaw('1 = 0') : $query->where($query->getModel()->qualifyColumn('company_id'), $id);
        });
        static::creating(function (Model $model): void {
            $id = app(TenantContext::class)->id();
            if ($id === null || ($model->company_id !== null && (int) $model->company_id !== $id)) {
                throw new LogicException('A matching tenant context is required.');
            }
            $model->company_id = $id;
        });
        static::updating(function (Model $model): void {
            if ($model->isDirty('company_id') || (int) $model->company_id !== app(TenantContext::class)->id()) {
                throw new LogicException('Tenant ownership cannot be changed.');
            }
        });
    }
}
