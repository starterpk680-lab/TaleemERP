<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Re-admission from the app: the same rules as the website's, answered as JSON. */
class ReadmitApiTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private int $section;

    private int $ali;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-20 10:00:00');
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post('/app/al-noor/academics/sessions', ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post('/app/al-noor/academics/classes', ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        $this->section = (int) DB::table('sections')->where('name', 'A')->value('id');
        foreach (['Ali', 'Alina'] as $name) {
            $this->post('/app/al-noor/students', $this->payload($name))->assertSessionHasNoErrors();
        }
        $this->ali = (int) DB::table('students')->where('name', 'Ali')->value('id');
        $this->post("/app/al-noor/students/{$this->ali}/status", ['action' => 'withdraw', 'reason' => 'Moved', 'date' => '2026-06-10'])->assertSessionHasNoErrors();
        $this->as($this->owner);
    }

    private function payload(string $name, array $more = []): array
    {
        return ['name' => $name, 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => DB::table('academic_sessions')->value('id'), 'section_id' => $this->section,
            'father' => ['name' => "Father {$name}", 'phone' => '0300 1110001'], 'mother' => ['name' => 'Mother'], ...$more];
    }

    private function as(User $u): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->withToken($u->createToken('Phone')->plainTextToken);
    }

    private function back(array $more = [], array $headers = [])
    {
        return $this->postJson("/api/v1/admin/students/{$this->ali}/readmit", ['section_id' => $this->section, 'number' => 'same', 'reason' => 'Came back', 'date' => '2026-06-20', ...$more], $headers);
    }

    public function test_someone_who_left_is_found_by_searching_and_marked(): void
    {
        $this->getJson('/api/v1/admin/students')->assertOk()->assertJsonPath('total', 1); // the plain list: only who is here
        $rows = $this->getJson('/api/v1/admin/students?q=ali')->assertOk()->json('data');
        $this->assertSame([['Alina', 'Class 3 A'], ['Ali', 'Left the school']], array_map(fn ($r) => [$r['name'], $r['class']], $rows)); // who is here first
        $this->assertNull($rows[1]['roll_no']);
        $this->getJson("/api/v1/admin/students/{$this->ali}")->assertOk()->assertJsonPath('class', 'Left the school')->assertJsonPath('roll_no', null);
    }

    public function test_the_box_gets_what_it_needs_and_brings_him_back(): void
    {
        $this->getJson("/api/v1/admin/students/{$this->ali}/readmit")->assertOk()
            ->assertJsonPath('readmit.left_on', '2026-06-10')->assertJsonPath('readmit.days', 10)->assertJsonPath('readmit.limit', 30)->assertJsonPath('readmit.suggested', 'same')
            ->assertJsonPath('readmit.last.section_id', $this->section)->assertJsonPath('readmit.last.roll_no', 1)
            ->assertJsonPath('classes.0.name', 'Class 3')->assertJsonPath('classes.0.sections.1.name', 'B');

        $res = $this->back([], ['Idempotency-Key' => 'back-1234567890'])->assertOk();
        $this->assertStringContainsString('Ali is back', (string) $res->json('message'));
        $this->assertSame('active', DB::table('students')->where('id', $this->ali)->value('status'));
        // The same request once more (bad signal) is not an error and changes nothing.
        $this->back([], ['Idempotency-Key' => 'back-1234567890'])->assertOk();
        $this->assertSame(1, DB::table('student_status_history')->where('action', 'readmitted')->count());

        $this->getJson("/api/v1/admin/students/{$this->ali}/readmit")->assertOk()->assertJsonPath('readmit', null)->assertJsonPath('classes', []);
        $this->back()->assertStatus(422)->assertJsonValidationErrors('student');
    }

    public function test_mistakes_come_back_at_their_field(): void
    {
        $this->back(['roll_no' => 2])->assertStatus(422)->assertJsonValidationErrors('roll_no');
        $this->back(['date' => '2026-06-01'])->assertStatus(422)->assertJsonValidationErrors('date');
        $this->back(['section_id' => null, 'reason' => ''])->assertStatus(422)->assertJsonValidationErrors(['section_id', 'reason']);
        $this->assertSame('withdrawn', DB::table('students')->where('id', $this->ali)->value('status'));
    }

    public function test_the_admission_alert_carries_the_record_to_open(): void
    {
        $res = $this->postJson('/api/v1/admin/students', $this->payload('Ali'))->assertStatus(422);
        $this->assertSame([(string) $this->ali], $res->json('errors.left_student'));
        $this->assertStringContainsString('left the school', $res->json('errors.duplicate.0'));
        $this->assertStringNotContainsString('more error', $res->json('message')); // the installed app shows this line
        // Someone who is still here: nothing to re-admit.
        $this->assertNull($this->postJson('/api/v1/admin/students', $this->payload('Alina'))->assertStatus(422)->json('errors.left_student'));
    }

    public function test_a_student_of_another_branch_is_named_but_not_offered(): void
    {
        $girls = app(TenantContext::class)->runAs($this->school, fn () => Branch::query()->create(['name' => 'Girls Campus', 'code' => 'GC', 'is_main' => false, 'status' => 'active']));
        DB::table('students')->where('id', $this->ali)->update(['branch_id' => $girls->id]);
        $res = $this->postJson('/api/v1/admin/students', $this->payload('Ali'))->assertStatus(422);
        $this->assertNull($res->json('errors.left_student'));
        $this->assertStringContainsString('Girls Campus', $res->json('errors.duplicate.0'));
        $this->getJson("/api/v1/admin/students/{$this->ali}/readmit")->assertNotFound();
        $this->back()->assertNotFound();
    }

    public function test_only_for_people_who_may(): void
    {
        $viewer = $this->makeStaff($this->school, 'teacher');
        $viewer->directPermissions()->attach(DB::table('permissions')->where('name', 'students.view')->value('id'), ['granted' => true]);
        $this->as($viewer);
        $this->getJson("/api/v1/admin/students/{$this->ali}/readmit")->assertForbidden();
        $this->back()->assertForbidden();

        [, $other] = $this->makeInstitution('Iqra School', 'iqra');
        $this->as($other);
        $this->getJson("/api/v1/admin/students/{$this->ali}/readmit")->assertNotFound();
        $this->back()->assertNotFound();
    }
}
