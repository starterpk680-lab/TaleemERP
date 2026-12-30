<?php

namespace App\Http\Controllers\Tenant\Academics;

use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Subject;
use App\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Which subjects each class studies in a session, and who teaches them. */
class ClassSubjectController extends Controller
{
    public function index(Request $request): Response
    {
        $sessions = AcademicSession::query()->ordered()->get(['id', 'name', 'is_current']);
        $sessionId = (int) ($request->query('session') ?: $sessions->firstWhere('is_current', true)?->id ?: $sessions->first()?->id);
        $classes = SchoolClass::query()->ordered()->get(['id', 'name']);
        $classId = (int) ($request->query('class') ?: $classes->first()?->id);

        $assigned = $sessionId && $classId
            ? ClassSubject::query()->where('session_id', $sessionId)->where('class_id', $classId)->with(['subject:id,name,code', 'teacher:id,name'])->get()
            : collect();

        $summary = $sessionId
            ? ClassSubject::query()->where('session_id', $sessionId)->whereIn('class_id', $classes->pluck('id'))->selectRaw('class_id, count(*) as subjects, sum(teacher_id is null) as unassigned')->groupBy('class_id')->get()->keyBy('class_id')
            : collect();

        return Inertia::render('tenant/academics/class-subjects', [
            'sessions' => $sessions,
            'classes' => $classes->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'subjects' => (int) ($summary[$c->id]->subjects ?? 0), 'unassigned' => (int) ($summary[$c->id]->unassigned ?? 0)]),
            'filters' => ['session' => $sessionId ?: null, 'class' => $classId ?: null],
            'rows' => $assigned->map(fn (ClassSubject $cs) => ['subject_id' => $cs->subject_id, 'teacher_id' => $cs->teacher_id, 'total_marks_default' => $cs->total_marks_default, 'periods_per_week' => $cs->periods_per_week])->values(),
            'subjects' => Subject::query()->orderBy('name')->get(['id', 'name', 'code']),
            'teachers' => Employee::query()->active()->orderByDesc('is_teacher')->orderBy('name')->get(['id', 'name', 'designation', 'is_teacher']),
            'canEdit' => $request->user()->hasPermission('subjects.edit'),
        ]);
    }

    /** Replace the subject list of one class in one session. */
    public function sync(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'session_id' => ['required', TenantRules::exists('academic_sessions')],
            'class_id' => ['required', 'integer'],
            'rows' => ['present', 'array', 'max:30'],
            'rows.*.subject_id' => ['required', 'distinct', TenantRules::exists('subjects')],
            'rows.*.teacher_id' => ['nullable', TenantRules::exists('employees')],
            'rows.*.total_marks_default' => ['required', 'integer', 'min:1', 'max:1000'],
            'rows.*.periods_per_week' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);
        $class = SchoolClass::query()->findOrFail($data['class_id']); // active branch only

        DB::transaction(function () use ($data, $class) {
            $keep = collect($data['rows'])->pluck('subject_id')->all();
            ClassSubject::query()->where('session_id', $data['session_id'])->where('class_id', $class->id)->whereNotIn('subject_id', $keep)->delete();
            foreach ($data['rows'] as $row) {
                ClassSubject::query()->updateOrCreate(
                    ['session_id' => $data['session_id'], 'class_id' => $class->id, 'subject_id' => $row['subject_id']],
                    ['teacher_id' => $row['teacher_id'] ?? null, 'total_marks_default' => $row['total_marks_default'], 'periods_per_week' => $row['periods_per_week'] ?? null],
                );
            }
        });
        $this->toast("Subjects saved for {$class->name}.");

        return back();
    }

    /** Copy every class's subjects (and teachers) from another session. */
    public function copy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_session_id' => ['required', TenantRules::exists('academic_sessions')],
            'to_session_id' => ['required', 'different:from_session_id', TenantRules::exists('academic_sessions')],
        ]);
        $classIds = SchoolClass::query()->pluck('id');
        $copied = 0;
        DB::transaction(function () use ($data, $classIds, &$copied) {
            foreach (ClassSubject::query()->where('session_id', $data['from_session_id'])->whereIn('class_id', $classIds)->get() as $cs) {
                $row = ClassSubject::query()->firstOrCreate(
                    ['session_id' => $data['to_session_id'], 'class_id' => $cs->class_id, 'subject_id' => $cs->subject_id],
                    ['teacher_id' => $cs->teacher_id, 'total_marks_default' => $cs->total_marks_default, 'periods_per_week' => $cs->periods_per_week],
                );
                $copied += $row->wasRecentlyCreated ? 1 : 0;
            }
        });
        $this->toast("{$copied} subject assignments copied.");

        return back();
    }
}
