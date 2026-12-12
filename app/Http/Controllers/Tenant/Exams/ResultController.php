<?php

namespace App\Http\Controllers\Tenant\Exams;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamResult;
use App\Models\Students\StudentEnrollment;
use App\Modules\Exams\ExamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Result sheet per class, calculation, remarks and report cards. */
class ResultController extends Controller
{
    public function __construct(private TenantContext $tenant, private ExamService $exams) {}

    /** Results of one class. The app (GET /api/v1/admin/exams/{exam}/results) gets the same data as JSON. */
    public function index(Request $request, Exam $exam): Response|JsonResponse
    {
        $classIds = $exam->papers()->distinct()->pluck('class_id');
        $classes = SchoolClass::query()->ordered()->whereIn('id', $classIds)->get(['id', 'name']);
        $classId = (int) ($request->query('class') ?: $classes->first()?->id);
        abort_if($classId && ! $classes->contains('id', $classId), 404);
        $results = ExamResult::query()->where('exam_id', $exam->id)->where('class_id', $classId)->with('student:id,name,admission_no')->get();
        $sections = Section::query()->whereIn('id', $results->pluck('section_id')->filter()->unique())->pluck('name', 'id');
        $rolls = StudentEnrollment::query()->where('session_id', $exam->session_id)->where('class_id', $classId)->pluck('roll_no', 'student_id');
        $papers = $exam->papers()->where('class_id', $classId)->with('subject:id,name')->get()->sortBy('subject.name')->values();

        return $this->respondPage($request, 'tenant/exams/results', [
            'exam' => ['id' => $exam->id, 'name' => $exam->name, 'published' => $exam->isPublished(), 'published_at' => $exam->published_at?->toIso8601String()],
            'classes' => $classes,
            'classId' => $classId ?: null,
            'subjects' => $papers->map(fn ($p) => ['paper_id' => $p->id, 'name' => $p->subject?->name, 'total' => $p->total_marks]),
            'results' => $results->sortBy([fn ($a, $b) => ($a->position_class ?? 9999) <=> ($b->position_class ?? 9999), fn ($a, $b) => $b->percentage <=> $a->percentage])->values()->map(fn (ExamResult $r) => [
                'id' => $r->id, 'student_id' => $r->student_id, 'name' => $r->student?->name, 'admission_no' => $r->student?->admission_no, 'roll_no' => $rolls[$r->student_id] ?? null,
                'section' => $sections[$r->section_id] ?? null, 'obtained' => $r->obtained, 'total' => $r->total, 'percentage' => $r->percentage, 'grade' => $r->grade, 'result' => $r->result,
                'failed_subjects' => $r->failed_subjects, 'position_class' => $r->position_class, 'position_section' => $r->position_section,
                'marks' => collect($r->subjects)->mapWithKeys(fn ($s) => [$s['paper_id'] => $s['absent'] ? 'A' : ($s['entered'] ? $s['obtained'] : null)]),
                'failed' => collect($r->subjects)->filter(fn ($s) => $s['entered'] && ! $s['pass'])->pluck('paper_id')->values(),
                'attendance' => $r->attendance, 'remarks' => $r->remarks,
            ]),
            'summary' => [
                'students' => $results->count(), 'pass' => $results->where('result', 'pass')->count(), 'fail' => $results->where('result', 'fail')->count(), 'incomplete' => $results->where('result', 'incomplete')->count(),
                'average' => $results->count() ? round($results->avg('percentage'), 1) : null, 'highest' => $results->max('percentage'),
                'calculated_at' => $results->max('calculated_at')?->toIso8601String(),
            ],
            'can' => [
                'calculate' => $this->allowed($request, 'results.calculate'), 'publish' => $this->allowed($request, 'results.publish'),
                'print' => $this->allowed($request, 'report_cards.print'), 'remarks' => $this->allowed($request, 'results.calculate') || $this->isClassTeacher($request, $results->pluck('section_id')),
            ],
        ]);
    }

    public function calculate(Request $request, Exam $exam): RedirectResponse|JsonResponse
    {
        $cid = $request->integer('class_id') ?: null;
        abort_if($cid && ! SchoolClass::query()->whereKey($cid)->exists(), 404);
        $r = $this->exams->calculate($exam, $cid);

        return $this->respondDone($request, "Results calculated for {$r['students']} ".str('student')->plural($r['students']).($r['classes'] > 1 ? " in {$r['classes']} classes" : '').'.', ['students' => $r['students']]);
    }

    /** Class teacher / admin remarks shown on report cards. */
    public function remarks(Request $request, Exam $exam): RedirectResponse
    {
        $data = $request->validate(['remarks' => ['required', 'array', 'max:500'], 'remarks.*' => ['nullable', 'string', 'max:500']]);
        $results = ExamResult::query()->where('exam_id', $exam->id)->whereIn('id', array_keys($data['remarks']))->get();
        $mayAll = $this->allowed($request, 'results.calculate');
        $own = $mayAll ? collect() : Section::query()->where('class_teacher_id', $request->user()->employee?->id ?? 0)->pluck('id');
        $n = 0;
        foreach ($results as $r) {
            abort_unless($mayAll || $own->contains($r->section_id), 403);
            $v = filled($data['remarks'][$r->id] ?? null) ? trim($data['remarks'][$r->id]) : null;
            if ($v !== $r->remarks) {
                $r->forceFill(['remarks' => $v])->save();
                $n++;
            }
        }
        $this->toast($n ? "Remarks saved for {$n} ".str('student')->plural($n).'.' : 'No changes to save.');

        return back();
    }

