<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Communication\UserNotification;
use App\Models\Extras\DiaryEntry;
use App\Models\Institution;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Diary\DiaryService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Mobile Phase 2: diary module (website) and the parent app API. */
class DiaryAndPortalApiTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Section $a;

    private Section $b;

    /** @var array<string, int> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        [$this->a, $this->b] = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->orderBy('name')->get()->all());
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        foreach ([['Ahmed', '0300 1110001', $this->a], ['Sara', '0300 1110001', $this->a], ['Bilal', '0321 2220002', $this->b]] as [$name, $phone, $sec]) {
            $this->post($this->url('students'), ['name' => $name, 'gender' => $name === 'Sara' ? 'female' : 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $sec->id, 'father' => ['name' => "Father {$name}", 'phone' => $phone], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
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

    private function parentOf(string $name): User
    {
        $g = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students[$name])->primaryGuardian());
        $this->actingAs($this->owner)->post($this->url("students/{$this->students[$name]}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();
        $user = User::query()->findOrFail($this->inTenant(fn () => Guardian::query()->findOrFail($g->id)->user_id));
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function diary(array $over = []): array
    {
        return ['class_id' => $this->a->class_id, 'section_id' => $this->a->id, 'entry_date' => '2026-12-10', 'body' => 'Fractions: page 34, exercise 3.1 done in class.', 'status' => 'published', ...$over];
    }

    public function test_publishing_the_diary_notifies_only_that_sections_parents(): void
    {
        $ahmedParent = $this->parentOf('Ahmed');
        $bilalParent = $this->parentOf('Bilal');
        $this->actingAs($this->owner)->post($this->url('diary'), $this->diary())->assertSessionHasNoErrors();

        $this->assertSame(1, UserNotification::query()->where('user_id', $ahmedParent->id)->where('type', 'diary')->count());
        $this->assertSame(0, UserNotification::query()->where('user_id', $bilalParent->id)->count());
        $this->actingAs($ahmedParent)->get($this->url('portal/diary'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/diary')->has('entries', 1));
        $this->actingAs($bilalParent)->get($this->url('portal/diary'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('entries', 0));
    }

    public function test_drafts_stay_hidden_and_scheduled_entries_publish_on_time(): void
    {
        $parent = $this->parentOf('Ahmed');
        $this->actingAs($this->owner)->post($this->url('diary'), $this->diary(['status' => 'draft', 'body' => 'Draft text']))->assertSessionHasNoErrors();
        $this->post($this->url('diary'), $this->diary(['status' => 'scheduled', 'publish_at' => '2026-12-10 18:00', 'body' => 'Evening note']))->assertSessionHasNoErrors();
        $this->post($this->url('diary'), $this->diary(['status' => 'scheduled', 'publish_at' => '2026-12-10 09:00']))->assertSessionHasErrors('publish_at');

        $this->actingAs($parent)->get($this->url('portal/diary'))->assertInertia(fn (Assert $p) => $p->has('entries', 0));
        $this->assertSame(0, app(DiaryService::class)->releaseDue());

        $this->travelTo(CarbonImmutable::parse('2026-12-10 18:01:00', 'Asia/Karachi'));
        $this->assertSame(1, app(DiaryService::class)->releaseDue());
        $this->assertSame(1, UserNotification::query()->where('user_id', $parent->id)->where('type', 'diary')->count());
        $this->actingAs($parent)->get($this->url('portal/diary'))->assertInertia(fn (Assert $p) => $p->has('entries', 1)->where('entries.0.body', 'Evening note'));
    }

    public function test_teachers_write_only_for_their_classes_and_existing_roles_got_the_permission(): void
    {
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->assertTrue($teacher->hasPermission('diary.create'));
        $this->actingAs($teacher)->get($this->url('diary'))->assertOk();
        // Not assigned to Class 3 yet.
        $this->actingAs($teacher)->post($this->url('diary'), $this->diary())->assertSessionHasErrors('class_id');
        $accountant = $this->makeStaff($this->school, 'accountant');
        $this->actingAs($accountant)->get($this->url('diary'))->assertForbidden();
    }

    public function test_parent_app_api_returns_own_children_only(): void
    {
        $parent = $this->parentOf('Ahmed');
        $this->actingAs($this->owner)->post($this->url('diary'), $this->diary())->assertSessionHasNoErrors();
        $this->post($this->url('homework'), ['class_id' => $this->a->class_id, 'title' => 'Read chapter 2', 'assigned_on' => '2026-12-10', 'due_on' => '2026-12-11'])->assertSessionHasNoErrors();
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-09', 'marks' => [$this->students['Ahmed'] => ['status' => 'absent'], $this->students['Sara'] => ['status' => 'present']]])->assertSessionHasNoErrors();
        $token = $parent->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $api = fn (string $path) => $this->withToken($token)->getJson('/api/v1/'.$path);

        $me = $api('me')->assertOk()->json();
        $this->assertCount(2, $me['children']);

        $ahmed = $this->students['Ahmed'];
        $summary = $api("portal/children/{$ahmed}/summary")->assertOk()
            ->assertJsonPath('child.name', 'Ahmed')->assertJsonPath('homework_due_count', 1)->assertJsonPath('diary.0.subject', null)->json();
        $this->assertSame('absent', $api("portal/children/{$ahmed}/attendance?month=2026-12")->assertOk()->json('days.2026-12-09.status'));
        $api("portal/children/{$ahmed}/diary")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'Fractions: page 34, exercise 3.1 done in class.');
        $api("portal/children/{$ahmed}/homework")->assertOk()->assertJsonPath('upcoming.0.title', 'Read chapter 2');
        $api("portal/children/{$ahmed}/fees")->assertOk()->assertJsonStructure(['totals', 'invoices', 'receipts']);
        $api("portal/children/{$ahmed}/results")->assertOk()->assertJsonPath('data', []);
        $api('portal/notices')->assertOk();

        // Another family's child: 404 everywhere.
        foreach (['summary', 'diary', 'homework', 'attendance', 'results', 'fees', 'timetable'] as $what) {
            $api("portal/children/{$this->students['Bilal']}/{$what}")->assertNotFound();
        }

        // Unchanged data costs no body (ETag).
        $etag = $this->withToken($token)->getJson("/api/v1/portal/children/{$ahmed}/summary")->headers->get('ETag');
        $this->withToken($token)->withHeaders(['If-None-Match' => $etag])->getJson("/api/v1/portal/children/{$ahmed}/summary")->assertStatus(304);
        $this->assertIsArray($summary['summary']['attendance']);
    }

    public function test_staff_cannot_use_the_parent_api_and_other_schools_are_isolated(): void
    {
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->withToken($teacher->createToken('p')->plainTextToken)->getJson("/api/v1/portal/children/{$this->students['Ahmed']}/summary")->assertForbidden();

        [$other] = $this->makeInstitution('Iqra School', 'iqra');
        $outsider = $this->makeStaff($other, null, ['user_type' => User::TYPE_PARENT]);
        $this->app['auth']->forgetGuards();
        $this->withToken($outsider->createToken('p')->plainTextToken)->getJson("/api/v1/portal/children/{$this->students['Ahmed']}/summary")->assertNotFound();
    }

    public function test_api_respects_the_plan_modules(): void
    {
        $parent = $this->parentOf('Ahmed');
        $this->school->forceFill(['settings' => array_merge($this->school->settings ?? [], ['modules' => ['portal']])])->save();
        $token = $parent->createToken('phone')->plainTextToken;
        $this->withToken($token)->getJson("/api/v1/portal/children/{$this->students['Ahmed']}/fees")->assertNotFound();
        $this->withToken($token)->getJson("/api/v1/portal/children/{$this->students['Ahmed']}/diary")->assertOk();
        $this->assertTrue(DiaryEntry::query()->withoutGlobalScopes()->count() === 0);
    }
}
