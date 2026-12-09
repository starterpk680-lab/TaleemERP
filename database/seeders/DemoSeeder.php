<?php

namespace Database\Seeders;

use App\Core\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Modules\Platform\Services\InstitutionProvisioner;
use Illuminate\Database\Seeder;

/**
 * Two sample institutions for local/staging testing (never production).
 * Default password for every demo account: "password".
 */
class DemoSeeder extends Seeder
{
    public function run(InstitutionProvisioner $provisioner, TenantContext $tenant): void
    {
        if (! User::query()->where('email', 'superadmin@taleemerp.test')->exists()) {
            $admin = new User(['name' => 'Platform Admin', 'email' => 'superadmin@taleemerp.test', 'password' => 'password', 'status' => 'active']);
            $admin->user_type = User::TYPE_SUPER_ADMIN;
            $admin->email_verified_at = now();
            $admin->save();
        }

        $schools = [
            ['name' => 'Al-Noor Public School', 'slug' => 'al-noor', 'type' => 'school', 'city' => 'Lahore', 'phone' => '0300-1234567', 'owner' => 'Ayesha Khan', 'email' => 'owner@alnoor.test'],
            ['name' => 'Bright Future Academy', 'slug' => 'bright-future', 'type' => 'academy', 'city' => 'Karachi', 'phone' => '+92 321 7654321', 'owner' => 'Imran Siddiqui', 'email' => 'owner@brightfuture.test'],
        ];

        foreach ($schools as $data) {
            if (Institution::query()->where('slug', $data['slug'])->exists()) {
                continue;
            }

            $result = $provisioner->provision(
                ['name' => $data['name'], 'slug' => $data['slug'], 'type' => $data['type'], 'city' => $data['city'], 'phone' => $data['phone'], 'email' => $data['email']],
                ['name' => $data['owner'], 'email' => $data['email'], 'phone' => $data['phone'], 'password' => 'password'],
            );

            $institution = $result['institution'];

            $tenant->runAs($institution, function () use ($institution) {
                Branch::query()->create(['name' => 'City Campus', 'code' => 'CITY', 'status' => 'active']);

                $accountant = Role::query()->inCurrentTenant()->where('key', 'accountant')->first();
                $teacherRole = Role::query()->inCurrentTenant()->where('key', 'teacher')->first();
                $main = $institution->mainBranch();

                $staff = [
                    ['name' => 'Bilal Ahmed', 'username' => 'bilal', 'type' => User::TYPE_STAFF, 'role' => $accountant],
                    ['name' => 'Sana Malik', 'username' => 'sana', 'type' => User::TYPE_TEACHER, 'role' => $teacherRole],
                ];

                foreach ($staff as $s) {
                    $user = new User(['name' => $s['name'], 'username' => $s['username'], 'password' => 'password', 'user_type' => $s['type'], 'status' => 'active']);
                    $user->institution_id = $institution->id;
                    $user->save();
                    $user->roles()->attach($s['role']);
                    $user->branches()->attach($main);
                }
            });
        }

        $this->command?->info('Demo data ready. Super Admin: superadmin@taleemerp.test / password · School: /app/al-noor/login (owner@alnoor.test or username "bilal") / password');
    }
}
