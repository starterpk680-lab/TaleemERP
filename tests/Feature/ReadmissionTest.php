<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\Section;
use App\Models\Fees\FeeInvoice;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Fees\InvoiceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A student who left comes back: soon (same admission number) or after a long time (new number), and the import's numbers. */
class ReadmissionTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private int $session;

    private int $next;

    /** @var array<string, int> */
    private array $sec = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-20 10:00:00');
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/sessions'), ['name' => '2027-28', 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31'])->assertSessionHasNoErrors();
        foreach ([3 => ['A', 'B'], 4 => ['A']] as $level => $sections) {
            $this->post($this->url('academics/classes'), ['name' => "Class {$level}", 'numeric_level' => $level, 'sections' => $sections])->assertSessionHasNoErrors();
        }
        foreach (DB::table('sections')->join('classes', 'classes.id', '=', 'sections.class_id')->where('sections.institution_id', $this->school->id)->get(['sections.id', 'sections.name as s', 'classes.numeric_level as c']) as $r) {
            $this->sec[$r->c.$r->s] = $r->id;
        }
        $this->session = (int) DB::table('academic_sessions')->where('name', '2026-27')->value('id');
        $this->next = (int) DB::table('academic_sessions')->where('name', '2027-28')->value('id');
    }

    private function url(string $p): string
    {
        return "/app/al-noor/{$p}";
    }

    private function in(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function payload(string $name, array $more = []): array
    {
        return array_replace_recursive(['name' => $name, 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => $this->session, 'section_id' => $this->sec['3A'],
            'father' => ['name' => "Father {$name}", 'phone' => '0300 1110001'], 'mother' => ['name' => 'Mother']], $more);
    }

    private function admit(string $name, array $more = []): Student
    {
        $this->post($this->url('students'), $this->payload($name, $more))->assertSessionHasNoErrors();

        return $this->fresh(DB::table('students')->max('id'));
    }

    private function fresh(int $id): Student
    {
        return $this->in(fn () => Student::query()->withoutGlobalScope('branch')->findOrFail($id));
    }

    private function leave(Student $s, string $date, string $action = 'withdraw'): void
    {
        $this->post($this->url("students/{$s->id}/status"), ['action' => $action, 'reason' => 'Left us', 'date' => $date, 'school' => 'Other School'])->assertSessionHasNoErrors();
    }

    private function back(Student $s, array $more = [])
    {
        return $this->post($this->url("students/{$s->id}/readmit"), ['section_id' => $this->sec['3A'], 'number' => 'same', 'reason' => 'Came back', 'date' => now()->toDateString(), ...$more]);
    }

    private function place(Student $s, ?int $session = null): ?StudentEnrollment
    {
        return $this->in(fn () => StudentEnrollment::query()->where('student_id', $s->id)->where('session_id', $session ?? $this->session)->first());
    }

    /** @return list<int> students on the attendance list */
    private function onList(string $section, ?string $date = null): array
    {
        return $this->in(fn () => app(AttendanceService::class)->roster(Section::query()->findOrFail($this->sec[$section]), AcademicSession::query()->where('is_current', true)->firstOrFail(), CarbonImmutable::parse($date ?? now()))->map(fn ($r) => (int) ($r['student_id'] ?? $r->student_id ?? $r['id']))->values()->all());
    }

    /** @return list<int> students who would get a monthly fee */
    private function charged(): array
    {
        return $this->in(fn () => app(InvoiceService::class)->targetQuery(['scope' => 'all'], AcademicSession::query()->where('is_current', true)->firstOrFail())->pluck('student_id')->map(fn ($i) => (int) $i)->all());
    }

    private function page(Student $s): array
    {
        $out = [];
        $this->get($this->url("students/{$s->id}"))->assertOk()->assertInertia(function (Assert $p) use (&$out) {
            $out = $p->toArray()['props'];
        });

        return $out;
    }

    private function owe(Student $s, float $amount): FeeInvoice
    {
        return $this->in(fn () => app(InvoiceService::class)->create($s, $this->place($s), ['kind' => 'one_off', 'period' => null, 'dedupe_key' => null, 'title' => 'June fee', 'issue_date' => '2026-06-01', 'due_date' => '2026-06-10'],
            [['fee_head_id' => null, 'description' => 'Fee', 'amount' => $amount, 'discount' => 0, 'discount_reason' => null]], $this->owner));
    }

    // ── Back soon ─────────────────────────────────────────────────────

    public function test_back_within_a_month_same_number_same_roll_and_on_every_list(): void
    {
        $this->admit('First');
        $ali = $this->admit('Ali');
        $this->leave($ali, '2026-06-01');
        $after = $this->admit('Later'); // must not get Ali's roll number
        $this->assertSame(3, $this->place($after)->roll_no);
        $this->assertNotContains($ali->id, $this->onList('3A'));

        $r = $this->page($ali)['readmit'];
        $this->assertSame(['same', 19, 30, 2], [$r['suggested'], $r['days'], $r['limit'], $r['last']['roll_no']]);

        $this->back($ali)->assertSessionHasNoErrors();
        $s = $this->fresh($ali->id);
        $this->assertSame(['active', null, 'ANS-00002', '2026-04-05'], [$s->status, $s->left_on, $s->admission_no, $s->admission_date->toDateString()]);
        $p = $this->place($ali);
        $this->assertSame(['active', null, 2, $this->sec['3A']], [$p->status, $p->left_on, $p->roll_no, $p->section_id]);
        $this->assertContains($ali->id, $this->onList('3A'));
        $this->assertContains($ali->id, $this->charged());
        $this->assertNull($this->page($ali)['readmit']);
        $history = DB::table('student_status_history')->where('student_id', $ali->id)->orderByDesc('id')->first();
        $this->assertSame(['readmitted', 'withdrawn', 'active'], [$history->action, $history->from_status, $history->to_status]);
        $this->assertStringContainsString('Class 3', $history->details);
    }

    public function test_back_in_another_class_gets_the_next_roll_there(): void
    {
        $ali = $this->admit('Ali');
        $this->admit('Four', ['section_id' => $this->sec['4A']]);
        $this->leave($ali, '2026-06-10', 'transfer_out');
        $this->back($ali, ['section_id' => $this->sec['4A']])->assertSessionHasNoErrors();
        $this->assertSame([$this->sec['4A'], 2, 'active'], [$this->place($ali)->section_id, $this->place($ali)->roll_no, $this->place($ali)->status]);
        $this->assertSame([[], true], [$this->onList('3A'), in_array($ali->id, $this->onList('4A'), true)]);
    }

    public function test_a_roll_number_can_be_typed_but_never_one_in_use(): void
    {
        $this->admit('First');
        $ali = $this->admit('Ali');
        $this->leave($ali, '2026-06-10');
        $this->back($ali, ['roll_no' => 1])->assertSessionHasErrors('roll_no');
        $this->assertSame('withdrawn', $this->fresh($ali->id)->status); // nothing half done
        $this->back($ali, ['roll_no' => 9])->assertSessionHasNoErrors();
        $this->assertSame(9, $this->place($ali)->roll_no);
    }

    // ── Back after a long time ────────────────────────────────────────

    public function test_back_after_a_long_time_is_a_new_admission_on_the_same_record(): void
    {
        $ali = $this->admit('Ali', ['b_form_no' => '3520212345671']);
        $invoice = $this->owe($ali, 5000);
        $this->leave($ali, '2026-04-10');
        $this->admit('Later');
        $this->assertSame('new', $this->page($ali)['readmit']['suggested']);

        $this->back($ali, ['number' => 'new'])->assertSessionHasNoErrors();
        $s = $this->fresh($ali->id);
        $this->assertSame(['ANS-00003', '2026-06-20', ['ANS-00001']], [$s->admission_no, $s->admission_date->toDateString(), $s->old_admission_nos]);
        $this->assertSame(3, $this->place($ali)->roll_no); // a new roll number too, in the same class
        $this->assertSame(2, DB::table('students')->count());
        $this->assertContains($ali->id, $this->onList('3A'));

        // The old fee is still there, unpaid, and did not stop him.
        $page = $this->page($ali);
        $this->assertEquals(5000, $page['ledger']['balance']);
        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertStringContainsString('ANS-00001 → ANS-00003', collect($page['history'])->firstWhere('action', 'readmitted')['details']);

        // Found by the old number too, and nobody else ever gets it.
        $this->get($this->url('students?status=all&search=ans-00001'))->assertInertia(fn (Assert $p) => $p->has('items.data', 1)->where('items.data.0.id', $ali->id));
        $this->post($this->url('students'), $this->payload('Other', ['admission_no' => 'ANS-00001', 'father' => ['phone' => '0300 1110009']]))->assertSessionHasErrors('admission_no');
    }

    public function test_back_in_a_new_session(): void
    {
        $ali = $this->admit('Ali');
        $this->leave($ali, '2026-06-10');
        DB::table('academic_sessions')->update(['is_current' => false]);
        DB::table('academic_sessions')->where('id', $this->next)->update(['is_current' => true]);
        $this->assertNotNull($this->page($ali)['readmit']);
        $this->back($ali, ['section_id' => $this->sec['4A'], 'number' => 'new'])->assertSessionHasNoErrors();
        $this->assertSame(['left', 'active', $this->sec['4A'], 1], [$this->place($ali)->status, $this->place($ali, $this->next)->status, $this->place($ali, $this->next)->section_id, $this->place($ali, $this->next)->roll_no]);
        $this->assertContains($ali->id, $this->onList('4A'));
        $this->assertSame('Class 4', $this->page($ali)['current']['class']);
    }

    public function test_the_school_sets_after_how_many_days_it_is_a_new_admission(): void
    {
        $ali = $this->admit('Ali');
        $this->leave($ali, '2026-06-10');
        $this->put($this->url('settings/students'), ['require_b_form' => false, 'require_photo' => false, 'readmit_days' => 5])->assertSessionHasNoErrors();
        $this->assertSame(['new', 5], [$this->page($ali)['readmit']['suggested'], $this->page($ali)['readmit']['limit']]);
        $this->put($this->url('settings/students'), ['require_b_form' => false, 'require_photo' => false, 'readmit_days' => 400])->assertSessionHasErrors('readmit_days');
        // Someone who passed out comes back as a new admission, however soon.
        DB::table('students')->where('id', $ali->id)->update(['status' => 'graduated', 'left_on' => '2026-06-19']);
        $this->assertSame('new', $this->page($ali)['readmit']['suggested']);
    }

    // ── The alert on the admission form ───────────────────────────────

    public function test_admitting_someone_who_left_says_so_and_points_to_the_record(): void
    {
        $ali = $this->admit('Ali', ['b_form_no' => '3520212345671']);
        $this->owe($ali, 5000);
        $this->leave($ali, '2026-06-01');

        foreach ([['b_form_no' => '3520212345671'], []] as $i => $more) {
            $this->post($this->url('students'), $this->payload('Ali', $more))->assertSessionHasErrors($i === 0 ? 'b_form_no' : 'duplicate');
            $errors = session('errors');
            $text = $errors->first($i === 0 ? 'b_form_no' : 'duplicate');
            foreach (['ANS-00001', '1 Jun 2026', '5,000', 'Re-admit'] as $word) {
                $this->assertStringContainsString($word, $text);
            }
            $this->assertSame((string) $ali->id, $errors->first('left_student'));
        }
        $this->assertSame(1, DB::table('students')->count());

        // The app gets the same words.
        $this->assertStringContainsString('left the school', (string) $this->postJson('/app/al-noor/students', $this->payload('Ali'))->assertStatus(422)->json('errors.duplicate.0'));

        // Really another child with the same names.
        $this->post($this->url('students'), $this->payload('Ali', ['confirm_duplicate' => true]))->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('students')->count());
    }

    public function test_the_unpaid_amount_is_only_for_people_who_may_see_fees(): void
    {
        $ali = $this->admit('Ali');
        $this->owe($ali, 5000);
        $this->leave($ali, '2026-06-01');
        $clerk = $this->makeStaff($this->school, 'teacher');
        foreach (['students.view', 'students.create'] as $name) {
            $clerk->directPermissions()->attach(DB::table('permissions')->where('name', $name)->value('id'), ['granted' => true]);
        }
        $this->app['auth']->forgetGuards();
        $this->actingAs($clerk);
        $r = $this->page($ali)['readmit'];
        $this->assertSame([true, null], [$r['owes'], $r['balance']]);
        $this->post($this->url('students'), $this->payload('Ali'))->assertSessionHasErrors('duplicate');
        $this->assertStringNotContainsString('5,000', session('errors')->first('duplicate'));
        $this->back($ali)->assertSessionHasNoErrors(); // whoever admits students may re-admit

        $plain = $this->makeStaff($this->school, 'teacher');
        $this->app['auth']->forgetGuards();
        $this->actingAs($plain);
        $this->back($ali)->assertForbidden();
    }

    public function test_the_old_fee_can_be_received_even_while_he_is_away(): void
    {
        $ali = $this->admit('Ali');
        $this->owe($ali, 5000);
        $gone = $this->admit('Alina', ['father' => ['phone' => '0300 1110009']]);
        $this->leave($ali, '2026-06-01');
        $this->leave($gone, '2026-06-01');
        $found = collect($this->getJson($this->url('fees/collect/search?q=Ali'))->assertOk()->json('students'));
        $this->assertSame([$ali->id], $found->pluck('id')->all()); // left and owes nothing: not in the way
        $this->assertEquals(5000, $found[0]['balance']);
    }

    // ── Guards ────────────────────────────────────────────────────────

    public function test_make_active_again_is_only_for_inactive_students_with_a_class(): void
    {
        $ali = $this->admit('Ali');
        $this->post($this->url("students/{$ali->id}/status"), ['action' => 'inactive', 'reason' => 'Long leave', 'date' => '2026-06-10']);
        $this->assertNull($this->page($ali)['readmit']);
        $this->back($ali)->assertSessionHasErrors('student');
        $this->post($this->url("students/{$ali->id}/status"), ['action' => 'reactivate', 'reason' => 'Is back', 'date' => '2026-06-12'])->assertSessionHasNoErrors();
        $this->assertContains($ali->id, $this->onList('3A'));

        $this->leave($ali, '2026-06-13');
        $this->post($this->url("students/{$ali->id}/status"), ['action' => 'reactivate', 'reason' => 'Is back', 'date' => '2026-06-14'])->assertSessionHasErrors('action');
        $this->assertSame('withdrawn', $this->fresh($ali->id)->status);
        // Nor does a class change bring someone back by the side door.
        $this->post($this->url("students/{$ali->id}/class"), ['section_id' => $this->sec['3B']])->assertSessionHasErrors('section_id');
    }

    public function test_dates_plan_limit_and_other_schools(): void
    {
        $ali = $this->admit('Ali');
        $this->leave($ali, '2026-06-10');
        $this->back($ali, ['date' => '2026-06-09'])->assertSessionHasErrors('date'); // before he left
        $this->back($ali, ['date' => '2026-06-21'])->assertSessionHasErrors('date'); // tomorrow
        $this->back($ali, ['number' => 'other'])->assertSessionHasErrors('number');

        [$other, $otherOwner] = $this->makeInstitution('Iqra School', 'iqra');
        $this->app['auth']->forgetGuards();
        $this->actingAs($otherOwner)->post("/app/iqra/students/{$ali->id}/readmit", ['section_id' => $this->sec['3A'], 'number' => 'same', 'reason' => 'Came back', 'date' => '2026-06-20'])->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner);
        $plan = Plan::query()->create(['name' => 'Tiny', 'slug' => 'tiny', 'max_students' => 1, 'max_staff' => 10, 'max_branches' => 1, 'storage_mb' => 100, 'duration_days' => 30, 'trial_days' => 0, 'status' => 'active']);
        $this->admit('Second');
        $this->school->forceFill(['plan_id' => $plan->id])->save();
        $this->back($ali)->assertSessionHasErrors('students');
        $this->assertSame(['withdrawn', 'left'], [$this->fresh($ali->id)->status, $this->place($ali)->status]);
    }

    public function test_students_already_active_without_a_class_are_repaired(): void
    {
        $ali = $this->admit('Ali');
        $gone = $this->admit('Gone');
        $this->leave($gone, '2026-06-10');
        // What "Make active again" did before.
        $this->leave($ali, '2026-06-10');
        DB::table('students')->where('id', $ali->id)->update(['status' => 'active', 'left_on' => null]);
        $this->assertNotNull($this->page($ali)['readmit']); // shown on his page
        (require database_path('migrations/2027_01_24_000001_readmission.php'))->up();
        $this->assertSame(['active', null], [$this->place($ali)->status, $this->place($ali)->left_on]);
        $this->assertSame('left', $this->place($gone)->status);
        $this->assertSame([$ali->id], $this->onList('3A'));
        $this->assertNull($this->page($ali)['readmit']);
    }

    public function test_his_login_and_results_stay(): void
    {
        $ali = $this->admit('Ali');
        $this->post($this->url("students/{$ali->id}/login"))->assertSessionHasNoErrors();
        $user = $this->fresh($ali->id)->user_id;
        $this->leave($ali, '2026-06-01');
        $this->back($ali, ['number' => 'new'])->assertSessionHasNoErrors();
        $this->assertSame('active', $this->fresh($ali->id)->status);
        $this->assertSame($user, $this->fresh($ali->id)->user_id);
        $this->assertSame('ans00001', User::query()->find($user)->username);
    }

    // ── Import ────────────────────────────────────────────────────────

    /** @param  list<array{0: string, 1?: string, 2?: string, 3?: string}>  $rows  name, roll no., admission no., B-Form */
    private function import(array $rows): array
    {
        $csv = "Student name,Gender,Class,Section,Roll no.,Admission no.,B-Form no.,Father name,Father mobile\n".implode("\n", array_map(fn ($r) => "{$r[0]},male,Class 3,A,".($r[1] ?? '').','.($r[2] ?? '').','.($r[3] ?? '').",Father {$r[0]},03001110001", $rows));
        $res = $this->post($this->url('students/import'), ['file' => UploadedFile::fake()->createWithContent('s.csv', $csv)])->assertSessionHasNoErrors();
        parse_str((string) parse_url($res->headers->get('Location'), PHP_URL_QUERY), $q);
        $out = [];
        $this->get($this->url('students/import?token='.$q['token']))->assertInertia(function (Assert $p) use (&$out) {
            $out = $p->toArray()['props']['report'];
        });

        return $out;
    }

    /** @return array<string, string> name => "admission no. / roll" */
    private function numbers(): array
    {
        return DB::table('students')->join('student_enrollments', 'student_enrollments.student_id', '=', 'students.id')->orderBy('students.id')->get(['students.name', 'students.admission_no', 'student_enrollments.roll_no'])
            ->mapWithKeys(fn ($r) => [$r->name => "{$r->admission_no} / {$r->roll_no}"])->all();
    }

    public function test_import_gives_numbers_where_they_are_empty_and_keeps_the_given_ones(): void
    {
        // Rows without a number stand before rows that bring one the automatic numbering would reach.
        $report = $this->import([['Ahmed'], ['Bilal'], ['Chand', '1'], ['Danish', '', 'ANS-00002'], ['Ehsan', '7', 'OLD-55']]);
        $this->assertSame([5, 0], [$report['valid'], $report['errorCount']]);
        $this->post($this->url('students/import/confirm'), ['token' => $report['token']])->assertSessionHasNoErrors();
        $n = $this->numbers();
        ksort($n);
        $this->assertSame(['Ahmed' => 'ANS-00001 / 8', 'Bilal' => 'ANS-00003 / 9', 'Chand' => 'ANS-00004 / 1', 'Danish' => 'ANS-00002 / 10', 'Ehsan' => 'OLD-55 / 7'], $n);
    }

    public function test_import_is_all_or_nothing(): void
    {
        $report = $this->import([['Ahmed'], ['Bilal', '5']]);
        $this->admit('Taken', ['roll_no' => 5]); // someone else took it before the button was pressed
        $this->post($this->url('students/import/confirm'), ['token' => $report['token']])->assertSessionHasErrors('file');
        $this->assertSame(['Taken'], array_keys($this->numbers()));
    }

    public function test_import_does_not_bring_the_same_student_twice(): void
    {
        $ali = $this->admit('Ali', ['b_form_no' => '3520212345671']);
        $this->admit('Bilal');
        $this->leave($ali, '2026-06-01');
        $report = $this->import([['Ali', '', '', '3520212345671'], ['ali'], ['Bilal'], ['Chand'], ['Chand']]);
        $this->assertSame(1, $report['valid']);
        $said = collect($report['errors'])->map(fn ($e) => implode(' ', $e['errors']))->all();
        $this->assertStringContainsString('left the school', $said[0]);
        $this->assertStringContainsString('Re-admit', $said[1]);
        $this->assertStringContainsString('already', $said[2]);
        $this->assertStringContainsString('row 5', $said[3]);
    }
}
