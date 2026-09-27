<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditService
{
    public function record(string $action, Model $model, array $before, array $after, bool $public = false): void
    {
        AuditLog::create(['user_id' => $public ? null : Auth::id(), 'action' => $action, 'model' => class_basename($model), 'model_id' => $model->getKey(), 'before' => $before, 'after' => $after, 'ip' => app()->runningInConsole() ? null : request()->ip(), 'created_at' => now()]);
    }
}
