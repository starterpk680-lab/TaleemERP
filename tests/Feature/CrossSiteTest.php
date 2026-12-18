<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Other websites cannot use our sign-in from a visitor's browser, frame our pages, or post our forms. */
class CrossSiteTest extends TestCase
{
    public function test_other_websites_cannot_call_the_api_from_a_browser(): void
    {
        $this->makeInstitution('Al-Noor School', 'al-noor');
        $evil = ['Origin' => 'https://evil.example', 'Access-Control-Request-Method' => 'POST', 'Access-Control-Request-Headers' => 'content-type'];

        $pre = $this->call('OPTIONS', '/api/v1/auth/login', [], [], [], $this->transformHeadersToServerVars($evil));
        // The browser only allows the call when this header is "*" or the other site's own address.
        $this->assertNotContains($pre->headers->get('Access-Control-Allow-Origin'), ['*', 'https://evil.example']);
        $post = $this->withHeaders(['Origin' => 'https://evil.example'])->postJson('/api/v1/auth/login', ['school' => 'al-noor', 'login' => 'x', 'password' => 'y', 'device_name' => 'z']);
        $this->assertNotContains($post->headers->get('Access-Control-Allow-Origin'), ['*', 'https://evil.example'], 'the browser will not let the other site read the answer');

        // Our own address still works (and native apps send no Origin at all).
        $own = rtrim((string) config('app.url'), '/');
        $ok = $this->withHeaders(['Origin' => $own])->postJson('/api/v1/auth/login', ['school' => 'al-noor', 'login' => 'x', 'password' => 'y', 'device_name' => 'z']);
        $this->assertSame($own, $ok->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_pages_cannot_be_framed_by_other_sites(): void
    {
        $res = $this->get('/login');
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $res->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("form-action 'self'", (string) $res->headers->get('Content-Security-Policy'));
    }
}
