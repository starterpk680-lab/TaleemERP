<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Attendance\StaffAttendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Extras\DiaryEntry;
use App\Models\Extras\Homework;
use App\Models\Institution;
use App\Models\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Settings → Record locking: always editable / same day only / read-only after saving. */
class RecordLockingTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private User $vice;      // can mark staff attendance, write diary and homework; cannot correct locked records

    private User $principal; // can correct locked records

    private Section $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Karachi')); // Wednesday
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A']])->assertSessionHasNoErrors();
        $this->a = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->firstOrFail());
        $this->post($this->url('staff'), ['name' => 'Sana Malik', 'employment_type' => 'permanent', 'status' => 'active', 'is_teacher' => true, 'phone' => '0300 1234567', 'joining_date' => '2025-01-01'])->assertSessionHasNoErrors();
        $this->vice = $this->makeStaff($this->school, 'vice_principal');
        $this->principal = $this->makeStaff($this->school, 'principal');
        $this->inTenant(function () {
            $role = $this->vice->roles()->first();
            foreach (Permission::query()->whereIn('name', ['homework.create', 'homework.edit', 'homework.delete', 'homework.all', 'diary.delete'])->pluck('id') as $id) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $id]);
            }
        });
    }

    public function test_staff_attendance_same_day_only(): void
    {
        $this->rules(['staff_attendance' => 'same_day']);
        $sana = $this->inTenant(fn () => Employee::query()->withoutGlobalScope('branch')->where('name', 'Sana Malik')->value('id'));
        $this->as($this->vice)->post($this->url('attendance/staff'), ['date' => '2026-12-09', 'rows' => [$sana => ['status' => 'absent']]])->assertSessionHasNoErrors();
        $this->post($this->url('attendance/staff'), ['date' => '2026-12-09', 'rows' => [$sana => ['status' => 'present']]])->assertSessionHasNoErrors(); // same day: fine

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Karachi'));
        $this->post($this->url('attendance/staff'), ['date' => '2026-12-09', 'rows' => [$sana => ['status' => 'absent']]])->assertSessionHasErrors('locked');
        $this->post($this->url('attendance/staff'), ['date' => '2026-12-09', 'rows' => [$sana => ['status' => 'present']]])->assertSessionHasNoErrors(); // unchanged: fine
        $this->get($this->url('attendance/staff?date=2026-12-09'))->assertInertia(fn ($p) => $p->where('staff.0.locked', true)->where('lockRule.can_override', false));

        $this->as($this->principal)->post($this->url('attendance/staff'), ['date' => '2026-12-09', 'rows' => [$sana => ['status' => 'half_day']]])->assertSessionHasErrors('reason');
        $this->post($this->url('attendance/staff'), ['date' => '2026-12-09', 'reason' => 'Left at noon, approved', 'rows' => [$sana => ['status' => 'half_day']]])->assertSessionHasNoErrors();
        $this->assertSame('half_day', $this->inTenant(fn () => StaffAttendance::query()->withoutGlobalScope('branch')->where('employee_id', $sana)->value('status')));
        $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'record.locked_edit')->sole();
        $this->assertStringContainsString('Sana Malik: present → half_day', $log->description);
        $this->assertSame($this->principal->id, $log->user_id);
    }

    public function test_homework_read_only_after_saving(): void
    {
        $this->rules(['homework' => 'on_save']);
        $this->as($this->vice)->post($this->url('homework'), $this->hw())->assertSessionHasNoErrors();
        $hw = $this->inTenant(fn () => Homework::query()->withoutGlobalScope('branch')->sole());
        $this->put($this->url("homework/{$hw->id}"), $this->hw(['title' => 'Exercise 4.2 (fixed)']))->assertSessionHasNoErrors(); // within 10 minutes

        $this->travel(11)->minutes();
        $this->put($this->url("homework/{$hw->id}"), $this->hw(['title' => 'Changed later']))->assertSessionHasErrors('locked');
        $this->delete($this->url("homework/{$hw->id}"))->assertSessionHasErrors('locked');
        $this->get($this->url('homework?from=2026-12-01'))->assertInertia(fn ($p) => $p->where('homework.data.0.locked', true)->where('can.override', false));

        $this->as($this->owner)->delete($this->url("homework/{$hw->id}"))->assertSessionHasErrors('reason');
        $this->delete($this->url("homework/{$hw->id}"), ['reason' => 'Set for the wrong class'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->inTenant(fn () => Homework::query()->withoutGlobalScope('branch')->count()));
        $this->assertStringContainsString('deleted', AuditLog::query()->withoutGlobalScopes()->where('action', 'record.locked_edit')->sole()->description);
    }

    public function test_diary_locks_from_publishing_and_drafts_stay_editable(): void
    {
        $this->rules(['diary' => 'same_day']);
        $this->as($this->vice)->post($this->url('diary'), $this->entry(['status' => 'draft']))->assertSessionHasNoErrors();
        $draft = $this->inTenant(fn () => DiaryEntry::query()->withoutGlobalScope('branch')->sole());
        $this->post($this->url('diary'), $this->entry(['body' => 'Published one']))->assertSessionHasNoErrors();
        $published = $this->inTenant(fn () => DiaryEntry::query()->withoutGlobalScope('branch')->where('status', 'published')->sole());

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Karachi'));
        $this->put($this->url("diary/{$draft->id}"), $this->entry(['status' => 'draft', 'body' => 'Still a draft, edited']))->assertSessionHasNoErrors();
        $this->put($this->url("diary/{$published->id}"), $this->entry(['body' => 'Changed next day']))->assertSessionHasErrors('locked');

        $this->as($this->principal)->put($this->url("diary/{$published->id}"), $this->entry(['body' => 'Corrected page number', 'reason' => 'Wrong page number']))->assertSessionHasNoErrors();
        $this->assertSame('Corrected page number', $published->fresh()->body);
    }

    public function test_always_editable_by_default_and_only_the_admin_changes_the_rules(): void
    {
        $this->as($this->vice)->post($this->url('homework'), $this->hw())->assertSessionHasNoErrors();
        $this->travel(3)->days();
        $hw = $this->inTenant(fn () => Homework::query()->withoutGlobalScope('branch')->sole());
        $this->put($this->url("homework/{$hw->id}"), $this->hw(['title' => 'Edited days later']))->assertSessionHasNoErrors();

        $this->as($this->principal)->put($this->url('settings/locking'), $this->all(['homework' => 'on_save']))->assertForbidden();
        $this->as($this->owner)->put($this->url('settings/locking'), $this->all(['homework' => 'on_save']))->assertSessionHasNoErrors();
        $this->put($this->url('settings/locking'), $this->all(['homework' => 'sometimes']))->assertSessionHasErrors('homework');
        $this->get($this->url('settings'))->assertInertia(fn ($p) => $p->where('settings.locking.homework', 'on_save')->where('settings.locking.student_attendance', 'on_save'));
    }

    private function rules(array $over): void
    {
        $this->as($this->owner)->put($this->url('settings/locking'), $this->all($over))->assertSessionHasNoErrors();
        $this->school->refresh();
    }

    private function all(array $over): array
    {
        return ['student_attendance' => 'on_save', 'staff_attendance' => 'open', 'exam_marks' => 'open', 'homework' => 'open', 'diary' => 'open', ...$over];
    }

    private function as(User $u): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($u);
    }

    private function hw(array $over = []): array
    {
        return ['class_id' => $this->a->class_id, 'section_id' => $this->a->id, 'title' => 'Exercise 4.2', 'assigned_on' => '2026-12-09', 'due_on' => '2026-12-11', 'submission_type' => 'none', ...$over];
    }

    private function entry(array $over = []): array
    {
        return ['class_id' => $this->a->class_id, 'section_id' => $this->a->id, 'entry_date' => '2026-12-09', 'body' => 'Fractions: page 34.', 'status' => 'published', ...$over];
    }

    private function url(string $path): string
    {
        return "/app/{$this->school->slug}/{$path}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }
}
