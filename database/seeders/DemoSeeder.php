<?php

namespace Database\Seeders;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\Period;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Subject;
use App\Models\Academics\TimetableEntry;
use App\Models\Branch;
use App\Models\Employee;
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

                $users = [];
                foreach ($staff as $s) {
                    $user = new User(['name' => $s['name'], 'username' => $s['username'], 'password' => 'password', 'user_type' => $s['type'], 'status' => 'active']);
                    $user->institution_id = $institution->id;
                    $user->save();
                    $user->roles()->attach($s['role']);
                    $user->branches()->attach($main);
                    $users[$s['username']] = $user;
                }

                $this->academics($main, $users);
            });
        }

        $this->command?->info('Demo data ready. Super Admin: superadmin@taleemerp.test / password · School: /app/al-noor/login (owner@alnoor.test or username "bilal") / password');
    }

    /** Sample academic structure so every Phase 4 screen has something to show locally. */
    private function academics(Branch $main, array $users): void
    {
        app(BranchContext::class)->set($main);

        $session = AcademicSession::query()->create(['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31']);
        $session->forceFill(['is_current' => true])->save();

        $emp = fn (string $no, string $name, string $designation, bool $teacher, ?User $user = null) => Employee::query()->create([
            'employee_no' => $no, 'name' => $name, 'designation' => $designation, 'is_teacher' => $teacher, 'employment_type' => 'permanent',
            'status' => 'active', 'joining_date' => '2024-04-01', 'phone' => '+92300'.random_int(1000000, 9999999), 'user_id' => $user?->id,
        ]);
        $sana = $emp('EMP-0001', 'Sana Malik', 'Senior Teacher', true, $users['sana'] ?? null);
        $imran = $emp('EMP-0002', 'Imran Qureshi', 'Mathematics Teacher', true);
        $hina = $emp('EMP-0003', 'Hina Shah', 'English Teacher', true);
        $emp('EMP-0004', 'Bilal Ahmed', 'Accountant', false, $users['bilal'] ?? null);

        $subjects = collect([['English', 'ENG', $hina], ['Urdu', 'URD', $sana], ['Mathematics', 'MATH', $imran], ['General Science', 'SCI', $imran], ['Islamiyat', 'ISL', $sana]])
            ->map(fn ($s) => [Subject::query()->create(['name' => $s[0], 'code' => $s[1], 'type' => 'theory']), $s[2]]);

        $sections = [];
        foreach (range(1, 5) as $n) {
            $class = SchoolClass::query()->create(['name' => "Class {$n}", 'numeric_level' => $n, 'sort_order' => $n]);
            foreach ($n === 5 ? ['A'] : ['A', 'B'] as $i => $name) {
                $sections["{$n}{$name}"] = $class->sections()->create(['name' => $name, 'capacity' => 35, 'class_teacher_id' => [$sana, $hina, $imran][($n + $i) % 3]->id]);
            }
            foreach ($subjects as [$subject, $teacher]) {
                ClassSubject::query()->create(['session_id' => $session->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id, 'total_marks_default' => 100, 'periods_per_week' => 6]);
            }
        }

        $periods = [];
        foreach ([['Period 1', '08:00', '08:40'], ['Period 2', '08:40', '09:20'], ['Period 3', '09:20', '10:00'], ['Break', '10:00', '10:20', true], ['Period 4', '10:20', '11:00'], ['Period 5', '11:00', '11:40'], ['Period 6', '11:40', '12:20']] as $i => $p) {
            $periods[] = Period::query()->create(['name' => $p[0], 'starts_at' => $p[1], 'ends_at' => $p[2], 'is_break' => $p[3] ?? false, 'sort_order' => $i]);
        }
        $lessons = array_values(array_filter($periods, fn ($p) => ! $p->is_break));
        foreach (range(1, 6) as $day) {
            foreach ($lessons as $i => $period) {
                [$subject, $teacher] = $subjects[($day + $i) % $subjects->count()];
                TimetableEntry::query()->create(['session_id' => $session->id, 'section_id' => $sections['5A']->id, 'day_of_week' => $day, 'period_id' => $period->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id]);
            }
        }
    }
}
