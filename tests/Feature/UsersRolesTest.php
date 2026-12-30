<?php

namespace Tests\Feature;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UsersRolesTest extends TestCase
{
    private Institution $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
    }

    private function url(string $p): string
    {
        return "/app/al-noor/{$p}";
    }

    private function role(string $key): Role
    {
        return Role::query()->where('institution_id', $this->school->id)->where('key', $key)->firstOrFail();
    }

    private function newUser(array $overrides = []): array
    {
        return ['name' => 'Ayesha Teacher', 'user_type' => 'teacher', 'username' => 'Ayesha.T', 'phone' => '0301 2345678', 'roles' => [$this->role('teacher')->id], 'branches' => [$this->school->mainBranch()->id], ...$overrides];
    }

    public function test_owner_creates_a_sub_user_who_can_sign_in(): void
    {
        $this->actingAs($this->owner)->post($this->url('users'), $this->newUser())->assertRedirect($this->url('users'))->assertSessionHas('credentials');

        $user = User::query()->where('username', 'ayesha.t')->firstOrFail();
        $this->assertSame($this->school->id, $user->institution_id);
        $this->assertSame('+923012345678', $user->phone);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->hasPermission('timetable.view'));
        $this->assertFalse($user->hasPermission('users.view'));
        $password = session('credentials')['password'];

        auth()->logout();
        $this->post('/app/al-noor/login', ['login' => 'ayesha.t', 'password' => $password])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_sign_in_identifier_and_branch_rules(): void
    {
        $this->actingAs($this->owner);
        $this->post($this->url('users'), $this->newUser(['username' => null, 'phone' => null, 'email' => null]))->assertSessionHasErrors('email');
        $this->post($this->url('users'), $this->newUser(['branches' => []]))->assertSessionHasErrors('branches');
        $this->post($this->url('users'), $this->newUser(['email' => $this->owner->email]))->assertSessionHasErrors('email');
        $this->post($this->url('users'), $this->newUser())->assertSessionHasNoErrors();
        $this->post($this->url('users'), $this->newUser(['username' => 'other']))->assertSessionHasErrors('phone');

        [$other] = $this->makeInstitution('Other');
        $foreignRole = Role::query()->where('institution_id', $other->id)->first();
        $this->post($this->url('users'), $this->newUser(['username' => 'xone', 'phone' => null, 'roles' => [$foreignRole->id]]))->assertSessionHasErrors('roles.0');
        $this->post($this->url('users'), $this->newUser(['username' => 'xtwo', 'phone' => null, 'branches' => [Branch::query()->withoutGlobalScopes()->where('institution_id', $other->id)->value('id')]]))->assertSessionHasErrors('branches');
    }

    public function test_plan_staff_limit_is_enforced(): void
    {
        $plan = Plan::query()->create(['name' => 'Tiny', 'slug' => 'tiny', 'max_staff' => 1, 'duration_days' => 30, 'trial_days' => 7, 'status' => 'active']);
        $this->school->forceFill(['plan_id' => $plan->id])->save();

        $this->actingAs($this->owner)->post($this->url('users'), $this->newUser())->assertSessionHasErrors('staff');
        $this->assertSame(1, User::query()->where('institution_id', $this->school->id)->count());
    }

    public function test_individual_permission_overrides(): void
    {
        $this->actingAs($this->owner)->post($this->url('users'), $this->newUser());
        $user = User::query()->where('username', 'ayesha.t')->firstOrFail();

        $this->get($this->url("users/{$user->id}/permissions"))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/users/permissions')->has('matrix'));
        $this->put($this->url("users/{$user->id}/permissions"), ['overrides' => ['classes.view' => 'grant', 'timetable.view' => 'deny', 'not.a.permission' => 'grant']])->assertSessionHasNoErrors();

        $user = $user->fresh();
        $this->assertTrue($user->hasPermission('classes.view'));
        $this->assertFalse($user->hasPermission('timetable.view'));
        $this->assertSame(2, $user->directPermissions()->count());

        // Permissions of modules outside the plan never apply
        $plan = Plan::query()->create(['name' => 'Basic', 'slug' => 'basic', 'duration_days' => 30, 'trial_days' => 7, 'status' => 'active']);
        $plan->syncModules(['fees']);
        $this->school->forceFill(['plan_id' => $plan->id])->save();
        $this->put($this->url("users/{$user->id}/permissions"), ['overrides' => ['library.view' => 'grant']]);
        $this->assertFalse($user->fresh()->hasPermission('library.view'));

        // Owner's permissions can't be edited
        $this->get($this->url("users/{$this->owner->id}/permissions"))->assertRedirect($this->url('users'));
    }

    public function test_non_owner_admins_cannot_hand_out_more_than_they_have(): void
    {
        $manager = $this->makeStaff($this->school, null);
        $this->actingAs($this->owner)->put($this->url("users/{$manager->id}/permissions"), ['overrides' => ['users.view' => 'grant', 'users.create' => 'grant', 'users.permissions' => 'grant', 'roles.view' => 'grant', 'roles.edit' => 'grant', 'classes.view' => 'grant']]);
        $manager = $manager->fresh();

        // Can create users, but not with the Principal role (which has permissions the manager lacks)
        $this->actingAs($manager)->post($this->url('users'), $this->newUser(['roles' => [$this->role('principal')->id]]))->assertSessionHasErrors('roles');
        $target = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($manager)->put($this->url("users/{$target->id}/permissions"), ['overrides' => ['settings.edit' => 'grant']])->assertSessionHasErrors('overrides');
        $this->actingAs($manager)->put($this->url("users/{$target->id}/permissions"), ['overrides' => ['classes.view' => 'grant']])->assertSessionHasNoErrors();

        $teacherRole = $this->role('teacher');
        $this->actingAs($manager)->put($this->url("roles/{$teacherRole->id}"), ['name' => 'Teacher', 'permissions' => [...$teacherRole->permissions()->pluck('name')->all(), 'settings.edit']])->assertSessionHasErrors('permissions');

        // And can't touch the owner
        $this->actingAs($manager)->post($this->url("users/{$this->owner->id}/status"))->assertForbidden();
    }

    public function test_deactivate_and_reset_password(): void
    {
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($this->owner)->post($this->url("users/{$teacher->id}/status"))->assertRedirect();
        $this->assertSame('inactive', $teacher->fresh()->status);
        $this->actingAs($teacher->fresh())->get($this->url('dashboard'))->assertRedirect();
        $this->assertGuest();

        $this->actingAs($this->owner)->post($this->url("users/{$teacher->id}/status"));
        $this->assertSame('active', $teacher->fresh()->status);

        $this->post($this->url("users/{$this->owner->id}/status"))->assertSessionHasErrors('user');

        $this->post($this->url("users/{$teacher->id}/password"), ['password' => 'Temp#Pass2026'])->assertSessionHas('credentials');
        $teacher = $teacher->fresh();
        $this->assertTrue(Hash::check('Temp#Pass2026', $teacher->password));
        $this->assertTrue($teacher->must_change_password);
    }

    public function test_users_are_linked_to_staff_records(): void
    {
        $employee = app(TenantContext::class)->runAs($this->school, function () {
            app(BranchContext::class)->set($this->school->mainBranch());

            return Employee::query()->create(['employee_no' => 'EMP-9', 'name' => 'Sana Malik', 'employment_type' => 'permanent', 'status' => 'active', 'is_teacher' => true]);
        });

        $this->actingAs($this->owner)->get($this->url("users/create?employee={$employee->id}"))->assertInertia(fn (Assert $p) => $p->where('prefill.name', 'Sana Malik'));
        $this->post($this->url('users'), $this->newUser(['employee_id' => $employee->id]))->assertSessionHasNoErrors();
        $user = User::query()->where('username', 'ayesha.t')->firstOrFail();
        $this->assertSame($user->id, $employee->fresh()->user_id);

        $this->put($this->url("users/{$user->id}"), $this->newUser(['employee_id' => null]))->assertSessionHasNoErrors();
        $this->assertNull($employee->fresh()->user_id);
    }

    public function test_roles_can_be_created_edited_and_deleted_safely(): void
    {
        $this->actingAs($this->owner)->get($this->url('roles'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/roles')->has('matrix'));

        $this->post($this->url('roles'), ['name' => 'Exam Coordinator', 'permissions' => ['classes.view', 'subjects.view', 'bogus.permission']])->assertSessionHasNoErrors();
        $role = Role::query()->where('institution_id', $this->school->id)->where('name', 'Exam Coordinator')->firstOrFail();
        $this->assertEqualsCanonicalizing(['classes.view', 'subjects.view'], $role->permissions()->pluck('name')->all());
        $this->post($this->url('roles'), ['name' => 'Exam Coordinator'])->assertSessionHasErrors('name');

        $user = $this->makeStaff($this->school, null);
        $user->roles()->attach($role);
        $this->put($this->url("roles/{$role->id}"), ['name' => 'Exam Coordinator', 'permissions' => ['classes.view', 'timetable.view']]);
        $this->assertTrue($user->fresh()->hasPermission('timetable.view'));
        $this->assertFalse($user->fresh()->hasPermission('subjects.view'));

        $this->delete($this->url("roles/{$role->id}"))->assertSessionHasErrors('role');
        $user->roles()->detach();
        $this->delete($this->url("roles/{$role->id}"))->assertSessionHasNoErrors();

        [$other, $otherOwner] = $this->makeInstitution('Other');
        $this->actingAs($otherOwner)->put("/app/{$other->slug}/roles/{$this->role('teacher')->id}", ['name' => 'Hacked'])->assertNotFound();
    }

    public function test_staff_without_user_permissions_cannot_open_user_management(): void
    {
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($teacher);
        $this->get($this->url('users'))->assertForbidden();
        $this->get($this->url('roles'))->assertForbidden();
        $this->post($this->url('users'), $this->newUser())->assertForbidden();
    }
}
