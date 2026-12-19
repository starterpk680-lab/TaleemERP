<?php

namespace App\Modules\QuestionBank;

use App\Models\QuestionBank\BankChapter;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankTopic;
use App\Models\User;
use App\Modules\Exams\QuestionPaperContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saving to the question bank, with the duplicate check:
 *  - the same question (exact, or asked differently) already in the shared bank or this school's bank is refused;
 *  - a very similar one is shown, and saving needs "save anyway".
 * $scope = institution id for a school bank, 0 for the shared bank.
 */
class QuestionBank
{
    /** @return array<string, mixed> validated question fields */
    public function validate(Request $request, int $scope): array
    {
        return $this->validateData($request->all(), $scope);
    }

    /**
     * The same checks for any input (a form, or one row of an import).
     *
     * @return array<string, mixed>
     */
    public function validateData(array $input, int $scope): array
    {
        $data = Validator::make($input, [
            'subject_id' => ['required', 'integer', Rule::exists('qb_subjects', 'id')],
            'level' => ['required', 'integer', 'between:-2,12'],
            'chapter_id' => ['nullable', 'integer', Rule::exists('qb_chapters', 'id')->where(fn ($q) => $scope === 0 ? $q->whereNull('institution_id') : $q->where(fn ($w) => $w->whereNull('institution_id')->orWhere('institution_id', $scope)))],
            'topic_id' => ['nullable', 'integer', Rule::exists('qb_topics', 'id')],
            'type' => ['required', Rule::in(array_keys(BankQuestion::TYPES))],
            'difficulty' => ['required', Rule::in(array_keys(BankQuestion::DIFFICULTIES))],
            'marks' => ['required', 'numeric', 'min:0.25', 'max:100'],
            'text' => ['required_without:text_ur', 'nullable', 'string', 'max:6000'],
            'text_ur' => ['nullable', 'string', 'max:3000'],
            'options' => ['nullable', 'array', 'max:6'],
            'options.*.text' => ['nullable', 'string', 'max:300'],
            'options.*.text_ur' => ['nullable', 'string', 'max:300'],
            'answer_index' => ['nullable', 'integer', 'min:0', 'max:5'],
            'answer' => ['nullable', 'string', 'max:3000'],
            'explanation' => ['nullable', 'string', 'max:3000'],
            'force' => ['nullable', 'boolean'],
        ], ['text.required_without' => 'Write the question (in English or Urdu).'])->validate();

        $clean = new QuestionPaperContent($scope ?: null);
        $data['text'] = $clean->rich($data['text'] ?? '', 3000);
        $data['text_ur'] = $clean->plain($data['text_ur'] ?? '', 3000, true) ?: null;
        $data['answer'] = $clean->plain($data['answer'] ?? '', 3000, true) ?: null;
        $data['explanation'] = $clean->plain($data['explanation'] ?? '', 3000, true) ?: null;
        if (trim(strip_tags((string) $data['text'])) === '' && ! $data['text_ur']) {
            throw ValidationException::withMessages(['text' => 'Write the question (in English or Urdu).']);
        }
        if ($data['type'] === 'mcq') {
            $opts = collect($data['options'] ?? [])->map(fn ($o) => ['text' => $clean->plain($o['text'] ?? '', 300), 'text_ur' => $clean->plain($o['text_ur'] ?? '', 300, true)])
                ->filter(fn ($o) => $o['text'] !== '' || $o['text_ur'] !== '')->values()->all();
            if (count($opts) < 2) {
                throw ValidationException::withMessages(['options' => 'An MCQ needs at least two options.']);
            }
            if (! isset($data['answer_index']) || $data['answer_index'] >= count($opts)) {
                throw ValidationException::withMessages(['answer_index' => 'Tick the correct option.']);
            }
            $data['options'] = $opts;
        } elseif ($data['type'] === 'true_false') {
            $data['options'] = null;
            if (! in_array($data['answer_index'] ?? null, [0, 1], true)) {
                throw ValidationException::withMessages(['answer_index' => 'Choose whether the statement is true or false.']);
            }
        } else {
            $data['options'] = null;
            $data['answer_index'] = null;
        }
        if (! empty($data['topic_id']) && (empty($data['chapter_id']) || ! BankTopic::query()->whereKey($data['topic_id'])->where('chapter_id', $data['chapter_id'])->exists())) {
            throw ValidationException::withMessages(['topic_id' => 'Choose a topic of the selected chapter.']);
        }
        if (! empty($data['chapter_id'])) {
            $ch = BankChapter::query()->find($data['chapter_id']);
            if ($ch && ($ch->subject_id !== (int) $data['subject_id'] || $ch->level !== (int) $data['level'])) {
                throw ValidationException::withMessages(['chapter_id' => 'This chapter belongs to another subject or class.']);
            }
        }

        return $data;
    }

