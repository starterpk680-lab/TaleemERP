<?php

namespace App\Http\Controllers\Tenant\Exams;

use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Subject;
use App\Models\Exams\Exam;
use App\Models\Exams\QuestionPaper;
use App\Models\QuestionBank\BankChapter;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankSubject;
use App\Models\QuestionBank\PaperTemplate;
use App\Modules\QuestionBank\PaperGenerator;
use App\Modules\QuestionBank\QuestionBank;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Paper generator wizard, plus the bank tools inside the paper editor (replace, add from bank, save to bank). */
class PaperGeneratorController extends Controller
{
    public function __construct(private TenantContext $tenant) {}

    private function gen(): PaperGenerator
    {
        return new PaperGenerator($this->tenant->id());
    }

    public function form(): Response
    {
        $bankSubjects = BankSubject::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'name_ur', 'slug']);

        return Inertia::render('tenant/question-papers/generate', [
            'classes' => SchoolClass::query()->ordered()->where('status', 'active')->get(['id', 'name', 'numeric_level'])
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'level' => BankQuestion::levelOf($c->name, $c->numeric_level)]),
            'subjects' => Subject::query()->orderBy('name')->get(['id', 'name'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'bank_subject_id' => self::bankSubjectFor($s->name, $bankSubjects)]),
            'bankSubjects' => $bankSubjects->map(fn ($b) => ['id' => $b->id, 'name' => $b->name]),
            'levels' => collect(BankQuestion::LEVELS)->map(fn ($l, $k) => ['id' => $k, 'name' => $l])->values(),
            'exams' => Exam::query()->latest('id')->limit(30)->get(['id', 'name']),
            'types' => BankQuestion::TYPES,
            'presets' => PaperGenerator::PRESETS,
            'templates' => PaperTemplate::query()->orderBy('name')->get(['id', 'name', 'settings']),
        ]);
    }

    /** Save the wizard's question settings as a reusable template (same name = replace). */
    public function storeTemplate(Request $request): JsonResponse
    {
        $types = array_keys(BankQuestion::TYPES);
        $d = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'settings' => ['required', 'array'],
            'settings.sections' => ['required', 'array', 'min:1', 'max:7'],
            'settings.sections.*.type' => ['required', 'distinct', Rule::in($types)],
            'settings.sections.*.count' => ['required', 'integer', 'min:0', 'max:50'],
            'settings.sections.*.marks' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.mix' => ['required', Rule::in(array_keys(PaperGenerator::MIXES))],
            'settings.avoid_days' => ['nullable', 'integer', Rule::in([0, 30, 60, 90, 180, 365])],
            'settings.source' => ['nullable', Rule::in(['all', 'shared', 'school'])],
            'settings.versions' => ['nullable', 'integer', 'between:1,3'],
            'settings.version_mode' => ['nullable', Rule::in(['shuffle', 'different'])],
            'settings.time_allowed' => ['nullable', 'string', 'max:40'],
        ]);
        $s = $d['settings'];
        $settings = ['sections' => array_values(array_map(fn ($x) => ['type' => $x['type'], 'count' => (int) $x['count'], 'marks' => isset($x['marks']) ? (float) $x['marks'] : null], $s['sections'])),
            'mix' => $s['mix'], 'avoid_days' => (int) ($s['avoid_days'] ?? 90), 'source' => $s['source'] ?? 'all', 'versions' => (int) ($s['versions'] ?? 1),
            'version_mode' => $s['version_mode'] ?? 'shuffle', 'time_allowed' => $s['time_allowed'] ?? ''];
        $t = PaperTemplate::query()->updateOrCreate(['name' => trim($d['name'])], ['settings' => $settings, 'created_by' => $request->user()->id]);

        return response()->json(['template' => $t->only(['id', 'name', 'settings']), 'message' => 'Template saved.']);
    }

    public function destroyTemplate(PaperTemplate $template): JsonResponse
    {
        $template->delete();

        return response()->json(['ok' => true]);
    }

    public function chapters(Request $request): JsonResponse
    {
        $d = $request->validate(['subject' => ['required', 'integer', 'exists:qb_subjects,id'], 'level' => ['required', 'integer', 'between:-2,12']]);

        return response()->json(['chapters' => $this->gen()->chapterCounts((int) $d['subject'], (int) $d['level'])]);
    }

    public function generate(Request $request): JsonResponse
    {
        $types = array_keys(BankQuestion::TYPES);
        $d = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'exam_title' => ['nullable', 'string', 'max:140'],
            'time_allowed' => ['nullable', 'string', 'max:40'],
            'class_id' => ['nullable', 'integer', TenantRules::exists('classes')],
            'subject_id' => ['nullable', 'integer', TenantRules::exists('subjects')],
            'exam_id' => ['nullable', 'integer', TenantRules::exists('exams')],
            'bank_subject_id' => ['required', 'integer', 'exists:qb_subjects,id'],
            'bank_level' => ['required', 'integer', 'between:-2,12'],
            'chapters' => ['present', 'array', 'max:200'],
            'chapters.*' => ['integer', 'min:0'],
            'sections' => ['required', 'array', 'min:1', 'max:7'],
            'sections.*.type' => ['required', 'distinct', Rule::in($types)],
            'sections.*.count' => ['required', 'integer', 'min:0', 'max:50'],
            'sections.*.marks' => ['nullable', 'numeric', 'min:0.25', 'max:100'],
            'mix' => ['required', Rule::in(array_keys(PaperGenerator::MIXES))],
            'avoid_days' => ['required', 'integer', Rule::in([0, 30, 60, 90, 180, 365])],
            'source' => ['required', Rule::in(['all', 'shared', 'school'])],
            'versions' => ['required', 'integer', 'between:1,3'],
            'version_mode' => ['required', Rule::in(['shuffle', 'different'])],
        ], ['sections.*.type.distinct' => 'Each question type can be added once.']);

        $total = collect($d['sections'])->sum('count');
        if ($total < 1) {
            throw ValidationException::withMessages(['sections' => 'Ask for at least one question.']);
        }
        if ($total > 80) {
            throw ValidationException::withMessages(['sections' => 'A paper can hold up to 80 questions. You asked for '.$total.'.']);
        }
        $chapters = array_values(array_unique(array_map('intval', $d['chapters'])));
        $real = array_filter($chapters);
        if ($real && BankChapter::query()->whereIn('id', $real)->where('subject_id', $d['bank_subject_id'])->where('level', $d['bank_level'])
            ->where(fn ($q) => $q->whereNull('institution_id')->orWhere('institution_id', $this->tenant->id()))->count() !== count($real)) {
            throw ValidationException::withMessages(['chapters' => 'Some chapters do not belong to this subject and class. Choose them again.']);
        }
        $d['chapters'] = $chapters;

        ['papers' => $papers, 'warnings' => $warnings] = DB::transaction(fn () => $this->gen()->generate($d, $request->user()->id));
        if (! $papers) {
            throw ValidationException::withMessages(['sections' => 'No questions were found in the bank for these chapters and types. Choose other chapters or add questions to your bank.']);
        }
        $slug = $this->tenant->require()->slug;

        return response()->json([
            'papers' => collect($papers)->map(fn (QuestionPaper $p) => [
                'id' => $p->id, 'title' => $p->title, 'version' => $p->version, 'total_marks' => $p->total_marks,
                'questions' => collect($p->content['sections'] ?? [])->sum(fn ($s) => count($s['questions'] ?? [])),
                'url' => route('tenant.question-papers.edit', ['institution' => $slug, 'paper' => $p->id]),
            ]),
            'warnings' => $warnings,
        ]);
    }

    /** Bank questions for the "Add from bank" / "Choose another" list in the editor. */
    public function questions(Request $request): JsonResponse
    {
        $d = $this->bankFilters($request);
        $recent = $this->gen()->recentIds(365);
        $last = DB::table('qb_question_usage')->where('institution_id', $this->tenant->id())->whereIn('question_id', array_keys($recent))->pluck('last_used_at', 'question_id');
        $q = $this->filtered($d)->with('chapter:id,number,title')->orderBy('chapter_id')->orderBy('id');
        $page = $q->paginate(12)->withQueryString();

        return response()->json([
            'data' => collect($page->items())->map(fn (BankQuestion $b) => $this->item($b, $last[$b->id] ?? null)),
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
        ]);
    }

    /** One other question like this one, for the quick "Replace" button. */
    public function swap(Request $request): JsonResponse
    {
        $d = $this->bankFilters($request);
        $like = ($d['like'] ?? null) ? BankQuestion::query()->visibleTo($this->tenant->id())->find($d['like']) : null;
        $pool = $this->filtered($d)->with('chapter:id,number,title')->inRandomOrder()->limit(400)->get();
        $pick = $this->gen()->pick($pool, 1, null, $this->gen()->recentIds(90), $like?->chapter_id, $like?->difficulty)[0] ?? null;
        if (! $pick) {
            return response()->json(['message' => 'No other question of this type is in the bank for this subject and class'.(($d['chapter'] ?? null) ? ' and chapter' : '').'. Choose one from the list or write your own.'], 404);
        }

        return response()->json(['question' => $this->item($pick, null)]);
    }

    /** Save a question the teacher wrote or changed in the paper into the school's bank. */
    public function saveToBank(Request $request, QuestionBank $bank): JsonResponse
    {
        $in = $request->validate([
            'subject_id' => ['required', 'integer'], 'level' => ['required', 'integer'], 'chapter_id' => ['nullable', 'integer'], 'difficulty' => ['required', 'string'],
            'question' => ['required', 'array'], 'question.type' => ['required', Rule::in(array_keys(PaperGenerator::BANK_TYPES))],
            'question.marks' => ['nullable', 'numeric'], 'question.text' => ['nullable', 'string', 'max:6000'], 'question.text_ur' => ['nullable', 'string', 'max:3000'],
            'question.options' => ['nullable', 'array', 'max:6'], 'question.answer_index' => ['nullable', 'integer'], 'question.answer' => ['nullable', 'string', 'max:3000'],
            'force' => ['nullable', 'boolean'],
        ], ['question.type.in' => 'Only MCQ, true/false, fill in the blank, short and long questions can be saved to the bank.']);
        $q = $in['question'];
        $scope = $this->tenant->id();
        $data = $bank->validateData([
            'subject_id' => $in['subject_id'], 'level' => $in['level'], 'chapter_id' => $in['chapter_id'] ?? null, 'type' => $q['type'], 'difficulty' => $in['difficulty'],
            'marks' => max(0.25, (float) ($q['marks'] ?? 1)), 'text' => $q['text'] ?? '', 'text_ur' => $q['text_ur'] ?? '', 'options' => $q['type'] === 'mcq' ? ($q['options'] ?? []) : null,
            'answer_index' => $q['type'] === 'true_false' ? ($q['answer_index'] ?? 0) : ($q['answer_index'] ?? null), 'answer' => $q['answer'] ?? null, 'force' => $in['force'] ?? false,
        ], $scope);
        $saved = $bank->save($data, $scope, $request->user(), null, 'paper', 'approved');

        return response()->json(['bank_id' => $saved->id, 'message' => 'Saved to your question bank.']);
    }

    private function bankFilters(Request $request): array
    {
        return $request->validate([
            'subject' => ['required', 'integer', 'exists:qb_subjects,id'], 'level' => ['required', 'integer', 'between:-2,12'],
            'type' => ['nullable', Rule::in(array_keys(PaperGenerator::BANK_TYPES))], 'chapter' => ['nullable', 'integer', 'min:0'],
            'difficulty' => ['nullable', Rule::in(array_keys(BankQuestion::DIFFICULTIES))], 'search' => ['nullable', 'string', 'max:100'],
            'exclude' => ['nullable', 'string', 'max:2000'], 'like' => ['nullable', 'integer'],
        ]);
    }

    private function filtered(array $d)
    {
        $types = ($d['type'] ?? null) ? PaperGenerator::BANK_TYPES[$d['type']] : array_keys(PaperGenerator::PAPER_TYPE);
        $exclude = array_filter(array_map('intval', explode(',', (string) ($d['exclude'] ?? ''))));

        return $this->gen()->pool((int) $d['subject'], (int) $d['level'], $types, isset($d['chapter']) ? [(int) $d['chapter']] : [])
            ->when($exclude, fn ($q) => $q->whereNotIn('id', $exclude))
            ->when($d['difficulty'] ?? null, fn ($q, $v) => $q->where('difficulty', $v))
            ->when(trim((string) ($d['search'] ?? '')) !== '', function ($q) use ($d) {
                $s = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($d['search'])).'%';
                $q->where(fn ($w) => $w->where('text', 'like', $s)->orWhere('text_ur', 'like', $s));
            });
    }

    private function item(BankQuestion $b, mixed $lastUsed): array
    {
        return [
            'question' => $this->gen()->toPaper($b), 'bank_id' => $b->id, 'type' => $b->type, 'difficulty' => $b->difficulty, 'marks' => $b->marks,
            'chapter_id' => $b->chapter_id, 'chapter' => $b->chapter ? trim(($b->chapter->number ? $b->chapter->number.'. ' : '').$b->chapter->title) : null,
            'shared' => $b->scope_key === 0, 'last_used' => $lastUsed ? (string) $lastUsed : null,
        ];
    }

    /** The bank subject matching a school subject's name ("Maths" → Mathematics, "Science" → General Science). */
    public static function bankSubjectFor(?string $name, $bankSubjects = null): ?int
    {
        if (! $name) {
            return null;
        }
        $bankSubjects ??= BankSubject::query()->get(['id', 'name', 'slug']);
        $n = Str::slug($name);
        $alias = ['maths' => 'mathematics', 'math' => 'mathematics', 'science' => 'general-science', 'gk' => 'general-knowledge', 'islamiat' => 'islamiyat', 'islamic-studies' => 'islamiyat', 'computer' => 'computer-science', 'pak-studies' => 'pakistan-studies', 'social-studies' => 'social-studies'];
        $n = $alias[$n] ?? $n;
        $hit = $bankSubjects->first(fn ($b) => ($b->slug ?? Str::slug($b->name)) === $n || Str::slug($b->name) === $n);

        return $hit?->id;
    }
}
