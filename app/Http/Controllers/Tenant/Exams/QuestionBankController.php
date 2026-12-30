<?php

namespace App\Http\Controllers\Tenant\Exams;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Concerns\ImportsQuestions;
use App\Http\Controllers\Controller;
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

/**
 * A school's question bank: the shared bank (read only) plus the school's own questions.
 * A new school question can be used at once, and is quietly offered to the shared bank:
 * the platform reviews it there (the school is not shown any review status).
 */
class QuestionBankController extends Controller
{
    use ImportsQuestions;

    public function __construct(private TenantContext $tenant, private QuestionBank $bank, private QuestionBankPage $page) {}

    private function scope(): int
    {
        return (int) $this->tenant->id();
    }

    protected function importScope(): int
    {
        return $this->scope();
    }

    protected function importPage(): string
    {
        return 'tenant/question-bank/import';
    }

    private function can(Request $request): array
    {
        $u = $request->user();
        $c = fn ($p) => $u->is_owner || $u->hasPermission($p);

        return ['create' => $c('question_bank.create'), 'edit' => $c('question_bank.edit'), 'delete' => $c('question_bank.delete'), 'approve' => false, 'share' => false, 'manage' => false];
    }

    public function reports(Request $request): Response
    {
        $d = $request->validate(['subject' => ['nullable', 'integer'], 'level' => ['nullable', 'integer', 'between:-2,12']]);
        $subject = isset($d['subject']) ? (int) $d['subject'] : null;
        $level = isset($d['level']) ? (int) $d['level'] : null;

        return Inertia::render('tenant/question-bank/reports', [
            'report' => (new QuestionBankReport($this->scope()))->build($subject, $level),
            'filters' => ['subject' => $subject, 'level' => $level],
            'subjects' => BankSubject::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'levels' => collect(BankQuestion::LEVELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'types' => BankQuestion::TYPES,
            'difficulties' => BankQuestion::DIFFICULTIES,
        ]);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('tenant/question-bank/index', $this->page->props($request, $this->scope(), $this->can($request)));
    }

    public function chapters(Request $request): JsonResponse
    {
        $data = $request->validate(['subject' => ['required', 'integer'], 'level' => ['required', 'integer', 'between:-2,12']]);

        return response()->json(['chapters' => $this->page->chapters($data['subject'], $data['level'], $this->scope())]);
    }

    /** The duplicate check while typing (nothing is saved). */
    public function check(Request $request): JsonResponse
    {
        $data = $this->bank->validate($request, $this->scope());

        return response()->json($this->page->check($data, $this->scope(), $request->integer('ignore') ?: null));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->bank->validate($request, $this->scope());
        $this->bank->save($data, $this->scope(), $request->user(), null, 'manual', 'approved');
        $this->toast('Question added to your bank.');

        return back();
    }

    public function update(Request $request, BankQuestion $question): RedirectResponse
    {
        $this->own($question);
        // Anyone with edit permission, or the teacher who wrote it.
        abort_unless($this->can($request)['edit'] || $question->created_by === $request->user()->id, 403);
        $data = $this->bank->validate($request, $this->scope());
        $this->bank->save($data, $this->scope(), $request->user(), $question);
        $this->toast('Question saved.');

        return back();
    }

    public function destroy(BankQuestion $question): RedirectResponse
    {
        $this->own($question);
        $question->delete();
        $this->toast('Question deleted.');

        return back();
    }

    public function approve(Request $request, BankQuestion $question): RedirectResponse
    {
        $this->own($question);
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]]);
        $question->forceFill(['status' => $data['decision'] === 'approve' ? 'approved' : 'rejected', 'approved_by' => $request->user()->id])->save();
        $this->toast($data['decision'] === 'approve' ? 'Question approved.' : 'Question rejected.');

        return back();
    }

    /** Offer a school question to the shared bank (the platform reviews it first). */
    public function share(BankQuestion $question): RedirectResponse
    {
        $this->own($question);
        if ($question->status !== 'approved') {
            throw ValidationException::withMessages(['question' => 'Approve the question in your bank first.']);
        }
        if (in_array($question->share_status, ['pending', 'approved'], true)) {
            throw ValidationException::withMessages(['question' => $question->share_status === 'approved' ? 'This question is already in the shared bank.' : 'This question is already waiting for review.']);
        }
        $question->forceFill(['share_status' => 'pending'])->save();
        $this->toast('Sent for the shared bank. It appears there once reviewed.');

        return back();
    }

    public function storeChapter(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject_id' => ['required', 'integer', Rule::exists('qb_subjects', 'id')], 'level' => ['required', 'integer', 'between:-2,12'],
            'number' => ['nullable', 'integer', 'min:0', 'max:99'], 'title' => ['required', 'string', 'max:160'],
        ]);
        $exists = BankChapter::query()->where('subject_id', $data['subject_id'])->where('level', $data['level'])
            ->where(fn ($q) => $q->whereNull('institution_id')->orWhere('institution_id', $this->scope()))->whereRaw('lower(title) = ?', [mb_strtolower(trim($data['title']))])->exists();
        if ($exists) {
            throw ValidationException::withMessages(['title' => 'This chapter is already in the list.']);
        }
        BankChapter::query()->create([...$data, 'title' => trim($data['title']), 'number' => $data['number'] ?? 0, 'institution_id' => $this->scope()]);
        $this->toast('Chapter added.');

        return back();
    }

    public function storeTopic(Request $request): RedirectResponse
    {
        $data = $request->validate(['chapter_id' => ['required', 'integer'], 'title' => ['required', 'string', 'max:160']]);
        $chapter = BankChapter::query()->whereKey($data['chapter_id'])->where(fn ($q) => $q->whereNull('institution_id')->orWhere('institution_id', $this->scope()))->firstOrFail();
        BankTopic::query()->firstOrCreate(['chapter_id' => $chapter->id, 'title' => trim($data['title'])]);
        $this->toast('Topic added.');

        return back();
    }

    /** Only this school's own questions can be changed here (the shared bank is read only). */
    private function own(BankQuestion $q): void
    {
        abort_unless($q->scope_key === $this->scope(), 404);
    }
}
