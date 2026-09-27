<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $user->company_id === $company->id && $user->hasPermission('manage_settings');
    }

    public function update(User $user, Company $company): bool
    {
        return $this->view($user, $company) && ! $company->is_demo;
    }
}
