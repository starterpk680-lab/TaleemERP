<?php

namespace Tests\Feature;

use App\Core\Auth\DefaultPassword;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\Permission;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Parent and student logins for a whole class at once, with the passwords for the printed slips. */
class ClassLoginsTest extends TestCase
{
    private Institution $school;

    private User $owner;

    /** @var array<string, int> */
    private array $classes = [];

    /** @var array<string, int> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        foreach ([3, 4] as $level) {
            $this->post($this->url('academics/classes'), ['name' => "Class {$level}", 'numeric_level' => $level, 'sections' => ['A']])->assertSessionHasNoErrors();
        }
        $this->classes = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());
        // Ahmed and Sara are one family in two classes; Bilal is another.
        $this->admit('Ahmed', 'Class 3', '0300 1110001');
        $this->admit('Sara', 'Class 4', '0300 1110001');
        $this->admit('Bilal', 'Class 3', '0321 2220002');
    }

    private function url(string $p): string
    {
        return "/app/al-noor/{$p}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function admit(string $name, string $class, string $phone): void
    {
        $this->post($this->url('students'), ['name' => $name, 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => $this->inTenant(fn () => AcademicSession::query()->value('id')),
            'section_id' => $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->findOrFail($this->classes[$class])->sections()->value('id')),
            'father' => ['name' => "Father {$name}", 'phone' => $phone], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
        $this->students[$name] = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->where('name', $name)->value('id'));
    }

    private function plan(string $query): array
    {
        $out = [];
        $this->get($this->url("students/logins?{$query}"))->assertOk()->assertInertia(function (Assert $p) use (&$out) {
            $p->component('tenant/students/logins');
            $out = $p->toArray()['props']['plan'];
        });

        return $out;
    }

    private function make(array $data)
    {
        return $this->postJson($this->url('students/logins'), ['who' => 'parents', 'password' => 'own', 'renew' => false, ...$data]);
    }

    public function test_one_login_per_family_for_a_class_and_it_works(): void
    {
        $plan = $this->plan("who=parents&class={$this->classes['Class 3']}");
        $this->assertCount(2, $plan['ready']);
        $this->assertSame([], $plan['blocked']);

        $slips = $this->make(['ids' => array_column($plan['ready'], 'id')])->assertOk()->assertJsonCount(2, 'slips')->json('slips');
        $ahmed = collect($slips)->firstWhere('login', '0300-1110001');
        $this->assertSame(['Ahmed', 'Sara'], collect($ahmed['children'])->pluck('name')->sort()->values()->all()); // the sister in Class 4 too
        $this->assertNotSame($slips[0]['password'], $slips[1]['password']);
        foreach ($slips as $s) {
            $this->assertMatchesRegularExpression('/^[a-z2-9]{8}$/', $s['password']);
            $this->assertDoesNotMatchRegularExpression('/[lo01i]/', $s['password']); // easy to read on paper
        }

        // The sister's class: nothing left to do for this family.
        $four = $this->plan("who=parents&class={$this->classes['Class 4']}");
        $this->assertCount(0, $four['ready']);
        $this->assertCount(1, $four['unused']);

        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->post('/login', ['login' => $ahmed['login'], 'password' => $ahmed['password']])->assertSessionHasNoErrors();
        $user = User::query()->where('phone', '+923001110001')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->must_change_password);
        $this->assertSame(User::TYPE_PARENT, $user->user_type);
    }

    public function test_passwords_are_never_stored_readable(): void
    {
        $slips = $this->make(['ids' => array_column($this->plan('who=parents&class=all')['ready'], 'id')])->assertOk()->json('slips');
        $this->assertCount(2, $slips);
        foreach ($slips as $s) {
            foreach (['users' => ['password', 'preferences', 'username']] as $table => $columns) {
                foreach ($columns as $c) {
                    $this->assertSame(0, DB::table($table)->where($c, 'like', "%{$s['password']}%")->count(), "{$table}.{$c}");
                }
            }
            $this->assertStringNotContainsString($s['password'], json_encode(session()->all()));
            $this->assertStringNotContainsString($s['password'], json_encode(DB::connection('logs')->table('audit_logs')->get()));
        }
        $this->assertStringContainsString('no-store', (string) $this->make(['ids' => [1]])->headers->get('Cache-Control'));
    }

    public function test_doing_it_twice_makes_no_second_login_and_changes_no_password(): void
    {
        $ids = array_column($this->plan('who=parents&class=all')['ready'], 'id');
        $this->make(['ids' => $ids])->assertJsonCount(2, 'slips');
        $before = User::query()->where('user_type', 'parent')->pluck('password', 'id')->all();
        $this->make(['ids' => $ids])->assertOk()->assertJsonCount(0, 'slips')->assertJsonCount(2, 'skipped');
        $this->assertSame($before, User::query()->where('user_type', 'parent')->pluck('password', 'id')->all());
    }

    public function test_lost_slips_can_be_made_again_only_for_people_who_never_signed_in(): void
    {
        $first = collect($this->make(['ids' => array_column($this->plan('who=parents&class=all')['ready'], 'id')])->json('slips'));
        $used = User::query()->where('phone', '+923001110001')->firstOrFail();
        $used->forceFill(['last_login_at' => now(), 'must_change_password' => false])->save();
        $hash = $used->password;

        $plan = $this->plan('who=parents&class=all');
        $this->assertCount(1, $plan['unused']);
        $this->assertSame(1, $plan['in_use']);
        $all = $this->inTenant(fn () => Guardian::query()->whereNotNull('user_id')->pluck('id')->all());
        $again = $this->make(['ids' => $all, 'renew' => true])->assertOk()->assertJsonCount(1, 'slips')->json('slips.0');
        $this->assertSame('0321-2220002', $again['login']);
        $this->assertNotSame($first->firstWhere('login', '0321-2220002')['password'], $again['password']);
        $this->assertTrue(Hash::check($again['password'], User::query()->where('phone', '+923212220002')->value('password')));
        $this->assertSame($hash, $used->fresh()->password); // a parent who uses it is never disturbed
    }

    public function test_student_logins_use_the_admission_number_with_the_schools_code(): void
    {
        $plan = $this->plan("who=students&class={$this->classes['Class 3']}");
        $this->assertCount(2, $plan['ready']);
        $slips = $this->make(['who' => 'students', 'ids' => array_column($plan['ready'], 'id')])->assertOk()->json('slips');
        $this->assertSame(['ans00001@al-noor', 'ans00003@al-noor'], collect($slips)->pluck('login')->sort()->values()->all());
        $this->assertSame(2, User::query()->where('user_type', 'student')->count());
        $this->assertSame(0, User::query()->where('user_type', 'parent')->count());
    }

    public function test_families_that_cannot_get_one_are_listed_with_the_reason(): void
    {
        $this->inTenant(function () {
            Guardian::query()->where('name', 'Father Ahmed')->update(['phone' => null, 'cnic' => null]);
        });
        $this->makeStaff($this->school, 'teacher', ['phone' => '+923212220002']); // Bilal's father teaches here
        $plan = $this->plan('who=parents&class=all');
        $this->assertCount(0, $plan['ready']);
        $reasons = collect($plan['blocked'])->pluck('reason')->implode(' ');
        $this->assertStringContainsString('mobile number or CNIC', $reasons);
        $this->assertStringContainsString('already used by another account', $reasons);

        // Asking anyway makes nothing.
        $ids = $this->inTenant(fn () => Guardian::query()->pluck('id')->all());
        $this->make(['ids' => array_slice($ids, 0, 10)])->assertOk()->assertJsonCount(0, 'slips');
        $this->assertSame(0, User::query()->where('user_type', 'parent')->count());
    }

    public function test_the_schools_default_password_only_when_asked(): void
    {
        app(DefaultPassword::class)->set($this->school, 'Noor-2026');
        $ids = array_column($this->plan('who=parents&class=all')['ready'], 'id');
        $this->assertNotSame('Noor-2026', $this->make(['ids' => [$ids[0]]])->json('slips.0.password'));
        $this->make(['ids' => [$ids[1]], 'password' => 'default'])->assertJsonPath('slips.0.password', 'Noor-2026');
    }

    public function test_only_this_school_this_branch_and_with_permission(): void
    {
        [$other, $otherOwner] = $this->makeInstitution('Iqra School', 'iqra');
        $ids = $this->inTenant(fn () => Guardian::query()->whereNotNull('phone')->pluck('id')->all());
        $this->app['auth']->forgetGuards();
        $this->actingAs($otherOwner)->postJson('/app/iqra/students/logins', ['who' => 'parents', 'password' => 'own', 'renew' => false, 'ids' => $ids])->assertOk()->assertJsonCount(0, 'slips');
        $this->assertSame(0, User::query()->where('user_type', 'parent')->count());

        // A person of another branch: neither shown nor made.
        $girls = $this->inTenant(fn () => Branch::query()->create(['name' => 'Girls Campus', 'code' => 'GC', 'is_main' => false, 'status' => 'active']));
        $head = $this->makeStaff($this->school, 'principal');
        $head->branches()->sync([$girls->id]);
        $head->directPermissions()->attach(Permission::query()->where('name', 'users.create')->value('id'), ['granted' => true]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($head);
        $this->assertCount(0, $this->plan('who=parents&class=all')['ready']);
        $this->make(['ids' => $ids])->assertOk()->assertJsonCount(0, 'slips');
        $this->make(['who' => 'students', 'ids' => array_values($this->students)])->assertOk()->assertJsonCount(0, 'slips');

        // A teacher may not do this at all.
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher)->get($this->url('students/logins'))->assertForbidden();
        $this->make(['ids' => $ids])->assertForbidden();
        $this->assertSame(0, User::query()->whereIn('user_type', ['parent', 'student'])->count());
    }

    public function test_at_most_ten_at_a_time_so_the_page_never_times_out(): void
    {
        $this->make(['ids' => range(1, 11)])->assertStatus(422);
        $this->make(['ids' => []])->assertStatus(422);
        $this->make(['ids' => [1], 'who' => 'staff'])->assertStatus(422);
    }
}
