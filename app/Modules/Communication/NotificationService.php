<?php

namespace App\Modules\Communication;

use App\Core\Push\PushService;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Communication\Notice;
use App\Models\Communication\UserNotification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** In-app notifications (the bell) and who a notice reaches. */
class NotificationService
{
    public function __construct(private TenantContext $tenant, private PushService $push) {}

    /** @param  iterable<int>|Collection<int, int>  $userIds */
    /** @param  bool  $urgent  everyone's phone at once instead of in waves (e.g. "school closed today") */
    public function notify(iterable $userIds, string $type, string $title, ?string $body = null, ?string $url = null, ?int $exceptUserId = null, bool $urgent = false): int
    {
        $ids = collect($userIds)->map(fn ($i) => (int) $i)->unique()->reject(fn ($i) => $i === $exceptUserId)->values();
        $now = now();
        foreach ($ids->chunk(500) as $chunk) {
            UserNotification::query()->insert($chunk->map(fn ($id) => [
                'institution_id' => $this->tenant->id(), 'user_id' => $id, 'type' => $type, 'title' => mb_substr($title, 0, 150),
                'body' => $body ? mb_substr($body, 0, 300) : null, 'url' => $url, 'created_at' => $now,
            ])->all());
        }

        // Same message to the phone (instant, also when the app is closed).
        if ($ids->isNotEmpty()) {
            parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);
            $this->push->queue($ids, $this->tenant->id(), $type, $title, $body, [
                'school' => $this->tenant->get()?->slug,
                'url' => $url,
                'child' => isset($query['child']) && is_numeric($query['child']) ? (int) $query['child'] : null,
            ], $urgent);
        }

        return $ids->count();
    }

    /** Active staff users (optionally only those with access to a branch). */
    public function staffUserIds(?int $branchId): Collection
    {
        return User::query()->where('institution_id', $this->tenant->id())->where('status', 'active')
            ->whereIn('user_type', [User::TYPE_STAFF, User::TYPE_TEACHER])
            ->when($branchId, fn ($q) => $q->where(fn ($x) => $x->where('is_owner', true)->orWhereExists(fn ($e) => $e->from('branch_user')->whereColumn('branch_user.user_id', 'users.id')->where('branch_user.branch_id', $branchId))))
            ->pluck('id');
    }

    /** Portal users (students and/or parents) of active students in a branch / classes. */
    public function portalUserIds(?int $branchId, array $classIds, bool $students, bool $parents, ?int $sectionId = null): Collection
    {
        $session = AcademicSession::current();
        if (! $session) {
            return collect();
        }
        $studentIds = DB::table('student_enrollments')->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.institution_id', $this->tenant->id())->where('student_enrollments.session_id', $session->id)
            ->where('student_enrollments.status', 'active')->where('students.status', 'active')->whereNull('students.deleted_at')
            ->when($branchId, fn ($q) => $q->where('students.branch_id', $branchId))
            ->when($classIds, fn ($q) => $q->whereIn('student_enrollments.class_id', $classIds))
            ->when($sectionId, fn ($q) => $q->where('student_enrollments.section_id', $sectionId))
            ->pluck('students.id');

        return $this->portalUsersOf($studentIds, $students, $parents);
    }

    /** Active portal logins of these students and of their parents. */
    public function portalUsersOf(Collection $studentIds, bool $students = true, bool $parents = true): Collection
    {
        $ids = collect();
        if ($students) {
            $ids = $ids->merge(DB::table('students')->whereIn('id', $studentIds)->whereNotNull('user_id')->pluck('user_id'));
        }
        if ($parents) {
            $ids = $ids->merge(DB::table('guardians')->join('guardian_student', 'guardian_student.guardian_id', '=', 'guardians.id')
                ->whereIn('guardian_student.student_id', $studentIds)->whereNotNull('guardians.user_id')->pluck('guardians.user_id'));
        }

        return User::query()->whereIn('id', $ids->unique())->where('status', 'active')->pluck('id');
    }

    public function noticeAudience(Notice $n): Collection
    {
        $classes = $n->audience === 'classes' ? array_map('intval', $n->class_ids ?? []) : [];

        return match ($n->audience) {
            'staff' => $this->staffUserIds($n->branch_id),
            'students' => $this->portalUserIds($n->branch_id, [], true, false),
            'parents' => $this->portalUserIds($n->branch_id, [], false, true),
            'classes' => $this->portalUserIds($n->branch_id, $classes, true, true),
            default => $this->staffUserIds($n->branch_id)->merge($this->portalUserIds($n->branch_id, [], true, true))->unique()->values(),
        };
    }

    /** May this user read this notice? (staff see all notices of their school/branch) */
    public static function canSee(User $u, Notice $n, array $myClassIds): bool
    {
        if (! $u->isPortalUser()) {
            return true;
        }

        return match ($n->audience) {
            'everyone' => true,
            'students' => $u->user_type === User::TYPE_STUDENT,
            'parents' => $u->user_type === User::TYPE_PARENT,
            'classes' => (bool) array_intersect(array_map('intval', $n->class_ids ?? []), $myClassIds),
            default => false,
        };
    }
}
