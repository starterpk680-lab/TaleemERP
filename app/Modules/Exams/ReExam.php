<?php

namespace App\Modules\Exams;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamMark;
use App\Models\Exams\ExamPaper;
use App\Models\Exams\ExamResult;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The re-exam (supplementary) after a final exam, for schools that hold one (Settings → Grading).
 * Who failed no more than the allowed number of subjects sits those subjects again. The result of
 * the re-exam is the student's whole final result with the better marks in it.
 */
class ReExam
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings) {}

    /** In how many failed subjects a student may sit again; 0 = the school holds no re-exam. */
    public function max(): int
    {
        return (int) ($this->settings->all($this->tenant->require())['grading']['reexam_max_subjects'] ?? 0);
    }

    /** The re-exam made for this final exam. */
    public function of(Exam $final): ?Exam
    {
        return Exam::query()->withoutGlobalScope('branch')->where('reexam_of', $final->id)->first();
    }

    public static function may(string $result, int $failedSubjects, int $max): bool
    {
        return $result === 'fail' && $failedSubjects >= 1 && $failedSubjects <= $max;
    }

    /**
     * Who sits again, and in what: student id => subject ids.
     *
     * @return Collection<int, array<int, int>>
     */
    public function failed(int $finalId, int $max, ?int $classId = null): Collection
    {
        $subjectOf = ExamPaper::query()->where('exam_id', $finalId)->pluck('subject_id', 'id');

        return $this->first($finalId, $max, $classId)
            ->map(fn ($r) => collect($r->subjects)->filter(fn ($s) => $s['entered'] && ! $s['pass'])
                ->map(fn ($s) => $subjectOf[$s['paper_id']] ?? null)->filter()->values()->all())
            ->filter();
    }

    /** @return Collection<int, ExamResult> the results of the final exam that may be sat again, by student */
    private function first(int $finalId, int $max, ?int $classId = null): Collection
    {
        return ExamResult::query()->where('exam_id', $finalId)->where('result', 'fail')->whereBetween('failed_subjects', [1, max(1, $max)])
            ->when($classId, fn ($q) => $q->where('class_id', $classId))->get()->keyBy('student_id');
    }

    /** @param  array{name: string, start_date?: string|null, end_date?: string|null}  $data */
    public function create(Exam $final, array $data, User $by): Exam
    {
        $max = $this->max();
        $stop = match (true) {
            $final->type !== 'final' => 'A re-exam is held after a final exam only.',
            $max < 1 => 'Your school holds no re-exam. Switch it on in Settings → Grading.',
            $this->of($final) !== null => 'This exam has a re-exam already.',
            $this->failed($final->id, $max)->isEmpty() => 'Nobody may sit a re-exam: no student failed only '.($max === 1 ? '1 subject' : "1 to {$max} subjects").'. Calculate the results first if marks were changed.',
            default => null,
        };
        if ($stop) {
            throw ValidationException::withMessages(['reexam' => $stop]);
        }

        return DB::transaction(function () use ($final, $data, $by, $max) {
            $exam = new Exam($data + ['session_id' => $final->session_id, 'type' => Exam::REEXAM, 'created_by' => $by->id]);
            $exam->forceFill(['reexam_of' => $final->id, 'reexam_max' => $max, 'branch_id' => $final->branch_id])->save();
            $this->syncPapers($exam);

            return $exam;
        });
    }

    /** One paper for each subject somebody failed. Papers nobody needs any more go, unless marks were entered. */
    public function syncPapers(Exam $reexam): void
    {
        $need = []; // "class:subject" => the paper of the final exam
        $first = $this->first($reexam->reexam_of, (int) $reexam->reexam_max);
        $papers = ExamPaper::query()->where('exam_id', $reexam->reexam_of)->get()->keyBy('id');
        foreach ($first as $r) {
            foreach ($r->subjects as $s) {
                if ($s['entered'] && ! $s['pass'] && ($p = $papers[$s['paper_id']] ?? null)) {
                    $need["{$r->class_id}:{$p->subject_id}"] = $p;
                }
            }
        }
        $have = $reexam->papers()->withCount('marks')->get()->keyBy(fn ($p) => "{$p->class_id}:{$p->subject_id}");
        foreach (array_diff_key($need, $have->all()) as $key => $p) {
            ExamPaper::query()->create(['exam_id' => $reexam->id, 'class_id' => (int) explode(':', $key)[0], 'subject_id' => $p->subject_id, 'date' => $reexam->start_date, 'total_marks' => $p->total_marks, 'pass_marks' => $p->pass_marks]);
        }
        $have->filter(fn ($p, $key) => ! isset($need[$key]) && $p->marks_count === 0)->each->delete();
        // A class nobody of which sits again has no result here either.
        ExamResult::query()->where('exam_id', $reexam->id)->whereNotIn('class_id', $reexam->papers()->distinct()->pluck('class_id'))->delete();
    }

    /**
     * The student's subjects of the final exam with the marks of the re-exam in them. The better marks
     * count, so nobody is worse off for having tried; who was absent keeps the first marks.
     *
     * @param  Collection<int, ExamPaper>  $papers  of the re-exam, for the student's class
     * @param  Collection<int, ExamMark>  $marks  keyed by paper id
     * @return array<int, array<string, mixed>>
     */
    public function merged(ExamResult $first, Collection $papers, Collection $marks, array $grading): array
    {
        $subjectOf = ExamPaper::query()->where('exam_id', $first->exam_id)->where('class_id', $first->class_id)->pluck('subject_id', 'id');
        $again = $papers->keyBy('subject_id');
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');

        return collect($first->subjects)->map(function ($s) use ($subjectOf, $again, $marks, $grading, $n) {
            $p = $s['entered'] && ! $s['pass'] ? ($again[$subjectOf[$s['paper_id']] ?? 0] ?? null) : null;
            if (! $p) {
                return $s;
            }
            $m = $marks[$p->id] ?? null;
            $was = $s['absent'] ? 'absent' : $n($s['obtained']).'/'.$n($s['total']);
            $s['paper_id'] = $p->id;
            if (! $m || (! $m->is_absent && $m->marks === null)) {
                return ['entered' => false, 'absent' => false, 'obtained' => null, 'grade' => '-', 'pass' => false, 'remark' => "Re-exam to come, first {$was}"] + $s;
            }
            $before = $s['total'] > 0 ? (float) $s['obtained'] / $s['total'] : 0;
            $now = $p->total_marks > 0 ? (float) $m->marks / $p->total_marks : 0;
            $pass = ! $m->is_absent && $m->marks >= $p->passMarks($grading['pass_percentage']);
            if ($m->is_absent || (! $pass && $now < $before)) {
                return ['remark' => $m->remark ?? ($m->is_absent ? 'Absent in re-exam' : 'Re-exam '.$n($m->marks).'/'.$n($p->total_marks))] + $s;
            }

            return ['total' => (float) $p->total_marks, 'pass_marks' => $p->passMarks($grading['pass_percentage']), 'obtained' => (float) $m->marks, 'absent' => false, 'entered' => true,
                'grade' => ExamService::gradeFor($now * 100, $grading['scale']), 'pass' => $pass, 'remark' => $m->remark ?? "Re-exam, first {$was}"] + $s;
        })->all();
    }
}
