<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Communication\Notice;
use App\Models\Communication\UserNotification;
use App\Models\Institution;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Mobile Phase 7: owner/admin app and student sign-in. */
class AdminApiTest extends TestCase
{
    private Institution $school;

    private User $owner;

    /** @var array<string, int> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A']])->assertSessionHasNoErrors();
        $sec = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->firstOrFail());
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        foreach ([['Ahmed Raza', '0300 1110001'], ['Sara Ali', '0300 1110003']] as [$name, $phone]) {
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

    private function as(User $u): static
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($u->createToken('phone')->plainTextToken);
    }

    public function test_owner_dashboard_and_student_search(): void
    {
        $dash = $this->as($this->owner)->getJson('/api/v1/admin/dashboard')->assertOk()
            ->assertJsonPath('stats.students', 2)->assertJsonPath('can.students', true)->assertJsonPath('can.mark_attendance', true)->json();
        $this->assertSame(1, $dash['attendance']['sections']);
        $this->assertSame(0, $dash['attendance']['taken']);

        $this->as($this->owner)->getJson('/api/v1/admin/students?q=ahmed')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.class', 'Class 3 A');
        $this->as($this->owner)->getJson('/api/v1/admin/students?q=1110003')->assertOk()->assertJsonPath('data.0.name', 'Sara Ali');
        $p = $this->as($this->owner)->getJson('/api/v1/admin/students/'.$this->students['Ahmed Raza'])->assertOk()->json();
        $this->assertSame('Father Ahmed Raza', collect($p['guardians'])->firstWhere('primary', true)['name']);
        $this->assertStringStartsWith('0300', $p['guardians'][0]['phone'] ?? $p['guardians'][1]['phone']);
        $this->assertArrayNotHasKey('b_form_no', $p);
        $this->as($this->owner)->getJson('/api/v1/admin/staff')->assertOk();
        $this->as($this->owner)->getJson('/api/v1/admin/fees')->assertOk()->assertJsonPath('summary.outstanding', 0);
    }

    public function test_owner_posts_a_notice_from_the_app(): void
    {
        $g = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students['Ahmed Raza'])->primaryGuardian());
        $this->actingAs($this->owner)->post($this->url("students/{$this->students['Ahmed Raza']}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();
        $parentId = $this->inTenant(fn () => Guardian::query()->findOrFail($g->id)->user_id);

        $this->as($this->owner)->postJson('/api/v1/admin/notices', ['title' => 'Winter vacation', 'body' => 'School closed 22 Dec – 1 Jan.', 'audience' => 'everyone', 'publish_on' => '2026-12-10'])
            ->assertCreated()->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Notice posted.'));
        $this->assertSame(1, UserNotification::query()->where('user_id', $parentId)->where('type', 'notice')->count());
        $list = $this->as($this->owner)->getJson('/api/v1/admin/notices')->assertOk()->assertJsonPath('data.0.title', 'Winter vacation')->assertJsonPath('data.0.state', 'live')->json();
        $this->as($this->owner)->postJson('/api/v1/admin/notices', ['title' => '', 'body' => 'x', 'audience' => 'everyone', 'publish_on' => '2026-12-10'])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->as($this->owner)->deleteJson('/api/v1/admin/notices/'.$list['data'][0]['id'])->assertOk();
        $this->assertSame(0, $this->inTenant(fn () => Notice::query()->count()));
    }

    public function test_owner_admits_a_student_from_the_app(): void
    {
        $form = $this->as($this->owner)->getJson('/api/v1/admin/students/new')->assertOk()
            ->assertJsonPath('session.name', '2026-27')->assertJsonPath('classes.0.name', 'Class 3')->assertJsonPath('settings.require_photo', false)->json();
        $sectionId = $form['classes'][0]['sections'][0]['id'];
        $tuition = collect($form['feeHeads'])->firstWhere('code', 'tuition') ?? $form['feeHeads'][0];
        $base = [
            'name' => 'Hamza Tariq', 'gender' => 'male', 'admission_date' => '2026-12-10',
            'session_id' => $form['session']['id'], 'section_id' => $sectionId,
            'father' => ['name' => 'Tariq Mehmood', 'phone' => '0301 2223334'], 'mother' => ['not_available' => true],
            'guardian' => ['name' => 'Bushra Tariq', 'relation_detail' => 'Aunt', 'phone' => '0301 2223335'],
            'fees' => [['fee_head_id' => $tuition['id'], 'amount' => 2500]],
        ];

        $res = $this->as($this->owner)->postJson('/api/v1/admin/students', $base, ['Idempotency-Key' => 'admission-0001'])->assertCreated()
            ->assertJsonPath('student.name', 'Hamza Tariq')->assertJsonPath('student.class', 'Class 3 A')->assertJsonPath('student.roll_no', 3);
        // The app shows the prefix the number really gets.
        $this->assertStringStartsWith($form['settings']['admission_prefix'], (string) $res->json('student.admission_no'));
        $this->assertNotSame('ADM-', $form['settings']['admission_prefix']);
        $this->assertStringContainsString('admitted', (string) $res->json('message'));
        // The same tap sent twice (weak signal) admits once.
        $this->as($this->owner)->postJson('/api/v1/admin/students', $base, ['Idempotency-Key' => 'admission-0001'])->assertCreated();
        $this->assertSame(1, $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->where('name', 'Hamza Tariq')->count()));

        // Same name and father: asks first, then "admit anyway" works (twins happen).
        $this->as($this->owner)->postJson('/api/v1/admin/students', $base)->assertUnprocessable()->assertJsonValidationErrors('duplicate');
        $this->as($this->owner)->postJson('/api/v1/admin/students', [...$base, 'confirm_duplicate' => true])->assertCreated();

        // With a photo taken on the phone (sent as a form upload).
        $this->as($this->owner)->withHeaders(['Accept' => 'application/json'])
            ->post('/api/v1/admin/students', [...$base, 'name' => 'Zoya Tariq', 'gender' => 'female', 'photo' => UploadedFile::fake()->image('zoya.jpg', 400, 400)])->assertCreated();
        $this->assertNotNull($this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->where('name', 'Zoya Tariq')->value('photo_file_id')));

        // The website's own rules: missing family details are refused with clear messages.
        $this->as($this->owner)->postJson('/api/v1/admin/students', ['name' => 'X', 'gender' => 'male', 'admission_date' => '2026-12-10', 'session_id' => $form['session']['id'], 'section_id' => $sectionId])
            ->assertUnprocessable()->assertJsonValidationErrors(['father.name', 'mother.name']);

        // Not for everyone.
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->as($teacher)->getJson('/api/v1/admin/students/new')->assertForbidden();
        $this->as($teacher)->postJson('/api/v1/admin/students', $base)->assertForbidden();
    }

    public function test_others_only_see_what_their_role_allows(): void
    {
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->as($teacher)->getJson('/api/v1/admin/fees')->assertForbidden();
        $this->as($teacher)->postJson('/api/v1/admin/notices', ['title' => 'x', 'body' => 'x', 'audience' => 'everyone', 'publish_on' => '2026-12-10'])->assertForbidden();
        $dash = $this->as($teacher)->getJson('/api/v1/admin/dashboard')->assertOk()->json();
        $this->assertNull($dash['fees']);
        $this->assertFalse($dash['can']['fees']);

        $acc = $this->makeStaff($this->school, 'accountant');
        $this->as($acc)->getJson('/api/v1/admin/fees')->assertOk();

        // Parents never reach the admin screens.
        $g = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students['Ahmed Raza'])->primaryGuardian());
        $this->actingAs($this->owner)->post($this->url("students/{$this->students['Ahmed Raza']}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();
        $parent = User::query()->findOrFail($this->inTenant(fn () => Guardian::query()->findOrFail($g->id)->user_id));
        $this->as($parent)->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->as($parent)->getJson('/api/v1/admin/students')->assertForbidden();
    }

    public function test_a_student_signs_in_and_sees_only_their_own_data(): void
    {
        $ahmed = $this->students['Ahmed Raza'];
        $this->actingAs($this->owner)->post($this->url("students/{$ahmed}/login"))->assertSessionHasNoErrors();
        $user = User::query()->findOrFail($this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->findOrFail($ahmed)->user_id));
        $user->forceFill(['must_change_password' => false])->save();

        $me = $this->as($user)->getJson('/api/v1/me')->assertOk()->json();
        $this->assertSame('student', $me['user']['user_type']);
        $this->assertSame([$ahmed], array_column($me['children'], 'id'));
        $this->as($user)->getJson("/api/v1/portal/children/{$ahmed}/summary")->assertOk();
        $this->as($user)->getJson('/api/v1/portal/children/'.$this->students['Sara Ali'].'/summary')->assertNotFound();
        $this->as($user)->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->as($user)->getJson('/api/v1/teacher/home')->assertForbidden();
    }

    /** Phase 9: classes, reports and exams for the owner in the app — the same data as the website pages. */
    public function test_owner_sees_classes_reports_and_exams_in_the_app(): void
    {
        $t = $this->owner->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $classes = $this->flushHeaders()->withToken($t)->getJson('/api/v1/admin/classes')->assertOk()->json('classes');
        $this->assertNotEmpty($classes[0]['sections']);
        $groups = $this->flushHeaders()->withToken($t)->getJson('/api/v1/admin/reports')->assertOk()->json('groups');
        $first = $groups[0]['reports'][0]['key'];
        $this->flushHeaders()->withToken($t)->getJson("/api/v1/admin/reports/{$first}")->assertOk()->assertJsonStructure(['report' => ['title'], 'result' => ['columns', 'rows']]);
        $this->flushHeaders()->withToken($t)->getJson('/api/v1/admin/reports/no-such-report')->assertNotFound();
        $this->flushHeaders()->withToken($t)->getJson('/api/v1/admin/exams')->assertOk()->assertJsonStructure(['exams', 'can']);
    }
}
