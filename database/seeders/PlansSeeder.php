<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Starter plans (editable by Super Admin). No prices: amounts are agreed per
 * institution and recorded on payments. Only created if no plans exist.
 */
class PlansSeeder extends Seeder
{
    public function run(): void
    {
        if (Plan::query()->exists()) {
            return;
        }

        $plans = [
            [
                'name' => 'Starter', 'slug' => 'starter', 'sort_order' => 1,
                'description' => 'For small schools, academies and tuition centres getting organised.',
                'max_students' => 300, 'max_staff' => 15, 'max_branches' => 1, 'storage_mb' => 1024,
                'features' => ['Students & admissions', 'Attendance', 'Fee management', 'Parent portal'],
                'modules' => ['fees', 'portal', 'communication'],
            ],
            [
                'name' => 'Growth', 'slug' => 'growth', 'sort_order' => 2, 'is_featured' => true,
                'description' => 'Everything a growing institution needs, including exams and payroll.',
                'max_students' => 1000, 'max_staff' => 60, 'max_branches' => 2, 'storage_mb' => 5120,
                'features' => ['Everything in Starter', 'Examinations & report cards', 'Staff & payroll', 'Homework & certificates'],
                'modules' => ['fees', 'portal', 'communication', 'exams', 'payroll', 'homework', 'certificates', 'events'],
            ],
            [
                'name' => 'Network', 'slug' => 'network', 'sort_order' => 3,
                'description' => 'For institutions with several campuses.',
                'max_students' => null, 'max_staff' => null, 'max_branches' => 10, 'storage_mb' => 20480,
                'features' => ['Everything in Growth', 'Multiple branches', 'Library & inventory', 'Priority support'],
                'modules' => ['fees', 'portal', 'communication', 'exams', 'payroll', 'homework', 'certificates', 'events', 'library', 'inventory'],
            ],
        ];

        foreach ($plans as $data) {
            $modules = $data['modules'];
            unset($data['modules']);
            $plan = Plan::query()->create($data + ['duration_days' => 30, 'trial_days' => 7, 'status' => 'active', 'is_public' => true]);
            $plan->syncModules($modules);
        }
    }
}
