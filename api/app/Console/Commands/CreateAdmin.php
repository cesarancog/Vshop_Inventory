<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'vshop:create-admin {email?} {--name=}';

    protected $description = 'Create an administrator account (the password is asked for interactively)';

    public function handle(AuditLogger $audit): int
    {
        $role = Role::query()->where('slug', Role::ADMIN)->first();

        if (! $role) {
            $this->error('Roles are missing. Run: php artisan db:seed --class=RolePermissionSeeder');

            return self::FAILURE;
        }

        $data = [
            'email' => $this->argument('email') ?: $this->ask('Email address'),
            'name' => $this->option('name') ?: $this->ask('Full name'),
            'password' => $this->secret('Password (at least 10 characters, letters and numbers)'),
        ];

        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'name' => ['required', 'string', 'max:100'],
            'password' => ['required', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User($data);
        $user->role_id = $role->id;
        $user->save();
        $audit->log('user.created', "Created administrator {$user->email} from the command line", $user);
        $this->info("Administrator {$user->email} created.");

        return self::SUCCESS;
    }
}
