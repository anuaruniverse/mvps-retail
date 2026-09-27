<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CatalogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('manage_products');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->company_id === $model->company_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user) && ! Company::findOrFail($user->company_id)->is_demo;
    }

    public function update(User $user, Model $model): bool
    {
        return $this->view($user, $model) && $this->create($user);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }
}
