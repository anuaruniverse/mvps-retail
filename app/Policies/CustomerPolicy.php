<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('manage_customers');
    }

    public function view(User $user, Customer $customer): bool
    {
        return $user->company_id === $customer->company_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user) && ! Company::findOrFail($user->company_id)->is_demo;
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->view($user, $customer) && $this->create($user);
    }
}
