<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionsSeeder::class,
            PlansSeeder::class,
            WebsiteSeeder::class,
            SuperAdminSeeder::class,
        ]);

        // Sample institutions for local development and staging ONLY.
        if (app()->environment(['local', 'staging', 'testing'])) {
            $this->call(DemoSeeder::class);
        }
    }
}
