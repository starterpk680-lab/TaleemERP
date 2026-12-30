<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    public function test_owner_has_every_permission_of_enabled_modules(): void
    {
        [, $owner] = $this->makeInstitution('School A');

        $this->assertTrue($owner->hasPermission('fees.collect'));
        $this->assertTrue($owner->hasPermission('users.permissions'));
        $this->assertFalse($owner->hasPermission('platform.plans.manage'));
    }

    public function test_role_permissions_apply(): void
    {
        [$a] = $this->makeInstitution('School A');
        $accountant = $this->makeStaff($a, 'accountant');

        $this->assertTrue($accountant->hasPermission('fees.collect'));
        $this->assertFalse($accountant->hasPermission('users.create'));
        $this->assertFalse($accountant->hasPermission('attendance.edit_locked'));
    }

    public function test_direct_grants_and_denials_override_roles(): void
    {
        [$a] = $this->makeInstitution('School A');
        $teacher = $this->makeStaff($a, 'teacher');

        $teacher->directPermissions()->attach(Permission::query()->where('name', 'fees.view')->value('id'), ['granted' => true]);
        $teacher->directPermissions()->attach(Permission::query()->where('name', 'attendance.mark')->value('id'), ['granted' => false]);
        $teacher->flushPermissionCache();

        $this->assertTrue($teacher->hasPermission('fees.view'));
        $this->assertFalse($teacher->hasPermission('attendance.mark'));
        $this->assertTrue($teacher->hasPermission('attendance.view'));
    }

    public function test_disabled_modules_remove_permissions_even_for_owners(): void
    {
        [$a, $owner] = $this->makeInstitution('School A');
        $a->forceFill(['settings' => ['modules' => ['fees']]])->save();
        $owner->refresh();

        $this->assertTrue($owner->hasPermission('fees.collect'));
        $this->assertTrue($owner->hasPermission('students.view'), 'Core modules are always on.');
        $this->assertFalse($owner->hasPermission('payroll.view'));
    }

    public function test_inactive_users_have_no_permissions(): void
    {
        [$a] = $this->makeInstitution('School A');
        $accountant = $this->makeStaff($a, 'accountant', ['status' => 'inactive']);

        $this->assertSame([], $accountant->effectivePermissions());
    }

    public function test_roles_from_another_institution_never_apply(): void
    {
        [$a] = $this->makeInstitution('School A');
        [$b] = $this->makeInstitution('School B');
        $staffA = $this->makeStaff($a);

        $roleOfB = Role::query()->where('institution_id', $b->id)->where('key', 'accountant')->first();
        $staffA->roles()->attach($roleOfB);
        $staffA->flushPermissionCache();

        $this->assertFalse($staffA->hasPermission('fees.collect'));
    }

    public function test_dashboard_requires_permission_on_the_server(): void
    {
        [$a] = $this->makeInstitution('School A');
        $student = $this->makeStaff($a, 'student', ['user_type' => 'student']);

        $this->actingAs($student)->get("/app/{$a->slug}/dashboard")->assertForbidden();
        $this->actingAs($student)->get("/app/{$a->slug}/portal")->assertOk();
    }

    public function test_new_institutions_receive_default_roles(): void
    {
        [$a] = $this->makeInstitution('School A');

        $keys = Role::query()->where('institution_id', $a->id)->pluck('key')->all();
        foreach (['principal', 'accountant', 'teacher', 'class_teacher', 'exam_controller', 'hr_manager', 'librarian', 'receptionist', 'student', 'parent'] as $key) {
            $this->assertContains($key, $keys);
        }
    }
}
