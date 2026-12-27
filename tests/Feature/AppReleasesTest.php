<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Phase 11: apps are downloaded from the website and update themselves from the uploaded release files. */
class AppReleasesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = public_path('downloads');
        @mkdir($this->dir, 0775, true);
        @unlink("{$this->dir}/taleemerp.apk");
        @unlink("{$this->dir}/taleemerp.json");
    }

    protected function tearDown(): void
    {
        @unlink("{$this->dir}/taleemerp.apk");
        @unlink("{$this->dir}/taleemerp.json");
        parent::tearDown();
    }

    public function test_nothing_uploaded_says_so_honestly(): void
    {
        $this->getJson('/api/v1/app/latest?app=main')->assertNotFound();
        $this->get('/download')->assertOk()->assertInertia(fn (Assert $p) => $p->component('public/download')->where('apps.0.version_code', null)->has('qr'));
    }

    public function test_uploaded_release_is_offered_for_download_and_update(): void
    {
        file_put_contents("{$this->dir}/taleemerp.apk", str_repeat('x', 2048));
        file_put_contents("{$this->dir}/taleemerp.json", json_encode(['version_code' => 42, 'version_name' => '1.0.42', 'sha256' => hash('sha256', str_repeat('x', 2048)), 'min_android' => '6.0', 'notes' => 'Faster chat']));
        $this->getJson('/api/v1/app/latest?app=main')->assertOk()
            ->assertJsonPath('version_code', 42)->assertJsonPath('size', 2048)->assertJsonPath('sha256', hash('sha256', str_repeat('x', 2048)))
            ->assertJsonPath('url', url('/downloads/taleemerp.apk').'?v=42'); // new address per version: no stale CDN copy
        $this->getJson('/api/v1/app/latest?app=nope')->assertNotFound();
        $this->get('/download')->assertInertia(fn (Assert $p) => $p->where('apps.0.version_name', '1.0.42')->where('apps.1.version_code', null));
    }

    /** Seen on the live site: the first line of GitHub's merge message as "what's new". */
    public function test_people_never_see_github_text(): void
    {
        file_put_contents("{$this->dir}/taleemerp.apk", 'x');
        foreach ([
            'Merge pull request #60 from starterpk680-lab/wake-answer-text' => '',
            "Merge branch 'main' into x" => '',
            "SMS go out faster.\nMerge pull request #61 from a/b\nSee https://github.com/a/b/pull/61\nUrdu starts from the right." => "SMS go out faster.\nUrdu starts from the right.",
            'Merge two classes into one.' => 'Merge two classes into one.',
        ] as $notes => $shown) {
            file_put_contents("{$this->dir}/taleemerp.json", json_encode(['version_code' => 281, 'version_name' => '1.0.281', 'notes' => $notes]));
            $this->getJson('/api/v1/app/latest?app=main')->assertOk()->assertJsonPath('notes', $shown);
            $this->get('/download')->assertInertia(fn (Assert $p) => $p->where('apps.0.notes', $shown));
        }
    }
}
