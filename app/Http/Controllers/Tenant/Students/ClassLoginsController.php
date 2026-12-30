<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Audit\AuditLogger;
use App\Core\Auth\DefaultPassword;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\UserController;
use App\Models\Academics\AcademicSession;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Students\PortalLogins;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Students → Logins: parent or student logins for a whole class, with slips to cut and hand out.
 *
 * The page sends at most PER_CALL people at a time (each password takes a moment to scramble), so
 * it never times out on a big school. The passwords go only into that answer, for the slips in the
 * browser: they are never kept readable on the server. Lost slips are made again with new ones.
 */
class ClassLoginsController extends Controller
{
    public const PER_CALL = 10;

    public function __construct(private TenantContext $tenant, private PortalLogins $logins, private AuditLogger $audit) {}

    public function show(Request $request, StudentController $students): Response
    {
        $f = $request->validate([
            'who' => ['nullable', Rule::in(['parents', 'students'])],
            'class' => ['nullable', 'regex:/^(all|\d+)$/'],
            'section' => ['nullable', 'integer'],
        ]) + ['who' => null, 'class' => null, 'section' => null];
        $who = $f['who'] ?? 'parents';
        $session = AcademicSession::current();
        $u = $request->user();

        return Inertia::render('tenant/students/logins', [
            'classes' => $students->classOptions(),
            'filters' => ['who' => $who, 'class' => $f['class'], 'section' => $f['section'] ? (int) $f['section'] : null],
            'plan' => $f['class'] && $session ? $this->logins->plan($this->studentsOf($session->id, $f['class'], $f['section']), $who) : null,
            'perCall' => self::PER_CALL,
            'hasDefault' => app(DefaultPassword::class)->get($this->tenant->require()) !== null,
            'canRenew' => $u->hasPermission('users.edit') || $u->hasPermission('users.reset_password'),
            'school' => ['name' => $this->tenant->require()->name, 'logo' => $this->tenant->require()->logoUrl()],
            'links' => ['login' => route('login'), 'app' => url('/download')],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'who' => ['required', Rule::in(['parents', 'students'])],
            'ids' => ['required', 'array', 'min:1', 'max:'.self::PER_CALL],
            'ids.*' => ['integer'],
            'password' => ['required', Rule::in(['own', 'default'])],
            'renew' => ['required', 'boolean'],
        ]);
        abort_if($data['renew'] && ! $request->user()->hasAnyPermission(['users.edit', 'users.reset_password']), 403);

        $slips = $skipped = [];
        foreach (array_unique($data['ids']) as $id) {
            $result = DB::transaction(fn () => $this->one($request->user(), $data, (int) $id));
            if ($result === null) {
                continue; // not a person of this school and branch
            }
            isset($result['password']) ? $slips[] = $result : $skipped[] = $result;
        }

        return response()->json(['slips' => $slips, 'skipped' => $skipped])->header('Cache-Control', 'no-store, private');
    }

    /** @return array<string, mixed>|null */
    private function one(User $by, array $data, int $id): ?array
    {
        $parent = $data['who'] === 'parents';
        // Only active students of the open branch, and their parents. Locked: two people pressing the button make one login.
        $person = $parent
            ? Guardian::query()->whereHas('students', fn (Builder $q) => $q->where('students.status', 'active'))->lockForUpdate()->find($id)
            : Student::query()->where('status', 'active')->lockForUpdate()->find($id);
        if ($person === null) {
            return null;
        }
        $user = $person->user_id ? User::query()->where('institution_id', $this->tenant->id())->find($person->user_id) : null;
        $new = $user === null;
        if (! $new && ! ($data['renew'] && PortalLogins::neverUsed($user))) {
            return ['id' => $id, 'name' => $person->name, 'reason' => 'Already has a login.'];
        }
        if ($new && $data['renew']) {
            return ['id' => $id, 'name' => $person->name, 'reason' => 'Has no login yet.'];
        }
        if ($new && ($problem = $parent ? $this->logins->parentProblem($person) : $this->logins->studentProblem($person))) {
            return ['id' => $id, 'name' => $person->name, 'reason' => $problem];
        }

        $default = $data['password'] === 'default' ? app(DefaultPassword::class)->get($this->tenant->require()) : null;
        $password = $default ?? PortalLogins::readablePassword();
        if ($new) {
            $user = $parent ? $this->logins->createParent($person, $password, $by) : $this->logins->createStudent($person, $password, $by);
            $this->audit->log($parent ? 'parent_login_created' : 'student_login_created', $user, ($parent ? 'Parent' : 'Student')." login created for {$person->name} (class logins)");
        } else {
            UserController::applyReset($user, $password);
            $this->audit->log('password_reset_by_admin', $user, "New password for {$person->name}, who never signed in (class logins)");
        }

        $children = $parent
            ? $person->students()->where('students.status', 'active')->with(['currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name'])->orderBy('students.id')->get()
            : collect([$person->load(['currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name'])]);

        return [
            'id' => $id, 'name' => $person->name, 'phone' => $parent ? $person->phone : null,
            'login' => $user->signInName(), 'password' => $password,
            'children' => $children->map(fn (Student $s) => ['name' => $s->name, 'class' => $s->currentEnrollment?->label()])->values(),
        ];
    }

    private function studentsOf(int $sessionId, string $class, mixed $section)
    {
        return Student::query()->where('status', 'active')
            ->whereHas('enrollments', fn ($e) => $e->where('session_id', $sessionId)->where('status', 'active')
                ->when($class !== 'all', fn ($w) => $w->where('class_id', (int) $class))->when($section, fn ($w, $s) => $w->where('section_id', (int) $s)))
            ->with(['user', 'guardians.user', 'currentEnrollment.schoolClass:id,name,numeric_level,sort_order', 'currentEnrollment.section:id,name'])->get()
            ->sortBy(fn (Student $s) => [$s->currentEnrollment?->schoolClass?->numeric_level, $s->currentEnrollment?->schoolClass?->sort_order, $s->currentEnrollment?->section?->name, $s->currentEnrollment?->roll_no])->values();
    }
}
