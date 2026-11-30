<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);

        // Production gets roles only; create the first account with
        // "php artisan vshop:create-admin".
        if (app()->isProduction()) {
            $this->command?->warn('Production: sample users and data were not created.');

            return;
        }

        $this->call(UserSeeder::class);

        if (config('vshop.seed.demo')) {
            $this->call([CatalogSeeder::class, DemoHistorySeeder::class]);
        }
    }
}
