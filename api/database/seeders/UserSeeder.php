<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Demo accounts, one per role. The password comes from SEED_DEFAULT_PASSWORD. */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $password = (string) config('vshop.seed.password');

        if (strlen($password) < 10) {
            throw new RuntimeException('Set SEED_DEFAULT_PASSWORD (at least 10 characters) in .env before seeding users.');
        }

        $accounts = [
            ['Alex Rivera', 'admin@vshop.test', Role::ADMIN],
            ['Morgan Santos', 'manager@vshop.test', Role::MANAGER],
            ['Jamie Cruz', 'staff@vshop.test', Role::STAFF],
        ];

        foreach ($accounts as [$name, $email, $role]) {
            if (User::query()->where('email', $email)->exists()) {
                continue;
            }

            $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
            $user->role_id = Role::query()->where('slug', $role)->value('id');
            $user->save();
        }
    }
}
