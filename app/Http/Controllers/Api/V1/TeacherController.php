<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Records\RecordLock;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithEtag;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Attendance\AttendanceController;
use App\Http\Controllers\Tenant\Extras\DiaryController;
use App\Http\Controllers\Tenant\Extras\HomeworkController;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Academics\TimetableEntry;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\PeriodAttendanceSheet;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamMark;
use App\Models\Extras\DiaryEntry;
use App\Models\Extras\Homework;
use App\Models\Extras\HomeworkSubmission;
use App\Models\Students\StudentEnrollment;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Attendance\PeriodAttendanceService;
use App\Modules\Diary\DiaryService;
use App\Modules\Exams\ExamService;
use App\Modules\Homework\SubmissionService;
use App\Support\LocalDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Teacher app: reading screens. Saving (attendance, diary, homework,
 * checking hand-ins) goes through the same controllers as the website, so
 * the rules, permissions and messages are the same everywhere.
 */
class TeacherController extends Controller
{
    use RespondsWithEtag;

    private const FILES = 'api.v1.files.show';

    public function __construct(
        private TenantContext $tenant,
        private AttendanceService $attendance,
        private DiaryService $diary,
        private HomeworkController $homework,
        private DiaryController $diaryWeb,
    ) {}

    /** Exams of this session with the papers this person may enter marks for (same rule as the website). */
    public function exams(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_if($u->isPortalUser(), 403);
        abort_unless($this->tenant->require()->hasModule('exams'), 404);
        $session = AcademicSession::current();
        $svc = app(ExamService::class);
        $exams = $session ? Exam::query()->where('session_id', $session->id)->orderByDesc('start_date')->orderByDesc('id')->limit(20)->get() : collect();

        return $this->etagJson($request, ['exams' => $exams->map(function (Exam $exam) use ($u, $svc) {
            $ids = $svc->enterablePaperIds($u, $exam);
            $papers = $exam->papers()->with(['subject:id,name', 'schoolClass:id,name'])->get()->filter(fn ($p) => $ids === null || $ids->contains($p->id));
            $entered = ExamMark::query()->whereIn('paper_id', $papers->pluck('id'))->selectRaw('paper_id, count(*) as n')->groupBy('paper_id')->pluck('n', 'paper_id');

            return [
                'id' => $exam->id, 'name' => $exam->name, 'published' => $exam->isPublished(),
                'from' => $exam->start_date?->toDateString(), 'to' => $exam->end_date?->toDateString(),
                'papers' => $papers->sortBy(fn ($p) => ($p->schoolClass?->name ?? '').'|'.($p->subject?->name ?? ''))->map(fn ($p) => [
                    'id' => $p->id, 'class' => $p->schoolClass?->name, 'subject' => $p->subject?->name, 'date' => $p->date?->toDateString(),
                    'total_marks' => $p->total_marks, 'entered' => (int) ($entered[$p->id] ?? 0), 'students' => $svc->roster($exam, $p->class_id)->count(),
                ])->values(),
            ];
        })->filter(fn ($e) => count($e['papers']) > 0)->values()]);
    }

    /** Today at a glance: my periods, registers to take, hand-ins to check. */
    public function home(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_if($u->isPortalUser(), 403, 'This screen is for school staff.');
        $school = $this->tenant->require();
        $today = LocalDate::today();
        $session = AcademicSession::current();
        $emp = $u->employee?->id;

        $periods = ($session && $emp) ? TimetableEntry::query()->where('session_id', $session->id)->where('teacher_id', $emp)->where('day_of_week', $today->dayOfWeekIso)
            ->with(['period' => fn ($q) => $q->withoutGlobalScope('branch'), 'subject:id,name', 'section:id,name,class_id', 'section.schoolClass:id,name'])->get()
            ->sortBy(fn ($t) => $t->period?->sort_order)->values()
            ->map(fn ($t) => ['period_id' => $t->period_id, 'taken' => PeriodAttendanceSheet::query()->where('section_id', $t->section_id)->whereDate('date', $today->toDateString())->where('period_id', $t->period_id)->exists(), 'period' => $t->period?->name, 'starts' => substr((string) $t->period?->starts_at, 0, 5), 'ends' => substr((string) $t->period?->ends_at, 0, 5), 'subject' => $t->subject?->name, 'class' => trim(($t->section?->schoolClass?->name ?? '').' '.($t->section?->name ?? '')), 'section_id' => $t->section_id, 'room' => $t->room]) : collect();

        $canAttendance = $school->hasModule('attendance') && $u->hasAnyPermission(['attendance.mark', 'attendance.mark_all']);
        $registers = $canAttendance && $session ? $this->registers($u, $session, $today->toDateString()) : [];

        $hwOn = $school->hasModule('homework') && $u->hasAnyPermission(['homework.create', 'homework.view']);
        $waiting = $hwOn ? HomeworkSubmission::query()->whereIn('status', [HomeworkSubmission::SUBMITTED, HomeworkSubmission::RESUBMITTED])
            ->whereHas('homework', fn ($q) => $q->withoutGlobalScope('branch')->where('created_by', $u->id))->count() : 0;

        return $this->etagJson($request, [
            'date' => $today->toDateString(),
            'working_day' => $this->attendance->isWorkingDay($today),
            'periods' => $periods,
            'registers' => $registers,
            'attendance_mode' => app(InstitutionSettings::class)->all($school)['attendance']['mode'] ?? 'daily',
            'hand_ins_waiting' => $waiting,
            'diary_today' => DiaryEntry::query()->where('created_by', $u->id)->whereDate('entry_date', $today->toDateString())->count(),
            'can' => [
                'attendance' => $canAttendance,
                'diary' => $u->is_owner || $u->hasPermission('diary.create'),
                'homework' => $hwOn && ($u->is_owner || $u->hasPermission('homework.create')),
            ],
        ]);
    }

