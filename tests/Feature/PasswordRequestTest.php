<?php

namespace Tests\Feature;

use App\Core\Auth\DefaultPassword;
use App\Core\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** "Forgot password" with any login: an email link when there is an email, else the school is asked. */
class PasswordRequestTest extends TestCase
{
    private Institution $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
    }

    private function person(array $attributes, ?string $role = null, ?Institution $school = null): User
    {
        return $this->makeStaff($school ?? $this->school, $role, ['email' => null, 'user_type' => $role ? 'teacher' : User::TYPE_PARENT, ...$attributes]);
    }

    private function ask(string $login)
    {
        $this->app['auth']->forgetGuards();

        return $this->post('/forgot-password', ['login' => $login]);
    }

    private function notices(User $user): int
    {
        return DB::table('user_notifications')->where('user_id', $user->id)->where('type', 'security')->count();
    }

    /** @return list<array<string, mixed>> */
    private function requests(User $by): array
    {
        $out = [];
        $this->app['auth']->forgetGuards();
        $this->actingAs($by)->get('/app/al-noor/users/password-requests')->assertOk()->assertInertia(function (Assert $p) use (&$out) {
            $out = $p->component('tenant/users/password-requests')->toArray()['props']['requests'];
        });

        return $out;
    }

    public function test_a_parent_without_email_asks_and_the_school_resets_with_one_button(): void
    {
        $parent = $this->person(['name' => 'Father Ahmed', 'phone' => '+923001110001']);
        $token = $parent->createToken('Phone');
        $this->ask('0300-1110001')->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(1, $this->notices($this->owner));

        $list = $this->requests($this->owner);
        $this->assertCount(1, $list);
        $this->assertSame(['Father Ahmed', '0300-1110001', false], [$list[0]['name'], $list[0]['phone'], $list[0]['locked']]);

        // Never the school's default password: whoever asked in someone else's name may know it.
        app(DefaultPassword::class)->set($this->school, 'Noor-2026');
        $this->post("/app/al-noor/users/password-requests/{$parent->id}")->assertSessionHasNoErrors();
        $new = session('credentials')['password'];
        $this->assertMatchesRegularExpression('/^[a-z2-9]{8}$/', $new);
        $this->assertSame('+923001110001', session('credentials')['phone']);
        $parent->refresh();
        $this->assertTrue(Hash::check($new, $parent->password));
        $this->assertTrue($parent->must_change_password);
        $this->assertNull($parent->password_requested_at);
        $this->assertSame(0, $parent->tokens()->count());
        $this->assertSame([], $this->requests($this->owner));
        $this->post("/app/al-noor/users/password-requests/{$parent->id}")->assertNotFound(); // done: no second reset by a double click
    }

    public function test_everybody_gets_the_same_answer(): void
    {
        $this->person(['phone' => '+923001110001']);
        $this->person(['phone' => '+923001110002', 'email' => 'mail@x.test'], 'teacher');
        $this->person(['phone' => '+923001110003', 'status' => User::STATUS_INACTIVE]);
        $answers = [];
        foreach (['0300-1110001', '0300-1110002', '0300-1110003', '0300-9999999', 'nobody', 'nobody@x.test', 'mail@x.test', '35202-1234567-1'] as $login) {
            $this->travel(1)->minutes();
            $answers[] = $this->ask($login)->assertSessionHasNoErrors()->getSession()->get('status');
            $res = $this->postJson('/api/v1/auth/forgot', ['login' => $login])->assertOk();
            $answers[] = $res->json('message');
            $this->assertSame(['message'], array_keys($res->json()));
        }
        $this->assertCount(1, array_unique($answers));
        $this->assertSame(1, User::query()->whereNotNull('password_requested_at')->where('phone', '+923001110001')->count());
        $this->assertSame(0, User::query()->whereNotNull('password_requested_at')->where('status', User::STATUS_INACTIVE)->count());
    }

    public function test_a_person_with_an_email_gets_the_link_whatever_they_type(): void
    {
        $teacher = $this->person(['phone' => '+923001110002', 'email' => 'sana@x.test'], 'teacher');
        $this->ask('0300-1110002');
        Notification::assertSentTo($teacher, ResetPassword::class);
        // The email may be an old one, so the school can help too; typing the email itself sends only the link.
        $this->assertNotNull($teacher->fresh()->password_requested_at);

        $other = $this->person(['email' => 'bilal@x.test'], 'teacher');
        $this->travel(2)->minutes();
        $this->ask('bilal@x.test');
        Notification::assertSentTo($other, ResetPassword::class);
        $this->assertNull($other->fresh()->password_requested_at);

        // Nobody in the school can reset the owner: only the link.
        $this->owner->forceFill(['phone' => '+923001110009'])->save();
        $this->travel(2)->minutes();
        $this->ask('0300-1110009');
        Notification::assertSentTo($this->owner, ResetPassword::class);
        $this->assertNull($this->owner->fresh()->password_requested_at);
    }

    public function test_the_same_number_in_two_schools_tells_both_and_a_code_only_one(): void
    {
        [$iqra, $iqraOwner] = $this->makeInstitution('Iqra School', 'iqra');
        $this->person(['phone' => '+923001110001']);
        $b = $this->person(['phone' => '+923001110001'], null, $iqra);
        $this->ask('0300-1110001@al-noor');
        $this->assertSame([1, 0], [$this->notices($this->owner), $this->notices($iqraOwner)]);
        $this->ask('0300-1110001');
        $this->assertSame(1, $this->notices($iqraOwner));
        $this->assertNotNull($b->fresh()->password_requested_at);

        // One school never sees or resets the other's.
        $this->assertCount(1, $this->requests($this->owner));
        $this->post("/app/al-noor/users/password-requests/{$b->id}")->assertNotFound();
        $this->assertTrue(Hash::check('password', $b->fresh()->password));

        // A username of several schools needs the code, as when signing in.
        $this->person(['username' => 'ahmed']);
        $this->person(['username' => 'ahmed'], null, $iqra);
        $this->ask('ahmed')->assertSessionHasErrors('login');
        $this->travel(2)->minutes();
        $this->ask('ahmed@iqra')->assertSessionHasNoErrors();
        $this->assertSame(2, $this->notices($iqraOwner));
    }

    public function test_asking_again_and_again_does_not_flood_the_school(): void
    {
        $this->person(['phone' => '+923001110001']);
        for ($i = 0; $i < 6; $i++) {
            $this->travel(5)->minutes();
            $this->ask('0300-1110001');
        }
        $this->assertSame(1, $this->notices($this->owner));
        $this->travel(13)->hours();
        $this->ask('0300-1110001');
        $this->assertSame(2, $this->notices($this->owner)); // still not helped: one reminder

        // Many different people: the bell stops, the list still has everybody.
        for ($i = 10; $i < 45; $i++) {
            $this->person(['phone' => "+9230022200{$i}"]);
            $this->travel(1)->minutes();
            $this->ask("0300-22200{$i}");
        }
        $this->assertLessThanOrEqual(22, $this->notices($this->owner));
        $this->assertCount(36, $this->requests($this->owner));
    }

    public function test_it_is_closed_when_the_person_signs_in_or_the_school_says_not_needed(): void
    {
        $a = $this->person(['phone' => '+923001110001']);
        $b = $this->person(['phone' => '+923001110002']);
        $this->ask('0300-1110001');
        $this->ask('0300-1110002');
        $this->assertNotNull($a->fresh()->password_requested_at);
        $this->assertNotNull($b->fresh()->password_requested_at);
        $this->post('/login', ['login' => '0300-1110001', 'password' => 'password'])->assertSessionHasNoErrors(); // remembered it
        $this->assertNull($a->fresh()->password_requested_at);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner)->delete("/app/al-noor/users/password-requests/{$b->id}")->assertSessionHasNoErrors();
        $this->assertNull($b->fresh()->password_requested_at);
        $this->assertTrue(Hash::check('password', $b->fresh()->password));
    }

    public function test_only_people_who_may_help_see_it_and_only_of_their_branch(): void
    {
        $girls = app(TenantContext::class)->runAs($this->school, fn () => Branch::query()->create(['name' => 'Girls Campus', 'code' => 'GC', 'is_main' => false, 'status' => 'active']));
        $principal = $this->makeStaff($this->school, 'principal');
        $girlsHead = $this->makeStaff($this->school, 'principal');
        $girlsHead->branches()->sync([$girls->id]);
        $teacher = $this->person(['phone' => '+923001110001'], 'teacher'); // main branch
        $manager = $this->person(['phone' => '+923001110002'], 'teacher');
        $manager->directPermissions()->attach(Permission::query()->where('name', 'users.create')->value('id'), ['granted' => true]);

        $this->ask('0300-1110001');
        $this->ask('0300-1110002');
        $this->assertSame([2, 1, 0], [$this->notices($this->owner), $this->notices($principal), $this->notices($girlsHead)]);
        $this->assertCount(2, $this->requests($this->owner));
        $this->assertSame([$teacher->id], array_column($this->requests($principal), 'id')); // the manager can do more than the principal
        $this->post("/app/al-noor/users/password-requests/{$manager->id}")->assertNotFound();
        $this->assertSame([], $this->requests($girlsHead));
        $this->post("/app/al-noor/users/password-requests/{$teacher->id}")->assertNotFound();
        $this->delete("/app/al-noor/users/password-requests/{$teacher->id}")->assertNotFound();

        $plain = $this->makeStaff($this->school, 'teacher');
        $this->app['auth']->forgetGuards();
        $this->actingAs($plain)->get('/app/al-noor/users/password-requests')->assertForbidden();
    }

    public function test_a_locked_account_is_in_the_list_and_a_reset_opens_it(): void
    {
        $parent = $this->person(['phone' => '+923001110001']);
        for ($i = 0; $i < 5; $i++) {
            $this->travel(2)->minutes();
            $this->post('/app/al-noor/login', ['login' => '0300-1110001', 'password' => "wrong-{$i}"]);
        }
        $this->assertTrue($parent->fresh()->isLocked());
        $list = $this->requests($this->owner);
        $this->assertTrue($list[0]['locked']);
        $this->post("/app/al-noor/users/password-requests/{$parent->id}")->assertSessionHasNoErrors();
        $this->assertFalse($parent->fresh()->isLocked());
    }
}
