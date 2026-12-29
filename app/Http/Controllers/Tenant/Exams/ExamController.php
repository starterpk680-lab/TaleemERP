<?php

namespace App\Http\Controllers\Tenant\Exams;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Subject;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamMark;
use App\Models\Exams\ExamPaper;
use App\Modules\Communication\ResultMessages;
use App\Modules\Exams\ExamService;
use App\Modules\Exams\ReExam;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Response;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Exams, their papers (the date sheet) and publishing results. */
class ExamController extends Controller
{
    public function __construct(private TenantContext $tenant, private ExamService $exams, private ReExam $reexam) {}

    public function index(Request $request): Response|JsonResponse
    {
        $sessions = AcademicSession::query()->ordered()->get(['id', 'name', 'is_current']);
        $sessionId = (int) ($request->query('session') ?: $sessions->firstWhere('is_current', true)?->id ?: $sessions->first()?->id);
        $exams = Exam::query()->inSession($sessionId)->withCount(['papers', 'results'])->orderByDesc('start_date')->orderByDesc('id')->get();
        $entered = ExamMark::query()->whereIn('paper_id', ExamPaper::query()->whereIn('exam_id', $exams->pluck('id'))->select('id'))
            ->where(fn ($q) => $q->whereNotNull('marks')->orWhere('is_absent', true))
            ->join('exam_papers', 'exam_papers.id', '=', 'exam_marks.paper_id')->selectRaw('exam_papers.exam_id, count(*) c')->groupBy('exam_papers.exam_id')->pluck('c', 'exam_id');

        return $this->respondPage($request, 'tenant/exams/index', [
            'sessions' => $sessions,
            'sessionId' => $sessionId ?: null,
            'exams' => $exams->map(fn (Exam $e) => $this->examRow($e) + ['papers' => $e->papers_count, 'results' => $e->results_count, 'marks_entered' => (int) ($entered[$e->id] ?? 0)]),
            'types' => Exam::TYPES,
            'can' => $this->can($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $exam = Exam::query()->create($data + ['created_by' => $request->user()->id]);
        $this->toast('Exam created. Now add the papers for each class.');

        return redirect()->route('tenant.exams.show', ['institution' => $this->tenant->require()->slug, 'exam' => $exam->id]);
    }

    public function update(Request $request, Exam $exam): RedirectResponse
    {
        $data = $this->validated($request, $exam);
        if ($exam->type === 'final' && $data['type'] !== 'final' && $this->reexam->of($exam)) {
            throw ValidationException::withMessages(['type' => 'This exam has a re-exam, so it stays the final exam. Delete the re-exam first.']);
        }
        $exam->update($data);
        $this->toast('Exam updated.');

        return back();
    }

    public function destroy(Exam $exam): RedirectResponse
    {
        if ($exam->isPublished()) {
            return back()->withErrors(['exam' => 'Unpublish the results before deleting this exam.']);
        }
        if ($this->reexam->of($exam)) {
            return back()->withErrors(['exam' => 'This exam has a re-exam. Delete the re-exam first.']);
        }
        $exam->delete();
        $this->toast('Exam deleted.');

        return redirect()->route('tenant.exams.index', ['institution' => $this->tenant->require()->slug]);
    }

    public function show(Request $request, Exam $exam): Response|JsonResponse
    {
        $exam->load('session:id,name');
        $papers = $exam->papers()->with(['subject:id,name,code,is_optional', 'schoolClass:id,name'])->withCount(['marks as entered_count' => fn ($q) => $q->where(fn ($x) => $x->whereNotNull('marks')->orWhere('is_absent', true))])->get();
        $classes = SchoolClass::query()->ordered()->where('status', 'active')->get(['id', 'name']);
        $enterable = $this->exams->enterablePaperIds($request->user(), $exam);
        $rosters = $papers->pluck('class_id')->unique()->mapWithKeys(fn ($cid) => [$cid => $this->exams->roster($exam, $cid)]);
        $again = $exam->isReexam() ? $this->reexam->failed((int) $exam->reexam_of, (int) $exam->reexam_max) : null;
        $sitting = fn (ExamPaper $p) => $again ? $rosters[$p->class_id]->filter(fn ($e) => in_array($p->subject_id, $again[$e->student_id] ?? [], true))->count() : $rosters[$p->class_id]->count();

        return $this->respondPage($request, 'tenant/exams/show', [
            'exam' => $this->examRow($exam) + ['session' => $exam->session?->name],
            'classes' => $classes,
            'subjects' => Subject::query()->orderBy('name')->get(['id', 'name', 'code']),
            'papers' => $papers->sortBy([fn ($a, $b) => $classes->search(fn ($c) => $c->id === $a->class_id) <=> $classes->search(fn ($c) => $c->id === $b->class_id), fn ($a, $b) => [$a->date?->toDateString() ?? '9', $a->start_time] <=> [$b->date?->toDateString() ?? '9', $b->start_time]])->values()->map(fn (ExamPaper $p) => [
                'id' => $p->id, 'class_id' => $p->class_id, 'class' => $p->schoolClass?->name, 'subject_id' => $p->subject_id, 'subject' => $p->subject?->name, 'optional' => (bool) $p->subject?->is_optional,
                'date' => $p->date?->toDateString(), 'start_time' => $p->start_time ? substr($p->start_time, 0, 5) : null, 'end_time' => $p->end_time ? substr($p->end_time, 0, 5) : null,
                'total_marks' => $p->total_marks, 'pass_marks' => $p->pass_marks, 'room' => $p->room,
                'entered' => $p->entered_count, 'students' => $sitting($p),
                'can_enter' => $enterable === null || $enterable->contains($p->id),
            ]),
            'reexam' => $this->reexamInfo($request, $exam, $rosters, $again, $papers),
            'passPercentage' => $this->exams->grading()['pass_percentage'],
            'resultSms' => $request->user()->hasPermission('results.publish') ? app(ResultMessages::class)->status($exam) : null,
            'types' => Exam::TYPES,
            'can' => $this->can($request),
        ]);
    }

    /**
     * On a final exam: whether a re-exam can be held, for how many, or the one that was made.
     * On a re-exam: the exam it belongs to and who sits what.
     */
    private function reexamInfo(Request $request, Exam $exam, Collection $rosters, ?Collection $again, Collection $papers): ?array
    {
        if ($again !== null) {
            $names = $papers->pluck('subject.name', 'subject_id');

            return ['of' => $exam->first?->only(['id', 'name']), 'max' => (int) $exam->reexam_max,
                'students' => $rosters->flatten(1)->map(fn ($e) => ['id' => $e->student_id, 'name' => $e->student->name, 'admission_no' => $e->student->admission_no, 'roll_no' => $e->roll_no,
                    'class_id' => $e->class_id, 'section' => $e->section?->name, 'subjects' => collect($again[$e->student_id] ?? [])->map(fn ($id) => $names[$id] ?? null)->filter()->values()])->values()];
        }
        if ($exam->type !== 'final') {
            return null;
        }
        $made = $this->reexam->of($exam);
        $max = $this->reexam->max();

        return ['made' => $made ? ['id' => $made->id, 'name' => $made->name, 'published' => $made->isPublished()] : null, 'max' => $max,
            'calculated' => $exam->results()->exists(), 'students' => $made || ! $max ? 0 : $this->reexam->failed($exam->id, $max)->count(),
            'can' => $request->user()->is_owner || $request->user()->hasPermission('exams.create'),
            'settings' => $request->user()->is_owner || $request->user()->hasPermission('settings.edit')];
    }

    public function storeReexam(Request $request, Exam $exam): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);
        $re = $this->reexam->create($exam, $data, $request->user());
        $this->toast('Re-exam created with the failed subjects of each class. Now set the dates.');

        return redirect()->route('tenant.exams.show', ['institution' => $this->tenant->require()->slug, 'exam' => $re->id]);
    }

    /** The papers of a re-exam are the failed subjects; they come and go with the results of the final exam. */
    private function notOnReexam(Exam $exam): void
    {
        if ($exam->isReexam()) {
            throw ValidationException::withMessages(['paper' => 'The papers of a re-exam are the subjects students failed in the final exam. They are added by themselves.']);
        }
    }

    /** Add papers: every subject of the chosen classes (from Class subjects), skipping ones already added. */
    public function addClasses(Request $request, Exam $exam): RedirectResponse
    {
        $this->notOnReexam($exam);
        $data = $request->validate(['class_ids' => ['required', 'array', 'min:1'], 'class_ids.*' => ['integer', TenantRules::exists('classes')]]);
        $added = 0;
        $empty = [];
        foreach ($data['class_ids'] as $cid) {
            $class = SchoolClass::query()->find($cid);
            abort_unless($class, 404);
            $subjects = $this->exams->classSubjects($exam, $class->id);
            if ($subjects->isEmpty()) {
                $empty[] = $class->name;
            }
            foreach ($subjects as $s) {
                $p = ExamPaper::query()->firstOrCreate(['exam_id' => $exam->id, 'class_id' => $class->id, 'subject_id' => $s['subject_id']], ['total_marks' => $s['total'], 'date' => $exam->start_date]);
                $added += $p->wasRecentlyCreated ? 1 : 0;
            }
        }
        $this->toast($added ? "{$added} ".str('paper')->plural($added).' added.'.($empty ? ' No subjects set for: '.implode(', ', $empty).' (Academics → Class subjects).' : '') : ($empty ? 'No subjects are set for '.implode(', ', $empty).'. Add them in Academics → Class subjects, or add a paper by hand.' : 'Those classes are already on the date sheet.'), $added ? 'success' : 'warning');

        return back();
    }

    public function storePaper(Request $request, Exam $exam): RedirectResponse
    {
        $this->notOnReexam($exam);
        $data = $this->paperData($request, $exam);
        ExamPaper::query()->create($data + ['exam_id' => $exam->id]);
        $this->toast('Paper added.');

        return back();
    }

    public function updatePaper(Request $request, Exam $exam, ExamPaper $paper): RedirectResponse
    {
        abort_unless($paper->exam_id === $exam->id, 404);
        $data = $this->paperData($request, $exam, $paper);
        $max = (float) $paper->marks()->max('marks');
        if ($data['total_marks'] < $max) {
            return back()->withErrors(['total_marks' => 'A student already has '.rtrim(rtrim(number_format($max, 2, '.', ''), '0'), '.').' marks in this paper. Total marks cannot be lower than that.']);
        }
        if ($exam->isPublished() && ((float) $data['total_marks'] !== $paper->total_marks || ($data['pass_marks'] ?? null) != $paper->pass_marks)) {
            return back()->withErrors(['total_marks' => 'Results are published. Unpublish them before changing marks.']);
        }
        $paper->update($data);
        $this->toast('Paper updated.');

        return back();
    }

    public function destroyPaper(Exam $exam, ExamPaper $paper): RedirectResponse
    {
        abort_unless($paper->exam_id === $exam->id, 404);
        if ($exam->isPublished()) {
            return back()->withErrors(['paper' => 'Results are published. Unpublish them before removing papers.']);
        }
        $this->notOnReexam($exam);
        $n = $paper->marks()->count();
        $paper->delete();
        $this->toast('Paper removed'.($n ? " with {$n} marks." : '.'));

        return back();
    }

    /** Publishes results (website or app: POST /api/v1/admin/exams/{exam}/publish). */
    public function publish(Request $request, Exam $exam): RedirectResponse|JsonResponse
    {
        $this->exams->publish($exam, $request->user());

        $exam->refresh();
        $msg = 'Results published. Marks are now locked, and report cards show as final.';
        if ($exam->results_sms_at) {
            $mins = (int) round(now()->diffInMinutes($exam->results_sms_at, true));
            $msg .= $mins < 1 ? ' Parents are being sent each child\'s result by SMS.' : " Parents get each child's result by SMS in {$mins} minutes; unpublish before then to stop it.";
        }

        return $this->respondDone($request, $msg, ['published_at' => $exam->published_at?->toIso8601String(), 'results_sms_at' => $exam->results_sms_at?->toIso8601String()]);
    }

    /** Result SMS to parents: send now, don't send, or send everyone again (after a correction). */
    public function resultSms(Request $request, Exam $exam, ResultMessages $sms): RedirectResponse|JsonResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(['now', 'cancel', 'again'])]])['action'];
        if ($action === 'cancel') {
            $sms->cancel($exam);

            return $this->respondDone($request, 'Result SMS will not be sent. You can still send it from here later.');
        }
        if (! $exam->published_at) {
            throw ValidationException::withMessages(['exam' => 'Publish the results first.']);
        }
        if (! $sms->enabled()) {
            throw ValidationException::withMessages(['exam' => 'Result SMS is off. Switch on SMS and result SMS in Settings → Notifications, and set up an SMS gateway in Communication.']);
        }
        $n = $sms->send($exam, $request->user(), $action === 'again');

        return $this->respondDone($request, $n === 0 ? 'Every parent with a mobile number has already been sent this result.' : "Result SMS queued for {$n} ".str('parent')->plural($n).'.');
    }

    public function unpublish(Request $request, Exam $exam): RedirectResponse|JsonResponse
    {
        $this->exams->unpublish($exam);

        return $this->respondDone($request, 'Results unpublished. Marks can be edited again.');
    }

    /** Printable date sheet: all classes or one (?class=). */
    public function dateSheet(Request $request, Exam $exam): View|HttpResponse
    {
        $q = $exam->papers()->with(['subject:id,name', 'schoolClass:id,name']);
        if ($cid = (int) $request->query('class')) {
            $q->where('class_id', $cid);
        }
        $papers = $q->get();
        abort_if($papers->isEmpty(), 404);
        $order = SchoolClass::query()->ordered()->pluck('id')->flip();
        $byClass = $papers->groupBy('class_id')->sortBy(fn ($g, $cid) => $order[$cid] ?? 9999)
            ->map(fn ($g) => $g->sortBy(fn ($p) => ($p->date?->toDateString() ?? '9999').($p->start_time ?? ''))->values());
        $inst = $this->tenant->require();
        $data = ['institution' => $inst, 'exam' => $exam->load('session'), 'byClass' => $byClass, 'phone' => PhoneNumber::display($inst->phone), 'pdf' => $request->boolean('pdf')];
        if (! $data['pdf']) {
            return view('print.date-sheet', $data);
        }

        return $this->pdf(view('print.date-sheet', $data)->render(), 'date-sheet-'.str($exam->name)->slug(), 'P');
    }

    public static function mpdf(string $orientation = 'P', array $extra = []): Mpdf
    {
        $dir = storage_path('app/mpdf');
        is_dir($dir) || mkdir($dir, 0775, true);

        return new Mpdf($extra + ['tempDir' => $dir, 'format' => 'A4-'.$orientation, 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 10, 'default_font' => 'dejavusans']);
    }

    private function pdf(string $html, string $name, string $orientation): HttpResponse
    {
        $m = self::mpdf($orientation);
        $m->WriteHTML($html);

        return response($m->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9-]/', '', $name).'.pdf"']);
    }

    private function validated(Request $request, ?Exam $exam = null): array
    {
        return $request->validate([
            'session_id' => [$exam ? 'sometimes' : 'required', 'integer', TenantRules::exists('academic_sessions')],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in($exam?->isReexam() ? [Exam::REEXAM] : array_keys(Exam::TYPES))],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'instructions' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function paperData(Request $request, Exam $exam, ?ExamPaper $paper = null): array
    {
        $data = $request->validate([
            'class_id' => [$paper ? 'prohibited' : 'required', 'integer', TenantRules::exists('classes')],
            'subject_id' => [$paper ? 'prohibited' : 'required', 'integer', TenantRules::exists('subjects')],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            'total_marks' => ['required', 'numeric', 'min:1', 'max:1000'],
            'pass_marks' => ['nullable', 'numeric', 'min:0', 'lte:total_marks'],
            'room' => ['nullable', 'string', 'max:40'],
        ]);
        if (! $paper) {
            abort_unless(SchoolClass::query()->whereKey($data['class_id'])->exists(), 422, 'Class is not in this branch.');
            if (ExamPaper::query()->where('exam_id', $exam->id)->where('class_id', $data['class_id'])->where('subject_id', $data['subject_id'])->exists()) {
                throw ValidationException::withMessages(['subject_id' => 'This subject is already on the date sheet for that class.']);
            }
        }

        return $data;
    }

    private function examRow(Exam $e): array
    {
        return ['id' => $e->id, 'name' => $e->name, 'type' => $e->type, 'type_label' => $e->typeLabel(), 'session_id' => $e->session_id,
            'start_date' => $e->start_date?->toDateString(), 'end_date' => $e->end_date?->toDateString(), 'instructions' => $e->instructions,
            'published_at' => $e->published_at?->toIso8601String()];
    }

    private function can(Request $request): array
    {
        $u = $request->user();
        $c = fn ($p) => $u->is_owner || $u->hasPermission($p);

        return ['create' => $c('exams.create'), 'edit' => $c('exams.edit'), 'delete' => $c('exams.delete'), 'calculate' => $c('results.calculate'), 'publish' => $c('results.publish'), 'correct' => $c('results.correct'), 'print' => $c('report_cards.print'), 'enter_all' => $c('marks.enter_all'), 'enter' => $c('marks.enter') || $c('marks.enter_all')];
    }
}
