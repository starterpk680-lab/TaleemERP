<?php

namespace App\Modules\QuestionBank;

use App\Models\Academics\SchoolClass;
use App\Models\QuestionBank\BankChapter;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The question bank page's data, for a school ($scope = institution id) or the platform ($scope = 0). */
class QuestionBankPage
{
    public function __construct(private QuestionBank $bank) {}

    public function filters(Request $request): array
    {
        return [
            'subject' => $request->integer('subject') ?: null,
            'level' => $request->filled('level') ? max(-2, min(12, $request->integer('level'))) : null,
            'chapter' => $request->integer('chapter') ?: null,
            'topic' => $request->integer('topic') ?: null,
            'type' => array_key_exists((string) $request->query('type'), BankQuestion::TYPES) ? $request->query('type') : null,
            'difficulty' => array_key_exists((string) $request->query('difficulty'), BankQuestion::DIFFICULTIES) ? $request->query('difficulty') : null,
            'status' => in_array($request->query('status'), ['approved', 'pending', 'rejected'], true) ? $request->query('status') : null,
            'source' => in_array($request->query('source'), ['shared', 'school'], true) ? $request->query('source') : null,
            'marks' => is_numeric($request->query('marks')) ? (float) $request->query('marks') : null,
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100),
        ];
    }

    /** Questions this bank shows: the shared bank for the platform; shared + own for a school. */
    public function base(int $scope): Builder
    {
        return $scope === 0 ? BankQuestion::query()->where('scope_key', 0) : BankQuestion::query()->visibleTo($scope);
    }

    public function apply(Builder $q, array $f): Builder
    {
        return $q
            ->when($f['subject'], fn ($w, $v) => $w->where('subject_id', $v))
            ->when($f['level'] !== null, fn ($w) => $w->where('level', $f['level']))
            ->when($f['chapter'], fn ($w, $v) => $w->where('chapter_id', $v))
            ->when($f['topic'], fn ($w, $v) => $w->where('topic_id', $v))
            ->when($f['type'], fn ($w, $v) => $w->where('type', $v))
            ->when($f['difficulty'], fn ($w, $v) => $w->where('difficulty', $v))
            ->when($f['status'], fn ($w, $v) => $w->where('status', $v))
            ->when($f['marks'] !== null, fn ($w) => $w->where('marks', $f['marks']))
            ->when($f['source'] === 'shared', fn ($w) => $w->where('scope_key', 0))
            ->when($f['source'] === 'school', fn ($w) => $w->where('scope_key', '!=', 0))
            ->when($f['search'] !== '', function ($w) use ($f) {
                $kw = QuestionMatcher::keywords($f['search']);
                $w->where(fn ($x) => $x->where('text', 'like', '%'.addcslashes($f['search'], '%_\\').'%')->orWhere('text_ur', 'like', '%'.addcslashes($f['search'], '%_\\').'%')
                    ->when($kw !== '', fn ($y) => $y->orWhere(function ($z) use ($kw) {
                        foreach (explode(' ', $kw) as $word) {
                            $z->where('keywords', 'like', '%'.addcslashes($word, '%_\\').'%');
                        }
                    })));
            });
    }

    /** @return array<string, mixed> */
    public function props(Request $request, int $scope, array $can): array
    {
        $f = $this->filters($request);
        $base = $this->base($scope);
        $counts = (clone $base)->selectRaw("count(*) total, sum(type = 'mcq') mcq, sum(type in ('short','fill_blank','true_false','numerical')) short_q, sum(type in ('long','diagram')) long_q, sum(status = 'pending') pending, sum(scope_key != 0) own, sum(created_at >= ?) recent", [now()->subDays(7)])->first();
        $page = $this->apply(clone $base, $f)->with(['subject:id,name', 'chapter:id,title,number', 'topic:id,title', 'creator:id,name'])
            ->orderByRaw('status = ? desc', ['pending'])->latest('id')->paginate(25)->withQueryString();

        return [
            'filters' => $f,
            'summary' => [
                'total' => (int) $counts->total, 'mcq' => (int) $counts->mcq, 'short' => (int) $counts->short_q, 'long' => (int) $counts->long_q,
                'pending' => (int) $counts->pending, 'own' => (int) $counts->own, 'recent' => (int) $counts->recent,
            ],
            'questions' => $page->through(fn (BankQuestion $q) => $this->row($q, $scope, $can)),
            'subjects' => BankSubject::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'name_ur']),
            'levels' => collect(BankQuestion::LEVELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'types' => BankQuestion::TYPES,
            'difficulties' => BankQuestion::DIFFICULTIES,
            // A school's own classes, matched to levels, so teachers see the names they know.
            'classLevels' => $scope === 0 ? [] : SchoolClass::query()->ordered()->where('status', 'active')->get(['id', 'name', 'numeric_level'])
                ->map(fn ($c) => ['name' => $c->name, 'level' => BankQuestion::levelOf($c->name, $c->numeric_level)])->filter(fn ($c) => $c['level'] !== null)->values(),
            'filterChapters' => $f['subject'] && $f['level'] !== null ? $this->chapters($f['subject'], $f['level'], $scope) : [],
            'can' => $can,
        ];
    }

    /** @return array<string, mixed> */
    public function row(BankQuestion $q, int $scope, array $can): array
    {
        $own = $scope === 0 ? $q->scope_key === 0 : $q->scope_key === $scope;

        return [
            'id' => $q->id, 'text' => $q->text, 'text_ur' => $q->text_ur, 'type' => $q->type, 'type_label' => BankQuestion::TYPES[$q->type] ?? $q->type,
            'difficulty' => $q->difficulty, 'marks' => $q->marks, 'subject_id' => $q->subject_id, 'subject' => $q->subject?->name, 'level' => $q->level,
            'level_label' => BankQuestion::LEVELS[$q->level] ?? (string) $q->level, 'chapter_id' => $q->chapter_id,
            'chapter' => $q->chapter ? trim(($q->chapter->number ? $q->chapter->number.'. ' : '').$q->chapter->title) : null, 'topic_id' => $q->topic_id, 'topic' => $q->topic?->title,
            'options' => $q->options, 'answer_index' => $q->answer_index, 'answer' => $q->answer, 'explanation' => $q->explanation,
            'source' => $q->scope_key === 0 ? 'shared' : 'school', 'origin' => $q->source, 'status' => $q->status, 'share_status' => $q->share_status,
            'used' => $q->used_count, 'by' => $q->creator?->name, 'created_at' => $q->created_at?->toIso8601String(),
            'editable' => $own && ($can['edit'] ?? false), 'deletable' => $own && ($can['delete'] ?? false),
        ];
    }

    /** Chapters (with topics) for a subject and level: shared ones, plus the school's own. */
    public function chapters(int $subject, int $level, int $scope): array
    {
        return BankChapter::query()->where('subject_id', $subject)->where('level', $level)
            ->where(fn ($q) => $q->whereNull('institution_id')->when($scope, fn ($w) => $w->orWhere('institution_id', $scope)))
            ->with('topics:id,chapter_id,title')->withCount(['questions' => fn ($q) => $q->whereIn('scope_key', array_unique([0, $scope]))->where('status', 'approved')])
            ->orderBy('number')->orderBy('title')->get()
            ->map(fn ($c) => ['id' => $c->id, 'number' => $c->number, 'title' => $c->title, 'title_ur' => $c->title_ur, 'shared' => $c->institution_id === null,
                'questions' => $c->questions_count, 'topics' => $c->topics->map(fn ($t) => ['id' => $t->id, 'title' => $t->title])->values()])->values()->all();
    }

    /** What the duplicate check says, for the form (shown while typing). */
    public function check(array $data, int $scope, ?int $ignoreId): array
    {
        $m = $this->bank->matches($data, $scope, $ignoreId);

        return [
            'same' => $m['same'] ? ['id' => $m['same']->id, 'text' => $this->bank->short($m['same']), 'shared' => $m['same']->scope_key === 0] : null,
            'similar' => collect($m['similar'])->map(fn ($s) => ['id' => $s['question']->id, 'text' => $this->bank->short($s['question']), 'score' => (int) round($s['score'] * 100), 'shared' => $s['question']->scope_key === 0])->values(),
        ];
    }
}
