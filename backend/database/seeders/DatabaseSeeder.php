<?php

namespace Database\Seeders;

use App\Models\PlatformBranding;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        PlatformBranding::firstOrCreate([], [
            'platform_name' => 'TaleemERP',
            'tagline' => 'Complete School & Academy Management ERP',
            'logo_version' => 1,
            'favicon_version' => 1,
            'primary_color' => '#2563EB',
            'secondary_color' => '#6D28D9',
        ]);

        $roles = [
            ['name' => 'Super Admin', 'slug' => 'super_admin'],
            ['name' => 'Institution Owner', 'slug' => 'institution_owner'],
            ['name' => 'Institution Admin', 'slug' => 'institution_admin'],
            ['name' => 'Accountant', 'slug' => 'accountant'],
            ['name' => 'HR Manager', 'slug' => 'hr_manager'],
            ['name' => 'Teacher', 'slug' => 'teacher'],
            ['name' => 'Receptionist', 'slug' => 'receptionist'],
            ['name' => 'Parent', 'slug' => 'parent'],
            ['name' => 'Student', 'slug' => 'student'],
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(
                ['institution_id' => null, 'slug' => $role['slug']],
                ['name' => $role['name'], 'is_system' => true]
            );
        }

        $superAdminRole = Role::where('slug', 'super_admin')->first();

        User::firstOrCreate(
            ['email' => 'admin@trafiloop.org'],
            [
                'role_id' => $superAdminRole->id,
                'name' => 'Platform Super Admin',
                'username' => 'superadmin',
                'password' => Hash::make('ChangeMe@123!'),
                'is_super_admin' => true,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $plans = [
            ['name' => 'Starter', 'slug' => 'starter', 'price_monthly_pkr' => 2500, 'price_yearly_pkr' => 25000, 'max_students' => 150, 'max_staff' => 20, 'max_branches' => 1, 'sort_order' => 1],
            ['name' => 'Professional', 'slug' => 'professional', 'price_monthly_pkr' => 5000, 'price_yearly_pkr' => 50000, 'max_students' => 400, 'max_staff' => 50, 'max_branches' => 2, 'sort_order' => 2],
            ['name' => 'Business', 'slug' => 'business', 'price_monthly_pkr' => 9000, 'price_yearly_pkr' => 90000, 'max_students' => 1000, 'max_staff' => 120, 'max_branches' => 5, 'sort_order' => 3],
            ['name' => 'Enterprise', 'slug' => 'enterprise', 'price_monthly_pkr' => 15000, 'price_yearly_pkr' => 150000, 'max_students' => 5000, 'max_staff' => 500, 'max_branches' => 20, 'sort_order' => 4],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::firstOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
