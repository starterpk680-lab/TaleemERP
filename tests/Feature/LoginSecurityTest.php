<?php

namespace Tests\Feature;

use App\Core\Auth\LoginGuard;
use App\Models\User;
use Tests\TestCase;

/** Sign-in attacks: SQL injection, password spraying, guessing one account from many addresses. */
class LoginSecurityTest extends TestCase
{
    private const SQLI = ["' OR '1'='1", "' OR 1=1 -- ", "admin'--", '" OR ""="', "') OR ('1'='1", '1; DROP TABLE users; --',
        "' UNION SELECT email,password FROM users -- ", "owner@alnoor.test' -- ", "%' OR email LIKE '%"];

    public function test_sql_injection_never_signs_in_on_any_login(): void
    {
        [$school, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        foreach (self::SQLI as $i => $p) {
            $ip = "10.0.0.{$i}";
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', ['login' => $p, 'password' => $p])->assertSessionHasErrors('login');
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', ['login' => $owner->email, 'password' => $p])->assertSessionHasErrors('login');
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/app/al-noor/login', ['login' => $p, 'password' => 'x'])->assertSessionHasErrors('login');
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/login', ['school' => 'al-noor', 'login' => $p, 'password' => $p, 'device_name' => 't'])->assertStatus(422);
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/login', ['login' => $p, 'password' => $p, 'device_name' => 't'])->assertStatus(422);
            $this->assertGuest();
        }
        $this->get("/app/al-noor'%20OR%20'1'='1/login")->assertNotFound();
        $this->assertSame(1, User::query()->where('email', $owner->email)->count()); // nothing dropped or changed
    }

    public function test_one_address_cannot_spray_a_password_across_many_accounts(): void
    {
        $this->makeInstitution('Al-Noor School', 'al-noor');
        for ($i = 0; $i < LoginGuard::PER_IP; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/login', ['login' => "person{$i}@example.com", 'password' => '123456']);
        }
        // "Too many login attempts. Please try again in N seconds." (N depends on how fast the test runs).
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/login', ['login' => 'someone-new@example.com', 'password' => '123456'])
            ->assertSessionHasErrors('login');
        $this->assertStringStartsWith('Too many login attempts', session('errors')->first('login'));
        // Another address is not affected.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->post('/login', ['login' => 'someone-new@example.com', 'password' => '123456'])
            ->assertSessionHasErrors(['login' => __('auth.failed')]);
    }

    public function test_one_account_cannot_be_guessed_from_many_addresses(): void
    {
        [, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        for ($i = 0; $i < LoginGuard::PER_ACCOUNT; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])->post('/login', ['login' => $owner->email, 'password' => "guess-{$i}"]);
        }
        // Even the right password from a fresh address waits now.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.200'])->post('/login', ['login' => $owner->email, 'password' => 'password'])->assertSessionHasErrors('login');
        $this->assertGuest();
        // The app sign-in shares the same counter.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.201'])->postJson('/api/v1/auth/login', ['login' => $owner->email, 'password' => 'password', 'device_name' => 't'])->assertStatus(422);
    }

    public function test_keep_warm_endpoint_is_quick_and_sets_no_cookies(): void
    {
        $r = $this->get('/warm')->assertNoContent();
        $this->assertEmpty($r->headers->getCookies());
    }
}
