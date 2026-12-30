<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Communication\UserNotification;
use App\Models\Extras\Homework;
use App\Models\Extras\HomeworkCheck;
use App\Models\Extras\HomeworkSubmission;
use App\Models\Institution;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Mobile Phase 3: homework hand-in from the app/website and teacher review. */
class HomeworkSubmissionTest extends TestCase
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
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        [$this->a, $this->b] = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->orderBy('name')->get()->all());
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        foreach ([['Ahmed', '0300 1110001', $this->a], ['Bilal', '0321 2220002', $this->b]] as [$name, $phone, $sec]) {
            $this->post($this->url('students'), ['name' => $name, 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $sec->id, 'father' => ['name' => "Father {$name}", 'phone' => $phone], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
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

    private function homework(array $over = []): Homework
    {
        $this->actingAs($this->owner)->post($this->url('homework'), ['class_id' => $this->a->class_id, 'section_id' => $this->a->id, 'title' => 'Write 5 sentences', 'assigned_on' => '2026-12-10', 'due_on' => '2026-12-11', 'submission_type' => 'any', ...$over])->assertSessionHasNoErrors();

        return $this->inTenant(fn () => Homework::query()->withoutGlobalScope('branch')->latest('id')->firstOrFail());
    }

    private function token(User $u): string
    {
        $t = $u->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();

        return $t;
    }

    /** Token request; guards are reset so a cached user from an earlier request is not reused. */
    private function asApp(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_parent_hands_in_from_the_app_with_photo_and_retries_are_safe(): void
    {
        $parent = $this->parentOf('Ahmed');
        $hw = $this->homework();
        $token = $this->token($parent);
        $ahmed = $this->students['Ahmed'];
        $path = "/api/v1/portal/children/{$ahmed}/homework/{$hw->id}/submission";
        $payload = ['body' => 'Done, photo attached.', 'files' => [UploadedFile::fake()->image('page1.jpg', 2400, 1800)]];

        $first = $this->asApp($token)->withHeader('Idempotency-Key', 'k-1234567890')->post($path, $payload, ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('submission.status', 'submitted')->assertJsonCount(1, 'submission.attachments')->json();
        // Same request again on a bad network: same answer, nothing new created.
        $again = $this->asApp($token)->withHeader('Idempotency-Key', 'k-1234567890')->post($path, $payload, ['Accept' => 'application/json'])
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->json();
        $this->assertSame($first, $again);
        $this->assertSame(1, $this->inTenant(fn () => HomeworkSubmission::query()->count()));
        $this->assertSame(1, $this->inTenant(fn () => HomeworkSubmission::query()->firstOrFail()->events()->count()));

        // The teacher who set it is told; the photo was resized on the server.
        $this->assertSame(1, UserNotification::query()->where('user_id', $this->owner->id)->where('type', 'homework')->where('title', 'like', 'Handed in:%')->count());
        $this->asApp($token)->getJson("/api/v1/portal/children/{$ahmed}/homework")->assertOk()
            ->assertJsonPath('upcoming.0.submission_type', 'any')->assertJsonPath('upcoming.0.submission.status', 'submitted');
        $url = $first['submission']['attachments'][0]['url'];
        $this->asApp($token)->get($url)->assertOk();

        // Another family cannot hand in for Ahmed, nor open his photo.
        $other = $this->token($this->parentOf('Bilal'));
        $this->asApp($other)->postJson($path, ['body' => 'x'])->assertNotFound();
        $this->asApp($other)->get($url)->assertNotFound();
        // Bilal is in section B: this homework is not his.
        $this->asApp($other)->postJson("/api/v1/portal/children/{$this->students['Bilal']}/homework/{$hw->id}/submission", ['body' => 'x'])->assertNotFound();
    }

    public function test_rules_follow_the_homework_type(): void
    {
        $token = $this->token($this->parentOf('Ahmed'));
        $ahmed = $this->students['Ahmed'];
        $none = $this->homework(['submission_type' => 'none']);
        $this->asApp($token)->postJson("/api/v1/portal/children/{$ahmed}/homework/{$none->id}/submission", ['body' => 'hi'])->assertUnprocessable()->assertJsonValidationErrors('body');
        $photo = $this->homework(['submission_type' => 'photo']);
        $this->asApp($token)->postJson("/api/v1/portal/children/{$ahmed}/homework/{$photo->id}/submission", ['body' => 'no photo'])->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->asApp($token)->post("/api/v1/portal/children/{$ahmed}/homework/{$photo->id}/submission", ['files' => [UploadedFile::fake()->create('notes.pdf', 50, 'application/pdf')]], ['Accept' => 'application/json'])->assertUnprocessable();
        $text = $this->homework(['submission_type' => 'text']);
        $this->asApp($token)->postJson("/api/v1/portal/children/{$ahmed}/homework/{$text->id}/submission", ['body' => '  '])->assertUnprocessable();
        $this->asApp($token)->postJson("/api/v1/portal/children/{$ahmed}/homework/{$text->id}/submission", ['body' => 'My answer'])->assertCreated();
        // Bad key format is refused before anything happens.
        $this->asApp($token)->withHeader('Idempotency-Key', 'bad key!')->postJson("/api/v1/portal/children/{$ahmed}/homework/{$text->id}/submission", ['body' => 'x'])->assertStatus(400);
    }

    public function test_teacher_returns_then_completes_and_family_is_told(): void
    {
        $parent = $this->parentOf('Ahmed');
        $hw = $this->homework(['allow_resubmit' => false]);
        $token = $this->token($parent);
        $ahmed = $this->students['Ahmed'];
        $path = "/api/v1/portal/children/{$ahmed}/homework/{$hw->id}/submission";
        $this->asApp($token)->postJson($path, ['body' => 'First try'])->assertCreated();
        // Resubmitting is off: wait for the teacher.
        $this->asApp($token)->postJson($path, ['body' => 'Second try'])->assertUnprocessable();

        $sub = $this->inTenant(fn () => HomeworkSubmission::query()->firstOrFail());
        $this->actingAs($this->owner)->get($this->url("homework/{$hw->id}/check"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('tenant/homework/check')->where('submissionCounts.waiting', 1)->where('students.0.submission.body', 'First try'));
        $this->post($this->url("homework/submissions/{$sub->id}/review"), ['action' => 'return'])->assertSessionHasErrors('feedback');
        $this->post($this->url("homework/submissions/{$sub->id}/review"), ['action' => 'return', 'feedback' => 'Write in full sentences.'])->assertSessionHasNoErrors();
        $this->assertSame(1, UserNotification::query()->where('user_id', $parent->id)->where('title', 'like', 'Homework returned:%')->count());
        $this->assertSame(0, $this->inTenant(fn () => HomeworkCheck::query()->count()));

        // After a return the family may send it again, even with resubmit off.
        $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', 'Asia/Karachi'));
        $this->asApp($token)->postJson($path, ['body' => 'Corrected'])->assertOk()->assertJsonPath('submission.status', 'resubmitted')->assertJsonPath('submission.version', 2);
        $this->actingAs($this->owner)->post($this->url("homework/submissions/{$sub->id}/review"), ['action' => 'complete', 'feedback' => 'Well done'])->assertSessionHasNoErrors();
        $this->assertSame('late', $this->inTenant(fn () => HomeworkCheck::query()->firstOrFail()->status)); // handed in after the due date
        $this->asApp($token)->postJson($path, ['body' => 'More'])->assertUnprocessable();
        $history = $this->asApp($token)->getJson($path)->assertOk()->assertJsonPath('submission.status', 'completed')->assertJsonPath('submission.feedback', 'Well done')->json('history');
        $this->assertSame(['submitted', 'returned', 'resubmitted', 'completed'], array_column($history, 'action'));
    }

    public function test_website_portal_submit_and_teacher_scope(): void
    {
        $parent = $this->parentOf('Ahmed');
        $hw = $this->homework(['submission_type' => 'document']);
        $this->actingAs($parent)->post($this->url("portal/homework/{$hw->id}/submission"), ['child' => $this->students['Ahmed'], 'files' => [UploadedFile::fake()->create('work.pdf', 100, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->actingAs($parent)->get($this->url('portal/homework'))->assertInertia(fn (Assert $p) => $p->where('upcoming.0.submission.status', 'submitted'));
        // The family can open their own file on the website; another family cannot.
        $file = $this->actingAs($parent)->get($this->url('portal/homework'))->viewData('page')['props']['upcoming'][0]['submission']['attachments'][0]['url'];
        $this->actingAs($parent)->get($file)->assertOk();
        $this->actingAs($this->parentOf('Bilal'))->get($file)->assertNotFound();
        $this->actingAs($this->owner)->get($file)->assertOk();

        $sub = $this->inTenant(fn () => HomeworkSubmission::query()->firstOrFail());
        // A teacher who does not teach Class 3 cannot review.
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($teacher)->post($this->url("homework/submissions/{$sub->id}/review"), ['action' => 'complete'])->assertForbidden();
        // Staff without homework rights cannot either.
        $this->actingAs($this->makeStaff($this->school, 'accountant'))->post($this->url("homework/submissions/{$sub->id}/review"), ['action' => 'complete'])->assertForbidden();
    }
}
