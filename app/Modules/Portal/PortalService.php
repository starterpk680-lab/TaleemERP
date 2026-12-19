<?php

namespace App\Modules\Portal;

use App\Core\Tenancy\TenantContext;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which students a portal user may see: a student sees only themselves, a parent
 * sees only the children linked to their guardian record. The child id in the URL
 * is always checked against this list (never trusted).
 */
class PortalService
{
    public function __construct(private TenantContext $tenant) {}

    /** @return Collection<int, Student> */
    public function children(User $u): Collection
    {
        $ids = $u->user_type === User::TYPE_STUDENT
            ? DB::table('students')->where('institution_id', $this->tenant->id())->where('user_id', $u->id)->whereNull('deleted_at')->pluck('id')
            : DB::table('guardians')->join('guardian_student', 'guardian_student.guardian_id', '=', 'guardians.id')
                ->where('guardians.institution_id', $this->tenant->id())->where('guardians.user_id', $u->id)->pluck('guardian_student.student_id');

        return Student::query()->withoutGlobalScope('branch')->whereIn('id', $ids->unique())
            ->with(['currentEnrollment.schoolClass' => fn ($q) => $q->withoutGlobalScope('branch'), 'currentEnrollment.section', 'photo'])
            ->orderByRaw("status = 'active' desc")->orderBy('date_of_birth')->get();
    }

    /** The selected child (?child= or the last one chosen), or null when none is linked. */
    public function child(Request $request): ?Student
    {
        $children = $this->children($request->user());
        if ($children->isEmpty()) {
            return null;
        }
        $wanted = $request->integer('child') ?: (int) $request->session()->get('portal.child');
        if ($request->integer('child') && ! $children->contains('id', $wanted)) {
            abort(404); // not this user's child
        }
        $child = $children->firstWhere('id', $wanted) ?? $children->first();
        $request->session()->put('portal.child', $child->id);

        return $child;
    }

    public static function childRow(Student $s): array
    {
        $e = $s->currentEnrollment;

        return ['id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no, 'class' => $e?->label(), 'photo' => $s->photoUrl(), 'status' => $s->status];
    }
}