    /** Classes, sections and subjects the teacher can use in forms. */
    public function options(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_if($u->isPortalUser(), 403, 'This screen is for school staff.');
        $session = AcademicSession::current();
        $classes = fn ($ids) => SchoolClass::query()->ordered()->where('status', 'active')->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->with('sections:id,class_id,name')->get(['id', 'name'])
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'sections' => $c->sections->map->only(['id', 'name'])->values()])->values();

        return $this->etagJson($request, [
            'today' => LocalDate::today()->toDateString(),
            'has_session' => (bool) $session,
            'diary_classes' => $classes($this->diary->classIdsFor($u, $session)),
            'homework_classes' => $this->tenant->require()->hasModule('homework') ? $classes($this->homework->myClassIds($u, $session)) : [],
            'subjects' => Subject::query()->orderBy('name')->get(['id', 'name']),
            'submission_types' => collect(Homework::SUBMISSION_TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    /** One register: students with today's (or the given day's) marks. */
    public function register(Request $request, Section $section): JsonResponse
    {
        $u = $request->user();
        $session = AcademicSession::current() ?? abort(422, 'Create the current academic session first.');
        abort_unless($this->attendance->canMark($u, $section, $session), 403, 'You can take attendance only for your own classes.');
        $date = AttendanceController::date($request->query('date'));
        $roster = $this->attendance->roster($section, $session, $date);
        $sheet = AttendanceSheet::query()->where('section_id', $section->id)->whereDate('date', $date->toDateString())->with('taker:id,name')->first();
        $marks = $sheet ? $sheet->records()->get()->keyBy('student_id') : collect();
        $locked = $sheet?->isLocked() ?? false;
        $canEditLocked = app(RecordLock::class)->canOverride($u, 'student_attendance');
        $s = app(InstitutionSettings::class)->all($this->tenant->require())['attendance'];
        $section->load('schoolClass:id,name');

        return response()->json([
            'date' => $date->toDateString(),
            'working_day' => $this->attendance->isWorkingDay($date),
            'section' => ['id' => $section->id, 'label' => trim(($section->schoolClass?->name ?? '').' '.$section->name)],
            'students' => $roster->map(fn (StudentEnrollment $e) => [
                'id' => $e->student_id, 'name' => $e->student->name, 'roll_no' => $e->roll_no, 'father_name' => $e->student->father_name,
                'photo' => $e->student->photo_file_id && $e->student->photo ? route(self::FILES, ['uuid' => $e->student->photo->uuid]) : null,
                'status' => $marks[$e->student_id]->status ?? null, 'remark' => $marks[$e->student_id]->remark ?? null,
            ])->values(),
            'sheet' => $sheet ? ['locked' => $locked, 'by' => $sheet->taker?->name, 'at' => $sheet->created_at?->toIso8601String(), 'present' => $sheet->present, 'absent' => $sheet->absent, 'late' => $sheet->late, 'leave' => $sheet->leave] : null,
            'can_mark' => ! $locked || $canEditLocked,
            'needs_reason' => $locked && $canEditLocked,
            'allow_late' => (bool) $s['allow_late'],
            'period_mode' => app(PeriodAttendanceService::class)->mode() === 'period',
            'other_sections' => app(AttendanceController::class)->otherSections($u, $session, $section->id),
        ]);
    }

    /** Diary entries the teacher wrote or that are for their classes (newest first, 30 per page). */
    public function diary(Request $request): JsonResponse
    {
        $u = $request->user();
        $session = AcademicSession::current();
        $mine = $this->diary->classIdsFor($u, $session);
        $items = DiaryEntry::query()->with(['schoolClass:id,name', 'section:id,name', 'subject:id,name', 'author:id,name'])
            ->when($session, fn ($x) => $x->where('session_id', $session->id))
            ->when($mine !== null, fn ($x) => $x->where(fn ($y) => $y->whereIn('class_id', $mine)->orWhere('created_by', $u->id)))
            ->when($request->integer('before_id'), fn ($x, $id) => $x->where('id', '<', $id))
            ->orderByDesc('id')->limit(31)->get();

        return $this->etagJson($request, [
            'data' => $items->take(30)->map(fn ($d) => $this->diaryWeb->apiRow($request, $d))->values(),
            'next_before_id' => $items->count() > 30 ? $items->take(30)->last()->id : null,
        ]);
    }

    /** Homework due from 14 days ago onwards, for the teacher's classes. */
    public function homeworkList(Request $request): JsonResponse
    {
        $u = $request->user();
        $session = AcademicSession::current();
        $mine = $this->homework->myClassIds($u, $session);
        $from = LocalDate::today()->subDays(14)->toDateString();
        $rows = Homework::query()->with(['schoolClass:id,name', 'section:id,name', 'subject:id,name', 'author:id,name'])
            ->withCount(['checks as done_count' => fn ($x) => $x->whereIn('status', ['done', 'late']), 'submissions as waiting_count' => fn ($x) => $x->whereIn('status', [HomeworkSubmission::SUBMITTED, HomeworkSubmission::RESUBMITTED]), 'submissions as handed_in_count'])
            ->when($session, fn ($x) => $x->where('session_id', $session->id))
            ->where('due_on', '>=', $from)
            ->when($mine !== null, fn ($x) => $x->where(fn ($y) => $y->whereIn('class_id', $mine)->orWhere('created_by', $u->id)))
            ->orderByDesc('due_on')->orderByDesc('id')->limit(80)->get();

        return $this->etagJson($request, ['data' => $rows->map(fn (Homework $h) => [
            'id' => $h->id, 'title' => $h->title, 'description' => $h->description,
            'class_id' => $h->class_id, 'section_id' => $h->section_id, 'subject_id' => $h->subject_id,
            'class' => $h->schoolClass?->name, 'section' => $h->section?->name, 'subject' => $h->subject?->name,
            'assigned_on' => $h->assigned_on?->toDateString(), 'due_on' => $h->due_on->toDateString(), 'author' => $h->author?->name,
            'submission_type' => $h->submission_type ?: 'none', 'allow_resubmit' => (bool) $h->allow_resubmit,
            'done' => $h->done_count, 'waiting' => $h->waiting_count, 'handed_in' => $h->handed_in_count,
            'attachments' => $this->homework->files($h->attachments ?? [], self::FILES),
            'can_manage' => $this->homework->canManage($u, $h), 'locked' => app(RecordLock::class)->isLocked('homework', $h->created_at),
        ])->values()]);
    }

    /** Roster with done/late marks and each student's hand-in. */
    public function homeworkCheck(Request $request, Homework $homework, SubmissionService $submissions): JsonResponse
    {
        return response()->json($this->homework->checkData($request->user(), $homework, $submissions, self::FILES));
    }

    /** @return list<array<string, mixed>> */
    private function registers($u, AcademicSession $session, string $date): array
    {
        $ids = $this->attendance->markableSectionIds($u, $session);
        $sections = Section::query()->when($ids !== null, fn ($q) => $q->whereIn('sections.id', $ids))
            ->join('classes', 'classes.id', '=', 'sections.class_id')->where('classes.status', 'active')->whereNull('classes.deleted_at')
            ->orderBy('classes.numeric_level')->orderBy('classes.sort_order')->orderBy('sections.name')
            ->limit(60)->get(['sections.id', 'sections.name', 'classes.name as class_name']);
        $sheets = AttendanceSheet::query()->whereDate('date', $date)->whereIn('section_id', $sections->pluck('id'))->get()->keyBy('section_id');
        $strength = StudentEnrollment::query()->where('session_id', $session->id)->where('status', 'active')->whereIn('section_id', $sections->pluck('id'))
            ->whereHas('student', fn ($q) => $q->withoutGlobalScope('branch')->where('status', 'active'))
            ->selectRaw('section_id, count(*) c')->groupBy('section_id')->pluck('c', 'section_id');

        return $sections->map(fn ($s) => [
            'section_id' => $s->id, 'label' => "{$s->class_name} {$s->name}", 'strength' => (int) ($strength[$s->id] ?? 0),
            'sheet' => ($sh = $sheets->get($s->id)) ? ['present' => $sh->present, 'absent' => $sh->absent, 'late' => $sh->late, 'leave' => $sh->leave, 'locked' => $sh->isLocked()] : null,
        ])->all();
    }
}
