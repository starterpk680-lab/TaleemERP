<?php

namespace Tests\Feature;

use App\Core\Auth\AccountLock;
use App\Http\Controllers\Api\V1\WebLinkController;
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
        $this->assertSame(AccountLock::message(), $this->login('al-noor', $owner->email)->json('errors.login.0')); // locked after 5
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
        $public = ['api.v1.schools.search', 'api.v1.schools.show', 'api.v1.auth.login', 'api.v1.auth.forgot', 'api.v1.gateway.pair', 'api.v1.app.latest'];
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

    public function test_sign_in_without_choosing_a_school(): void
    {
        [$noor, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        [$iqra] = $this->makeInstitution('Iqra School', 'iqra');
        [$closed] = $this->makeInstitution('Closed School', 'closed');
        $closed->forceFill(['status' => Institution::STATUS_SUSPENDED])->save();

        // Email (unique everywhere): straight in, the school comes from the account.
        $this->login('', $owner->email)->assertOk()->assertJsonPath('school.slug', 'al-noor')->assertJsonStructure(['token']);

        // A parent with children in two schools, same number and password in both.
        $a = $this->makeStaff($noor, null, ['user_type' => User::TYPE_PARENT, 'email' => null, 'phone' => '+923004445566']);
        $b = $this->makeStaff($iqra, null, ['user_type' => User::TYPE_PARENT, 'email' => null, 'phone' => '+923004445566']);
        $this->makeStaff($closed, null, ['user_type' => User::TYPE_PARENT, 'email' => null, 'phone' => '+923004445566']);
        $res = $this->login('', '0300 4445566')->assertOk()->assertJsonPath('choose_school', true)->assertJsonMissingPath('token');
        $this->assertEqualsCanonicalizing(['al-noor', 'iqra'], array_column($res->json('schools'), 'slug'), 'suspended schools are never offered');
        // Then the app sends the chosen school.
        $this->login('iqra', '0300 4445566')->assertOk()->assertJsonPath('user.id', $b->id);

        // Right password only in one school: that school, no question.
        $b->forceFill(['password' => 'another-password'])->save();
        $this->login('', '0300 4445566')->assertOk()->assertJsonPath('user.id', $a->id);

        // Wrong password or unknown login: the same answer, and it locks.
        $this->login('', '0300 4445566', 'wrong')->assertStatus(422)->assertJsonPath('errors.login.0', __('auth.failed'));
        $this->login('', '0399 0000000')->assertStatus(422)->assertJsonPath('errors.login.0', __('auth.failed'));
        for ($i = 0; $i < 5; $i++) {
            $this->login('', '0300 4445566', 'wrong');
        }
        // Both accounts are locked by now: the person is told so, not "wait 60 seconds".
        $this->assertSame(AccountLock::message(), $this->login('', '0300 4445566')->json('errors.login.0'));
    }

    public function test_open_on_website_signs_in_once_and_only_inside_the_school(): void
    {
        [$school, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $token = $owner->createToken('phone')->plainTextToken;
        $url = $this->withToken($token)->postJson('/api/v1/web-link', ['to' => 'fees/structure'])->assertOk()->json('url');
        $this->assertStringStartsWith(url('/app/al-noor/from-app/'), $url);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders(); // the link opens in the browser, not the app

        $path = parse_url($url, PHP_URL_PATH);
        $this->get($path)->assertRedirect(url('/app/al-noor/fees/structure'));
        $this->assertAuthenticatedAs($owner, 'web');

        // Works once only.
        auth('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->get($path)->assertRedirect(route('tenant.login', ['institution' => 'al-noor']));
        $this->assertGuest('web');

        // Never to another site or another school's page.
        foreach (['https://evil.test/x', '//evil.test', '../../admin', 'fees/../../admin'] as $bad) {
            $this->assertSame('', WebLinkController::safePath($bad));
        }
        [$other] = $this->makeInstitution('Iqra School', 'iqra');
        $this->app['auth']->forgetGuards();
        $url2 = $this->withToken($token)->postJson('/api/v1/web-link', ['to' => 'students'])->json('url');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders(); // a browser, not the app
        $this->get(str_replace('/app/al-noor/', '/app/iqra/', parse_url((string) $url2, PHP_URL_PATH)))->assertRedirect(route('tenant.login', ['institution' => 'iqra']));
        $this->assertGuest('web');
    }

    public function test_pages_opened_inside_the_app_hide_the_website_menu(): void
    {
        [$school, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $token = $owner->createToken('phone')->plainTextToken;

        // Inside the app: the one-time link turns app mode on.
        $url = $this->withToken($token)->postJson('/api/v1/web-link', ['to' => 'students', 'embed' => true])->assertOk()->json('url');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->get(parse_url((string) $url, PHP_URL_PATH))->assertRedirect(url('/app/al-noor/students'))->assertSessionHas('app_embed', true);

        // "Open in browser": the full website.
        $this->app['auth']->forgetGuards();
        $url = $this->withToken($token)->postJson('/api/v1/web-link', ['to' => 'students'])->json('url');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->get(parse_url((string) $url, PHP_URL_PATH))->assertSessionHas('app_embed', false);

        // Pages tell the layout to hide the sidebar and header only in app mode.
        $this->actingAs($owner, 'web')->withSession(['app_embed' => true])->get('/app/al-noor/students')->assertOk()->assertInertia(fn ($page) => $page->where('embedded', true));
        $this->actingAs($owner, 'web')->withSession(['app_embed' => false])->get('/app/al-noor/students')->assertOk()->assertInertia(fn ($page) => $page->where('embedded', false));
    }

    /** The installed apps leave out every switch that is on: turning one on used to arrive as nothing and change nothing. */
    public function test_a_reminder_switch_goes_off_and_on_again(): void
    {
        [, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $token = $this->login('al-noor', $owner->email)->json('token');
        $put = fn (array $body) => $this->withToken($token)->putJson('/api/v1/me/preferences', $body)->assertOk()->json('preferences');

        $this->assertSame(['reminders_evening' => false, 'reminders_morning' => true], $put(['reminders_evening' => false]));
        $this->assertSame(['reminders_evening' => true, 'reminders_morning' => true], $put([]));
        $this->assertSame(['reminders_evening' => false, 'reminders_morning' => false], $put(['reminders_evening' => false, 'reminders_morning' => false]));
        $this->assertSame(['reminders_evening' => true, 'reminders_morning' => false], $put(['reminders_morning' => false]));
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertJsonPath('preferences.reminders_evening', true)->assertJsonPath('preferences.reminders_morning', false);
        $this->withToken($token)->putJson('/api/v1/me/preferences', ['reminders_evening' => 'maybe'])->assertUnprocessable();
    }

    public function test_the_list_of_phones_shows_the_version_of_today_and_the_maker_once(): void
    {
        config(['taleem.api_cache' => false]); // a repeat within minutes is answered from memory and notes nothing
        [, $owner] = $this->makeInstitution('Al-Noor Public School', 'al-noor');
        $token = $this->login('al-noor', $owner->email, extra: ['device_name' => 'TECNO TECNO CN5', 'device_model' => 'TECNO TECNO CN5', 'app_version' => '1.0.131 (131)'])->json('token');
        $phone = fn () => $this->withToken($token)->getJson('/api/v1/devices')->assertOk()->json('data.0');
        $me = fn (string $agent) => $this->withToken($token)->getJson('/api/v1/me', ['User-Agent' => $agent])->assertOk();

        $this->assertSame(['TECNO CN5', 'TECNO CN5', '1.0.131 (131)'], [$phone()['name'], $phone()['device_model'], $phone()['app_version']]);
        $me('TaleemERP-Android/1.0.131 (TECNO TECNO CN5; Android 16)');
        $this->assertSame('1.0.131 (131)', $phone()['app_version']);
        $me('TaleemERP-Android/1.0.13 (TECNO TECNO CN5; Android 16)');
        $this->assertSame('1.0.13', $phone()['app_version']);
        $me('TaleemERP-Android/1.0.304 (TECNO TECNO CN5; Android 16)');
        $this->assertSame('1.0.304', $phone()['app_version']);
        $me('Mozilla/5.0');
        $this->assertSame('1.0.304', $phone()['app_version']);
    }
}
