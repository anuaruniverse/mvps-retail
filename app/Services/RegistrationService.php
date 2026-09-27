<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RegistrationService
{
    public function register(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $company = Company::create(['name' => $data['company_name']]);
            $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->company_id = $company->id;
            $user->role_id = Role::where('name', 'owner')->firstOrFail()->id;
            $user->save();

            return $user;
        });
    }
}
