<?php

namespace App\Http\Controllers\Tenant\Communication;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Communication\ChatMessage;
use App\Models\Communication\ChatThread;
use App\Models\Students\Student;
use App\Modules\Communication\ChatService;
use App\Modules\Portal\PortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Parent ↔ teacher chat. The same JSON endpoints serve the website (signed-in
 * session) and the app (/api/v1/chat). New messages arrive by asking every few
 * seconds while a chat is open, plus a push to the phone.
 */
class ChatController extends Controller
{
    public function __construct(private ChatService $chat) {}

    /** Website page for staff (teachers, and the owner / principal reading chats). */
    public function page(Request $request): Response
    {
        return Inertia::render('tenant/communication/chat', $this->pageProps($request, false));
    }

    /** Website page for parents (inside the portal). */
    public function portalPage(Request $request): Response
    {
        abort_unless($this->chat->isParent($request->user()), 404);
        $portal = app(PortalService::class);
        $inst = $request->attributes->get('tenant') ?? app(TenantContext::class)->require();

        return Inertia::render('portal/chat', $this->pageProps($request, true) + [
            'portal' => [
                'children' => $portal->children($request->user())->map(fn ($s) => PortalService::childRow($s))->values(),
                'child' => null,
                'modules' => ['fees' => $inst->hasModule('fees'), 'exams' => $inst->hasModule('exams'), 'homework' => $inst->hasModule('homework'), 'notices' => $inst->hasModule('communication'), 'events' => $inst->hasModule('events')],
            ],
        ]);
    }

    private function pageProps(Request $request, bool $portal): array
    {
        $u = $request->user();
        $c = $this->chat->config();

        return [
            'me' => $u->id,
            'role' => $this->chat->isParent($u) ? 'parent' : ($this->chat->isTeacher($u) ? 'teacher' : 'monitor'),
            'canMonitor' => ! $portal && $this->chat->canMonitor($u),
            'canStart' => $this->chat->isTeacher($u) || ($this->chat->isParent($u) && $c['parents_can_start']),
            'schoolCanRead' => (bool) $c['admin_can_read'],
            'open' => $request->integer('thread') ?: null,
        ];
    }

    public function threads(Request $request): JsonResponse
    {
        $u = $request->user();
        $monitor = $request->boolean('all') && $this->chat->canMonitor($u);
        $q = $this->chat->threads($u, $monitor)->whereNotNull('last_message_at')->orderByDesc('last_message_at');
        if ($s = trim((string) $request->query('q'))) {
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => $w->whereHas('student', fn ($x) => $x->withoutGlobalScope('branch')->where('name', 'like', $like))
                ->orWhereHas('parent', fn ($x) => $x->where('name', 'like', $like))->orWhereHas('staff', fn ($x) => $x->where('name', 'like', $like)));
        }
        $page = $q->paginate(30);
        $c = $this->chat->config();
        $unread = $this->chat->unreadMap($u, $page->items());

        return response()->json([
            'data' => collect($page->items())->map(fn (ChatThread $t) => $this->chat->threadRow($u, $t, $unread[$t->id] ?? 0))->values(),
            'next' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
            'unread_total' => $this->chat->unreadTotal($u),
            'can_start' => $this->chat->isTeacher($u) || ($this->chat->isParent($u) && $c['parents_can_start']),
            'can_monitor' => $this->chat->canMonitor($u),
            'school_can_read' => (bool) $c['admin_can_read'],
        ]);
    }

    public function contacts(Request $request): JsonResponse
    {
        $u = $request->user();
        $q = mb_substr(trim((string) $request->query('q')), 0, 60) ?: null;
        $data = match (true) {
            $this->chat->isParent($u) => $this->chat->config()['parents_can_start'] ? $this->chat->parentContacts($u) : [],
            $this->chat->isTeacher($u) => $this->chat->teacherContacts($u, $q),
            default => [],
        };

        return response()->json(['data' => $data]);
    }

    /** Opens (or finds) the chat about a child with one person. */
    public function start(Request $request): JsonResponse
    {
        $u = $request->user();
        $data = $request->validate(['student_id' => ['required', 'integer'], 'user_id' => ['required', 'integer']]);
        $student = Student::query()->withoutGlobalScope('branch')->findOrFail($data['student_id']);
        if ($this->chat->isParent($u)) {
            abort_unless($this->chat->config()['parents_can_start'] || ChatThread::query()->where(['student_id' => $student->id, 'parent_user_id' => $u->id, 'staff_user_id' => $data['user_id']])->exists(), 403, 'Your school lets teachers start chats. You can reply when a teacher writes to you.');
            [$parent, $staff] = [$u->id, (int) $data['user_id']];
        } elseif ($this->chat->isTeacher($u)) {
            [$parent, $staff] = [(int) $data['user_id'], $u->id];
        } else {
            abort(403);
        }
        abort_unless($this->chat->allowed($student, $parent, $staff), 403, 'You can only chat about your own child with their teachers.');
        $t = $this->chat->open($student, $parent, $staff)->load(['student' => fn ($s) => $s->withoutGlobalScope('branch')->with('currentEnrollment'), 'parent:id,name', 'staff:id,name']);

        return response()->json(['thread' => $this->chat->threadRow($u, $t)]);
    }

    /** Messages: newest 40, older with ?before=, new ones with ?after= (used for checking every few seconds). */
    public function show(Request $request, ChatThread $thread): JsonResponse
    {
        $u = $request->user();
        abort_unless($this->chat->canSee($u, $thread), 404);
        $q = ChatMessage::query()->where('thread_id', $thread->id);
        if ($after = $request->integer('after')) {
            $rows = $q->where('id', '>', $after)->orderBy('id')->limit(100)->get();
        } else {
            $rows = $q->when($request->integer('before'), fn ($w, $b) => $w->where('id', '<', $b))->orderByDesc('id')->limit(40)->get()->reverse()->values();
        }
        if ($thread->involves($u)) {
            $this->chat->markRead($u, $thread);
        }
        $thread->refresh()->load(['student' => fn ($s) => $s->withoutGlobalScope('branch')->withTrashed()->with('currentEnrollment'), 'parent:id,name', 'staff:id,name']);

        return response()->json([
            'thread' => $this->chat->threadRow($u, $thread),
            'messages' => $rows->map(fn (ChatMessage $m) => ChatService::messageRow($m, $u))->values(),
            'has_older' => ! $request->integer('after') && $rows->isNotEmpty() && ChatMessage::query()->where('thread_id', $thread->id)->where('id', '<', $rows->first()->id)->exists(),
        ]);
    }

    public function send(Request $request, ChatThread $thread): JsonResponse
    {
        $u = $request->user();
        abort_unless($this->chat->canSee($u, $thread), 404);
        abort_unless($this->chat->canWrite($u, $thread), 403, $thread->involves($u) ? 'This chat is closed: the teacher no longer teaches this child.' : 'You can read this chat but not write in it.');
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        abort_if(trim($data['body']) === '', 422, 'Write a message.');
        $m = $this->chat->send($thread, $u, $data['body']);

        return response()->json(['message' => ChatService::messageRow($m, $u)], 201);
    }

    public function read(Request $request, ChatThread $thread): JsonResponse
    {
        abort_unless($thread->involves($request->user()), 404);
        $this->chat->markRead($request->user(), $thread);

        return response()->json(['ok' => true]);
    }
}
