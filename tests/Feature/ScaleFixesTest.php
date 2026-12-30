<?php

namespace Tests\Feature;

use App\Core\Cache\DataVersion;
use App\Core\Push\PushService;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Communication\Notice;
use App\Models\Institution;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Scale fixes: notifications in waves, cheap "nothing changed" replies, 30-second screen memory. */
class ScaleFixesTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Section $a;

    /** @var array<string, int> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A']])->assertSessionHasNoErrors();
        $this->a = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->firstOrFail());
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        foreach ([['Ahmed', '0300 1110001'], ['Bilal', '0321 2220002']] as [$name, $phone]) {
            $this->post($this->url('students'), ['name' => $name, 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $this->a->id, 'father' => ['name' => "Father {$name}", 'phone' => $phone], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
        }
        $this->students = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());
    }

    private function url(string $p): string
    {
        return "/app/{$this->school->slug}/{$p}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function parentToken(string $name): string
    {
        $g = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students[$name])->primaryGuardian());
        $this->actingAs($this->owner)->post($this->url("students/{$this->students[$name]}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();
        $user = User::query()->findOrFail($this->inTenant(fn () => Guardian::query()->findOrFail($g->id)->user_id));
        $user->forceFill(['must_change_password' => false])->save();

        return $user->createToken('phone')->plainTextToken;
    }

    private function fakeFirebase(): void
    {
        $credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($credentials, '{}');
        config(['services.fcm.project_id' => 'taleem-test', 'services.fcm.credentials' => $credentials]);
        Cache::put('fcm:access-token', 'test-access', 600);
        Http::swap(new Factory);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/taleem-test/messages/1']), '*' => Http::response('', 500)]);
    }

    /** @return list<int> user ids that each have a phone with a push address */
    private function phones(int $n): array
    {
        $ids = [];
        $now = now();
        for ($i = 0; $i < $n; $i += 500) {
            $rows = [];
            foreach (range($i, min($n, $i + 500) - 1) as $k) {
                $rows[] = ['institution_id' => $this->school->id, 'name' => "Parent {$k}", 'phone' => '0333'.str_pad((string) $k, 7, '0', STR_PAD_LEFT), 'password' => 'x', 'user_type' => 'parent', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('users')->insert($rows);
        }
        $ids = DB::table('users')->where('name', 'like', 'Parent %')->orderBy('id')->pluck('id')->all();
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('personal_access_tokens')->insert(array_map(fn ($id) => ['tokenable_type' => User::class, 'tokenable_id' => $id, 'name' => 'phone', 'token' => hash('sha256', 't'.$id), 'abilities' => '["*"]', 'push_token' => 'push-'.$id, 'created_at' => $now, 'updated_at' => $now], $chunk));
        }

        return $ids;
    }

    public function test_big_audiences_get_notifications_in_waves_and_urgent_ones_at_once(): void
    {
        $this->fakeFirebase();
        config(['taleem.push_wave_per_minute' => 1000]);
        $ids = $this->phones(2500);
        $push = app(PushService::class);

        $this->assertSame(2500, $push->queue($ids, $this->school->id, 'notice', 'Result published'));
        $waves = DB::table('push_outbox')->selectRaw('send_after, COUNT(*) n')->groupBy('send_after')->orderBy('send_after')->pluck('n', 'send_after')->all();
        $this->assertSame([1000, 1000, 500], array_values(array_map('intval', $waves)), 'now, +1 minute, +2 minutes');
        $this->assertSame('', (string) array_key_first($waves), 'the first wave has no delay');

        // Only the first wave is due now.
        $push->flush(budgetSeconds: 30);
        $this->assertSame(1000, DB::table('push_outbox')->whereNotNull('sent_at')->count());
        $this->travel(61)->seconds();
        $push->flush(budgetSeconds: 30);
        $this->assertSame(2000, DB::table('push_outbox')->whereNotNull('sent_at')->count());
        $this->travel(61)->seconds();
        $push->flush(budgetSeconds: 30);
        $this->assertSame(2500, DB::table('push_outbox')->whereNotNull('sent_at')->count());

        // Urgent: everyone now.
        DB::table('push_outbox')->delete();
        $push->queue($ids, $this->school->id, 'notice', 'School closed today', urgent: true);
        $this->assertSame(2500, DB::table('push_outbox')->whereNull('send_after')->count());

        // Small audiences are never delayed.
        DB::table('push_outbox')->delete();
        $push->queue(array_slice($ids, 0, 40), $this->school->id, 'homework', 'New homework');
        $this->assertSame(40, DB::table('push_outbox')->whereNull('send_after')->count());
    }

    public function test_urgent_notice_is_saved_and_sent_to_every_phone_at_once(): void
    {
        $this->actingAs($this->owner)->post($this->url('notices'), ['title' => 'School closed today', 'body' => 'Heavy rain.', 'audience' => 'everyone', 'publish_on' => '2026-12-10', 'is_urgent' => true])->assertSessionHasNoErrors();
        $this->assertTrue($this->inTenant(fn () => Notice::query()->latest('id')->firstOrFail()->is_urgent));
        $this->get($this->url('notices'))->assertOk()->assertInertia(fn ($p) => $p->where('notices.data.0.is_urgent', true));
    }

    public function test_repeat_app_opens_are_answered_without_rebuilding_and_never_stale(): void
    {
        $token = $this->parentToken('Ahmed');
        $ahmed = $this->students['Ahmed'];
        $path = "/api/v1/portal/children/{$ahmed}/summary";

        // (The token above was made in test code, outside a request; this first open ends that.)
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $first = $this->withToken($token)->getJson($path)->assertOk();
        $this->assertNull($first->headers->get('X-Remembered'));
        $etag = $first->headers->get('ETag');

        // Within 30 seconds: the same screen again, without rebuilding.
        $copy = $this->withToken($token)->getJson($path)->assertOk()->assertHeader('X-Remembered', 'copy');
        $this->assertSame($first->getContent(), $copy->getContent());

        // The app already has it: "nothing changed", no body, no rebuilding (also after 30 s).
        $this->travel(5)->minutes();
        $this->withToken($token)->withHeaders(['If-None-Match' => $etag])->getJson($path)->assertStatus(304)->assertHeader('X-Remembered', 'unchanged');

        // Something changes for the school (Ahmed is marked absent today): fresh data at once.
        $this->actingAs($this->owner)->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-10', 'marks' => [$ahmed => ['status' => 'absent'], $this->students['Bilal'] => ['status' => 'present']]])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards(); // back to the parent's app token
        $fresh = $this->withToken($token)->withHeaders(['If-None-Match' => $etag])->getJson($path)->assertOk();
        $this->assertNull($fresh->headers->get('X-Remembered'));
        $this->assertNotSame($etag, $fresh->headers->get('ETag'));
        $this->assertSame('absent', $fresh->json('summary.attendance.today'));

        // Another parent never gets Ahmed's family's copy.
        $other = $this->parentToken('Bilal');
        $this->app['auth']->forgetGuards();
        $refused = $this->withToken($other)->getJson($path);
        $this->assertContains($refused->status(), [403, 404]);
        $this->assertNull($refused->headers->get('X-Remembered'));
    }

    public function test_writes_that_nobody_sees_do_not_change_the_data_version(): void
    {
        $v = app(DataVersion::class);
        $before = $v->current($this->school->id);
        DB::table('personal_access_tokens')->where('id', 0)->update(['last_used_at' => now()]);
        DB::table('push_outbox')->where('id', 0)->delete();
        $this->assertSame($before, $v->current($this->school->id));

        $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->whereKey($this->students['Bilal'])->update(['address' => 'New address']));
        $this->assertNotSame($before, $v->current($this->school->id));
    }
}
