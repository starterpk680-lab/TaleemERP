<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Communication\Notice;
use App\Models\Extras\Homework;
use App\Models\User;
use App\Modules\Communication\NotificationService;
use App\Support\LocalDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Student / parent portal home: notices and homework for the linked children (full portal in Phase 11). */
class PortalController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenant): Response
    {
        $u = $request->user();
        $inst = $tenant->require();
        $session = AcademicSession::current();
        $studentIds = $u->user_type === User::TYPE_STUDENT
            ? DB::table('students')->where('institution_id', $inst->id)->where('user_id', $u->id)->whereNull('deleted_at')->pluck('id')
            : DB::table('guardians')->join('guardian_student', 'guardian_student.guardian_id', '=', 'guardians.id')->where('guardians.institution_id', $inst->id)->where('guardians.user_id', $u->id)->pluck('guardian_student.student_id');
        $enrollments = $session && $studentIds->isNotEmpty()
            ? DB::table('student_enrollments')->join('students', 'students.id', '=', 'student_enrollments.student_id')->where('student_enrollments.session_id', $session->id)->where('student_enrollments.status', 'active')->whereIn('student_enrollments.student_id', $studentIds)
                ->get(['students.id', 'students.name', 'students.branch_id', 'student_enrollments.class_id', 'student_enrollments.section_id'])
            : collect();
        $classIds = $enrollments->pluck('class_id')->map(fn ($i) => (int) $i)->unique()->values()->all();
        $branchIds = $enrollments->pluck('branch_id')->unique()->values()->all();

        $notices = $inst->hasModule('communication')
            ? Notice::query()->live()->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branchIds ?: [0]))->with('attachment:id,uuid,original_name')->orderByDesc('is_pinned')->orderByDesc('publish_on')->limit(30)->get()
                ->filter(fn ($n) => NotificationService::canSee($u, $n, $classIds))->take(10)->values()
                ->map(fn ($n) => ['id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'publish_on' => $n->publish_on->toDateString(), 'is_pinned' => $n->is_pinned, 'attachment' => $n->attachment ? ['name' => $n->attachment->original_name, 'url' => route('files.show', ['uuid' => $n->attachment->uuid])] : null])
            : [];
        $homework = $inst->hasModule('homework') && $classIds
            ? Homework::query()->withoutGlobalScope('branch')->whereIn('class_id', $classIds)->where('due_on', '>=', LocalDate::today()->toDateString())->with(['subject:id,name', 'schoolClass:id,name'])->orderBy('due_on')->limit(20)->get()
                ->filter(fn ($h) => $enrollments->contains(fn ($e) => (int) $e->class_id === $h->class_id && (! $h->section_id || (int) $e->section_id === $h->section_id)))->values()
                ->map(fn ($h) => ['id' => $h->id, 'title' => $h->title, 'description' => $h->description, 'due_on' => $h->due_on->toDateString(), 'subject' => $h->subject?->name, 'class' => $h->schoolClass?->name])
            : [];

        return Inertia::render('portal/home', [
            'children' => $enrollments->map(fn ($e) => ['id' => $e->id, 'name' => $e->name])->values(),
            'notices' => $notices,
            'homework' => $homework,
        ]);
    }
}
