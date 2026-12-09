<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\Period;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Academics\TimetableEntry;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Institution;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AcademicsSetupTest extends TestCase
{
    private Institution $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
    }

    private function url(string $path): string
    {
        return "/app/{$this->school->slug}/{$path}";
    }

    /** Build a ready-to-use structure: session, class with sections A/B, subjects, two teachers, periods. */
    private function structure(): array
    {
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 5', 'numeric_level' => 5, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        $this->post($this->url('academics/subjects'), ['name' => 'English', 'code' => 'eng', 'type' => 'theory'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/subjects'), ['name' => 'Maths', 'code' => 'MATH', 'type' => 'theory'])->assertSessionHasNoErrors();
        $this->post($this->url('staff'), ['name' => 'Sana Malik', 'employment_type' => 'permanent', 'status' => 'active', 'is_teacher' => true, 'phone' => '0300 1234567', 'cnic' => '35202-1234567-1'])->assertSessionHasNoErrors();
        $this->post($this->url('staff'), ['name' => 'Imran Ali', 'employment_type' => 'permanent', 'status' => 'active', 'is_teacher' => true])->assertSessionHasNoErrors();
        $this->post($this->url('academics/periods/generate'), ['starts_at' => '08:00', 'count' => 4, 'minutes' => 40, 'break_after' => 2, 'break_minutes' => 20])->assertSessionHasNoErrors();

        return app(TenantContext::class)->runAs($this->school, fn () => [
            'session' => AcademicSession::query()->firstOrFail(),
            'class' => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail(),
            'a' => Section::query()->where('name', 'A')->firstOrFail(),
            'b' => Section::query()->where('name', 'B')->firstOrFail(),
            'english' => Subject::query()->where('code', 'ENG')->firstOrFail(),
            'maths' => Subject::query()->where('code', 'MATH')->firstOrFail(),
            'sana' => Employee::query()->withoutGlobalScope('branch')->where('name', 'Sana Malik')->firstOrFail(),
            'imran' => Employee::query()->withoutGlobalScope('branch')->where('name', 'Imran Ali')->firstOrFail(),
            'periods' => Period::query()->withoutGlobalScope('branch')->orderBy('sort_order')->get(),
        ]);
    }

    public function test_settings_profile_and_groups(): void
    {
        $this->actingAs($this->owner)->get($this->url('settings'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/settings')->where('settings.fees.due_day', 10)->where('canEdit', true));

        $this->put($this->url('settings/profile'), ['name' => 'Al-Noor Public School', 'type' => 'school', 'phone' => '+92 321 1234567', 'address' => 'Main Road'])->assertSessionHasNoErrors();
        $this->assertSame('+923211234567', $this->school->fresh()->phone);

        $this->put($this->url('settings/fees'), ['due_day' => 5, 'late_fee_type' => 'per_day', 'late_fee_amount' => 20, 'late_fee_max' => 500])->assertSessionHasNoErrors();
        $this->put($this->url('settings/notifications'), ['sms_enabled' => true, 'whatsapp_enabled' => true, 'fee_reminders' => true]);
        $this->put($this->url('settings/grading'), ['pass_percentage' => 33, 'scale' => [['grade' => 'A', 'min' => 80], ['grade' => 'B', 'min' => 80]]])->assertSessionHasErrors();
        $this->put($this->url('settings/academic'), ['working_days' => [6, 1, 2, 3, 4, 5], 'school_starts' => '08:00', 'school_ends' => '07:00', 'week_starts' => 1])->assertSessionHasErrors('school_ends');

        $s = $this->school->fresh()->settings;
        $this->assertSame(5, $s['fees']['due_day']);
        $this->assertFalse($s['notifications']['whatsapp_enabled'], 'WhatsApp stays off until it ships');
        $this->assertArrayNotHasKey('grading', $s);

        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($teacher)->put($this->url('settings/fees'), ['due_day' => 1, 'late_fee_type' => 'none', 'late_fee_amount' => 0, 'late_fee_max' => 0])->assertForbidden();
    }

    public function test_only_one_current_session(): void
    {
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2025-26', 'starts_on' => '2025-04-01', 'ends_on' => '2026-03-31']);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2026-03-31'])->assertSessionHasErrors('ends_on');
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31']);

        [$old, $new] = app(TenantContext::class)->runAs($this->school, fn () => [AcademicSession::query()->where('name', '2025-26')->first(), AcademicSession::query()->where('name', '2026-27')->first()]);
        $this->assertTrue($old->is_current, 'First session becomes current');
        $this->assertFalse($new->is_current);

        $this->post($this->url("academics/sessions/{$new->id}/current"))->assertRedirect();
        $this->assertFalse($old->fresh()->is_current);
        $this->assertTrue($new->fresh()->is_current);
        $this->delete($this->url("academics/sessions/{$new->id}"))->assertSessionHasErrors('session');
        $this->delete($this->url("academics/sessions/{$old->id}"))->assertSessionHasNoErrors();
    }

    public function test_classes_belong_to_the_active_branch(): void
    {
        $this->actingAs($this->owner)->post($this->url('academics/classes'), ['name' => 'Class 1', 'numeric_level' => 1, 'sections' => ['A']])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 1', 'numeric_level' => 1])->assertSessionHasErrors('name');

        $city = app(TenantContext::class)->runAs($this->school, fn () => Branch::query()->create(['name' => 'City Campus', 'code' => 'CITY', 'status' => 'active']));
        $class = SchoolClass::query()->withoutGlobalScopes()->where('institution_id', $this->school->id)->firstOrFail();

        $this->post($this->url('branch'), ['branch_id' => $city->id]);
        $this->get($this->url('academics/classes'))->assertInertia(fn (Assert $p) => $p->has('classes', 0));
        $this->put($this->url("academics/classes/{$class->id}"), ['name' => 'Moved', 'numeric_level' => 1])->assertNotFound();
        // The same class name is fine in another branch
        $this->post($this->url('academics/classes'), ['name' => 'Class 1', 'numeric_level' => 1])->assertSessionHasNoErrors();
        $this->assertSame($city->id, SchoolClass::query()->withoutGlobalScopes()->where('institution_id', $this->school->id)->latest('id')->value('branch_id'));
    }

    public function test_other_institutions_records_are_never_reachable(): void
    {
        $s = $this->structure();
        [$other, $otherOwner] = $this->makeInstitution('Other School');

        $this->actingAs($otherOwner);
        $o = fn (string $p) => "/app/{$other->slug}/{$p}";
        $this->put($o("academics/classes/{$s['class']->id}"), ['name' => 'X', 'numeric_level' => 1])->assertNotFound();
        $this->put($o("academics/sections/{$s['a']->id}"), ['name' => 'Z'])->assertNotFound();
        $this->put($o("academics/subjects/{$s['english']->id}"), ['name' => 'X', 'code' => 'X', 'type' => 'theory'])->assertNotFound();
        $this->delete($o("staff/{$s['sana']->id}"))->assertNotFound();
        $this->get($this->url('academics/classes'))->assertNotFound(); // not a member of Al-Noor

        // Foreign ids in forms are rejected too
        $this->post($o('academics/classes'), ['name' => 'Class 1', 'numeric_level' => 1, 'sections' => ['A']]);
        $section = app(TenantContext::class)->runAs($other, fn () => Section::query()->firstOrFail());
        $this->put($o("academics/sections/{$section->id}"), ['name' => 'A', 'class_teacher_id' => $s['sana']->id])->assertSessionHasErrors('class_teacher_id');

        // Same subject code is allowed in another institution
        $this->post($o('academics/subjects'), ['name' => 'English', 'code' => 'ENG', 'type' => 'theory'])->assertSessionHasNoErrors();
    }

    public function test_class_subjects_sync_and_copy(): void
    {
        $s = $this->structure();
        $this->put($this->url('academics/class-subjects'), ['session_id' => $s['session']->id, 'class_id' => $s['class']->id, 'rows' => [
            ['subject_id' => $s['english']->id, 'teacher_id' => $s['sana']->id, 'total_marks_default' => 100, 'periods_per_week' => 6],
            ['subject_id' => $s['maths']->id, 'teacher_id' => null, 'total_marks_default' => 75],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(2, ClassSubject::query()->withoutGlobalScopes()->count());

        $this->put($this->url('academics/class-subjects'), ['session_id' => $s['session']->id, 'class_id' => $s['class']->id, 'rows' => [
            ['subject_id' => $s['english']->id, 'teacher_id' => $s['imran']->id, 'total_marks_default' => 100],
        ]]);
        $this->assertSame(1, ClassSubject::query()->withoutGlobalScopes()->count());
        $this->assertSame($s['imran']->id, ClassSubject::query()->withoutGlobalScopes()->value('teacher_id'));

        $this->post($this->url('academics/sessions'), ['name' => '2027-28', 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31']);
        $next = AcademicSession::query()->withoutGlobalScopes()->where('name', '2027-28')->firstOrFail();
        $this->post($this->url('academics/class-subjects/copy'), ['from_session_id' => $s['session']->id, 'to_session_id' => $next->id])->assertSessionHasNoErrors();
        $this->assertSame(1, ClassSubject::query()->withoutGlobalScopes()->where('session_id', $next->id)->count());

        $this->get($this->url('academics/class-subjects'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/academics/class-subjects')->has('rows', 1));
    }

    public function test_timetable_prevents_teacher_clashes_and_breaks(): void
    {
        $s = $this->structure();
        [$p1, $p2, $break] = [$s['periods'][0], $s['periods'][1], $s['periods'][2]];
        $this->assertTrue($break->is_break);
        $cell = fn (Section $sec, Period $p, ?int $teacher, ?int $subject = null, int $day = 1) => ['session_id' => $s['session']->id, 'section_id' => $sec->id, 'day_of_week' => $day, 'period_id' => $p->id, 'subject_id' => $subject ?? $s['english']->id, 'teacher_id' => $teacher];

        $this->put($this->url('academics/timetable'), $cell($s['a'], $p1, $s['sana']->id))->assertSessionHasNoErrors();
        // Same teacher, same time, another section → refused
        $this->put($this->url('academics/timetable'), $cell($s['b'], $p1, $s['sana']->id))->assertSessionHasErrors(['teacher_id' => 'Sana Malik is already teaching Class 5 – A at this time.']);
        // Another day or period is fine
        $this->put($this->url('academics/timetable'), $cell($s['b'], $p2, $s['sana']->id))->assertSessionHasNoErrors();
        $this->put($this->url('academics/timetable'), $cell($s['b'], $p1, $s['sana']->id, null, 2))->assertSessionHasNoErrors();
        // Replacing a slot in the same section is not a clash
        $this->put($this->url('academics/timetable'), $cell($s['a'], $p1, $s['sana']->id, $s['maths']->id))->assertSessionHasNoErrors();
        $this->put($this->url('academics/timetable'), $cell($s['a'], $break, $s['imran']->id))->assertSessionHasErrors('period_id');

        $this->assertSame(3, TimetableEntry::query()->withoutGlobalScopes()->count());
        $this->assertSame($s['maths']->id, TimetableEntry::query()->withoutGlobalScopes()->where('section_id', $s['a']->id)->value('subject_id'));

        // Clearing a slot
        $this->put($this->url('academics/timetable'), [...$cell($s['a'], $p1, null), 'subject_id' => null])->assertSessionHasNoErrors();
        $this->assertSame(2, TimetableEntry::query()->withoutGlobalScopes()->count());

        // Teacher view and print
        $this->get($this->url("academics/timetable?teacher={$s['sana']->id}"))->assertInertia(fn (Assert $p) => $p->where('filters.mode', 'teacher')->has('entries', 2)->where('canEdit', false));
        $this->get($this->url("academics/timetable/print?section={$s['b']->id}"))->assertOk()->assertSee('Class timetable · Class 5 – B')->assertSee('English');

        // Periods with lessons can't become breaks or be deleted; staff in use can't be deleted
        $this->put($this->url("academics/periods/{$p2->id}"), ['name' => 'P2', 'starts_at' => '08:40', 'ends_at' => '09:20', 'is_break' => true])->assertSessionHasErrors('is_break');
        $this->delete($this->url("academics/periods/{$p2->id}"))->assertSessionHasErrors('period');
        $this->delete($this->url("staff/{$s['sana']->id}"))->assertSessionHasErrors('employee');
        $this->delete($this->url("academics/classes/{$s['class']->id}"))->assertSessionHasErrors('class');
    }

    public function test_teacher_sees_timetable_but_cannot_edit_and_sees_own_lessons(): void
    {
        $s = $this->structure();
        $this->put($this->url('academics/timetable'), ['session_id' => $s['session']->id, 'section_id' => $s['a']->id, 'day_of_week' => (int) now(config('taleem.timezone'))->isoWeekday() % 7 ?: 1, 'period_id' => $s['periods'][0]->id, 'subject_id' => $s['english']->id, 'teacher_id' => $s['sana']->id]);

        $teacher = $this->makeStaff($this->school, 'teacher');
        $s['sana']->forceFill(['user_id' => $teacher->id])->saveQuietly();

        $this->actingAs($teacher)->get($this->url('academics/timetable'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('canEdit', false));
        $this->put($this->url('academics/timetable'), ['session_id' => $s['session']->id, 'section_id' => $s['a']->id, 'day_of_week' => 1, 'period_id' => $s['periods'][0]->id])->assertForbidden();
        $this->get($this->url('academics/classes'))->assertForbidden();
        $this->get($this->url('dashboard'))->assertOk()->assertInertia(fn (Assert $p) => $p->whereNot('mySchedule', null)->where('setup', null));
    }

    public function test_staff_records_numbering_and_validation(): void
    {
        $this->actingAs($this->owner);
        $this->post($this->url('staff'), ['name' => 'A', 'employment_type' => 'permanent', 'status' => 'active', 'cnic' => '35202-1234567-1'])->assertSessionHasNoErrors();
        $this->post($this->url('staff'), ['name' => 'B', 'employment_type' => 'permanent', 'status' => 'active', 'cnic' => '3520212345671'])->assertSessionHasErrors('cnic');
        $this->post($this->url('staff'), ['name' => 'C', 'employment_type' => 'permanent', 'status' => 'resigned'])->assertSessionHasErrors('leaving_date');
        $this->post($this->url('staff'), ['name' => 'D', 'employment_type' => 'contract', 'status' => 'active', 'phone' => '042-1234567'])->assertSessionHasErrors('phone');
        $this->post($this->url('staff'), ['name' => 'E', 'employment_type' => 'contract', 'status' => 'active'])->assertSessionHasNoErrors();

        $numbers = Employee::query()->withoutGlobalScopes()->where('institution_id', $this->school->id)->orderBy('id')->pluck('employee_no')->all();
        $this->assertSame(['EMP-0001', 'EMP-0002'], $numbers);
        $this->assertSame('3520212345671', Employee::query()->withoutGlobalScopes()->where('name', 'A')->value('cnic'));
    }
}
