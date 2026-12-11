<?php

namespace App\Modules\Communication;

use App\Core\Push\PushService;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Communication\ChatMessage;
use App\Models\Communication\ChatThread;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Portal\PortalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Parent ↔ teacher chat rules, in one place for the website and the app:
 * - only while the school has chat switched on;
 * - a parent talks only with the teachers of their own child (class teacher,
 *   plus subject teachers unless the school chose "class teacher only");
 * - the owner / principal may read every chat when the school allows it;
 * - no phone buzz during quiet hours.
 */
class ChatService
{
    /** Per-request memory: the same child appears in many rows of a list. */
    private array $teachersMemo = [];

    private array $parentsMemo = [];

    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings, private PushService $push) {}

    /** @return array{enabled: bool, parent_scope: string, parents_can_start: bool, admin_can_read: bool, quiet_hours: bool, quiet_from: string, quiet_to: string} */
    public function config(): array
    {
        return $this->settings->all($this->tenant->require())['chat'];
    }

    public function enabled(): bool
    {
        return (bool) $this->config()['enabled'];
    }

    public function isParent(User $u): bool
    {
        return $u->user_type === User::TYPE_PARENT;
    }

    public function isTeacher(User $u): bool
    {
        return ! $u->isPortalUser() && $u->hasPermission('chat.use') && $u->employee !== null;
    }

    public function canMonitor(User $u): bool
    {
        return ! $u->isPortalUser() && $this->config()['admin_can_read'] && ($u->is_owner || $u->hasPermission('chat.monitor'));
    }

    public function canUse(User $u): bool
    {
        return $this->isParent($u) || $this->isTeacher($u) || $this->canMonitor($u);
    }

    /** Users who teach this child now: [user_id => "Class teacher" / subject names]. */
    public function teachersOf(Student $s): array
    {
        return $this->teachersMemo[$s->id] ??= $this->findTeachers($s);
    }

    private function findTeachers(Student $s): array
    {
        $s->loadMissing('currentEnrollment');
        $e = $s->currentEnrollment;
        if (! $e) {
            return [];
        }
        $out = [];
        $classTeacher = $e->section_id ? DB::table('sections')->join('employees', 'employees.id', '=', 'sections.class_teacher_id')
            ->where('sections.id', $e->section_id)->whereNotNull('employees.user_id')->value('employees.user_id') : null;
        if ($classTeacher) {
            $out[(int) $classTeacher] = ['Class teacher'];
        }
        if ($this->config()['parent_scope'] === 'all' && $e->session_id) {
            $rows = DB::table('class_subjects')->join('employees', 'employees.id', '=', 'class_subjects.teacher_id')->join('subjects', 'subjects.id', '=', 'class_subjects.subject_id')
                ->where('class_subjects.institution_id', $this->tenant->id())->where('class_subjects.class_id', $e->class_id)->where('class_subjects.session_id', $e->session_id)
                ->whereNotNull('employees.user_id')->get(['employees.user_id', 'subjects.name']);
            foreach ($rows as $r) {
                $out[(int) $r->user_id][] = $r->name;
            }
        }
        // Only active staff accounts.
        $active = User::query()->whereIn('id', array_keys($out))->where('status', 'active')->pluck('id')->all();

        return collect($out)->only($active)->map(fn ($roles) => implode(', ', array_unique($roles)))->all();
    }

    /** Parent users of this child (guardians with a sign-in): [user_id => relation]. */
    public function parentsOf(Student $s): array
    {
        return $this->parentsMemo[$s->id] ??= DB::table('guardians')->join('guardian_student', 'guardian_student.guardian_id', '=', 'guardians.id')
            ->join('users', 'users.id', '=', 'guardians.user_id')
            ->where('guardian_student.student_id', $s->id)->where('guardians.institution_id', $this->tenant->id())
            ->where('users.user_type', User::TYPE_PARENT)->where('users.status', 'active')
            ->pluck('guardian_student.relation', 'users.id')->map(fn ($r) => $r ? ucfirst((string) $r) : 'Parent')->all();
    }

    /** May these two people talk about this child right now? */
    public function allowed(Student $s, int $parentId, int $staffId): bool
    {
        return isset($this->parentsOf($s)[$parentId]) && isset($this->teachersOf($s)[$staffId]);
    }

    /** Children of a parent and the teachers they can write to. */
    public function parentContacts(User $parent): array
    {
        $kids = app(PortalService::class)->children($parent)->where('status', 'active');

        return $kids->map(fn (Student $s) => [
            'student' => ['id' => $s->id, 'name' => $s->name, 'class' => $s->currentEnrollment?->label()],
            'people' => collect($this->teachersOf($s))->map(fn ($role, $id) => ['user_id' => $id, 'name' => $this->name($id), 'role' => $role])->values()->all(),
        ])->values()->all();
    }

    /** Students a teacher teaches (optionally searched) and their parents who have the app or website. */
    public function teacherContacts(User $teacher, ?string $search = null): array
    {
        $emp = $teacher->employee?->id;
        $session = AcademicSession::current();
        if (! $emp || ! $session) {
            return [];
        }
        $sections = DB::table('sections')->where('class_teacher_id', $emp)->pluck('id');
        $classes = $this->config()['parent_scope'] === 'all'
            ? DB::table('class_subjects')->where('institution_id', $this->tenant->id())->where('session_id', $session->id)->where('teacher_id', $emp)->pluck('class_id')
            : collect();
        $students = Student::query()->withoutGlobalScope('branch')->where('status', 'active')
            ->whereHas('currentEnrollment', fn ($q) => $q->where('session_id', $session->id)->where(fn ($w) => $w->whereIn('section_id', $sections)->orWhereIn('class_id', $classes)))
            ->when($search, fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->with(['currentEnrollment.schoolClass', 'currentEnrollment.section'])->orderBy('name')->limit(60)->get();

        return $students->map(fn (Student $s) => [
            'student' => ['id' => $s->id, 'name' => $s->name, 'class' => $s->currentEnrollment?->label()],
            'people' => collect($this->parentsOf($s))->map(fn ($rel, $id) => ['user_id' => $id, 'name' => $this->name($id), 'role' => $rel])->values()->all(),
        ])->filter(fn ($r) => $r['people'])->values()->all();
    }

    private array $names = [];

    private function name(int $id): ?string
    {
        if (! array_key_exists($id, $this->names)) {
            // Load every user the memos know about at once, instead of one query per person.
            $want = collect($this->teachersMemo)->flatMap(fn ($r) => array_keys($r))->merge(collect($this->parentsMemo)->flatMap(fn ($r) => array_keys($r)))->push($id)->unique()->diff(array_keys($this->names));
            $this->names += User::query()->whereIn('id', $want)->pluck('name', 'id')->all();
            $this->names[$id] ??= null;
        }

        return $this->names[$id];
    }

    /** Conversations this user may open (their own, or every one for a monitor). */
    public function threads(User $u, bool $monitor = false): Builder
    {
        $q = ChatThread::query()->with([
            'student' => fn ($s) => $s->withoutGlobalScope('branch')->withTrashed()->select('id', 'name', 'institution_id', 'branch_id')->with('currentEnrollment'),
            'parent:id,name', 'staff:id,name',
        ]);
        if ($monitor && $this->canMonitor($u)) {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('parent_user_id', $u->id)->orWhere('staff_user_id', $u->id));
    }

    public function canSee(User $u, ChatThread $t): bool
    {
        return $t->involves($u) || $this->canMonitor($u);
    }

    /** Only the two people in it can write, and only while the teacher still teaches the child. */
    public function canWrite(User $u, ChatThread $t): bool
    {
        return $t->involves($u) && $t->student && $this->allowed($t->student, $t->parent_user_id, $t->staff_user_id);
    }

    public function unreadFor(User $u, ChatThread $t): int
    {
        $read = (int) ($t->parent_user_id === $u->id ? $t->parent_read_id : ($t->staff_user_id === $u->id ? $t->staff_read_id : PHP_INT_MAX));

        return ChatMessage::query()->where('thread_id', $t->id)->where('id', '>', $read)->where('sender_id', '!=', $u->id)->count();
    }

    /**
     * Unread counts for a page of conversations in one query.
     *
     * @param  iterable<ChatThread>  $threads
     * @return array<int, int>
     */
    public function unreadMap(User $u, iterable $threads): array
    {
        $ids = collect($threads)->pluck('id')->all();
        if (! $ids) {
            return [];
        }

        return DB::table('chat_messages')->join('chat_threads', 'chat_threads.id', '=', 'chat_messages.thread_id')
            ->whereIn('chat_messages.thread_id', $ids)->where('chat_messages.sender_id', '!=', $u->id)
            ->whereRaw('chat_messages.id > (case when chat_threads.parent_user_id = ? then chat_threads.parent_read_id when chat_threads.staff_user_id = ? then chat_threads.staff_read_id else 18446744073709551615 end)', [$u->id, $u->id])
            ->groupBy('chat_messages.thread_id')->selectRaw('chat_messages.thread_id as t, count(*) as n')->pluck('n', 't')->map(fn ($n) => (int) $n)->all();
    }

    public function unreadTotal(User $u): int
    {
        return (int) DB::table('chat_messages')->join('chat_threads', 'chat_threads.id', '=', 'chat_messages.thread_id')
            ->where('chat_threads.institution_id', $this->tenant->id())->where('chat_messages.sender_id', '!=', $u->id)
            ->where(fn ($w) => $w->where(fn ($p) => $p->where('chat_threads.parent_user_id', $u->id)->whereColumn('chat_messages.id', '>', 'chat_threads.parent_read_id'))
                ->orWhere(fn ($p) => $p->where('chat_threads.staff_user_id', $u->id)->whereColumn('chat_messages.id', '>', 'chat_threads.staff_read_id')))
            ->count();
    }

    public function open(Student $s, int $parentId, int $staffId): ChatThread
    {
        return ChatThread::query()->firstOrCreate(['student_id' => $s->id, 'parent_user_id' => $parentId, 'staff_user_id' => $staffId])->refresh();
    }

    public function send(ChatThread $t, User $from, string $body): ChatMessage
    {
        $body = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $body)));
        $m = DB::transaction(function () use ($t, $from, $body) {
            $m = ChatMessage::query()->create(['thread_id' => $t->id, 'sender_id' => $from->id, 'body' => $body]);
            $t->forceFill([
                'last_message_at' => $m->created_at, 'last_preview' => mb_substr(preg_replace('/\s+/', ' ', $body), 0, 120),
                $t->parent_user_id === $from->id ? 'parent_read_id' : 'staff_read_id' => $m->id,
            ])->save();

            return $m;
        });

        $to = $t->parent_user_id === $from->id ? $t->staff_user_id : $t->parent_user_id;
        if (! $this->quietNow()) {
            $about = $t->student?->name;
            $this->push->queue([$to], $this->tenant->id(), 'chat', $from->name.($about ? " · {$about}" : ''), mb_substr($body, 0, 200), ['school' => $this->tenant->require()->slug, 'thread' => $t->id, 'child' => $t->student_id]);
        }

        return $m;
    }

    public function markRead(User $u, ChatThread $t): void
    {
        $last = (int) ChatMessage::query()->where('thread_id', $t->id)->max('id');
        if ($t->parent_user_id === $u->id && $last > (int) $t->parent_read_id) {
            $t->forceFill(['parent_read_id' => $last])->save();
        } elseif ($t->staff_user_id === $u->id && $last > (int) $t->staff_read_id) {
            $t->forceFill(['staff_read_id' => $last])->save();
        }
    }

    /** True during the school's quiet hours (Pakistan time); handles hours that cross midnight. */
    public function quietNow(?\DateTimeInterface $at = null): bool
    {
        $c = $this->config();
        if (! $c['quiet_hours']) {
            return false;
        }
        $now = ($at ? Carbon::instance($at) : now())->timezone(config('taleem.timezone', 'Asia/Karachi'))->format('H:i');
        [$from, $to] = [$c['quiet_from'], $c['quiet_to']];

        return $from <= $to ? ($now >= $from && $now < $to) : ($now >= $from || $now < $to);
    }

    public function threadRow(User $u, ChatThread $t, ?int $unread = null): array
    {
        $mine = $t->involves($u);

        return [
            'id' => $t->id,
            'student' => ['id' => $t->student_id, 'name' => $t->student?->name],
            'parent' => ['id' => $t->parent_user_id, 'name' => $t->parent?->name],
            'teacher' => ['id' => $t->staff_user_id, 'name' => $t->staff?->name],
            'with' => $t->parent_user_id === $u->id ? $t->staff?->name : ($t->staff_user_id === $u->id ? $t->parent?->name : null),
            'last_message_at' => $t->last_message_at?->toIso8601String(),
            'last_preview' => $t->last_preview,
            'unread' => $mine ? ($unread ?? $this->unreadFor($u, $t)) : 0,
            'can_send' => $mine && $this->canWrite($u, $t),
            'mine' => $mine,
        ];
    }

    public static function messageRow(ChatMessage $m, User $viewer): array
    {
        return ['id' => $m->id, 'sender_id' => $m->sender_id, 'mine' => $m->sender_id === $viewer->id, 'body' => $m->body, 'at' => $m->created_at?->toIso8601String()];
    }
}
