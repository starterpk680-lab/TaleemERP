<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Teachers' and staff usernames: suggested from the name, and shown like an email (ahmed.khan@al-noor). */
class StaffUsernameTest extends TestCase
{
    private Institution $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
    }

    private function suggest(string $name, array $more = [])
    {
        return $this->actingAs($this->owner)->getJson('/app/al-noor/users/username?'.http_build_query(['name' => $name, ...$more]));
    }

    private function create(array $data)
    {
        $role = DB::table('roles')->where('institution_id', $this->school->id)->where('key', 'teacher')->value('id');

        return $this->actingAs($this->owner)->post('/app/al-noor/users', ['name' => 'Ahmed Khan', 'user_type' => 'teacher', 'roles' => [$role], 'branches' => [$this->school->mainBranch()->id], ...$data]);
    }

    public function test_a_username_is_suggested_from_the_name(): void
    {
        foreach (['Ahmed Khan' => 'ahmed.khan', 'Muhammad Ali Raza' => 'muhammad.raza', 'Miss Sana' => 'sana', 'Dr. Ayesha  O\'Neil-Khan' => 'ayesha.khan', 'Mr' => 'mr1', 'احمد' => null, '123' => null] as $name => $expected) {
            $got = $this->suggest($name)->assertOk()->json('username');
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9.]{2,}$/', $got, (string) $name);
            if ($expected !== null && $expected !== 'mr1') {
                $this->assertSame($expected, $got);
            }
        }
        $this->suggest('')->assertStatus(422);
    }

    public function test_a_taken_username_gets_the_next_number_only_inside_this_school(): void
    {
        [$other] = $this->makeInstitution('Iqra Academy', 'iqra');
        $this->makeStaff($other, 'teacher', ['username' => 'ahmed.khan']);
        $this->suggest('Ahmed Khan')->assertJsonPath('username', 'ahmed.khan'); // says nothing about the other school

        $first = $this->makeStaff($this->school, 'teacher', ['username' => 'ahmed.khan']);
        $this->suggest('Ahmed Khan')->assertJsonPath('username', 'ahmed.khan2');
        $this->makeStaff($this->school, 'teacher', ['username' => 'ahmed.khan2'])->delete();
        $this->suggest('Ahmed Khan')->assertJsonPath('username', 'ahmed.khan3'); // a deleted account still holds its name
        $this->assertNotNull($first->fresh());
    }

    public function test_only_people_who_manage_users_can_ask(): void
    {
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($teacher)->getJson('/app/al-noor/users/username?name=Ahmed')->assertForbidden();
    }

    public function test_the_new_login_is_shown_like_an_email_and_works(): void
    {
        $this->create(['username' => 'ahmed.khan', 'phone' => '0300-7778899', 'password' => 'Teacher-2026'])->assertSessionHasNoErrors();
        $this->assertSame('0300-7778899 or ahmed.khan@al-noor', session('credentials')['login']);
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->post('/login', ['login' => 'ahmed.khan@al-noor', 'password' => 'Teacher-2026'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs(User::query()->where('username', 'ahmed.khan')->firstOrFail());
    }

    public function test_the_whole_login_may_be_typed_but_never_another_schools(): void
    {
        $this->makeInstitution('Iqra Academy', 'iqra');
        $this->create(['username' => 'Ahmed.Khan@al-noor'])->assertSessionHasNoErrors();
        $this->assertSame(1, User::query()->where('institution_id', $this->school->id)->where('username', 'ahmed.khan')->count());
        $this->create(['username' => 'bilal@iqra'])->assertSessionHasErrors('username');
        $this->create(['username' => 'ahmed.khan@al-noor'])->assertSessionHasErrors('username'); // taken
    }

    public function test_the_users_list_shows_and_finds_it(): void
    {
        $this->makeStaff($this->school, 'teacher', ['name' => 'Ahmed Khan', 'email' => null, 'username' => 'ahmed.khan']);
        $this->actingAs($this->owner)->get('/app/al-noor/users?search='.urlencode('ahmed.khan@al-noor'))
            ->assertInertia(fn (Assert $p) => $p->has('items.data', 1)->where('items.data.0.username', 'ahmed.khan@al-noor'));
        // An email is still found as an email.
        $this->actingAs($this->owner)->get('/app/al-noor/users?search='.urlencode($this->owner->email))->assertInertia(fn (Assert $p) => $p->has('items.data', 1));
    }
}
