<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoUsersSeeder extends Seeder
{
    public function run(DemoContext $d): void
    {
        $password = Hash::make(Str::random(64));
        foreach (['Demo Owner', 'Арман · DEMO', 'Данияр · DEMO', 'Алия · DEMO'] as $i => $name) {
            $user = new User(['name' => $name, 'email' => 'demo-'.$d->company->id.'-'.$i.'@example.test', 'password' => $password]);
            $user->company_id = $d->company->id;
            $user->role_id = Role::where('name', $i ? 'salesperson' : 'owner')->firstOrFail()->id;
            $user->save();
            $d->users[] = $user;
        }
        Auth::setUser($d->users[0]);
    }
}
