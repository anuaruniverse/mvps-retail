<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateSuperAdmin extends Command
{
    protected $signature = 'retail:create-super-admin';

    protected $description = 'Create a SaaS administrator using a hidden password prompt';

    public function handle(): int
    {
        $data = ['name' => $this->ask('Name'), 'email' => $this->ask('Email'), 'password' => $this->secret('Password (10+ characters, letters and numbers)')];
        $validator = Validator::make($data, ['name' => 'required|string|max:120', 'email' => 'required|email|unique:users,email', 'password' => ['required', Password::min(10)->letters()->numbers()]]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

return self::FAILURE;
        }
        $user = new User($data);
        $user->is_super_admin = true;
        $user->role_id = Role::where('name', 'super_admin')->firstOrFail()->id;
        $user->save();
        $this->info('Super Admin created. SaaS management screens will be added in a later phase.');

        return self::SUCCESS;
    }
}
