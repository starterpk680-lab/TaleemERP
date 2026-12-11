<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Tenant\Extras\CertificateController;
use App\Http\Controllers\Tenant\Extras\EventController;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Communication\UserNotification;
use App\Models\Employee;
use App\Models\Exams\Exam;
use App\Models\Extras\Certificate;
use App\Models\Extras\CertificateTemplate;
use App\Models\Extras\Homework;
use App\Models\Extras\HomeworkCheck;
use App\Models\Extras\InventoryItem;
use App\Models\Extras\LibraryBook;
use App\Models\Extras\LibraryIssue;
use App\Models\Institution;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SchoolLifeTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private SchoolClass $c3;

    private SchoolClass $c4;

    private Section $a3;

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
        $this->post($this->url('academics/classes'), ['name' => 'Class 4', 'numeric_level' => 4, 'sections' => ['A']])->assertSessionHasNoErrors();
        [$this->c3, $this->c4] = $this->inTenant(fn () => [SchoolClass::query()->withoutGlobalScope('branch')->where('name', 'Class 3')->firstOrFail(), SchoolClass::query()->withoutGlobalScope('branch')->where('name', 'Class 4')->firstOrFail()]);
        $this->a3 = $this->inTenant(fn () => $this->c3->sections()->firstOrFail());
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        foreach ([['Ahmed', $this->a3, 'male', '2016-03-15'], ['Sana', $this->inTenant(fn () => $this->c4->sections()->firstOrFail()), 'female', '2015-07-01']] as $i => [$name, $sec, $g, $dob]) {
            $this->post($this->url('students'), ['name' => $name, 'gender' => $g, 'date_of_birth' => $dob, 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $sec->id, 'father' => ['name' => "Father {$name}", 'phone' => '0300 111000'.$i], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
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

    private function teacherOf(SchoolClass $class): User
    {
        $user = $this->makeStaff($this->school, 'teacher', ['user_type' => User::TYPE_TEACHER]);
        $this->inTenant(function () use ($user, $class) {
            $e = (new Employee)->forceFill(['employee_no' => 'EMP-'.$user->id, 'name' => $user->name, 'is_teacher' => true, 'status' => 'active', 'user_id' => $user->id, 'branch_id' => $class->branch_id]);
            $e->save();
            $class->sections()->update(['class_teacher_id' => $e->id]);
        });

        return $user;
    }

    public function test_homework_for_own_classes_check_list_and_portal(): void
    {
        $teacher = $this->teacherOf($this->c3);
        $parent = $this->makeStaff($this->school, 'parent', ['user_type' => User::TYPE_PARENT]);
        $this->inTenant(fn () => Guardian::query()->whereKey(Student::query()->withoutGlobalScope('branch')->with('guardians')->find($this->students['Ahmed'])->primaryGuardian()->id)->update(['user_id' => $parent->id]));

        $this->actingAs($teacher);
        $this->get($this->url('homework'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('classes', 1));
        $this->post($this->url('homework'), ['class_id' => $this->c4->id, 'title' => 'Not mine', 'assigned_on' => '2026-12-10', 'due_on' => '2026-12-11'])->assertSessionHasErrors('class_id');
        $this->post($this->url('homework'), ['class_id' => $this->c3->id, 'title' => 'Exercise 4.2', 'description' => 'Q1–Q10', 'assigned_on' => '2026-12-10', 'due_on' => '2026-12-09'])->assertSessionHasErrors('due_on');
        $this->post($this->url('homework'), ['class_id' => $this->c3->id, 'section_id' => $this->a3->id, 'title' => 'Exercise 4.2', 'description' => 'Q1–Q10', 'assigned_on' => '2026-12-10', 'due_on' => '2026-12-11', 'files' => [UploadedFile::fake()->image('page.jpg', 300, 200)]])->assertRedirect()->assertSessionHasNoErrors();
        $hw = $this->inTenant(fn () => Homework::query()->withoutGlobalScope('branch')->firstOrFail());
        $this->assertCount(1, $hw->attachments);
        $this->assertSame(1, $this->inTenant(fn () => UserNotification::query()->where('user_id', $parent->id)->where('type', 'homework')->count()));

        $this->get($this->url("homework/{$hw->id}/check"))->assertOk()->assertInertia(fn (Assert $a) => $a->has('students', 1));
        $this->post($this->url("homework/{$hw->id}/check"), ['checks' => [$this->students['Ahmed'] => ['status' => 'late'], $this->students['Sana'] => ['status' => 'done']]])->assertSessionHasNoErrors();
        $this->assertSame(['late'], $this->inTenant(fn () => HomeworkCheck::query()->pluck('status')->all()), 'student of another class ignored');

        // Another teacher cannot edit it.
        $this->actingAs($this->teacherOf($this->c4))->put($this->url("homework/{$hw->id}"), ['class_id' => $this->c3->id, 'title' => 'x', 'assigned_on' => '2026-12-10', 'due_on' => '2026-12-11'])->assertForbidden();

        $this->actingAs($parent)->get($this->url('portal'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('homework', 1)->where('homework.0.title', 'Exercise 4.2'));
    }

    public function test_library_issue_limits_return_and_fine(): void
    {
        $this->put($this->url('library/rules'), ['loan_days' => 7, 'fine_per_day' => 10, 'max_books' => 1])->assertSessionHasNoErrors();
        $this->post($this->url('library/books'), ['title' => 'Umro Ayyar', 'author' => 'Ishtiaq Ahmed', 'accession_no' => 'A-1', 'copies' => 1])->assertSessionHasNoErrors();
        $this->post($this->url('library/books'), ['title' => 'Duplicate acc', 'accession_no' => 'A-1', 'copies' => 1])->assertSessionHasErrors('accession_no');
        $this->post($this->url('library/books'), ['title' => 'Science Today', 'copies' => 2])->assertSessionHasNoErrors();
        [$umro, $sci] = $this->inTenant(fn () => [LibraryBook::query()->withoutGlobalScope('branch')->where('title', 'Umro Ayyar')->first(), LibraryBook::query()->withoutGlobalScope('branch')->where('title', 'Science Today')->first()]);

        $this->getJson($this->url('library/borrowers?q=Ahm'))->assertOk()->assertJsonPath('0.name', 'Ahmed');
        $issue = fn ($book, $who) => $this->post($this->url('library/issues'), ['book_id' => $book->id, 'borrower_type' => 'student', 'borrower_id' => $this->students[$who], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-08']);
        $issue($umro, 'Ahmed')->assertSessionHasNoErrors();
        $issue($umro, 'Sana')->assertSessionHasErrors('book_id');      // no copies left
        $issue($sci, 'Ahmed')->assertSessionHasErrors('borrower_id');  // limit 1 book
        $this->get($this->url('library'))->assertOk()->assertInertia(fn (Assert $a) => $a->where('stats.overdue', 1)->where('issues.0.fine', 20));
        $this->put($this->url("library/books/{$umro->id}"), ['title' => 'Umro Ayyar', 'copies' => 0])->assertSessionHasErrors('copies');
        $this->delete($this->url("library/books/{$umro->id}"))->assertSessionHasErrors('book');

        $row = $this->inTenant(fn () => LibraryIssue::query()->firstOrFail());
        $this->post($this->url("library/issues/{$row->id}/return"), ['returned_on' => '2026-12-11'])->assertSessionHasNoErrors();
        $this->assertSame(30.0, $row->fresh()->fine);
        $issue($umro, 'Sana')->assertSessionHasNoErrors();
    }

    public function test_certificates_fill_issue_serial_and_print(): void
    {
        $this->get($this->url('certificates'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('templates', 4));
        $tpl = $this->inTenant(fn () => CertificateTemplate::query()->where('type', 'leaving')->firstOrFail());
        $fill = $this->postJson($this->url('certificates/fill'), ['template_id' => $tpl->id, 'student_id' => $this->students['Sana'], 'extra' => ['reason' => 'family moved to Lahore', 'conduct' => 'excellent']])->assertOk()->json();
        $this->assertStringContainsString('Sana, daughter of Father Sana', $fill['body']);
        $this->assertStringContainsString('First July two thousand fifteen', $fill['body']);
        $this->assertStringContainsString('family moved to Lahore', $fill['body']);

        $this->post($this->url('certificates'), ['template_id' => $tpl->id, 'student_id' => $this->students['Sana'], 'title' => $fill['title'], 'body' => $fill['body'], 'issued_on' => '2026-12-10'])->assertRedirectContains('print=');
        $this->post($this->url('certificates'), ['template_id' => $tpl->id, 'student_id' => $this->students['Ahmed'], 'title' => 'T', 'body' => 'B', 'issued_on' => '2026-12-10'])->assertRedirect();
        $certs = $this->inTenant(fn () => Certificate::query()->orderBy('id')->get());
        $this->assertSame(['CERT-00001', 'CERT-00002'], $certs->pluck('serial_no')->all());

        $this->get($this->url("certificates/{$certs[0]->id}/print"))->assertOk()->assertSee('School Leaving Certificate')->assertSee('CERT-00001');
        $pdf = $this->get($this->url("certificates/{$certs[0]->id}/print?pdf=1"))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertSame('Twenty-first March two thousand twenty-six', CertificateController::dateInWords(CarbonImmutable::parse('2026-03-21')));
    }

    public function test_inventory_stock_movements(): void
    {
        $this->post($this->url('inventory'), ['name' => 'A4 paper', 'category' => 'Stationery', 'unit' => 'ream', 'min_stock' => 5, 'opening_stock' => 10])->assertRedirect()->assertSessionHasNoErrors();
        $item = $this->inTenant(fn () => InventoryItem::query()->withoutGlobalScope('branch')->firstOrFail());
        $this->assertSame(10.0, $item->stock);
        $this->post($this->url("inventory/{$item->id}/movements"), ['type' => 'out', 'quantity' => 6, 'date' => '2026-12-10', 'party' => 'Exam office'])->assertSessionHasNoErrors();
        $this->post($this->url("inventory/{$item->id}/movements"), ['type' => 'out', 'quantity' => 5, 'date' => '2026-12-10'])->assertSessionHasErrors('quantity');
        $this->post($this->url("inventory/{$item->id}/movements"), ['type' => 'adjust', 'quantity' => -1, 'date' => '2026-12-10'])->assertSessionHasErrors('note');
        $this->post($this->url("inventory/{$item->id}/movements"), ['type' => 'adjust', 'quantity' => -1, 'date' => '2026-12-10', 'note' => 'Damaged'])->assertSessionHasNoErrors();
        $this->post($this->url("inventory/{$item->id}/movements"), ['type' => 'in', 'quantity' => 2, 'date' => '2026-12-11'])->assertSessionHasErrors('date'); // future
        $this->assertSame(3.0, $item->fresh()->stock);
        $this->get($this->url("inventory?low=1&item={$item->id}"))->assertOk()->assertInertia(fn (Assert $a) => $a->has('items', 1)->where('items.0.low', true)->has('history', 3)->where('lowCount', 1));
    }

    public function test_calendar_events_exam_days_and_ical_feed(): void
    {
        $this->post($this->url('calendar'), ['title' => 'Quaid Day', 'type' => 'holiday', 'starts_on' => '2026-12-25', 'ends_on' => '2026-12-25', 'audience' => 'everyone'])->assertSessionHasNoErrors();
        $this->post($this->url('calendar'), ['title' => 'Staff meeting', 'type' => 'meeting', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14', 'start_time' => '14:00', 'audience' => 'staff'])->assertSessionHasNoErrors();
        $this->post($this->url('calendar'), ['title' => 'Bad', 'type' => 'event', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-13', 'audience' => 'everyone'])->assertSessionHasErrors('ends_on');
        // An exam paper shows on the calendar.
        $this->post($this->url('exams'), ['session_id' => $this->inTenant(fn () => AcademicSession::query()->value('id')), 'name' => 'Monthly test', 'type' => 'monthly'])->assertSessionHasNoErrors();
        $exam = $this->inTenant(fn () => Exam::query()->withoutGlobalScope('branch')->firstOrFail());
        $subject = $this->inTenant(fn () => Subject::query()->create(['name' => 'Maths', 'code' => 'M', 'type' => 'theory']));
        $this->post($this->url("exams/{$exam->id}/papers"), ['class_id' => $this->c3->id, 'subject_id' => $subject->id, 'date' => '2026-12-16', 'total_marks' => 25])->assertSessionHasNoErrors();

        $this->get($this->url('calendar?month=2026-12'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('events', 2)->has('exams', 1)->where('exams.0.papers.0', 'Class 3: Maths'));

        $token = EventController::feedToken($this->school);
        $ics = $this->get("/calendar/al-noor/{$token}.ics")->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString('SUMMARY:Holiday: Quaid Day', $ics);
        $this->assertStringContainsString('DTSTART;VALUE=DATE:20261216', $ics);
        $this->assertStringNotContainsString('Staff meeting', $ics);
        $this->get('/calendar/al-noor/'.str_repeat('0', 40).'.ics')->assertNotFound();
    }

    public function test_isolation(): void
    {
        $this->post($this->url('library/books'), ['title' => 'Secret book', 'copies' => 1])->assertSessionHasNoErrors();
        $book = $this->inTenant(fn () => LibraryBook::query()->withoutGlobalScope('branch')->firstOrFail());
        [, $other] = $this->makeInstitution('Other School', 'other');
        $this->actingAs($other)->put("/app/other/library/books/{$book->id}", ['title' => 'x', 'copies' => 1])->assertNotFound();
        $this->get('/app/other/library')->assertOk()->assertInertia(fn (Assert $a) => $a->has('books.data', 0));
        $this->postJson('/app/other/certificates/fill', ['template_id' => 1, 'student_id' => $this->students['Ahmed']])->assertNotFound();
    }

    /** Phase 9: the app shows the same library, calendar, certificates and inventory as the website; families see only their own. */
    public function test_library_calendar_certificates_and_inventory_in_the_app(): void
    {
        $this->post($this->url('library/books'), ['title' => 'Umro Ayyar', 'author' => 'Ishtiaq Ahmed', 'copies' => 2])->assertSessionHasNoErrors();
        $book = $this->inTenant(fn () => LibraryBook::query()->withoutGlobalScope('branch')->firstOrFail());
        $this->post($this->url('calendar'), ['title' => 'Quaid Day', 'type' => 'holiday', 'starts_on' => '2026-12-25', 'ends_on' => '2026-12-25', 'audience' => 'everyone'])->assertSessionHasNoErrors();
        $this->post($this->url('calendar'), ['title' => 'Staff meeting', 'type' => 'meeting', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14', 'audience' => 'staff'])->assertSessionHasNoErrors();
        $this->post($this->url('calendar'), ['title' => 'Parents day', 'type' => 'ptm', 'starts_on' => '2026-12-19', 'ends_on' => '2026-12-19', 'audience' => 'parents'])->assertSessionHasNoErrors();

        $owner = $this->owner->createToken('phone')->plainTextToken;
        $as = function (string $t) {
            $this->app['auth']->forgetGuards();

            return $this->flushHeaders()->withToken($t);
        };
        // The library desk issues a book from the app.
        $as($owner)->withHeader('Idempotency-Key', 'lib-issue-0001')->postJson('/api/v1/library/issues', ['book_id' => $book->id, 'borrower_type' => 'student', 'borrower_id' => $this->students['Ahmed'], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-08'])
            ->assertCreated()->assertJsonPath('message', '“Umro Ayyar” issued.');
        $as($owner)->getJson('/api/v1/library')->assertOk()->assertJsonPath('stats.out', 1)->assertJsonPath('books.data.0.available', 1);
        $as($owner)->getJson('/api/v1/events?month=2026-12')->assertOk()->assertJsonCount(3, 'events');
        $as($owner)->getJson('/api/v1/admin/certificates')->assertOk()->assertJsonStructure(['templates', 'issued' => ['data']]);
        $as($owner)->getJson('/api/v1/admin/inventory')->assertOk()->assertJsonStructure(['items', 'lowCount']);

        // Ahmed's father: his son's book (overdue) and the family calendar (no staff meeting).
        $g = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students['Ahmed'])->primaryGuardian());
        $this->actingAs($this->owner)->post($this->url("students/{$this->students['Ahmed']}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();
        $parent = User::query()->findOrFail($this->inTenant(fn () => Guardian::query()->findOrFail($g->id)->user_id));
        $pt = $parent->createToken('phone')->plainTextToken;
        $as($pt)->getJson("/api/v1/portal/children/{$this->students['Ahmed']}/library")->assertOk()->assertJsonPath('data.0.title', 'Umro Ayyar')->assertJsonPath('data.0.overdue', true);
        $as($pt)->getJson("/api/v1/portal/children/{$this->students['Sana']}/library")->assertNotFound();
        $titles = array_column($as($pt)->getJson('/api/v1/portal/events?month=2026-12')->assertOk()->json('events'), 'title');
        $this->assertSame(['Parents day', 'Quaid Day'], $titles);
        $as($pt)->getJson('/api/v1/library')->assertForbidden();
        $as($pt)->getJson('/api/v1/leave')->assertForbidden();
    }
}