    /**
     * Same / very similar questions already in the bank this question would join (the shared bank,
     * plus the school's own bank for a school question).
     *
     * @return array{same: ?BankQuestion, similar: list<array{question: BankQuestion, score: float}>}
     */
    public function matches(array $data, int $scope, ?int $ignoreId = null): array
    {
        $options = $data['type'] === 'mcq' ? ($data['options'] ?? []) : [];
        $fp = QuestionMatcher::fingerprint($data['text'] ?? '', $data['text_ur'] ?? null, $options);
        $kw = QuestionMatcher::keywords($data['text'] ?? '', $data['text_ur'] ?? null);
        $scopes = $scope === 0 ? [0] : [0, $scope];
        $base = BankQuestion::query()->whereIn('scope_key', $scopes)->where('status', '!=', 'rejected')->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId));

        $same = (clone $base)->where('fingerprint', $fp)->first();
        if ($same) {
            return ['same' => $same, 'similar' => []];
        }
        $words = $kw === '' ? [] : explode(' ', $kw);
        if (! $words) {
            return ['same' => null, 'similar' => []];
        }
        // Candidates: same subject and class level that share at least one of the question's longest words.
        usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $candidates = (clone $base)->where('subject_id', $data['subject_id'])->where('level', $data['level'])
            ->where(function ($q) use ($words) {
                foreach (array_slice($words, 0, 4) as $w) {
                    $q->orWhere('keywords', 'like', '%'.addcslashes($w, '%_\\').'%');
                }
            })
            ->limit(500)->get(['id', 'scope_key', 'type', 'text', 'text_ur', 'options', 'keywords', 'marks', 'chapter_id', 'status']);

        $same = null;
        $similar = [];
        foreach ($candidates as $c) {
            $score = QuestionMatcher::similarity($kw, $c->keywords, $options, $c->type === 'mcq' ? ($c->options ?? []) : []);
            if ($score >= QuestionMatcher::SAME && $c->type === $data['type']) {
                $same ??= $c;
            } elseif ($score >= QuestionMatcher::SIMILAR) {
                $similar[] = ['question' => $c, 'score' => $score];
            }
        }
        usort($similar, fn ($a, $b) => $b['score'] <=> $a['score']);

        return ['same' => $same, 'similar' => array_slice($similar, 0, 3)];
    }

    /** Saves a new question or changes one. Refuses duplicates; similar ones need $data['force']. */
    public function save(array $data, int $scope, User $by, ?BankQuestion $question = null, string $source = 'manual', ?string $status = null): BankQuestion
    {
        $m = $this->matches($data, $scope, $question?->id);
        if ($m['same']) {
            throw ValidationException::withMessages([
                'duplicate' => ($m['same']->scope_key === 0 ? 'This question is already in the shared bank' : 'This question is already in your bank')
                    .' (asked the same way or differently): “'.$this->short($m['same']).'”.',
            ]);
        }
        if ($m['similar'] && empty($data['force'])) {
            throw ValidationException::withMessages(['similar' => 'A very similar question is already in the bank: “'.$this->short($m['similar'][0]['question']).'”. Check it, then choose “Save anyway” if yours is different.']);
        }

        return DB::transaction(function () use ($data, $scope, $by, $question, $source, $status) {
            $q = $question ?? new BankQuestion(['institution_id' => $scope ?: null, 'scope_key' => $scope, 'source' => $source, 'created_by' => $by->id]);
            $q->fill([
                'subject_id' => $data['subject_id'], 'level' => $data['level'], 'chapter_id' => $data['chapter_id'] ?? null, 'topic_id' => $data['topic_id'] ?? null,
                'type' => $data['type'], 'difficulty' => $data['difficulty'], 'marks' => $data['marks'], 'text' => $data['text'] ?? '', 'text_ur' => $data['text_ur'] ?? null,
                'options' => $data['options'] ?? null, 'answer_index' => $data['answer_index'] ?? null, 'answer' => $data['answer'] ?? null, 'explanation' => $data['explanation'] ?? null,
                'fingerprint' => QuestionMatcher::fingerprint($data['text'] ?? '', $data['text_ur'] ?? null, $data['type'] === 'mcq' ? ($data['options'] ?? []) : []),
                'keywords' => QuestionMatcher::keywords($data['text'] ?? '', $data['text_ur'] ?? null),
            ]);
            if ($status !== null) {
                $q->status = $status;
                $q->approved_by = $status === 'approved' ? $by->id : null;
            }
            // Every new school question is offered to the shared bank for the platform to review (the school is not told).
            if (! $q->exists && $scope !== 0) {
                $q->share_status = 'pending';
            }
            $q->save();

            return $q;
        });
    }

    /** The platform accepts a school's question into the shared bank (as a copy; the school keeps its own). */
    public function acceptIntoShared(BankQuestion $school, User $by, ?array $edited = null): BankQuestion
    {
        if ($edited !== null) {
            // The platform corrected the question before adding it (the school's own copy is not changed).
            $data = $edited;
        } else {
            $data = $school->only(['subject_id', 'level', 'type', 'difficulty', 'marks', 'text', 'text_ur', 'options', 'answer_index', 'answer', 'explanation']);
            // A school chapter is not shared: the copy keeps the chapter only if it is a shared chapter.
            $data['chapter_id'] = $school->chapter && $school->chapter->institution_id === null ? $school->chapter_id : null;
            $data['topic_id'] = $data['chapter_id'] ? $school->topic_id : null;
        }
        $data['force'] = true;
        $copy = $this->save($data, 0, $by, null, 'school', 'approved');
        $school->forceFill(['share_status' => 'approved'])->save();

        return $copy;
    }

    public function short(BankQuestion $q): string
    {
        return mb_strimwidth(trim(html_entity_decode(strip_tags((string) ($q->text ?: $q->text_ur)))), 0, 110, '…');
    }
}
