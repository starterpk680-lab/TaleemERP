<?php

namespace Tests\Feature;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Employee;
use App\Models\Institution;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Communication\ChatService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Phase 9: parent ↔ teacher chat, website and app, with the school's own rules. */
class ChatTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Section $a;

    private Section $b;

    private User $classTeacher;

    private User $mathsTeacher;

    private User $otherTeacher;

    /** @var array<string, int> */
    private array $students = [];

    /** @var array<int, string> */
    private array $tokens = [];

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
        foreach ([['Ahmed Raza', '0300 1110001', $this->a], ['Bilal Khan', '0321 2220002', $this->b]] as [$name, $phone, $sec]) {
            $this->post($this->url('students'), ['name' => $name, 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $sec->id, 'father' => ['name' => "Father {$name}", 'phone' => $phone], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
        }
        $this->students = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());

        // Sana: class teacher of 3 A. Imran: teaches Maths to Class 3. Hina: class teacher of 3 B only.
        $this->classTeacher = $this->teacher('Sana Teacher', 'class_teacher', fn (Employee $e) => $this->a->update(['class_teacher_id' => $e->id]));
        $this->mathsTeacher = $this->teacher('Imran Maths', 'teacher', function (Employee $e) use ($session) {
            $sub = Subject::query()->create(['name' => 'Maths', 'code' => 'M', 'type' => 'theory']);
            ClassSubject::query()->create(['session_id' => $session->id, 'class_id' => $this->a->class_id, 'subject_id' => $sub->id, 'teacher_id' => $e->id]);
        });
        $this->otherTeacher = $this->teacher('Hina Other', 'class_teacher', fn (Employee $e) => $this->b->update(['class_teacher_id' => $e->id]));
    }

    private function teacher(string $name, string $role, \Closure $link): User
    {
        $u = $this->makeStaff($this->school, $role, ['name' => $name]);
        $this->inTenant(function () use ($u, $name, $link) {
            $e = (new Employee)->forceFill(['employee_no' => 'EMP-'.$u->id, 'name' => $name, 'is_teacher' => true, 'status' => 'active', 'user_id' => $u->id, 'branch_id' => SchoolClass::query()->withoutGlobalScope('branch')->value('branch_id')]);
            $e->save();
            $link($e);
        });

        return $u;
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

    private function as(User $u): static
    {
        $this->tokens[$u->id] ??= $u->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($this->tokens[$u->id]);
    }

    private function chat(array $values): void
    {
        $this->inTenant(fn () => app(InstitutionSettings::class)->save($this->school->refresh(), 'chat', array_replace(InstitutionSettings::defaults()['chat'], $values)));
        $this->school->refresh();
    }

    public function test_chat_is_off_by_default_and_hidden_everywhere(): void
    {
        $parent = $this->parentOf('Ahmed Raza');
        $this->as($parent)->getJson('/api/v1/chat/threads')->assertForbidden()->assertJsonPath('code', 'chat_off');
        $this->as($parent)->getJson('/api/v1/me')->assertOk()->assertJsonPath('chat.enabled', false);
        $this->flushHeaders()->actingAs($this->classTeacher)->get($this->url('chat'))->assertNotFound();
        $this->actingAs($parent)->get($this->url('portal/chat'))->assertNotFound();
    }

    public function test_parent_and_teacher_talk_with_unread_counts_and_safe_retries(): void
    {
        $this->chat(['enabled' => true]);
        $parent = $this->parentOf('Ahmed Raza');
        $this->as($parent)->getJson('/api/v1/me')->assertJsonPath('chat.enabled', true)->assertJsonPath('chat.can_monitor', false);

        // Ahmed's teachers: class teacher and the Maths teacher, not Hina (3 B).
        $contacts = $this->as($parent)->getJson('/api/v1/chat/contacts')->assertOk()->json('data');
        $this->assertSame('Ahmed Raza', $contacts[0]['student']['name']);
        $people = collect($contacts[0]['people'])->pluck('role', 'name')->all();
        $this->assertSame(['Sana Teacher' => 'Class teacher', 'Imran Maths' => 'Maths'], $people);

        $thread = $this->as($parent)->postJson('/api/v1/chat/threads', ['student_id' => $this->students['Ahmed Raza'], 'user_id' => $this->classTeacher->id])->assertOk()->json('thread');
        $this->assertSame('Sana Teacher', $thread['with']);
        $this->assertTrue($thread['can_send']);
        $this->as($parent)->withHeader('Idempotency-Key', 'chat-msg-0001')->postJson("/api/v1/chat/threads/{$thread['id']}/messages", ['body' => "Assalam o Alaikum.\nAhmed was ill yesterday."])->assertCreated();
        $this->as($parent)->withHeader('Idempotency-Key', 'chat-msg-0001')->postJson("/api/v1/chat/threads/{$thread['id']}/messages", ['body' => "Assalam o Alaikum.\nAhmed was ill yesterday."])->assertHeader('Idempotent-Replayed', 'true');

        // The teacher sees one unread message (the retry was not saved twice), replies on the website.
        $this->as($this->classTeacher)->getJson('/api/v1/me')->assertJsonPath('chat.unread', 1);
        $list = $this->as($this->classTeacher)->getJson('/api/v1/chat/threads')->assertOk()->assertJsonPath('data.0.unread', 1)->assertJsonPath('data.0.with', $parent->name)->json();
        $this->assertSame('Assalam o Alaikum. Ahmed was ill yesterday.', $list['data'][0]['last_preview']);
        $this->flushHeaders()->actingAs($this->classTeacher)->get($this->url('chat'))->assertOk()->assertInertia(fn ($p) => $p->component('tenant/communication/chat')->where('role', 'teacher'));
        $msgs = $this->getJson($this->url("chat/threads/{$thread['id']}"))->assertOk()->assertJsonCount(1, 'messages')->json('messages');
        $this->assertFalse($msgs[0]['mine']);
        $this->postJson($this->url("chat/threads/{$thread['id']}/messages"), ['body' => 'Get well soon. Homework is on the app.'])->assertCreated();
        $this->getJson($this->url('chat/threads'))->assertJsonPath('data.0.unread', 0);

        // The parent gets only the new message when checking with ?after=.
        $after = $this->as($parent)->getJson("/api/v1/chat/threads/{$thread['id']}?after={$msgs[0]['id']}")->assertOk()->assertJsonCount(1, 'messages')->json('messages.0');
        $this->assertSame('Get well soon. Homework is on the app.', $after['body']);
        $this->actingAs($parent)->get($this->url('portal/chat'))->assertOk()->assertInertia(fn ($p) => $p->component('portal/chat')->where('role', 'parent'));
    }

    public function test_parents_only_reach_their_own_childs_teachers_and_never_other_chats(): void
    {
        $this->chat(['enabled' => true]);
        $ahmedsDad = $this->parentOf('Ahmed Raza');
        $bilalsDad = $this->parentOf('Bilal Khan');
        $this->as($ahmedsDad)->postJson('/api/v1/chat/threads', ['student_id' => $this->students['Ahmed Raza'], 'user_id' => $this->otherTeacher->id])->assertForbidden();
        $this->as($ahmedsDad)->postJson('/api/v1/chat/threads', ['student_id' => $this->students['Bilal Khan'], 'user_id' => $this->otherTeacher->id])->assertForbidden();
        $t = $this->as($ahmedsDad)->postJson('/api/v1/chat/threads', ['student_id' => $this->students['Ahmed Raza'], 'user_id' => $this->mathsTeacher->id])->assertOk()->json('thread.id');
        $this->as($bilalsDad)->getJson("/api/v1/chat/threads/{$t}")->assertNotFound();
        $this->as($bilalsDad)->postJson("/api/v1/chat/threads/{$t}/messages", ['body' => 'hi'])->assertNotFound();
        $this->as($this->otherTeacher)->getJson("/api/v1/chat/threads/{$t}")->assertNotFound();
        // A teacher can only start chats with parents of students they teach.
        $this->as($this->otherTeacher)->postJson('/api/v1/chat/threads', ['student_id' => $this->students['Ahmed Raza'], 'user_id' => $ahmedsDad->id])->assertForbidden();
        $this->assertSame(['Bilal Khan'], array_column(array_column($this->as($this->otherTeacher)->getJson('/api/v1/chat/contacts')->json('data'), 'student'), 'name'));

        // "Class teacher only": the Maths teacher drops out and the old chat becomes read-only.
        $this->chat(['enabled' => true, 'parent_scope' => 'class_teacher']);
        $this->assertSame(['Sana Teacher'], array_column($this->as($ahmedsDad)->getJson('/api/v1/chat/contacts')->json('data.0.people'), 'name'));
        $this->as($ahmedsDad)->getJson("/api/v1/chat/threads/{$t}")->assertOk()->assertJsonPath('thread.can_send', false);
        $this->as($ahmedsDad)->postJson("/api/v1/chat/threads/{$t}/messages", ['body' => 'Hello?'])->assertForbidden();
    }

    public function test_school_rules_who_starts_who_reads_and_switching_off(): void
    {
        $this->chat(['enabled' => true, 'parents_can_start' => false]);
        $parent = $this->parentOf('Ahmed Raza');
        $this->as($parent)->postJson('/api/v1/chat/threads', ['student_id' => $this->students['Ahmed Raza'], 'user_id' => $this->classTeacher->id])->assertForbidden();
        $this->as($parent)->getJson('/api/v1/chat/threads')->assertJsonPath('can_start', false);
        $t = $this->as($this->classTeacher)->postJson('/api/v1/chat/threads', ['student_id' => $this->students['Ahmed Raza'], 'user_id' => $parent->id])->assertOk()->json('thread.id');
        $this->as($this->classTeacher)->postJson("/api/v1/chat/threads/{$t}/messages", ['body' => 'Please meet me on Monday.'])->assertCreated();
        $this->as($parent)->postJson("/api/v1/chat/threads/{$t}/messages", ['body' => 'Ji, I will come.'])->assertCreated(); // replying is fine

        // The owner reads every chat but cannot write in them.
        $this->as($this->owner)->getJson('/api/v1/me')->assertJsonPath('chat.can_monitor', true);
        $this->as($this->owner)->getJson('/api/v1/chat/threads?all=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.mine', false);
        $this->as($this->owner)->getJson("/api/v1/chat/threads/{$t}")->assertOk()->assertJsonCount(2, 'messages')->assertJsonPath('thread.can_send', false);
        $this->as($this->owner)->postJson("/api/v1/chat/threads/{$t}/messages", ['body' => 'x'])->assertForbidden();

        // School turns reading off: the owner no longer sees chats.
        $this->chat(['enabled' => true, 'parents_can_start' => false, 'admin_can_read' => false]);
        $this->as($this->owner)->getJson("/api/v1/chat/threads/{$t}")->assertForbidden(); // owner no longer a chat user at all

        // Chat switched off: nobody can see or send, not even the old chat.
        $this->chat(['enabled' => false]);
        $this->as($parent)->getJson("/api/v1/chat/threads/{$t}")->assertForbidden()->assertJsonPath('code', 'chat_off');
        $this->as($this->classTeacher)->postJson("/api/v1/chat/threads/{$t}/messages", ['body' => 'x'])->assertForbidden();
        // On again: everything is back.
        $this->chat(['enabled' => true]);
        $this->as($parent)->getJson("/api/v1/chat/threads/{$t}")->assertOk()->assertJsonCount(2, 'messages');
    }

    /** Phase 10: a list with several chats (this used to fail: one class lookup per chat). */
    public function test_chat_list_with_several_conversations_uses_few_queries(): void
    {
        $this->chat(['enabled' => true]);
        $ahmedsDad = $this->parentOf('Ahmed Raza');
        $bilalsDad = $this->parentOf('Bilal Khan');
        foreach ([[$ahmedsDad, 'Ahmed Raza'], [$bilalsDad, 'Bilal Khan']] as [$dad, $kid]) {
            $t = $this->as($this->mathsTeacher)->postJson('/api/v1/chat/threads', ['student_id' => $this->students[$kid], 'user_id' => $dad->id])->assertOk()->json('thread.id');
            $this->as($dad)->postJson("/api/v1/chat/threads/{$t}/messages", ['body' => 'Salam'])->assertCreated();
        }
        DB::enableQueryLog();
        $list = $this->as($this->mathsTeacher)->getJson('/api/v1/chat/threads')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $queries = count(DB::getQueryLog());
        $this->assertSame([1, 1], array_column($list, 'unread'));
        $this->assertTrue($list[0]['can_send']);
        $this->assertLessThan(40, $queries, "Chat list ran {$queries} queries");
        $this->as($this->mathsTeacher)->getJson('/api/v1/chat/contacts')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_quiet_hours_cross_midnight(): void
    {
        $this->chat(['enabled' => true, 'quiet_hours' => true, 'quiet_from' => '21:00', 'quiet_to' => '07:00']);
        $chat = fn () => app(ChatService::class);
        $at = fn (string $t) => CarbonImmutable::parse("2026-12-10 {$t}", 'Asia/Karachi');
        $this->assertTrue($this->inTenant(fn () => $chat()->quietNow($at('22:30'))));
        $this->assertTrue($this->inTenant(fn () => $chat()->quietNow($at('06:59'))));
        $this->assertFalse($this->inTenant(fn () => $chat()->quietNow($at('07:00'))));
        $this->assertFalse($this->inTenant(fn () => $chat()->quietNow($at('15:00'))));
        $this->chat(['enabled' => true, 'quiet_hours' => false]);
        $this->assertFalse($this->inTenant(fn () => $chat()->quietNow($at('23:00'))));
    }

    public function test_settings_page_saves_chat_rules(): void
    {
        $this->actingAs($this->owner)->put($this->url('settings/chat'), ['enabled' => true, 'parent_scope' => 'class_teacher', 'parents_can_start' => false, 'admin_can_read' => true, 'quiet_hours' => true, 'quiet_from' => '22:00', 'quiet_to' => '06:30'])->assertSessionHasNoErrors();
        $this->assertSame('class_teacher', app(InstitutionSettings::class)->get($this->school->refresh(), 'chat.parent_scope'));
        $this->put($this->url('settings/chat'), ['enabled' => true, 'parent_scope' => 'everyone', 'quiet_from' => '22:00', 'quiet_to' => '06:30'])->assertSessionHasErrors('parent_scope');
    }
}
