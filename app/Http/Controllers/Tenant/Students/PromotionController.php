<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamResult;
use App\Models\Students\StudentEnrollment;
use App\Modules\Exams\ReExam;
use App\Modules\Students\StudentLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * End-of-session promotion wizard: choose class, mark repeaters/leavers, promote.
 * The final exam of the session decides (pass → promote, fail → repeat), unless the school
 * chooses another exam or none; it can still change any student before applying.
 */
class PromotionController extends Controller
{
    public function index(Request $request, ReExam $reexam): Response
    {
        $sessions = AcademicSession::query()->ordered()->get(['id', 'name', 'is_current', 'starts_on']);
        $from = (int) ($request->query('from') ?: $this->sessionToPromote($sessions)?->id);
        $classes = SchoolClass::query()->ordered()->where('status', 'active')->with('sections:id,class_id,name')->get();
        $classId = (int) ($request->query('class') ?: $classes->first()?->id);

        $students = $from && $classId ? StudentEnrollment::query()->where('session_id', $from)->where('class_id', $classId)->where('status', 'active')
            ->whereHas('student', fn ($q) => $q->whereIn('status', ['active', 'inactive']))
            ->with(['student:id,name,admission_no,father_name,status', 'section:id,name'])->orderBy('section_id')->orderBy('roll_no')->get()
            ->map(fn ($e) => ['student_id' => $e->student_id, 'name' => $e->student?->name, 'admission_no' => $e->student?->admission_no, 'father_name' => $e->student?->father_name, 'section' => $e->section?->name, 'section_id' => $e->section_id, 'roll_no' => $e->roll_no, 'status' => $e->student?->status,
                'placed' => StudentEnrollment::query()->where('student_id', $e->student_id)->where('session_id', '!=', $from)->whereHas('session', fn ($s) => $s->where('starts_on', '>', $sessions->firstWhere('id', $from)?->starts_on))->exists()])
            : collect();

        // Exams of this session that have results for this class, newest first (usually the final term).
        // A re-exam is no choice of its own: it belongs to its final exam.
        $exams = $from && $classId ? Exam::query()->where('session_id', $from)->where('type', '!=', Exam::REEXAM)->whereHas('results', fn ($q) => $q->where('class_id', $classId))
            ->orderByDesc('end_date')->orderByDesc('id')->get(['id', 'name', 'type', 'end_date', 'published_at']) : collect();
        // Nothing chosen yet: the final exam. "none" is the school's own choice to use no results.
        $asked = $request->query('exam');
        $examId = $asked === 'none' ? null : ($exams->firstWhere('id', (int) $asked) ?? $exams->firstWhere('type', 'final'))?->id;
        // A final exam with papers for this class whose results are not there yet.
        $waiting = $from && $classId && ! $exams->contains('type', 'final')
            ? Exam::query()->where('session_id', $from)->where('type', 'final')->whereHas('papers', fn ($q) => $q->where('class_id', $classId))->orderByDesc('end_date')->orderByDesc('id')->first(['id', 'name'])
            : null;
        $results = $examId
            ? ExamResult::query()->where('exam_id', $examId)->whereIn('student_id', $students->pluck('student_id'))->get(['student_id', 'result', 'percentage', 'grade', 'failed_subjects'])
                ->mapWithKeys(fn ($r) => [$r->student_id => ['result' => $r->result, 'percentage' => (float) $r->percentage, 'grade' => $r->grade, 'failed_subjects' => (int) $r->failed_subjects]])
            : collect();
        $chosen = $exams->firstWhere('id', $examId);
        $again = $chosen ? $reexam->of($chosen) : null;
        $max = $again ? (int) $again->reexam_max : ($chosen?->type === 'final' ? $reexam->max() : 0);
        $second = $again ? ExamResult::query()->where('exam_id', $again->id)->whereIn('student_id', $results->keys())->get(['student_id', 'result', 'percentage', 'grade', 'failed_subjects'])->keyBy('student_id') : collect();
        // Who may sit again: decided by the re-exam, and not before it is there.
        $results = $results->map(function ($r, $sid) use ($second, $max) {
            if (! ReExam::may($r['result'], $r['failed_subjects'], $max)) {
                return $r;
            }
            $s = $second[$sid] ?? null;

            return $s && $s->result !== 'incomplete'
                ? ['result' => $s->result, 'percentage' => (float) $s->percentage, 'grade' => $s->grade, 'failed_subjects' => (int) $s->failed_subjects, 'reexam' => 'done']
                : $r + ['reexam' => 'waiting'];
        });

        $current = $classes->firstWhere('id', $classId);
        $next = $current ? $classes->first(fn ($c) => $c->numeric_level > $current->numeric_level) : null;

        return Inertia::render('tenant/students/promotion', [
            'sessions' => $sessions->map->only(['id', 'name', 'is_current']),
            'classes' => $classes->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'level' => $c->numeric_level, 'sections' => $c->sections->map->only(['id', 'name'])->values()]),
            'filters' => ['from' => $from ?: null, 'class' => $classId ?: null, 'exam' => $examId],
            'exams' => $exams->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'type' => $e->type, 'type_label' => $e->typeLabel(), 'end_date' => $e->end_date?->toDateString(), 'published' => $e->isPublished()])->values(),
            'finalWaiting' => $waiting?->only(['id', 'name']),
            'results' => (object) $results->all(),
            'reexam' => $max > 0 ? ['max' => $max, 'exam' => $again?->only(['id', 'name'])] : null,
            'suggestedTo' => ['session' => $sessions->filter(fn ($s) => $s->starts_on > ($sessions->firstWhere('id', $from)?->starts_on))->sortBy('starts_on')->first()?->id, 'class' => $next?->id],
            'students' => $students,
            // Of this class, how many moved up or repeat in a later session already.
            'moved' => $from && $classId ? StudentEnrollment::query()->where('session_id', $from)->where('class_id', $classId)->whereIn('status', ['promoted', 'repeated'])->count() : 0,
        ]);
    }

    /**
     * The current session; or the one before it, when the school made the new session current first
     * and still has students to move out of the old one.
     *
     * @param  Collection<int, AcademicSession>  $sessions  newest first
     */
    private function sessionToPromote(Collection $sessions): ?AcademicSession
    {
        $current = $sessions->firstWhere('is_current', true);
        if (! $current || $sessions->contains(fn ($s) => $s->starts_on > $current->starts_on)) {
            return $current;
        }
        $before = $sessions->first(fn ($s) => $s->starts_on < $current->starts_on);
        $left = $before && StudentEnrollment::query()->where('session_id', $before->id)->where('status', 'active')
            ->whereHas('student', fn ($q) => $q->whereIn('status', ['active', 'inactive']))
            ->whereNotIn('student_id', StudentEnrollment::query()->where('session_id', $current->id)->select('student_id'))->exists();

        return $left ? $before : $current;
    }

    public function store(Request $request, StudentLifecycle $lifecycle, TenantContext $tenant): RedirectResponse
    {
        $data = $request->validate([
            'from_session_id' => ['required', TenantRules::exists('academic_sessions')],
            'to_session_id' => ['required', 'different:from_session_id', TenantRules::exists('academic_sessions')],
            'to_class_id' => ['nullable', 'integer'],
            'to_section_id' => ['nullable', 'integer'],
            'repeat_section_id' => ['nullable', 'integer'],
            'date' => ['required', 'date'],
            'decisions' => ['required', 'array', 'min:1'],
            'decisions.*.action' => ['required', Rule::in(['promote', 'repeat', 'leave', 'graduate'])],
            'decisions.*.section_id' => ['nullable', 'integer'],
        ], ['to_session_id.different' => 'Promote into a different (new) session.']);

        $from = AcademicSession::query()->findOrFail($data['from_session_id']);
        $to = AcademicSession::query()->findOrFail($data['to_session_id']);
        if ($to->starts_on <= $from->starts_on) {
            throw ValidationException::withMessages(['to_session_id' => 'The new session must start after the current one.']);
        }
        $promoting = collect($data['decisions'])->contains(fn ($d) => $d['action'] === 'promote');
        if ($promoting) {
            $class = SchoolClass::query()->find($data['to_class_id']) ?? throw ValidationException::withMessages(['to_class_id' => 'Choose the class students move up to.']);
            if (! $class->sections()->whereKey($data['to_section_id'])->exists()) {
                throw ValidationException::withMessages(['to_section_id' => 'Choose a section of '.$class->name.'.']);
            }
        }

        $counts = $lifecycle->promote($from->id, $to->id, (int) ($data['to_class_id'] ?? 0), $data['decisions'], $data['to_section_id'] ?? null, $data['repeat_section_id'] ?? null, $request->user(), $data['date']);
        $this->toast("Done: {$counts['promoted']} promoted, {$counts['repeated']} repeating, {$counts['graduated']} graduated, {$counts['left']} left. New roll numbers were assigned.");

        return redirect()->route('tenant.students.promotion', ['institution' => $tenant->require()->slug, 'from' => $from->id, 'class' => $request->input('from_class_id')]);
    }
}
