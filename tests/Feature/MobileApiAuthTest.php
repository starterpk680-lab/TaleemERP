<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/** Mobile app API, Phase 1: school finder, token sign-in, me, password, devices, isolation. */
class MobileApiAuthTest extends TestCase
{
    private function login(string $school, string $login, string $password = 'password', array $extra = [])
    {
        return $this->postJson('/api/v1/auth/login', ['school' => $school, 'login' => $login, 'password' => $password, 'device_name' => 'Test phone', 'device_model' => 'Samsung SM-A125F', 'os_version' => 'Android 11', 'app_version' => '1.0.0 (1)', ...$extra]);
    }

    public function test_school_finder_lists_active_schools_only(): void
    {
        $this->makeInstitution('Al-Noor Public School', 'al-noor');
        [$closed] = $this->makeInstitution('Al-Noor Closed', 'al-noor-closed');
        $closed->forceFill(['status' => Institution::STATUS_SUSPENDED])->save();

        $this->getJson('/api/v1/schools?q=a')->assertOk()->assertJson(['data' => []]);
        $this->getJson('/api/v1/schools?q=noor')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'al-noor')->assertJsonMissingPath('data.0.id')->assertJsonMissingPath('data.0.phone');
        $this->getJson('/api/v1/schools/al-noor')->assertOk()->assertJsonPath('data.name', 'Al-Noor Public School');
        $this->getJson('/api/v1/schools/al-noor-closed')->assertNotFound();
    }

    public function test_sign_in_with_email_phone_and_cnic_returns_a_device_token(): void
    {
        [$school, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $parent = $this->makeStaff($school, null, ['user_type' => User::TYPE_PARENT, 'email' => null, 'phone' => '+923001112233', 'username' => '3520212345671']);

        $res = $this->login('al-noor', $owner->email)->assertOk()->assertJsonStructure(['token', 'must_change_password', 'school' => ['slug', 'name'], 'user' => ['id', 'name', 'role_label']]);
        $this->assertSame('Owner / Admin', $res->json('user.role_label'));
        $this->login('al-noor', '0300-1112233')->assertOk()->assertJsonPath('user.user_type', 'parent');
        $this->login('al-noor', '35202-1234567-1')->assertOk()->assertJsonPath('user.id', $parent->id);

        $token = PersonalAccessToken::query()->where('tokenable_id', $owner->id)->firstOrFail();
        $this->assertSame('Samsung SM-A125F', $token->device_model);
        $this->assertNotNull($owner->fresh()->last_login_at);
    }

    public function test_wrong_password_is_generic_and_throttled(): void
    {
        [, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $this->login('al-noor', 'nobody@x.test')->assertStatus(422)->assertJsonValidationErrors('login');
        for ($i = 0; $i < 5; $i++) {
            $this->login('al-noor', $owner->email, 'wrong');
        }
        $this->login('al-noor', $owner->email)->assertStatus(422);
        $this->assertStringContainsString('Too many', (string) $this->login('al-noor', $owner->email)->json('errors.login.0'));
    }

    public function test_an_account_of_one_school_cannot_sign_in_through_another(): void
    {
        $this->makeInstitution('Al-Noor Public School', 'al-noor');
        [, $otherOwner] = $this->makeInstitution('Iqra School', 'iqra');
        $this->login('al-noor', $otherOwner->email)->assertStatus(422);
    }

    public function test_me_returns_school_permissions_and_supports_etag(): void
    {
        [$school, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $teacher = $this->makeStaff($school, 'teacher');
        $token = $teacher->createToken('phone')->plainTextToken;

        $res = $this->withToken($token)->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('school.slug', 'al-noor')->assertJsonPath('user.role_label', 'Teacher')->assertJsonPath('children', []);
        $this->assertContains('attendance.mark', $res->json('permissions'));
        $this->assertNotContains('fees.collect', $res->json('permissions'));

        $etag = $res->headers->get('ETag');
        $this->withToken($token)->withHeaders(['If-None-Match' => $etag])->getJson('/api/v1/me')->assertStatus(304);
    }

    public function test_requests_without_a_valid_token_are_refused(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken('1|nonsense')->getJson('/api/v1/me')->assertUnauthorized();
        // A website session is not accepted by the API.
        [, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $this->actingAs($owner)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_super_admin_and_inactive_accounts_cannot_use_the_app(): void
    {
        $admin = $this->superAdmin();
        $this->withToken($admin->createToken('x')->plainTextToken)->getJson('/api/v1/me')->assertForbidden();

        [$school] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $staff = $this->makeStaff($school, 'teacher');
        $token = $staff->createToken('phone')->plainTextToken;
        $staff->forceFill(['status' => User::STATUS_INACTIVE])->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertSame(0, $staff->tokens()->count());
    }

    public function test_password_change_keeps_this_phone_and_signs_out_the_others(): void
    {
        [, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $owner->forceFill(['must_change_password' => true])->save();
        $phoneA = $this->login('al-noor', $owner->email)->json('token');
        $phoneB = $this->login('al-noor', $owner->email)->json('token');
        $this->assertTrue((bool) $this->withToken($phoneA)->getJson('/api/v1/me')->json('user.must_change_password'));

        $this->withToken($phoneA)->postJson('/api/v1/auth/password', ['password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($phoneA)->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.must_change_password', false);
        $this->app['auth']->forgetGuards();
        $this->withToken($phoneB)->getJson('/api/v1/me')->assertUnauthorized();

        // Changing the password on the website signs out every phone.
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner->fresh())->put('/account/password', ['current_password' => 'NewPass123', 'password' => 'Another123', 'password_confirmation' => 'Another123'])->assertSessionHasNoErrors();
        $this->assertSame(0, $owner->tokens()->count());
    }

    public function test_devices_can_be_listed_and_signed_out_but_only_your_own(): void
    {
        [$school, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $teacher = $this->makeStaff($school, 'teacher');
        $mine = $this->login('al-noor', $owner->email)->json('token');
        $theirs = $teacher->createToken('teacher phone');

        $this->withToken($mine)->getJson('/api/v1/devices')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.current', true);
        $this->withToken($mine)->deleteJson('/api/v1/devices/'.$theirs->accessToken->id)->assertNotFound();
        $this->assertSame(1, $teacher->tokens()->count());

        // Website: the account page lists phones and can sign one out.
        $this->actingAs($owner)->get('/account')->assertInertia(fn ($p) => $p->has('devices', 1));
        $id = $owner->tokens()->value('id');
        $this->actingAs($owner)->delete('/account/devices/'.$id)->assertRedirect();
        $this->assertSame(0, $owner->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($mine)->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_logout_deletes_only_this_phones_token(): void
    {
        [, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $a = $this->login('al-noor', $owner->email)->json('token');
        $this->login('al-noor', $owner->email);
        $this->withToken($a)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertSame(1, $owner->tokens()->count());
    }

    public function test_every_private_api_route_requires_a_token_and_the_school_context(): void
    {
        // Pairing an SMS phone is open (it needs a one-time code from the website).
        $public = ['api.v1.schools.search', 'api.v1.schools.show', 'api.v1.auth.login', 'api.v1.gateway.pair', 'api.v1.app.latest'];
        foreach (Route::getRoutes()->getRoutes() as $r) {
            $name = (string) $r->getName();
            if (! str_starts_with($name, 'api.v1.') || in_array($name, $public, true)) {
                continue;
            }
            $mw = $r->gatherMiddleware();
            if (str_starts_with($name, 'api.v1.gateway.')) {
                // SMS phones use their own key, which also decides the school.
                $this->assertContains('api.gateway', $mw, "{$name} needs the phone's key");

                continue;
            }
            $this->assertContains('auth:sanctum', $mw, "{$name} needs a token");
            $this->assertContains('api.tenant', $mw, "{$name} needs the school context");
        }
    }
}
