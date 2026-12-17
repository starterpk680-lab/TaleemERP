<?php

namespace App\Http\Controllers\Tenant\Exams;

use App\Core\Files\FileStorage;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Subject;
use App\Models\Exams\Exam;
use App\Models\Exams\QuestionPaper;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankSubject;
use App\Models\StoredFile;
use App\Modules\Exams\QuestionPaperContent;
use App\Modules\QuestionBank\PaperGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Question paper editor: draft, save, duplicate, print (Nastaliq in browser) and PDF (Naskh). */
class QuestionPaperController extends Controller
{
    public function __construct(private TenantContext $tenant) {}

    private function content(): QuestionPaperContent
    {
        return new QuestionPaperContent($this->tenant->id());
    }

    public function index(Request $request): Response
    {
        $q = QuestionPaper::query()->with(['schoolClass:id,name', 'subject:id,name', 'editor:id,name']);
        if ($cid = $request->integer('class')) {
            $q->where('class_id', $cid);
        }
        if ($sid = $request->integer('subject')) {
            $q->where('subject_id', $sid);
        }
        if ($s = trim((string) $request->query('search'))) {
            $q->where('title', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%');
        }

        return Inertia::render('tenant/question-papers/index', [
            'papers' => $q->latest('updated_at')->paginate(25)->withQueryString()->through(fn (QuestionPaper $p) => [
                'id' => $p->id, 'title' => $p->title, 'class' => $p->schoolClass?->name, 'subject' => $p->subject?->name, 'total_marks' => $p->total_marks, 'status' => $p->status,
                'questions' => collect($p->content['sections'] ?? [])->sum(fn ($s) => count($s['questions'] ?? [])), 'updated_at' => $p->updated_at?->toIso8601String(), 'editor' => $p->editor?->name,
            ]),
            'filters' => ['class' => $request->integer('class') ?: null, 'subject' => $request->integer('subject') ?: null, 'search' => $request->query('search')],
            ...$this->options(),
            'can' => $this->can($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->metaRules());
        $title = $data['title'];
        $paper = QuestionPaper::query()->create($data + [
            'header' => QuestionPaperContent::emptyHeader($data['exam_id'] ?? null ? (string) Exam::query()->find($data['exam_id'])?->name : $title),
            'content' => QuestionPaperContent::emptyContent(), 'total_marks' => 0, 'status' => 'draft',
            'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
        ]);

        return redirect()->route('tenant.question-papers.edit', ['institution' => $this->tenant->require()->slug, 'paper' => $paper->id]);
    }

    public function edit(Request $request, QuestionPaper $paper): Response
    {
        $paper->load(['schoolClass:id,name,numeric_level', 'subject:id,name', 'editor:id,name']);
        $inst = $this->tenant->require();

        return Inertia::render('tenant/question-papers/edit', [
            'paper' => $this->payload($paper),
            'institution' => ['name' => $inst->name, 'logo' => $inst->logoUrl(), 'address' => $inst->address],
            'types' => QuestionPaper::QUESTION_TYPES,
            'bankSubjects' => BankSubject::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'levels' => collect(BankQuestion::LEVELS)->map(fn ($l, $k) => ['id' => $k, 'name' => $l])->values(),
            ...$this->options(),
            'can' => $this->can($request),
        ]);
    }

    /** Autosave and explicit save (JSON). */
    public function update(Request $request, QuestionPaper $paper): JsonResponse
    {
        $data = $request->validate($this->metaRules() + [
            'header' => ['present', 'array'], 'content' => ['present', 'array'], 'content.sections' => ['present', 'array', 'max:20'],
            'status' => ['sometimes', Rule::in(['draft', 'final'])],
            'updated_at' => ['nullable', 'string'],
            'bank_subject_id' => ['nullable', 'integer', 'exists:qb_subjects,id'],
            'bank_level' => ['nullable', 'integer', 'between:-2,12'],
        ]);
        // Someone else saved since this editor loaded: don't silently overwrite.
        if (($data['updated_at'] ?? null) && $paper->updated_at && $paper->updated_at->toIso8601String() !== $data['updated_at'] && $paper->updated_by !== $request->user()->id) {
            return response()->json(['message' => ($paper->editor?->name ?? 'Someone').' saved this paper after you opened it. Reload to see their changes.'], 409);
        }
        $c = $this->content();
        ['content' => $content, 'total' => $total] = $c->content($data['content']);
        $before = PaperGenerator::bankIds($paper->content ?? []);
        if (array_key_exists('bank_subject_id', $data) || array_key_exists('bank_level', $data)) {
            $paper->fill(['bank_subject_id' => $data['bank_subject_id'] ?? $paper->bank_subject_id, 'bank_level' => $data['bank_level'] ?? $paper->bank_level]);
        }
        $paper->fill([
            'title' => $data['title'], 'class_id' => $data['class_id'] ?? null, 'subject_id' => $data['subject_id'] ?? null, 'exam_id' => $data['exam_id'] ?? null,
            'header' => $c->header($data['header']), 'content' => $content, 'total_marks' => $total, 'status' => $data['status'] ?? $paper->status, 'updated_by' => $request->user()->id,
        ])->save();
        // Questions newly taken from the bank count as used by this school.
        (new PaperGenerator($this->tenant->id()))->recordUsage(array_diff(PaperGenerator::bankIds($content), $before));

        return response()->json(['saved' => true, 'paper' => $this->payload($paper->fresh(['schoolClass:id,name,numeric_level', 'subject:id,name', 'editor:id,name']))]);
    }

    public function duplicate(Request $request, QuestionPaper $paper): RedirectResponse
    {
        $copy = $paper->replicate(['created_at', 'updated_at', 'deleted_at']);
        $copy->fill(['title' => mb_substr('Copy of '.$paper->title, 0, 150), 'status' => 'draft', 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
        $copy->forceFill(['branch_id' => $paper->branch_id])->save();
        $this->toast('Copy created. You are now editing the copy.');

        return redirect()->route('tenant.question-papers.edit', ['institution' => $this->tenant->require()->slug, 'paper' => $copy->id]);
    }

    public function destroy(QuestionPaper $paper): RedirectResponse
    {
        $paper->delete();
        $this->toast('Question paper deleted.');

        return redirect()->route('tenant.question-papers.index', ['institution' => $this->tenant->require()->slug]);
    }

    public function uploadImage(Request $request, FileStorage $files, PlanLimits $limits): JsonResponse
    {
        $request->validate(['image' => ['required', 'file', 'max:2048']]);
        $limits->assertCanStore($this->tenant->require(), $request->file('image')->getSize(), 'image');
        $f = $files->store($request->file('image'), 'image', 'image');

        return response()->json(['uuid' => $f->uuid, 'url' => route('files.show', ['uuid' => $f->uuid])]);
    }

    /** Browser print (Nastaliq via web font) or ?pdf=1 (server PDF, Naskh). Optional ?answers=1 is not offered: papers hold no answer key yet. */
    public function print(Request $request, QuestionPaper $paper): View|HttpResponse
    {
        $paper->load(['schoolClass:id,name', 'subject:id,name']);
        $inst = $this->tenant->require();
        $pdf = $request->boolean('pdf');
        $c = $this->content();
        $img = fn (?string $uuid) => $uuid ? ($pdf ? $c->dataUri($uuid) : route('files.show', ['uuid' => $uuid])) : null;
        $logo = null;
        if (($paper->header['show_logo'] ?? true) && $inst->logo_path && Storage::disk('local')->exists($inst->logo_path)) {
            $logo = $pdf ? 'data:'.(Storage::disk('local')->mimeType($inst->logo_path) ?: 'image/png').';base64,'.base64_encode(Storage::disk('local')->get($inst->logo_path)) : $inst->logoUrl();
        }
        $data = ['institution' => $inst, 'paper' => $paper, 'h' => $paper->header, 'sections' => $paper->content['sections'] ?? [], 'img' => $img, 'logo' => $logo, 'pdf' => $pdf];
        if (! $pdf) {
            return view('print.question-paper', $data);
        }
        $m = ExamController::mpdf('P', ['margin_top' => 12, 'margin_bottom' => 12, 'margin_left' => 14, 'margin_right' => 14]);
        $m->autoScriptToLang = true;
        $m->autoLangToFont = true;
        $m->SetTitle($paper->title);
        $m->WriteHTML(view('print.question-paper', $data)->render());

        return response($m->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.(preg_replace('/[^A-Za-z0-9-]/', '', str($paper->title)->slug()) ?: 'question-paper').'.pdf"']);
    }

    /** Answer key and marking scheme for teachers: the answer and marks for every question. */
    public function answerKey(Request $request, QuestionPaper $paper): View|HttpResponse
    {
        $paper->load(['schoolClass:id,name', 'subject:id,name']);
        $pdf = $request->boolean('pdf');
        $data = ['institution' => $this->tenant->require(), 'paper' => $paper, 'h' => $paper->header, 'sections' => $paper->content['sections'] ?? [], 'pdf' => $pdf];
        if (! $pdf) {
            return view('print.answer-key', $data);
        }
        $m = ExamController::mpdf('P', ['margin_top' => 12, 'margin_bottom' => 12, 'margin_left' => 14, 'margin_right' => 14]);
        $m->autoScriptToLang = true;
        $m->autoLangToFont = true;
        $m->SetTitle('Answer key — '.$paper->title);
        $m->WriteHTML(view('print.answer-key', $data)->render());

        return response($m->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="answer-key-'.(preg_replace('/[^A-Za-z0-9-]/', '', str($paper->title)->slug()) ?: 'paper').'.pdf"']);
    }

    private function payload(QuestionPaper $p): array
    {
        $uuids = collect($p->content['sections'] ?? [])->flatMap(fn ($s) => collect($s['questions'] ?? [])->pluck('image'))->filter()->unique();

        return [
            'id' => $p->id, 'title' => $p->title, 'class_id' => $p->class_id, 'subject_id' => $p->subject_id, 'exam_id' => $p->exam_id,
            'class' => $p->schoolClass?->name, 'subject' => $p->subject?->name,
            'header' => $p->header + QuestionPaperContent::emptyHeader(), 'content' => $p->content, 'total_marks' => $p->total_marks, 'status' => $p->status,
            'updated_at' => $p->updated_at?->toIso8601String(), 'editor' => $p->editor?->name, 'version' => $p->version,
            // Where "Replace" and "Add from bank" look: set by the generator, else guessed from the class and subject.
            'bank' => [
                'subject_id' => $p->bank_subject_id ?? PaperGeneratorController::bankSubjectFor($p->subject?->name),
                'level' => $p->bank_level ?? ($p->schoolClass ? BankQuestion::levelOf($p->schoolClass->name, $p->schoolClass->numeric_level ?? null) : null),
            ],
            'images' => StoredFile::query()->whereIn('uuid', $uuids)->where('institution_id', $this->tenant->id())->pluck('uuid')->mapWithKeys(fn ($u) => [$u => route('files.show', ['uuid' => $u])]),
        ];
    }

    private function metaRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'class_id' => ['nullable', 'integer', TenantRules::exists('classes')],
            'subject_id' => ['nullable', 'integer', TenantRules::exists('subjects')],
            'exam_id' => ['nullable', 'integer', TenantRules::exists('exams')],
        ];
    }

    private function options(): array
    {
        return [
            'classes' => SchoolClass::query()->ordered()->where('status', 'active')->get(['id', 'name']),
            'subjects' => Subject::query()->orderBy('name')->get(['id', 'name']),
            'exams' => Exam::query()->latest('id')->limit(30)->get(['id', 'name']),
        ];
    }

    private function can(Request $request): array
    {
        $u = $request->user();
        $c = fn ($p) => $u->is_owner || $u->hasPermission($p);

        return ['create' => $c('question_papers.create'), 'edit' => $c('question_papers.edit'), 'delete' => $c('question_papers.delete'), 'save_to_bank' => $c('question_bank.create')];
    }
}
