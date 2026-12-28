<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Pages that used to open on the website inside the app: subjects, timetable, fee invoices, generate fees, messages, password requests. */
class OfficePagesApiTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private int $class;

    private int $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-20 10:00:00');
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post('/app/al-noor/academics/sessions', ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post('/app/al-noor/academics/classes', ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A']])->assertSessionHasNoErrors();
        $this->class = (int) DB::table('classes')->value('id');
        $this->section = (int) DB::table('sections')->value('id');
        $this->as($this->owner);
    }

    private function as(User $u): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->withToken($u->createToken('Phone')->plainTextToken);
    }

    /** Admits a student with a monthly fee on the website, then goes on as the app. */
    private function student(string $name = 'Ali', int $fee = 3000): int
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($this->owner);
        $this->get('/app/al-noor/fees/generate')->assertOk(); // makes the usual fee heads
        $head = (int) DB::table('fee_heads')->where('code', 'tuition')->value('id');
        $this->post('/app/al-noor/students', ['name' => $name, 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => DB::table('academic_sessions')->value('id'), 'section_id' => $this->section,
            'father' => ['name' => "Father {$name}", 'phone' => '0300 1110001'], 'mother' => ['name' => 'Mother'], 'fees' => [['fee_head_id' => $head, 'amount' => $fee]]])->assertSessionHasNoErrors();
        $this->as($this->owner);

        return (int) DB::table('students')->where('name', $name)->value('id');
    }

    public function test_subjects_are_added_changed_and_deleted_with_the_websites_rules(): void
    {
        $this->postJson('/api/v1/admin/subjects', ['name' => 'English', 'code' => 'eng', 'type' => 'theory'])->assertOk()->assertJsonPath('message', 'Subject added.');
        $this->postJson('/api/v1/admin/subjects', ['name' => 'English 2', 'code' => 'ENG', 'type' => 'theory'])->assertStatus(422)->assertJsonValidationErrors('code');
        $page = $this->getJson('/api/v1/admin/subjects')->assertOk()->assertJsonPath('subjects.0.code', 'ENG')->assertJsonPath('subjects.0.classes', 0)->assertJsonPath('can.edit', true);
        $id = $page->json('subjects.0.id');
        $this->putJson("/api/v1/admin/subjects/{$id}", ['name' => 'English Language', 'code' => 'ENG', 'type' => 'theory', 'is_optional' => true])->assertOk();
        $this->assertSame('English Language', DB::table('subjects')->where('id', $id)->value('name'));

        DB::table('class_subjects')->insert(['institution_id' => $this->school->id, 'session_id' => DB::table('academic_sessions')->value('id'), 'class_id' => $this->class, 'subject_id' => $id]);
        $this->deleteJson("/api/v1/admin/subjects/{$id}")->assertStatus(422)->assertJsonValidationErrors('subject');
        DB::table('class_subjects')->delete();
        $this->deleteJson("/api/v1/admin/subjects/{$id}")->assertOk();
        $this->getJson('/api/v1/admin/subjects')->assertJsonCount(0, 'subjects');
    }

    public function test_the_timetable_of_a_class_comes_without_what_only_the_website_needs(): void
    {
        $this->getJson('/api/v1/admin/timetable')->assertOk()
            ->assertJsonPath('filters.section', $this->section)->assertJsonPath('sections.0.label', 'Class 3 – A')
            ->assertJsonStructure(['periods', 'days', 'entries', 'teachers'])->assertJsonMissingPath('busy')->assertJsonMissingPath('classSubjects');
    }

    public function test_fees_are_made_for_a_month_once_and_seen_as_invoices(): void
    {
        $ali = $this->student();
        $this->getJson('/api/v1/admin/fees/generate')->assertOk()->assertJsonPath('defaults.period', '2026-06')->assertJsonPath('classes.0.name', 'Class 3');
        $form = ['kind' => 'monthly', 'period' => '2026-06', 'scope' => 'all', 'issue_date' => '2026-06-20', 'due_date' => '2026-06-30'];
        $this->postJson('/api/v1/admin/fees/generate', [...$form, 'due_date' => '2026-06-01'])->assertStatus(422)->assertJsonValidationErrors('due_date');
        $run = $this->postJson('/api/v1/admin/fees/generate', $form, ['Idempotency-Key' => 'fees-1234567890'])->assertOk()->assertJsonPath('run.created', 1)->assertJsonPath('run.status', 'done');
        $this->assertStringContainsString('1 invoice created', (string) $run->json('message'));
        // Bad signal: the same request again, and later the same month once more: nobody is charged twice.
        $this->postJson('/api/v1/admin/fees/generate', $form, ['Idempotency-Key' => 'fees-1234567890'])->assertOk();
        $this->postJson('/api/v1/admin/fees/generate', $form, ['Idempotency-Key' => 'fees-0987654321'])->assertOk()->assertJsonPath('run.created', 0)->assertJsonPath('run.skipped', 1);
        $this->assertSame(1, DB::table('fee_invoices')->count());
        $this->getJson('/api/v1/admin/fees/generate/runs/'.$run->json('run.id'))->assertOk()->assertJsonPath('created', 1);

        $list = $this->getJson('/api/v1/admin/fees/invoices')->assertOk()->assertJsonPath('items.data.0.student.id', $ali)->assertJsonPath('items.data.0.balance', 3000)->assertJsonPath('summary.balance', 3000);
        $this->getJson('/api/v1/admin/fees/invoices?status=paid')->assertOk()->assertJsonCount(0, 'items.data');
        $this->getJson('/api/v1/admin/fees/invoices?search=nobody')->assertOk()->assertJsonCount(0, 'items.data');
        $this->getJson('/api/v1/admin/fees/invoices/'.$list->json('items.data.0.id'))->assertOk()->assertJsonPath('invoice.items.0.net', 3000)->assertJsonPath('payments', []);
    }

    public function test_an_sms_is_counted_first_and_then_sent(): void
    {
        $this->student();
        $form = ['audience' => ['type' => 'parents'], 'body' => 'School is closed tomorrow.', 'channel' => 'sms'];
        $this->getJson('/api/v1/admin/messages/compose')->assertOk()->assertJsonStructure(['classes', 'templates', 'sms', 'hasFees']);
        $this->postJson('/api/v1/admin/messages/preview', $form)->assertOk()->assertJsonPath('count', 1)->assertJsonPath('parts', 1);
        // No SMS set up yet: said plainly, nothing pretends to be sent.
        $this->getJson('/api/v1/admin/messages/compose')->assertJsonPath('sms', null);
        $this->postJson('/api/v1/admin/messages/send', $form)->assertStatus(422)->assertJsonValidationErrors('channel');
        $this->assertSame(0, DB::table('message_batches')->count());

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($this->owner);
        Http::fake();
        $this->post('/app/al-noor/communication/providers', ['driver' => 'http', 'name' => 'PK SMS', 'url' => 'https://sms.example.pk/send', 'method' => 'GET', 'body_format' => 'form', 'phone_format' => 'intl', 'params' => "to={phone}\nmsg={message}"])->assertSessionHasNoErrors();
        DB::table('message_providers')->update(['is_active' => true]);
        $this->as($this->owner);
        $this->postJson('/api/v1/admin/messages/send', $form, ['Idempotency-Key' => 'sms-1234567890'])->assertOk()->assertJsonStructure(['message', 'batch']);
        $this->postJson('/api/v1/admin/messages/send', $form, ['Idempotency-Key' => 'sms-1234567890'])->assertOk();
        $this->assertSame(1, DB::table('message_batches')->where('source', 'bulk')->count());
        $this->postJson('/api/v1/admin/messages/send', [...$form, 'audience' => ['type' => 'staff', 'teachers_only' => true]], ['Idempotency-Key' => 'sms-2222222222'])->assertStatus(422)->assertJsonValidationErrors('audience');
    }

    public function test_a_password_request_is_answered_and_the_new_password_is_kept_nowhere(): void
    {
        $teacher = $this->makeStaff($this->school, 'teacher', ['name' => 'Sana Malik', 'password_requested_at' => now()]);
        $this->getJson('/api/v1/admin/password-requests')->assertOk()->assertJsonPath('requests.0.name', 'Sana Malik');
        $res = $this->postJson("/api/v1/admin/password-requests/{$teacher->id}", [], ['Idempotency-Key' => 'pass-1234567890'])->assertOk()->assertJsonPath('credentials.name', 'Sana Malik');
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $password = (string) $res->json('credentials.password');
        $this->assertTrue(Hash::check($password, DB::table('users')->where('id', $teacher->id)->value('password')));
        $this->assertSame(0, DB::table('api_idempotency_keys')->where('body', 'like', '%'.$password.'%')->count(), 'never written down');
        $this->getJson('/api/v1/admin/password-requests')->assertJsonCount(0, 'requests');
        $this->postJson("/api/v1/admin/password-requests/{$teacher->id}")->assertNotFound();

        DB::table('users')->where('id', $teacher->id)->update(['password_requested_at' => now()]);
        $this->deleteJson("/api/v1/admin/password-requests/{$teacher->id}")->assertOk();
        $this->assertTrue(Hash::check($password, DB::table('users')->where('id', $teacher->id)->value('password')), 'the password did not change');
    }

    public function test_only_for_people_who_may_and_only_their_own_school(): void
    {
        $ali = $this->student();
        $this->postJson('/api/v1/admin/subjects', ['name' => 'English', 'code' => 'ENG', 'type' => 'theory'])->assertOk();
        $this->postJson('/api/v1/admin/fees/generate', ['kind' => 'monthly', 'period' => '2026-06', 'scope' => 'all', 'issue_date' => '2026-06-20', 'due_date' => '2026-06-30'])->assertOk();
        $subject = DB::table('subjects')->value('id');
        $invoice = DB::table('fee_invoices')->value('id');
        $calls = [
            ['GET', 'subjects'], ['POST', 'subjects'], ['PUT', "subjects/{$subject}"], ['DELETE', "subjects/{$subject}"], ['GET', 'fees/invoices'], ['GET', "fees/invoices/{$invoice}"],
            ['GET', 'fees/generate'], ['POST', 'fees/generate'], ['GET', 'messages/compose'], ['POST', 'messages/preview'], ['POST', 'messages/send'],
            ['GET', 'password-requests'], ['POST', "password-requests/{$this->owner->id}"], ['DELETE', "password-requests/{$this->owner->id}"],
        ];
        $this->as($this->makeStaff($this->school, 'teacher'));
        foreach ($calls as [$method, $path]) {
            $this->json($method, "/api/v1/admin/{$path}")->assertForbidden();
        }
        [, $other] = $this->makeInstitution('Iqra School', 'iqra');
        $this->as($other);
        $this->getJson('/api/v1/admin/subjects')->assertOk()->assertJsonCount(0, 'subjects');
        $this->deleteJson("/api/v1/admin/subjects/{$subject}")->assertNotFound();
        $this->getJson("/api/v1/admin/fees/invoices/{$invoice}")->assertNotFound();
        $this->assertSame(1, DB::table('subjects')->whereNull('deleted_at')->count());
        $this->assertGreaterThan(0, $ali);
    }

    public function test_the_website_pages_work_as_before(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($this->owner);
        $this->post('/app/al-noor/academics/subjects', ['name' => 'Urdu', 'code' => 'URD', 'type' => 'theory'])->assertRedirect()->assertSessionHas('toast.message', 'Subject added.');
        $id = DB::table('subjects')->value('id');
        DB::table('class_subjects')->insert(['institution_id' => $this->school->id, 'session_id' => DB::table('academic_sessions')->value('id'), 'class_id' => $this->class, 'subject_id' => $id]);
        $this->delete("/app/al-noor/academics/subjects/{$id}")->assertRedirect()->assertSessionHasErrors('subject');
        $this->get('/app/al-noor/academics/timetable')->assertInertia(fn ($p) => $p->has('busy')->has('classSubjects')->has('teachers'));
        foreach (['fees/invoices', 'fees/generate', 'communication/compose', 'users/password-requests'] as $page) {
            $this->get("/app/al-noor/{$page}")->assertOk();
        }
    }
}
