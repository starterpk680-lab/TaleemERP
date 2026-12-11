<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Communication\UserNotification;
use App\Models\Extras\Homework;
use App\Models\Extras\HomeworkSubmission;
use App\Models\Institution;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Reminders\ReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Mobile Phase 5: evening and morning homework reminders. */
class HomeworkReminderTest extends TestCase
{
    private Institution $school;

    private User $owner;

    /** @var array<string, int> */
    private array $students = [];

    /** @var array<string, User> */
    private array $parents = [];

    private int $sectionA;

    private int $classId;

    protected function setUp(): void
    {
        parent::setUp();
        // Thursday 10 Dec 2026, morning.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        [$a, $b] = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->orderBy('name')->get()->all());
        $this->sectionA = $a->id;
        $this->classId = $a->class_id;
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        foreach ([['Ahmed Raza', '0300 1110001', $a], ['Bilal Khan', '0321 2220002', $b]] as [$name, $phone, $sec]) {
            $this->post($this->url('students'), ['name' => $name, 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $sec->id, 'father' => ['name' => "Father {$name}", 'phone' => $phone], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
        }
        $this->students = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());
        foreach (array_keys($this->students) as $name) {
            $this->parents[$name] = $this->parentOf($name);
        }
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

    private function homework(string $title, ?int $section, string $due, string $type = 'none'): Homework
    {
        $this->actingAs($this->owner)->post($this->url('homework'), ['class_id' => $this->classId, 'section_id' => $section, 'title' => $title, 'assigned_on' => '2026-12-10', 'due_on' => $due, 'submission_type' => $type])->assertSessionHasNoErrors();

        return $this->inTenant(fn () => Homework::query()->withoutGlobalScope('branch')->latest('id')->firstOrFail());
    }

    private function remindAt(string $at): int
    {
        return app(ReminderService::class)->runDue(CarbonImmutable::parse($at, 'Asia/Karachi'));
    }

    private function reminders(User $u): Collection
    {
        return UserNotification::query()->where('user_id', $u->id)->where('type', 'reminder')->orderBy('id')->get();
    }

    public function test_evening_reminder_lists_tomorrows_homework_for_each_child_once(): void
    {
        $this->homework('Exercise 4.2', $this->sectionA, '2026-12-11');
        $this->homework('Learn poem', null, '2026-12-11');
        $this->homework('Due next week', null, '2026-12-17');

        $this->assertSame(0, $this->remindAt('2026-12-10 19:59')); // not yet
        $this->assertGreaterThan(0, $this->remindAt('2026-12-10 20:00'));

        $ahmed = $this->reminders($this->parents['Ahmed Raza']);
        $this->assertCount(1, $ahmed);
        $this->assertSame('Homework for tomorrow', $ahmed[0]->title);
        $this->assertStringContainsString('Exercise 4.2', $ahmed[0]->body);
        $this->assertStringContainsString('Learn poem', $ahmed[0]->body);
        $this->assertStringNotContainsString('next week', $ahmed[0]->body);
        // Bilal is in section B: only the whole-class homework.
        $bilal = $this->reminders($this->parents['Bilal Khan']);
        $this->assertCount(1, $bilal);
        $this->assertStringNotContainsString('Exercise 4.2', $bilal[0]->body);

        // The cron runs again a minute later: nothing twice.
        $this->assertSame(0, $this->remindAt('2026-12-10 20:01'));
        $this->assertCount(1, $this->reminders($this->parents['Ahmed Raza']));
        $this->assertSame(1, DB::table('reminder_runs')->where('kind', 'evening')->count());
    }

    public function test_handed_in_work_is_left_out_and_returned_work_is_pointed_out(): void
    {
        $hw = $this->homework('Write 5 sentences', $this->sectionA, '2026-12-11', 'text');
        $parent = $this->parents['Ahmed Raza'];
        $token = $parent->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/v1/portal/children/{$this->students['Ahmed Raza']}/homework/{$hw->id}/submission", ['body' => 'Done'])->assertCreated();

        $this->remindAt('2026-12-10 20:00');
        $this->assertCount(0, $this->reminders($parent)); // already handed in

        // Teacher returns it: the morning reminder points it out.
        $sub = $this->inTenant(fn () => HomeworkSubmission::query()->firstOrFail());
        $this->actingAs($this->owner)->post($this->url("homework/submissions/{$sub->id}/review"), ['action' => 'return', 'feedback' => 'Full sentences please'])->assertSessionHasNoErrors();
        $this->remindAt('2026-12-11 06:00');
        $morning = $this->reminders($parent);
        $this->assertCount(1, $morning);
        $this->assertSame('Homework due today', $morning[0]->title);
        $this->assertStringContainsString('returned', $morning[0]->body);
    }

    public function test_teachers_hear_about_hand_ins_waiting(): void
    {
        $hw = $this->homework('Essay', $this->sectionA, '2026-12-14', 'text');
        $token = $this->parents['Ahmed Raza']->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/v1/portal/children/{$this->students['Ahmed Raza']}/homework/{$hw->id}/submission", ['body' => 'Done'])->assertCreated();
        $this->remindAt('2026-12-10 20:00');
        $this->assertSame('1 hand-in to check', $this->reminders($this->owner)->first()?->title);
    }

    public function test_switched_off_by_parent_school_or_day(): void
    {
        $this->homework('Exercise 4.2', null, '2026-12-11');
        $this->homework('Monday work', null, '2026-12-14');
        // Ahmed's parent turns evening reminders off (from the app).
        $token = $this->parents['Ahmed Raza']->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->putJson('/api/v1/me/preferences', ['reminders_evening' => false])->assertOk()->assertJsonPath('preferences.reminders_evening', false);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertJsonPath('preferences.reminders_evening', false)->assertJsonPath('reminders.evening_time', '20:00');

        $this->remindAt('2026-12-10 20:00');
        $this->assertCount(0, $this->reminders($this->parents['Ahmed Raza']));
        $this->assertCount(1, $this->reminders($this->parents['Bilal Khan']));

        // Saturday evening: Sunday is not a working day.
        $this->assertSame(0, $this->remindAt('2026-12-12 20:00'));
        // Cron down all evening: after 3 hours the day is skipped, not sent at midnight.
        $this->assertSame(0, $this->remindAt('2026-12-13 23:30'));

        // School moves the evening reminder to 9 PM and turns mornings off.
        $this->actingAs($this->owner)->put($this->url('settings/reminders'), ['evening' => true, 'evening_time' => '02:00', 'morning' => false, 'morning_time' => '06:00', 'teachers' => true])->assertSessionHasErrors('evening_time');
        $this->put($this->url('settings/reminders'), ['evening' => true, 'evening_time' => '21:00', 'morning' => false, 'morning_time' => '06:00', 'teachers' => true])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->remindAt('2026-12-14 06:00'));

        // Website account page: switch off and on.
        $this->actingAs($this->parents['Bilal Khan'])->put('/account/preferences', ['reminders_morning' => false])->assertSessionHasNoErrors();
        $this->assertFalse($this->parents['Bilal Khan']->fresh()->prefers('reminders_morning'));
    }
}
