<?php

namespace App\Modules\QuestionBank;

use App\Models\QuestionBank\BankChapter;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Question bank reports: what the bank holds, where it is thin, and which questions get used.
 * A school sees the shared bank plus its own questions and its own usage; the platform sees the shared bank.
 */
class QuestionBankReport
{
    /** Chapters with fewer questions than this are listed as "thin". */
    public const THIN = 5;

    public function __construct(private ?int $institutionId) {}

    private function base(): Builder
    {
        return $this->institutionId
            ? BankQuestion::query()->visibleTo($this->institutionId)->where('status', 'approved')
            : BankQuestion::query()->where('scope_key', 0)->where('status', 'approved');
    }

    public function build(?int $subject, ?int $level): array
    {
        $q = fn () => $this->base()->when($subject, fn ($x) => $x->where('subject_id', $subject))->when($level !== null, fn ($x) => $x->where('level', $level));
        $count = fn ($col) => $q()->toBase()->select($col, DB::raw('count(*) as n'))->groupBy($col)->pluck('n', $col)->map(fn ($n) => (int) $n);
        $subjects = BankSubject::query()->pluck('name', 'id');

        $grid = $q()->toBase()->select('subject_id', 'level', 'type', DB::raw('count(*) as n'))->groupBy('subject_id', 'level', 'type')->get()
            ->groupBy(fn ($r) => $r->subject_id.'|'.$r->level)
            ->map(function ($rows) use ($subjects) {
                $byType = $rows->pluck('n', 'type')->map(fn ($n) => (int) $n);

                return ['subject_id' => (int) $rows[0]->subject_id, 'subject' => $subjects[$rows[0]->subject_id] ?? '—', 'level' => (int) $rows[0]->level,
                    'level_name' => BankQuestion::LEVELS[(int) $rows[0]->level] ?? (string) $rows[0]->level, 'total' => $byType->sum(),
                    'objective' => ($byType['mcq'] ?? 0) + ($byType['true_false'] ?? 0) + ($byType['fill_blank'] ?? 0),
                    'short' => ($byType['short'] ?? 0) + ($byType['numerical'] ?? 0), 'long' => ($byType['long'] ?? 0) + ($byType['diagram'] ?? 0)];
            })->sortBy([['level', 'asc'], ['subject', 'asc']])->values();

        $usage = $this->institutionId ? $this->schoolUsage($q) : $this->platformUsage($q);

        return [
            'total' => $q()->count(),
            'byType' => $count('type'),
            'byDifficulty' => $count('difficulty'),
            'own' => $this->institutionId ? $q()->where('scope_key', $this->institutionId)->count() : null,
            'grid' => $grid->take(200),
            'thin' => $this->thinChapters($subject, $level),
            ...$usage,
        ];
    }

    /** Chapters (of the chosen subject/class) with few questions, fewest first. Needs a subject or class to stay short. */
    private function thinChapters(?int $subject, ?int $level): array
    {
        if (! $subject && $level === null) {
            return [];
        }
        $counts = $this->base()->when($subject, fn ($x) => $x->where('subject_id', $subject))->when($level !== null, fn ($x) => $x->where('level', $level))
            ->whereNotNull('chapter_id')->toBase()->select('chapter_id', DB::raw('count(*) as n'))->groupBy('chapter_id')->pluck('n', 'chapter_id');
        $subjects = BankSubject::query()->pluck('name', 'id');

        return BankChapter::query()
            ->where(fn ($w) => $w->whereNull('institution_id')->when($this->institutionId, fn ($x) => $x->orWhere('institution_id', $this->institutionId)))
            ->when($subject, fn ($x) => $x->where('subject_id', $subject))->when($level !== null, fn ($x) => $x->where('level', $level))
            ->get(['id', 'subject_id', 'level', 'number', 'title'])
            ->map(fn ($c) => ['id' => $c->id, 'title' => trim(($c->number ? $c->number.'. ' : '').$c->title), 'subject' => $subjects[$c->subject_id] ?? '—',
                'level_name' => BankQuestion::LEVELS[$c->level] ?? (string) $c->level, 'count' => (int) ($counts[$c->id] ?? 0)])
            ->filter(fn ($c) => $c['count'] < self::THIN)->sortBy([['count', 'asc'], ['title', 'asc']])->values()->take(30)->all();
    }

    /** This school's use: most used questions, and how much of the bank it has used in the last year. */
    private function schoolUsage(\Closure $q): array
    {
        $ids = $q()->pluck('id');
        $usage = DB::table('qb_question_usage')->where('institution_id', $this->institutionId)->whereIn('question_id', $ids);
        $top = (clone $usage)->orderByDesc('used_count')->orderByDesc('last_used_at')->limit(10)->get(['question_id', 'used_count', 'last_used_at']);
        $texts = BankQuestion::query()->whereIn('id', $top->pluck('question_id'))->get(['id', 'text', 'text_ur', 'type'])->keyBy('id');

        return [
            'usedYear' => (clone $usage)->where('last_used_at', '>=', now()->subYear())->count(),
            'neverUsed' => $ids->count() - (clone $usage)->count(),
            'papers' => DB::table('question_papers')->where('institution_id', $this->institutionId)->whereNotNull('bank_subject_id')->where('created_at', '>=', now()->subYear())->count(),
            'top' => $top->map(fn ($u) => ['id' => (int) $u->question_id, 'text' => $this->short($texts[$u->question_id] ?? null), 'type' => $texts[$u->question_id]->type ?? null,
                'used' => (int) $u->used_count, 'last_used' => $u->last_used_at])->values(),
        ];
    }

    /** Platform: most used shared questions across all schools, and questions schools sent in. */
    private function platformUsage(\Closure $q): array
    {
        $top = $q()->where('used_count', '>', 0)->orderByDesc('used_count')->limit(10)->get(['id', 'text', 'text_ur', 'type', 'used_count', 'last_used_at']);
        $fromSchools = BankQuestion::query()->whereNotNull('institution_id')->toBase()
            ->join('institutions', 'institutions.id', '=', 'qb_questions.institution_id')
            ->whereNull('qb_questions.deleted_at')
            ->select('institutions.name', DB::raw('count(*) as n'), DB::raw("sum(case when qb_questions.share_status = 'pending' then 1 else 0 end) as waiting"))
            ->groupBy('institutions.id', 'institutions.name')->orderByDesc('n')->limit(10)->get();

        return [
            'usedYear' => $q()->where('last_used_at', '>=', now()->subYear())->count(),
            'neverUsed' => $q()->where('used_count', 0)->count(),
            'papers' => DB::table('question_papers')->whereNotNull('bank_subject_id')->where('created_at', '>=', now()->subYear())->count(),
            'top' => $top->map(fn ($b) => ['id' => $b->id, 'text' => $this->short($b), 'type' => $b->type, 'used' => (int) $b->used_count, 'last_used' => $b->last_used_at?->toDateTimeString()]),
            'schools' => $fromSchools->map(fn ($r) => ['name' => $r->name, 'count' => (int) $r->n, 'waiting' => (int) $r->waiting]),
        ];
    }

    private function short(?BankQuestion $b): string
    {
        if (! $b) {
            return '—';
        }
        $t = trim(html_entity_decode(strip_tags((string) $b->text), ENT_QUOTES));

        return mb_strimwidth($t !== '' ? $t : (string) $b->text_ur, 0, 140, '…');
    }
}
