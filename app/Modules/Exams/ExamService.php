<?php

namespace App\Modules\Exams;

use App\Core\Audit\AuditLogger;
use App\Core\Records\RecordLock;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\Subject;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamMark;
use App\Models\Exams\ExamPaper;
use App\Models\Exams\ExamResult;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Communication\NotificationService;
use App\Modules\Communication\ResultMessages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Marks entry rules, result calculation (totals, grades, pass/fail, positions) and publishing. */
class ExamService
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings, private AttendanceService $attendance, private ReExam $reexam) {}

    /** @return array{pass_percentage: int, scale: array<int, array{grade: string, min: int}>, fail_rule: string, position_pass_only: bool} */
    public function grading(): array
    {
        $g = $this->settings->all($this->tenant->require())['grading'];
        $g['scale'] = collect($g['scale'])->sortByDesc('min')->values()->all();

        return $g;
    }

    public static function gradeFor(float $percent, array $scale): string
    {
        foreach ($scale as $row) {
            if ($percent >= (float) $row['min']) {
                return (string) $row['grade'];
            }
        }

        return (string) (end($scale)['grade'] ?? '-');
    }

    public function entersAll(User $user): bool
    {
        return $user->is_owner || $user->hasPermission('marks.enter_all');
    }

    /** Paper ids of this exam the user may enter marks for; null = all. */
    public function enterablePaperIds(User $user, Exam $exam): ?Collection
    {
        if ($this->entersAll($user)) {
            return null;
        }
        $employeeId = $user->employee?->id;
        if (! $employeeId || ! $user->hasPermission('marks.enter')) {
            return collect();
        }
        $pairs = DB::table('class_subjects')->where('institution_id', $this->tenant->id())->where('session_id', $exam->session_id)
            ->where('teacher_id', $employeeId)->get(['class_id', 'subject_id'])
            ->map(fn ($r) => $r->class_id.':'.$r->subject_id);

        return $exam->papers()->get(['id', 'class_id', 'subject_id'])
            ->filter(fn ($p) => $pairs->contains($p->class_id.':'.$p->subject_id))->pluck('id')->values();
    }

    public function canEnter(User $user, ExamPaper $paper): bool
    {
        $ids = $this->enterablePaperIds($user, $paper->exam);

        return $ids === null || $ids->contains($paper->id);
    }

    /**
     * Students sitting a paper: those of the paper's class in the exam's session. That stays so when they
     * have moved on since (promoted, repeating, passed out): the new classes often start right after the
     * final exam, and its results must not go with them. Who left the school is not counted.
     * A re-exam: only those who have a subject to sit again.
     */
    public function roster(Exam $exam, int $classId): Collection
    {
        $again = $exam->isReexam() ? $this->reexam->failed((int) $exam->reexam_of, (int) $exam->reexam_max, $classId) : null;

        return StudentEnrollment::query()
            ->when($again, fn ($q) => $q->whereIn('student_id', $again->keys()))
            ->where('session_id', $exam->session_id)->where('class_id', $classId)
            ->where(fn ($w) => $w
                ->where(fn ($q) => $q->where('status', 'active')->whereHas('student', fn ($s) => $s->withoutGlobalScope('branch')->where('status', 'active')))
                ->orWhere(fn ($q) => $q->whereIn('status', ['promoted', 'repeated'])->whereHas('student', fn ($s) => $s->withoutGlobalScope('branch')))
                ->orWhere(fn ($q) => $q->where('status', 'left')->whereHas('student', fn ($s) => $s->withoutGlobalScope('branch')->where('status', 'graduated'))))
            ->with(['student' => fn ($q) => $q->withoutGlobalScope('branch'), 'section'])
            ->get()
            ->sortBy(fn ($e) => sprintf('%s|%06d|%s', $e->section?->name ?? '', $e->roll_no ?? 999999, $e->student->name))
            ->values();
    }

    /** Who sits this paper: the class, or in a re-exam those who failed this subject. */
    public function rosterFor(ExamPaper $paper, ?Exam $exam = null): Collection
    {
        $exam ??= $paper->exam;
        $roster = $this->roster($exam, $paper->class_id);
        if (! $exam->isReexam()) {
            return $roster;
        }
        $again = $this->reexam->failed((int) $exam->reexam_of, (int) $exam->reexam_max, $paper->class_id);

        return $roster->filter(fn ($e) => in_array($paper->subject_id, $again[$e->student_id] ?? [], true))->values();
    }

    /**
     * Save marks for one paper. Each entry: student_id, marks (null = not entered), is_absent, remark.
     *
     * @param  array<int, array{student_id: int, marks?: float|int|string|null, is_absent?: bool, remark?: string|null}>  $entries
     */
    public function saveMarks(ExamPaper $paper, array $entries, User $by, ?string $reason = null): int
    {
        $exam = $paper->exam;
        // After publishing, only the principal corrects marks (with a reason); the class is recalculated at once.
        $correcting = $exam->isPublished();
        if ($correcting && ! $by->hasPermission('results.correct')) {
            throw ValidationException::withMessages(['marks' => 'Results are published, so marks are locked. Only the principal can correct them.']);
        }
        if ($correcting && mb_strlen(trim((string) $reason)) < 5) {
            throw ValidationException::withMessages(['reason' => 'Write why the marks are being corrected (at least 5 letters). It is kept in the audit log.']);
        }
        $allowed = $this->rosterFor($paper)->pluck('student_id')->flip();
        $errors = [];
        $clean = [];
        foreach ($entries as $i => $e) {
            $sid = (int) ($e['student_id'] ?? 0);
            if (! $allowed->has($sid)) {
                $errors["entries.$i.student_id"] = 'This student is not in the class for this exam.';

                continue;
            }
            $absent = (bool) ($e['is_absent'] ?? false);
            $raw = $e['marks'] ?? null;
            $marks = ($raw === null || $raw === '') ? null : $raw;
            if ($marks !== null && ! is_numeric($marks)) {
                $errors["entries.$i.marks"] = 'Marks must be a number.';

                continue;
            }
            if ($marks !== null && ((float) $marks < 0 || (float) $marks > $paper->total_marks)) {
                $errors["entries.$i.marks"] = 'Marks must be between 0 and '.rtrim(rtrim(number_format($paper->total_marks, 2, '.', ''), '0'), '.').'.';

                continue;
            }
            $clean[$sid] = ['marks' => $absent || $marks === null ? null : round((float) $marks, 2), 'is_absent' => $absent, 'remark' => filled($e['remark'] ?? null) ? mb_substr(trim($e['remark']), 0, 150) : null];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        // Before publishing: Settings → Record locking (exam marks) applies to marks already saved.
        if (! $correcting) {
            $lock = app(RecordLock::class);
            $old = ExamMark::query()->where('paper_id', $paper->id)->whereIn('student_id', array_keys($clean))->get()->keyBy('student_id');
            $lockedChanges = collect($clean)->filter(fn ($v, $sid) => ($row = $old[$sid] ?? null) && $lock->isLocked('exam_marks', $row->created_at)
                && ($row->marks !== $v['marks'] || (bool) $row->is_absent !== $v['is_absent'] || $row->remark !== $v['remark']));
            if ($lockedChanges->isNotEmpty()) {
                $paper->loadMissing(['subject:id,name', 'schoolClass:id,name']);
                $names = Student::query()->withoutGlobalScope('branch')->whereIn('id', $lockedChanges->keys())->pluck('name', 'id');
                $fmt = fn ($row) => $row['is_absent'] ? 'absent' : ($row['marks'] === null ? 'empty' : rtrim(rtrim(number_format((float) $row['marks'], 2, '.', ''), '0'), '.'));
                $lock->guard('exam_marks', $old[$lockedChanges->keys()->first()]->created_at, $by, $reason, $exam,
                    "{$exam->name}, {$paper->schoolClass?->name} {$paper->subject?->name}: ".$lockedChanges->map(fn ($v, $sid) => ($names[$sid] ?? "#{$sid}").' '.$fmt(['is_absent' => (bool) $old[$sid]->is_absent, 'marks' => $old[$sid]->marks]).' → '.$fmt($v))->implode(', '));
            }
        }

        return DB::transaction(function () use ($paper, $clean, $by, $correcting, $reason, $exam) {
            $n = 0;
            $changes = [];
            foreach ($clean as $sid => $v) {
                $row = ExamMark::query()->firstOrNew(['paper_id' => $paper->id, 'student_id' => $sid]);
                if ($row->exists && $row->marks === $v['marks'] && $row->is_absent === $v['is_absent'] && $row->remark === $v['remark']) {
                    continue;
                }
                if (! $row->exists && $v['marks'] === null && ! $v['is_absent'] && $v['remark'] === null) {
                    continue;
                }
                if ($correcting && ($row->marks !== $v['marks'] || (bool) $row->is_absent !== $v['is_absent'])) {
                    $changes[$sid] = ['old' => $row->is_absent ? 'absent' : $row->marks, 'new' => $v['is_absent'] ? 'absent' : $v['marks']];
                }
                $row->fill($v + ['entered_by' => $by->id])->save();
                $n++;
            }
            if ($correcting && $changes) {
                $this->afterCorrection($exam, $paper, $changes, trim((string) $reason), $by);
            }

            return $n;
        });
    }

    /** Principal changed published marks: log it, recalculate the class, and flag parents to be sent the corrected result. */
    private function afterCorrection(Exam $exam, ExamPaper $paper, array $changes, string $reason, User $by): void
    {
        $paper->loadMissing(['subject:id,name', 'schoolClass:id,name']);
        $names = Student::query()->withoutGlobalScope('branch')->whereIn('id', array_keys($changes))->pluck('name', 'id');
        $fmt = fn ($v) => $v === null ? 'empty' : (is_string($v) ? $v : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'));
        $summary = collect($changes)->map(fn ($c, $sid) => ($names[$sid] ?? "#{$sid}").': '.$fmt($c['old']).' → '.$fmt($c['new']))->implode('; ');
        app(AuditLogger::class)->log('results.corrected', $exam,
            "{$exam->name}, {$paper->schoolClass?->name} {$paper->subject?->name}: {$summary}. Reason: {$reason}",
            collect($changes)->map(fn ($c) => $c['old'])->all(), collect($changes)->map(fn ($c) => $c['new'])->all(), null, $by->id);

        $snap = fn () => ExamResult::query()->where('exam_id', $exam->id)->where('class_id', $paper->class_id)->get()
            ->mapWithKeys(fn ($r) => [$r->student_id => [round((float) $r->obtained, 2), $r->grade, $r->result, $r->position_class]]);
        $before = $snap();
        $this->calculate($exam, $paper->class_id, force: true);
        $after = $snap();
        $changed = $after->filter(fn ($v, $sid) => ($before[$sid] ?? null) !== $v)->keys()->all();
        if ($changed) {
            // Parents already sent this result get the corrected one when the principal sends it from the exam page.
            DB::table('exam_result_sms')->where('exam_id', $exam->id)->whereIn('student_id', $changed)->where('outcome', 'queued')->update(['outcome' => 'changed']);
        }
    }

    /**
     * Calculate results for every class in the exam (or one class).
     *
     * @return array{students: int, classes: int}
     */
    public function calculate(Exam $exam, ?int $onlyClassId = null, bool $force = false): array
    {
        if ($exam->isPublished() && ! $force) {
            throw ValidationException::withMessages(['exam' => 'Results are published. Unpublish them before recalculating.']);
        }
        $g = $this->grading();
        // Filter in the query: only() on an Eloquent collection looks up model keys, not group keys.
        $papers = $exam->papers()->with('subject')->when($onlyClassId, fn ($q) => $q->where('class_id', $onlyClassId))->get()->groupBy('class_id');
        $year = $exam->isReexam() ? ($exam->first ?? $exam) : $exam; // attendance as on the first report card
        $from = $exam->session?->starts_on?->toDateString();
        $to = ($year->end_date ?? $year->start_date)?->toDateString();
        $students = 0;

        DB::transaction(function () use ($exam, $papers, $g, $from, $to, &$students) {
            foreach ($papers as $classId => $classPapers) {
                $roster = $this->roster($exam, (int) $classId);
                $marks = ExamMark::query()->whereIn('paper_id', $classPapers->pluck('id'))->get()->groupBy('student_id');
                // One result per student per exam: a student who moved class keeps one row, now for this class.
                $existing = ExamResult::query()->where('exam_id', $exam->id)->whereIn('student_id', $roster->pluck('student_id'))->get()->keyBy('student_id');
                $first = $exam->isReexam() ? ExamResult::query()->where('exam_id', $exam->reexam_of)->whereIn('student_id', $roster->pluck('student_id'))->get()->keyBy('student_id') : null;
                $rows = [];
                foreach ($roster as $enr) {
                    $own = ($marks[$enr->student_id] ?? collect())->keyBy('paper_id');
                    $subjects = $first ? $this->reexam->merged($first[$enr->student_id], $classPapers, $own, $g) : $this->subjectRows($classPapers, $own, $g);
                    $rows[] = $this->studentResult($enr, $subjects, $g, $from, $to);
                }
                // Positions are those of the final exam: a re-exam gives none.
                if (! $first) {
                    $this->rank($rows, $g['position_pass_only']);
                }

                $keep = [];
                foreach ($rows as $r) {
                    $model = $existing[$r['student_id']] ?? new ExamResult(['exam_id' => $exam->id, 'student_id' => $r['student_id']]);
                    $model->fill(collect($r)->except('roll')->all() + ['class_id' => (int) $classId, 'calculated_at' => now()])->save();
                    $keep[] = $r['student_id'];
                }
                // Students who left the class since the last calculation.
                ExamResult::query()->where('exam_id', $exam->id)->where('class_id', $classId)->whereNotIn('student_id', $keep ?: [0])->delete();
                $students += count($rows);
            }
        });

        // Marks of the final exam were changed: who sits the re-exam, and its results, follow.
        if ($exam->type === 'final' && $again = $this->reexam->of($exam)) {
            $this->reexam->syncPapers($again);
            if ($again->results()->exists()) {
                $this->calculate($again, force: true);
            }
        }

        return ['students' => $students, 'classes' => $papers->count()];
    }

    /** @param  Collection<int, ExamPaper>  $papers  @param  Collection<int, ExamMark>  $marks  keyed by paper id */
    private function subjectRows(Collection $papers, Collection $marks, array $g): array
    {
        $subjects = [];
        foreach ($papers->sortBy(fn ($p) => $p->subject?->name) as $p) {
            $m = $marks[$p->id] ?? null;
            $entered = $m && ($m->is_absent || $m->marks !== null);
            if (! $entered && $p->subject?->is_optional) {
                continue; // optional subject this student did not take
            }
            $got = $entered && ! $m->is_absent ? (float) $m->marks : 0.0;
            $pass = $entered && ! $m->is_absent && $got >= $p->passMarks($g['pass_percentage']);
            $pct = $p->total_marks > 0 ? $got * 100 / $p->total_marks : 0;
            $subjects[] = [
                'paper_id' => $p->id, 'subject' => $p->subject?->name ?? 'Subject', 'total' => (float) $p->total_marks, 'pass_marks' => $p->passMarks($g['pass_percentage']),
                'obtained' => $entered && ! $m->is_absent ? $got : null, 'absent' => (bool) $m?->is_absent, 'entered' => $entered,
                'grade' => $entered && ! $m->is_absent ? self::gradeFor($pct, $g['scale']) : ($m?->is_absent ? 'Abs' : '-'), 'pass' => $pass, 'remark' => $m?->remark,
            ];
        }

        return $subjects;
    }

    /** Totals, grade and pass or fail from the rows of a student's subjects. */
    private function studentResult(StudentEnrollment $enr, array $subjects, array $g, ?string $from, ?string $to): array
    {
        $rows = collect($subjects);
        $obtained = (float) $rows->sum('obtained');
        $total = (float) $rows->sum('total');
        $failed = $rows->filter(fn ($s) => $s['entered'] && ! $s['pass'])->count();
        $incomplete = $rows->contains('entered', false);
        $percentage = $total > 0 ? round($obtained * 100 / $total, 2) : 0.0;
        $overallFail = $percentage < $g['pass_percentage'];
        $result = $incomplete ? 'incomplete' : (($overallFail || ($g['fail_rule'] === 'any_subject' && $failed > 0)) ? 'fail' : 'pass');

        return [
            'student_id' => $enr->student_id, 'section_id' => $enr->section_id, 'roll' => $enr->roll_no,
            'obtained' => round($obtained, 2), 'total' => round($total, 2), 'percentage' => $percentage, 'grade' => $incomplete ? '-' : self::gradeFor($percentage, $g['scale']),
            'result' => $result, 'failed_subjects' => $failed, 'subjects' => $subjects,
            'attendance' => $this->attendance->studentTotals($enr->student_id, $from, $to),
            'position_class' => null, 'position_section' => null,
        ];
    }

    /** Standard competition ranking (1, 2, 2, 4) by percentage, in the class and in each section. */
    private function rank(array &$rows, bool $passOnly): void
    {
        $eligible = fn ($r) => $r['result'] === 'pass' || (! $passOnly && $r['result'] === 'fail');
        $assign = function (array $keys, string $field) use (&$rows) {
            usort($keys, fn ($a, $b) => $rows[$b]['percentage'] <=> $rows[$a]['percentage']);
            $prev = null;
            $pos = 0;
            foreach ($keys as $i => $k) {
                if ($prev === null || $rows[$k]['percentage'] < $prev) {
                    $pos = $i + 1;
                    $prev = $rows[$k]['percentage'];
                }
                $rows[$k][$field] = $pos;
            }
        };
        $keys = array_keys(array_filter($rows, $eligible));
        $assign($keys, 'position_class');
        $bySection = [];
        foreach ($keys as $k) {
            $bySection[$rows[$k]['section_id'] ?? 0][] = $k;
        }
        foreach ($bySection as $ks) {
            $assign($ks, 'position_section');
        }
    }

    public function publish(Exam $exam, User $by): void
    {
        if (! $exam->results()->exists()) {
            throw ValidationException::withMessages(['exam' => 'Calculate the results before publishing them.']);
        }
        $exam->forceFill(['published_at' => now(), 'published_by' => $by->id])->save();
        // Parents get each child's result by SMS a little later (time to unpublish a mistake); the scheduler sends it.
        app(ResultMessages::class)->schedule($exam);
        // Tell students and parents with a portal login (in-app only; SMS is sent from Communication if wanted).
        $inst = $this->tenant->require();
        if ($inst->hasModule('portal')) {
            $n = app(NotificationService::class);
            $classIds = $exam->results()->distinct()->pluck('class_id')->all();
            // A re-exam concerns the families of those who sat it, whichever session is the current one by then.
            $who = $exam->isReexam() ? $n->portalUsersOf($exam->results()->pluck('student_id')) : $n->portalUserIds($exam->branch_id, $classIds, true, true);
            $n->notify($who, 'result', 'Result published: '.$exam->name, null, route('tenant.portal', ['institution' => $inst->slug]));
        }
    }

    public function unpublish(Exam $exam): void
    {
        $exam->forceFill(['published_at' => null, 'published_by' => null, 'results_sms_at' => null])->save();
    }

    /** Subjects of a class this session with their default total marks (for building the date sheet). */
    public function classSubjects(Exam $exam, int $classId): Collection
    {
        return DB::table('class_subjects')->where('institution_id', $this->tenant->id())->where('session_id', $exam->session_id)->where('class_id', $classId)
            ->get(['subject_id', 'total_marks_default'])
            ->map(fn ($r) => ['subject_id' => $r->subject_id, 'total' => (float) ($r->total_marks_default ?: 100)])
            ->filter(fn ($r) => Subject::query()->whereKey($r['subject_id'])->exists())->values();
    }
}
