<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Academics\SchoolClass;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankSubject;
use App\Modules\QuestionBank\QuestionImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bulk import for a question bank (school or shared): template, read + review (nothing saved), then save the ticked rows.
 * The using controller says which bank: importScope() = institution id, or 0 for the shared bank.
 */
trait ImportsQuestions
{
    abstract protected function importScope(): int;

    abstract protected function importPage(): string;

    public function importForm(Request $request): Response
    {
        $scope = $this->importScope();

        return Inertia::render($this->importPage(), [
            'subjects' => BankSubject::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'levels' => collect(BankQuestion::LEVELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'classLevels' => $scope === 0 ? [] : SchoolClass::query()->ordered()->where('status', 'active')->get(['name', 'numeric_level'])
                ->map(fn ($c) => ['name' => $c->name, 'level' => BankQuestion::levelOf($c->name, $c->numeric_level)])->filter(fn ($c) => $c['level'] !== null)->values(),
            'types' => BankQuestion::TYPES,
            'difficulties' => BankQuestion::DIFFICULTIES,
            'maxRows' => QuestionImport::MAX_ROWS,
            'start' => ['subject_id' => $request->integer('subject') ?: null, 'level' => $request->filled('level') ? $request->integer('level') : null],
        ]);
    }

    public function importTemplate(Request $request, QuestionImport $import): StreamedResponse
    {
        return $import->template((string) $request->query('format', 'xlsx'));
    }

    /** Reads a file, pasted text or edited rows and says what each row would do. Nothing is saved. */
    public function importPreview(Request $request, QuestionImport $import): JsonResponse
    {
        $defaults = $this->importDefaults($request);
        $request->validate([
            'file' => ['nullable', 'file', 'max:4096', 'mimes:xlsx,csv,txt'],
            'text' => ['nullable', 'string', 'max:200000'],
            'rows' => ['nullable', 'array', 'max:'.QuestionImport::MAX_ROWS],
        ], ['file.mimes' => 'Upload an Excel (.xlsx) or CSV file made from our template.']);
        $drafts = match (true) {
            $request->hasFile('file') => $import->readFile($request->file('file')),
            filled($request->input('text')) => $import->readText((string) $request->input('text')),
            default => (array) $request->input('rows', []),
        };
        if (! $drafts) {
            return response()->json(['message' => 'No questions were found. Check the layout against the example.', 'errors' => ['text' => ['No questions were found.']]], 422);
        }

        return response()->json(['rows' => $import->review($drafts, $defaults, $this->importScope())]);
    }

    /** Saves the ticked rows (duplicates are always skipped). */
    public function importStore(Request $request, QuestionImport $import): JsonResponse
    {
        $defaults = $this->importDefaults($request);
        $data = $request->validate(['rows' => ['required', 'array', 'min:1', 'max:'.QuestionImport::MAX_ROWS]]);
        $result = $import->import($data['rows'], $defaults, $this->importScope(), $request->user());
        if ($result['added'] > 0) {
            $this->toast("{$result['added']} ".str('question')->plural($result['added']).' added to the bank.');
        }

        return response()->json($result);
    }

    /** @return array{subject_id:int, level:int, chapter_id:?int, type:string, difficulty:string, marks:float} */
    private function importDefaults(Request $request): array
    {
        $d = $request->validate([
            'defaults.subject_id' => ['required', 'integer', Rule::exists('qb_subjects', 'id')],
            'defaults.level' => ['required', 'integer', 'between:-2,12'],
            'defaults.chapter_id' => ['nullable', 'integer'],
            'defaults.type' => ['required', Rule::in(array_keys(BankQuestion::TYPES))],
            'defaults.difficulty' => ['required', Rule::in(array_keys(BankQuestion::DIFFICULTIES))],
            'defaults.marks' => ['required', 'numeric', 'min:0.25', 'max:100'],
        ], ['defaults.subject_id.required' => 'Choose the subject.', 'defaults.level.required' => 'Choose the class.'])['defaults'];

        return ['subject_id' => (int) $d['subject_id'], 'level' => (int) $d['level'], 'chapter_id' => isset($d['chapter_id']) ? (int) $d['chapter_id'] : null,
            'type' => $d['type'], 'difficulty' => $d['difficulty'], 'marks' => (float) $d['marks']];
    }
}
