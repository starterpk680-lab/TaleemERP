<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ImportsQuestions;
use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\QuestionBank\BankChapter;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankSubject;
use App\Models\QuestionBank\BankTopic;
use App\Modules\QuestionBank\QuestionBank;
use App\Modules\QuestionBank\QuestionBankPage;
use App\Modules\QuestionBank\QuestionBankReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The shared question bank (every school can use it), school questions offered to it, and the subject/chapter lists. */
class QuestionBankController extends Controller
{
    use ImportsQuestions;

    private const CAN = ['create' => true, 'edit' => true, 'delete' => true, 'approve' => true, 'share' => false, 'manage' => true];

    public function __construct(private QuestionBank $bank, private QuestionBankPage $page) {}

    protected function importScope(): int
    {
        return 0;
    }

    protected function importPage(): string
    {
        return 'admin/question-bank/import';
    }

    public function reports(Request $request): Response
    {
        $d = $request->validate(['subject' => ['nullable', 'integer'], 'level' => ['nullable', 'integer', 'between:-2,12']]);
        $subject = isset($d['subject']) ? (int) $d['subject'] : null;
        $level = isset($d['level']) ? (int) $d['level'] : null;

        return Inertia::render('admin/question-bank/reports', [
            'report' => (new QuestionBankReport(null))->build($subject, $level),
            'filters' => ['subject' => $subject, 'level' => $level],
            'subjects' => BankSubject::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'levels' => collect(BankQuestion::LEVELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'types' => BankQuestion::TYPES,
            'difficulties' => BankQuestion::DIFFICULTIES,
        ]);
    }

    public function index(Request $request): Response
    {
        $requests = BankQuestion::query()->where('share_status', 'pending')->with(['subject:id,name', 'creator:id,name', 'chapter:id,title,number,institution_id', 'topic:id,title'])->oldest('id')->limit(50)->get();
        $schools = Institution::query()->whereIn('id', $requests->pluck('scope_key'))->pluck('name', 'id');

        return Inertia::render('admin/question-bank/index', [
            ...$this->page->props($request, 0, self::CAN),
            'tab' => in_array($request->query('tab'), ['requests', 'chapters'], true) ? $request->query('tab') : 'bank',
            'requests' => $requests->map(fn (BankQuestion $q) => [
                ...$this->page->row($q, 0, ['edit' => false, 'delete' => false]),
                // A school's own chapter is not in the shared list: the corrected copy starts without it.
                'chapter_id' => $q->chapter?->institution_id === null ? $q->chapter_id : null,
                'topic_id' => $q->chapter?->institution_id === null ? $q->topic_id : null,
                'school' => $schools[$q->scope_key] ?? null,
                'check' => $this->page->check($q->only(['subject_id', 'level', 'type', 'text', 'text_ur', 'options']), 0, null),
            ]),
            'requestCount' => BankQuestion::query()->where('share_status', 'pending')->count(),
        ]);
    }

    public function chapters(Request $request): JsonResponse
    {
        $data = $request->validate(['subject' => ['required', 'integer'], 'level' => ['required', 'integer', 'between:-2,12']]);

        return response()->json(['chapters' => $this->page->chapters($data['subject'], $data['level'], 0)]);
    }

    public function check(Request $request): JsonResponse
    {
        return response()->json($this->page->check($this->bank->validate($request, 0), 0, $request->integer('ignore') ?: null));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->bank->save($this->bank->validate($request, 0), 0, $request->user(), null, 'platform', 'approved');
        $this->toast('Question added to the shared bank.');

        return back();
    }

    public function update(Request $request, BankQuestion $question): RedirectResponse
    {
        abort_unless($question->scope_key === 0, 404);
        $this->bank->save($this->bank->validate($request, 0), 0, $request->user(), $question);
        $this->toast('Question saved.');

        return back();
    }

    public function destroy(BankQuestion $question): RedirectResponse
    {
        abort_unless($question->scope_key === 0, 404);
        $question->delete();
        $this->toast('Question deleted from the shared bank.');

        return back();
    }

    /**
     * A school's new question: add it (as it is, or corrected with the question fields sent along)
     * to the shared bank, or decline. The school's own copy never changes.
     */
    public function decide(Request $request, BankQuestion $question): RedirectResponse
    {
        abort_unless($question->scope_key !== 0 && $question->share_status === 'pending', 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'edited' => ['nullable', 'boolean']]);
        if ($data['decision'] === 'reject') {
            $question->forceFill(['share_status' => 'rejected'])->save();
            $this->toast('Declined. The school keeps the question in its own bank.');

            return back();
        }
        try {
            $this->bank->acceptIntoShared($question, $request->user(), $request->boolean('edited') ? $this->bank->validate($request, 0) : null);
        } catch (ValidationException $e) {
            // Already in the shared bank (asked the same way or differently): nothing new to add.
            $question->forceFill(['share_status' => 'rejected'])->save();
            throw $e;
        }
        $this->toast('Added to the shared bank. Every school can use it now.');

        return back();
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'name_ur' => ['nullable', 'string', 'max:80']]);
        $slug = str($data['name'])->slug();
        if (BankSubject::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => 'This subject is already in the list.']);
        }
        BankSubject::query()->create([...$data, 'slug' => $slug, 'sort_order' => (int) BankSubject::query()->max('sort_order') + 1]);
        $this->toast('Subject added.');

        return back();
    }

    public function storeChapter(Request $request): RedirectResponse
    {
        $data = $this->chapterData($request);
        BankChapter::query()->create([...$data, 'institution_id' => null]);
        $this->toast('Chapter added.');

        return back();
    }

    public function updateChapter(Request $request, BankChapter $chapter): RedirectResponse
    {
        abort_unless($chapter->institution_id === null, 404);
        $chapter->update($this->chapterData($request, $chapter->id));
        $this->toast('Chapter saved.');

        return back();
    }

    public function destroyChapter(BankChapter $chapter): RedirectResponse
    {
        abort_unless($chapter->institution_id === null, 404);
        $chapter->delete(); // questions keep their text; they just lose the chapter
        $this->toast('Chapter deleted.');

        return back();
    }

    public function storeTopic(Request $request): RedirectResponse
    {
        $data = $request->validate(['chapter_id' => ['required', 'integer', Rule::exists('qb_chapters', 'id')->whereNull('institution_id')], 'title' => ['required', 'string', 'max:160']]);
        BankTopic::query()->firstOrCreate(['chapter_id' => $data['chapter_id'], 'title' => trim($data['title'])]);
        $this->toast('Topic added.');

        return back();
    }

    public function destroyTopic(BankTopic $topic): RedirectResponse
    {
        abort_unless($topic->chapter?->institution_id === null, 404);
        $topic->delete();
        $this->toast('Topic deleted.');

        return back();
    }

    private function chapterData(Request $request, ?int $ignore = null): array
    {
        $data = $request->validate([
            'subject_id' => ['required', 'integer', Rule::exists('qb_subjects', 'id')], 'level' => ['required', 'integer', 'between:-2,12'],
            'number' => ['nullable', 'integer', 'min:0', 'max:99'], 'title' => ['required', 'string', 'max:160'], 'title_ur' => ['nullable', 'string', 'max:160'],
        ]);
        $dup = BankChapter::query()->whereNull('institution_id')->where('subject_id', $data['subject_id'])->where('level', $data['level'])
            ->whereRaw('lower(title) = ?', [mb_strtolower(trim($data['title']))])->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists();
        if ($dup) {
            throw ValidationException::withMessages(['title' => 'This chapter is already in the list.']);
        }

        return [...$data, 'title' => trim($data['title']), 'number' => $data['number'] ?? 0];
    }
}
