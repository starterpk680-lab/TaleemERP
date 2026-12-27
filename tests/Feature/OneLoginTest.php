<?php

namespace Tests\Feature;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * One sign-in page for everybody (docs/LOGIN_AND_BRANCHES_BRIEF.md, step 1): mobile, CNIC, email or
 * username at /login; "Which school?" when the password is right in several; usernames are not
 * personal, so one that several schools use needs the school's code.
 */
class OneLoginTest extends TestCase
{
    private Institution $noor;

    private Institution $iqra;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->noor, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        [$this->iqra] = $this->makeInstitution('Iqra Academy', 'iqra');
    }

    private function signIn(string $login, string $password = 'password')
    {
        return $this->post('/login', ['login' => $login, 'password' => $password]);
    }

    private function appSignIn(string $login, string $password = 'password', string $school = '')
    {
        return $this->postJson('/api/v1/auth/login', ['school' => $school, 'login' => $login, 'password' => $password, 'device_name' => 'Phone']);
    }

    private function person(Institution $school, array $attributes, ?string $role = 'teacher'): User
    {
        return $this->makeStaff($school, $role, ['email' => null, ...$attributes]);
    }

    private function signOut(): void
    {
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
    }

    public function test_every_kind_of_login_opens_the_persons_own_school(): void
    {
        $teacher = $this->person($this->iqra, ['email' => 'sana@x.test', 'phone' => '+923451112233', 'username' => 'sana.k']);
        app(TenantContext::class)->runAs($this->iqra, function () use ($teacher) {
            app(BranchContext::class)->set($this->iqra->mainBranch());
            $employee = Employee::query()->create(['employee_no' => 'EMP-9', 'name' => 'Sana', 'employment_type' => 'permanent', 'status' => 'active', 'is_teacher' => true]);
            $employee->forceFill(['cnic' => '3520212345671', 'user_id' => $teacher->id])->save();
        });
        app(BranchContext::class)->set(null);

        foreach (['0345-1112233', '+92 345 1112233', '35202-1234567-1', '3520212345671', 'SANA@x.test', 'sana.k', 'Sana.K', 'sana.k@iqra', '0345-1112233@iqra', 'sana@x.test@iqra'] as $login) {
            $this->signIn($login)->assertRedirect('/app/iqra/dashboard');
            $this->assertAuthenticatedAs($teacher);
            $this->signOut();
        }
    }

    public function test_parent_signs_in_with_a_mobile_number_and_lands_on_the_portal(): void
    {
        $parent = $this->person($this->noor, ['user_type' => User::TYPE_PARENT, 'phone' => '+923004445566'], null);
        $this->signIn('0300 4445566')->assertRedirect($parent->homeUrl());
        $this->assertAuthenticatedAs($parent);
    }

    public function test_super_admin_uses_email_only(): void
    {
        $admin = $this->superAdmin();
        $admin->forceFill(['phone' => '+923009998877', 'username' => 'boss'])->save();
        $this->signIn('0300 9998877')->assertSessionHasErrors('login');
        $this->signIn('boss')->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->signIn($admin->email)->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_same_password_in_two_schools_asks_which_school(): void
    {
        $this->person($this->noor, ['phone' => '+923004445566']);
        $b = $this->person($this->iqra, ['phone' => '+923004445566']);

        $this->signIn('0300 4445566')->assertRedirect('/login/school');
        $this->assertGuest();
        $this->get('/login/school')->assertOk()->assertInertia(fn (Assert $p) => $p->component('auth/choose-school')->has('schools', 2)
            ->has('schools.0', fn (Assert $s) => $s->hasAll(['slug', 'name', 'city', 'logo_url', 'role_label'])->missing('user_id')));

        $this->post('/login/school', ['school' => 'iqra'])->assertRedirect('/app/iqra/dashboard');
        $this->assertAuthenticatedAs($b);

        // Used once.
        $this->signOut();
        $this->post('/login/school', ['school' => 'al-noor'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_password_decides_when_it_is_right_in_one_school_only(): void
    {
        $a = $this->person($this->noor, ['phone' => '+923004445566', 'password' => 'noor-Pass-1']);
        $b = $this->person($this->iqra, ['phone' => '+923004445566', 'password' => 'iqra-Pass-1']);

        $this->signIn('0300 4445566', 'iqra-Pass-1')->assertRedirect('/app/iqra/dashboard');
        $this->assertAuthenticatedAs($b);
        // Not a wrong try in the other school.
        $this->assertSame(0, $a->fresh()->failed_logins);
    }

    public function test_the_choice_cannot_be_opened_guessed_or_kept(): void
    {
        $this->get('/login/school')->assertRedirect('/login');
        $this->post('/login/school', ['school' => 'al-noor'])->assertRedirect('/login');

        [$third] = $this->makeInstitution('Third School', 'third');
        $this->person($this->noor, ['phone' => '+923004445566']);
        $b = $this->person($this->iqra, ['phone' => '+923004445566']);
        $this->person($third, ['phone' => '+923004445566', 'password' => 'something-else']);

        // A school where the password was wrong is neither shown nor accepted.
        $this->signIn('0300 4445566');
        $this->get('/login/school')->assertInertia(fn (Assert $p) => $p->has('schools', 2));
        $this->post('/login/school', ['school' => 'third'])->assertSessionHasErrors('school');
        $this->assertGuest();

        // Too late.
        $this->travel(6)->minutes();
        $this->post('/login/school', ['school' => 'iqra'])->assertRedirect('/login');
        $this->assertGuest();

        // The password was changed, or the account switched off, in between.
        $this->signIn('0300 4445566');
        $b->fresh()->forceFill(['password' => 'changed-Pass-1'])->save();
        $this->post('/login/school', ['school' => 'iqra'])->assertRedirect('/login');
        $this->assertGuest();
        $b->fresh()->forceFill(['password' => 'password'])->save();
        $this->signIn('0300 4445566');
        $b->fresh()->forceFill(['status' => User::STATUS_INACTIVE])->save();
        $this->post('/login/school', ['school' => 'iqra'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_closed_schools_are_not_offered_and_suspended_ones_still_open(): void
    {
        $this->person($this->noor, ['phone' => '+923004445566']);
        $b = $this->person($this->iqra, ['phone' => '+923004445566']);
        $this->noor->forceFill(['status' => Institution::STATUS_CLOSED])->save();
        $this->signIn('0300 4445566')->assertRedirect('/app/iqra/dashboard');
        $this->assertAuthenticatedAs($b);
        $this->signOut();

        $this->iqra->forceFill(['status' => Institution::STATUS_CLOSED])->save();
        $this->signIn('0300 4445566')->assertSessionHasErrors('login');
        $this->assertStringContainsString('closed', session('errors')->first('login'));
        $this->assertGuest();

        // Suspended: as before, the person gets in and sees why.
        $this->iqra->forceFill(['status' => Institution::STATUS_SUSPENDED])->save();
        $this->signIn('0300 4445566')->assertRedirect('/app/iqra/dashboard');
        $this->assertAuthenticatedAs($b);
    }

    public function test_a_username_of_several_schools_needs_the_schools_code(): void
    {
        // Two different students, both with admission number 0001 and the school's default password.
        $a = $this->person($this->noor, ['user_type' => User::TYPE_STUDENT, 'username' => '0001'], null);
        $b = $this->person($this->iqra, ['user_type' => User::TYPE_STUDENT, 'username' => '0001'], null);

        $this->signIn('0001')->assertSessionHasErrors('login');
        $this->assertStringContainsString('0001@school-code', session('errors')->first('login'));
        $this->assertGuest();
        $answer = $this->appSignIn('0001')->assertStatus(422)->assertJsonMissingPath('schools')->json('errors.login.0');
        $this->assertStringContainsString('0001@school-code', $answer);

        // However often: nobody's account is locked by it.
        for ($i = 0; $i < 8; $i++) {
            $this->signIn('0001', "guess-{$i}");
            $this->appSignIn('0001', "guess-{$i}");
        }
        $this->assertSame([0, 0], [$a->fresh()->failed_logins, $b->fresh()->failed_logins]);

        $this->signIn('0001@iqra')->assertRedirect($b->homeUrl());
        $this->assertAuthenticatedAs($b);
        $this->signOut();
        $this->appSignIn('0001@al-noor')->assertOk()->assertJsonPath('user.id', $a->id);
        // The school's own page and a school chosen in the app need no code, and accept it.
        $this->post('/app/al-noor/login', ['login' => '0001@al-noor', 'password' => 'password'])->assertRedirect($a->homeUrl());
        $this->assertAuthenticatedAs($a);
        $this->signOut();
        $this->post('/app/al-noor/login', ['login' => '0001', 'password' => 'password'])->assertRedirect($a->homeUrl());
        $this->signOut();
        $this->appSignIn('0001', school: 'iqra')->assertOk()->assertJsonPath('user.id', $b->id);
        // Another school's code on a school's page never leads out of it.
        $this->post('/app/al-noor/login', ['login' => '0001@iqra', 'password' => 'password'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_with_a_school_code_wrong_passwords_count_only_there(): void
    {
        $a = $this->person($this->noor, ['phone' => '+923004445566', 'username' => 'ahmed']);
        $b = $this->person($this->iqra, ['phone' => '+923004445566', 'username' => 'ahmed']);

        for ($i = 0; $i < 3; $i++) {
            $this->signIn('0300 4445566@al-noor', 'wrong');
        }
        $this->assertSame([3, 0], [$a->fresh()->failed_logins, $b->fresh()->failed_logins]);
        $this->travel(2)->minutes();
        $this->appSignIn('ahmed@iqra', 'wrong')->assertStatus(422);
        $this->assertSame([3, 1], [$a->fresh()->failed_logins, $b->fresh()->failed_logins]);

        // Many wrong tries for "ahmed" in one school do not slow down "ahmed" of another.
        for ($i = 0; $i < 16; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])->post('/app/al-noor/login', ['login' => 'ahmed', 'password' => "guess-{$i}"]);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.200'])->post('/app/iqra/login', ['login' => 'ahmed', 'password' => 'password'])->assertRedirect('/app/iqra/dashboard');
        $this->assertAuthenticatedAs($b);
    }

    public function test_wrong_password_and_unknown_logins_get_the_same_answer(): void
    {
        $this->person($this->noor, ['phone' => '+923004445566', 'username' => 'ahmed']);
        foreach (['0300 4445566', 'ahmed', 'ahmed@al-noor', '0399 1234567', 'nobody', 'nobody@al-noor', 'nobody@x.test', '35202-9999999-1'] as $login) {
            $this->signIn($login, 'wrong')->assertSessionHasErrors(['login' => __('auth.failed')]);
        }
        $this->signIn('ahmed@no-such-school')->assertSessionHasErrors('login');
        $this->assertStringContainsString('no-such-school', session('errors')->first('login'));
        $this->assertGuest();
    }

    public function test_an_address_of_another_school_is_not_opened_after_signing_in(): void
    {
        $this->person($this->iqra, ['phone' => '+923004445566']);
        $this->withSession(['url.intended' => url('/app/al-noor/students')])->post('/login', ['login' => '0300 4445566', 'password' => 'password'])->assertRedirect('/app/iqra/dashboard');
    }

    public function test_new_logins_are_shown_ready_to_use_and_a_taken_email_says_what_to_do(): void
    {
        $role = DB::table('roles')->where('institution_id', $this->noor->id)->where('key', 'teacher')->value('id');
        $new = fn (array $d) => $this->actingAs($this->owner)->post('/app/al-noor/users', ['name' => 'Ayesha', 'user_type' => 'teacher', 'roles' => [$role], 'branches' => [$this->noor->mainBranch()->id], ...$d]);

        $new(['username' => 'ayesha.t'])->assertSessionHasNoErrors();
        $this->assertSame('ayesha.t@al-noor', session('credentials')['login']);
        $new(['username' => 'bilal.t', 'phone' => '0300-7778899'])->assertSessionHasNoErrors();
        $this->assertSame('0300-7778899 or bilal.t@al-noor', session('credentials')['login']);

        // The email of an account in another school: refused without saying where it is used.
        $this->person($this->iqra, ['email' => 'sana@x.test']);
        $new(['email' => 'sana@x.test'])->assertSessionHasErrors('email');
        $message = session('errors')->first('email');
        $this->assertStringContainsString('mobile number', $message);
        $this->assertStringNotContainsString('school', $message);
    }

    public function test_the_branch_used_last_opens_at_the_next_sign_in(): void
    {
        $second = app(TenantContext::class)->runAs($this->noor, fn () => Branch::query()->create(['name' => 'Girls Campus', 'code' => 'GC', 'is_main' => false, 'status' => 'active']));
        $teacher = $this->person($this->noor, ['phone' => '+923004445566']);
        $teacher->branches()->attach($second);

        $this->signIn('0300 4445566');
        $this->get('/app/al-noor/dashboard')->assertInertia(fn (Assert $p) => $p->where('branches.active_id', $this->noor->mainBranch()->id));
        $this->post('/app/al-noor/branch', ['branch_id' => $second->id])->assertRedirect();
        $this->signOut();

        $this->signIn('0300 4445566');
        $this->get('/app/al-noor/dashboard')->assertInertia(fn (Assert $p) => $p->where('branches.active_id', $second->id));
        $this->signOut();

        // Taken away in the meantime: the main branch, never the old one.
        $teacher->branches()->detach($second);
        $this->signIn('0300 4445566');
        $this->get('/app/al-noor/dashboard')->assertInertia(fn (Assert $p) => $p->where('branches.active_id', $this->noor->mainBranch()->id)->has('branches.items', 1));
    }
}
