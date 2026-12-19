<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the platform Super Admin from SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD
 * in .env. Credentials are never hardcoded. Skips silently if not configured.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('taleem.super_admin.email');
        $password = config('taleem.super_admin.password');

        if (! $email || ! $password) {
            $this->command?->warn('SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD not set: skipping Super Admin. Use `php artisan taleem:create-super-admin you@example.com` later.');

            return;
        }

        if (User::query()->where('email', strtolower($email))->exists()) {
            $this->command?->info('Super Admin already exists.');

            return;
        }

        $user = new User([
            'name' => config('taleem.super_admin.name'),
            'email' => strtolower($email),
            'password' => $password,
            'status' => User::STATUS_ACTIVE,
        ]);
        $user->user_type = User::TYPE_SUPER_ADMIN;
        $user->email_verified_at = now();
        $user->save();

        $this->command?->info("Super Admin created: {$user->email}");
    }
}