    /** Report cards: one student (?student=), a class (?class=) or selected ids (?ids[]=). */
    public function reportCards(Request $request, Exam $exam): View|HttpResponse
    {
        $q = ExamResult::query()->where('exam_id', $exam->id)->with('student');
        if ($sid = $request->integer('student')) {
            $q->where('student_id', $sid);
        } elseif ($ids = array_filter(array_map('intval', (array) $request->query('ids', [])))) {
            $q->whereIn('id', $ids);
        } else {
            $q->where('class_id', $request->integer('class'));
        }
        $results = $q->get();
        abort_if($results->isEmpty(), 404);
        abort_unless(SchoolClass::query()->whereKey($results->first()->class_id)->exists(), 404);

        return $this->render($exam, $results, $request->boolean('pdf'));
    }

    /** Render report cards (used by staff and by the student/parent portal). */
    public function render(Exam $exam, Collection $results, bool $pdf): View|HttpResponse
    {
        $rolls = StudentEnrollment::query()->where('session_id', $exam->session_id)->whereIn('student_id', $results->pluck('student_id'))->get()->keyBy('student_id');
        $results = $results->sortBy(fn ($r) => sprintf('%s|%06d|%s', $rolls->get($r->student_id)?->section_id ?? 0, $rolls->get($r->student_id)?->roll_no ?? 999999, $r->student?->name))->values();
        $classes = SchoolClass::query()->withoutGlobalScope('branch')->whereIn('id', $results->pluck('class_id'))->pluck('name', 'id');
        $sections = Section::query()->whereIn('id', $results->pluck('section_id')->filter())->pluck('name', 'id');
        $inst = $this->tenant->require();
        $logo = null;
        if ($inst->logo_path && Storage::disk('local')->exists($inst->logo_path)) {
            $logo = $pdf ? 'data:'.(Storage::disk('local')->mimeType($inst->logo_path) ?: 'image/png').';base64,'.base64_encode(Storage::disk('local')->get($inst->logo_path)) : $inst->logoUrl();
        }
        $data = ['institution' => $inst, 'exam' => $exam->load('session'), 'results' => $results, 'classes' => $classes, 'sections' => $sections, 'rolls' => $rolls, 'logo' => $logo, 'phone' => PhoneNumber::display($inst->phone), 'pdf' => $pdf, 'grading' => $this->exams->grading(), 'classSizes' => ExamResult::query()->where('exam_id', $exam->id)->selectRaw('class_id, count(*) c')->groupBy('class_id')->pluck('c', 'class_id')];
        if (! $pdf) {
            return view('print.report-cards', $data);
        }
        $m = ExamController::mpdf('P');
        $m->SetTitle('Report cards · '.$exam->name);
        $m->WriteHTML(view('print.report-cards', $data)->render());
        $name = $results->count() === 1 ? 'report-card-'.$results->first()->student?->admission_no : 'report-cards-'.str($exam->name)->slug();

        return response($m->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9-]/', '', $name).'.pdf"']);
    }

    public function export(Request $request, Exam $exam): StreamedResponse
    {
        $cid = $request->integer('class');
        abort_unless(SchoolClass::query()->whereKey($cid)->exists(), 404);
        $papers = $exam->papers()->where('class_id', $cid)->with('subject:id,name')->get()->sortBy('subject.name')->values();
        $results = ExamResult::query()->where('exam_id', $exam->id)->where('class_id', $cid)->with('student:id,name,admission_no')->get()->sortBy(fn ($r) => $r->position_class ?? 9999)->values();
        $sections = Section::query()->whereIn('id', $results->pluck('section_id')->filter())->pluck('name', 'id');

        return response()->streamDownload(function () use ($papers, $results, $sections) {
            $w = new XlsxWriter;
            $w->openToFile('php://output');
            $w->addRow(Row::fromValues(array_merge(['Adm. no.', 'Name', 'Section'], $papers->map(fn ($p) => $p->subject?->name.' ('.(float) $p->total_marks.')')->all(), ['Obtained', 'Total', '%', 'Grade', 'Result', 'Class position', 'Section position'])));
            foreach ($results as $r) {
                $by = collect($r->subjects)->keyBy('paper_id');
                $w->addRow(Row::fromValues(array_merge(
                    [$r->student?->admission_no, $r->student?->name, $sections[$r->section_id] ?? ''],
                    $papers->map(fn ($p) => isset($by[$p->id]) ? ($by[$p->id]['absent'] ? 'A' : ($by[$p->id]['obtained'] ?? '')) : '')->all(),
                    [$r->obtained, $r->total, $r->percentage, $r->grade, ucfirst($r->result), $r->position_class ?? '', $r->position_section ?? '']
                )));
            }
            $w->close();
        }, 'result-'.str($exam->name)->slug().'.xlsx');
    }

    private function allowed(Request $request, string $p): bool
    {
        return $request->user()->is_owner || $request->user()->hasPermission($p);
    }

    private function isClassTeacher(Request $request, $sectionIds): bool
    {
        $emp = $request->user()->employee?->id;

        return $emp && Section::query()->whereIn('id', $sectionIds->filter()->unique())->where('class_teacher_id', $emp)->exists();
    }
}
