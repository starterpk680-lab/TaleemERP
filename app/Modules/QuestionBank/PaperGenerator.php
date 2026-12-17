<?php

namespace App\Modules\QuestionBank;

use App\Models\Exams\QuestionPaper;
use App\Models\QuestionBank\BankQuestion;
use App\Modules\Exams\QuestionPaperContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds question papers from the bank (no AI): picks questions per section, prefers ones this
 * school has not used recently, spreads them over the chosen chapters and follows the difficulty mix.
 * Also gives single questions for "Replace this question" in the paper editor.
 */
class PaperGenerator
{
    /** Bank type → paper editor type. */
    public const PAPER_TYPE = ['mcq' => 'mcq', 'true_false' => 'true_false', 'fill_blank' => 'fill_blank', 'short' => 'short', 'numerical' => 'short', 'long' => 'long', 'diagram' => 'long'];

    /** Paper editor type → bank types it can be swapped with. */
    public const BANK_TYPES = ['mcq' => ['mcq'], 'true_false' => ['true_false'], 'fill_blank' => ['fill_blank'], 'short' => ['short', 'numerical'], 'long' => ['long', 'diagram']];

    public const SECTION_TITLES = ['mcq' => 'Multiple choice questions', 'true_false' => 'True or false', 'fill_blank' => 'Fill in the blanks', 'short' => 'Short questions',
        'numerical' => 'Numerical questions', 'long' => 'Long questions', 'diagram' => 'Diagram questions'];

    public const MIXES = ['balanced' => ['easy' => 30, 'medium' => 50, 'hard' => 20], 'easy' => ['easy' => 60, 'medium' => 30, 'hard' => 10],
        'hard' => ['easy' => 10, 'medium' => 40, 'hard' => 50], 'any' => null];

    private const POOL_LIMIT = 3000;

    /** Ready-made starting points; schools save their own as templates. Marks per question are typical, not fixed. */
    public const PRESETS = [
        ['key' => 'monthly', 'name' => 'Monthly test · 25 marks', 'settings' => ['sections' => [['type' => 'mcq', 'count' => 10, 'marks' => 1], ['type' => 'short', 'count' => 5, 'marks' => 2], ['type' => 'long', 'count' => 1, 'marks' => 5]], 'mix' => 'balanced', 'time_allowed' => '40 minutes']],
        ['key' => 'midterm', 'name' => 'Midterm · 50 marks', 'settings' => ['sections' => [['type' => 'mcq', 'count' => 10, 'marks' => 1], ['type' => 'short', 'count' => 10, 'marks' => 2], ['type' => 'long', 'count' => 4, 'marks' => 5]], 'mix' => 'balanced', 'time_allowed' => '1 hour 30 minutes']],
        ['key' => 'annual', 'name' => 'Annual exam · 100 marks', 'settings' => ['sections' => [['type' => 'mcq', 'count' => 20, 'marks' => 1], ['type' => 'short', 'count' => 15, 'marks' => 2], ['type' => 'long', 'count' => 10, 'marks' => 5]], 'mix' => 'balanced', 'time_allowed' => '3 hours']],
    ];

    public function __construct(private int $institutionId) {}

    /** Approved questions this school can use for a subject and class level. */
    public function pool(int $subject, int $level, array $types, array $chapters = [], string $source = 'all'): Builder
    {
        return BankQuestion::query()->visibleTo($this->institutionId)->where('status', 'approved')
            ->where('subject_id', $subject)->where('level', $level)->whereIn('type', $types)
            ->when($source === 'shared', fn ($q) => $q->where('scope_key', 0))
            ->when($source === 'school', fn ($q) => $q->where('scope_key', $this->institutionId))
            ->when($chapters !== [], fn ($q) => $q->where(fn ($w) => $w->whereIn('chapter_id', array_filter($chapters))->when(in_array(0, $chapters, true), fn ($x) => $x->orWhereNull('chapter_id'))));
    }

    /** Question ids this school used on or after the cut-off. */
    public function recentIds(int $days): array
    {
        if ($days <= 0) {
            return [];
        }

        return DB::table('qb_question_usage')->where('institution_id', $this->institutionId)->where('last_used_at', '>=', now()->subDays($days))->pluck('question_id')->flip()->all();
    }

    /** Chapters of a subject/level with how many questions of each type the school can use. */
    public function chapterCounts(int $subject, int $level): array
    {
        $counts = $this->pool($subject, $level, array_keys(BankQuestion::TYPES))->toBase()->select('chapter_id', 'type', DB::raw('count(*) as n'))->groupBy('chapter_id', 'type')->get();
        $byChapter = [];
        foreach ($counts as $r) {
            $byChapter[(int) $r->chapter_id][$r->type] = (int) $r->n;
        }
        $chapters = collect(app(QuestionBankPage::class)->chapters($subject, $level, $this->institutionId))
            ->map(fn ($c) => ['id' => $c['id'], 'number' => $c['number'], 'title' => $c['title'], 'title_ur' => $c['title_ur'], 'counts' => (object) ($byChapter[$c['id']] ?? [])]);
        if (isset($byChapter[0])) {
            $chapters->push(['id' => 0, 'number' => null, 'title' => 'Questions without a chapter', 'title_ur' => null, 'counts' => (object) $byChapter[0]]);
        }

        return $chapters->values()->all();
    }

    /**
     * Make one paper per version. $s keys: title, class_id, subject_id (school), exam_id, bank_subject_id, bank_level,
     * chapters[], sections[{type,count,marks}], mix, avoid_days, source, versions (1-3), version_mode (shuffle|different),
     * time_allowed, exam_title, attempt.
     *
     * @return array{papers: list<QuestionPaper>, warnings: list<string>}
     */
    public function generate(array $s, int $userId): array
    {
        $recent = $this->recentIds((int) $s['avoid_days']);
        $mix = self::MIXES[$s['mix']] ?? null;
        $versions = max(1, min(3, (int) $s['versions']));
        $warnings = [];
        $sets = []; // version index → list of [section spec, questions]
        $usedByVersions = [];

        foreach ($s['sections'] as $spec) {
            $count = (int) $spec['count'];
            if ($count < 1) {
                continue;
            }
            $pool = $this->pool((int) $s['bank_subject_id'], (int) $s['bank_level'], [$spec['type']], $s['chapters'], $s['source'])
                ->with('chapter:id,number,title')->limit(self::POOL_LIMIT)->get();
            $label = mb_strtolower(BankQuestion::TYPES[$spec['type']]);
            for ($v = 0; $v < $versions; $v++) {
                if ($v > 0 && $s['version_mode'] === 'shuffle') {
                    $sets[$v][] = [$spec, $this->shuffled($sets[0][count($sets[$v] ?? [])][1])];

                    continue;
                }
                $fresh = $pool->reject(fn ($q) => isset($usedByVersions[$q->id]));
                $picked = $this->pick($fresh, $count, $mix, $recent);
                if (count($picked) < $count && $v > 0) {
                    // Not enough different questions for this version: top up with ones another version used.
                    $more = $this->pick($pool->reject(fn ($q) => in_array($q->id, array_map(fn ($p) => $p->id, $picked), true)), $count - count($picked), $mix, $recent);
                    $picked = [...$picked, ...$more];
                    if ($more) {
                        $warnings[] = 'Paper '.chr(65 + $v).': not enough different '.$label.'s, so '.count($more).' '.(count($more) === 1 ? 'is' : 'are').' shared with another version.';
                    }
                }
                if (count($picked) < $count && $v === 0) {
                    $warnings[] = 'Only '.count($picked).' '.$label.($pool->count() === 1 ? '' : 's').' found in the chosen chapters (you asked for '.$count.').';
                }
                foreach ($picked as $q) {
                    $usedByVersions[$q->id] = true;
                }
                $sets[$v][] = [$spec, $picked];
            }
        }

        $papers = [];
        $content = new QuestionPaperContent($this->institutionId);
        for ($v = 0; $v < $versions; $v++) {
            $sections = [];
            foreach ($sets[$v] ?? [] as $i => [$spec, $questions]) {
                if (! $questions) {
                    continue;
                }
                $sections[] = [
                    'id' => (string) Str::ulid(), 'title' => 'Section '.chr(65 + count($sections)).' — '.self::SECTION_TITLES[$spec['type']], 'title_ur' => '',
                    'instructions' => '', 'instructions_ur' => '', 'attempt' => $s['attempt'] ?? 'Attempt all questions.',
                    'questions' => array_map(fn ($q) => $this->toPaper($q, $spec['marks'] ?? null, $v > 0 && $s['version_mode'] === 'shuffle'), $questions),
                ];
            }
            if (! $sections) {
                break;
            }
            ['content' => $clean, 'total' => $total] = $content->content(['sections' => $sections]);
            $suffix = $versions > 1 ? ' — Paper '.chr(65 + $v) : '';
            $papers[] = QuestionPaper::query()->create([
                'title' => mb_substr($s['title'].$suffix, 0, 150), 'class_id' => $s['class_id'] ?? null, 'subject_id' => $s['subject_id'] ?? null, 'exam_id' => $s['exam_id'] ?? null,
                'bank_subject_id' => $s['bank_subject_id'], 'bank_level' => $s['bank_level'], 'version' => $versions > 1 ? chr(65 + $v) : null,
                'header' => $content->header(['exam_title' => (($s['exam_title'] ?? '') ?: $s['title']).($versions > 1 ? ' (Paper '.chr(65 + $v).')' : ''), 'time_allowed' => $s['time_allowed'] ?? ''] + QuestionPaperContent::emptyHeader()),
                'content' => $clean, 'total_marks' => $total, 'status' => 'draft', 'created_by' => $userId, 'updated_by' => $userId,
            ]);
        }
        $this->recordUsage(array_keys($usedByVersions));

        return ['papers' => $papers, 'warnings' => array_values(array_unique($warnings))];
    }

    /**
     * Pick $n questions: not used recently, spread over chapters, following the difficulty mix, a little random.
     *
     * @param  Collection<int, BankQuestion>  $pool
     * @return list<BankQuestion>
     */
    public function pick(Collection $pool, int $n, ?array $mix, array $recent, ?int $preferChapter = null, ?string $preferDifficulty = null): array
    {
        $target = $mix ? $this->targets($n, $mix) : null;
        $left = $pool->values()->all();
        $picked = [];
        $perChapter = [];
        $perDifficulty = [];
        while (count($picked) < $n && $left) {
            $best = null;
            $bestScore = -INF;
            foreach ($left as $k => $q) {
                $score = mt_rand(0, 1000) / 100;
                if (isset($recent[$q->id])) {
                    $score -= 100;
                }
                $score -= ($perChapter[(int) $q->chapter_id] ?? 0) * 12;
                if ($target) {
                    $score += (($target[$q->difficulty] ?? 0) - ($perDifficulty[$q->difficulty] ?? 0)) > 0 ? 25 : -10;
                }
                if ($preferChapter !== null && (int) $q->chapter_id === $preferChapter) {
                    $score += 30;
                }
                if ($preferDifficulty !== null && $q->difficulty === $preferDifficulty) {
                    $score += 15;
                }
                if ($score > $bestScore) {
                    [$best, $bestScore] = [$k, $score];
                }
            }
            $q = $left[$best];
            unset($left[$best]);
            $picked[] = $q;
            $perChapter[(int) $q->chapter_id] = ($perChapter[(int) $q->chapter_id] ?? 0) + 1;
            $perDifficulty[$q->difficulty] = ($perDifficulty[$q->difficulty] ?? 0) + 1;
        }

        // Keep chapter order on the paper (chapter 1 questions first), like a teacher would.
        usort($picked, fn ($a, $b) => [$a->chapter?->number ?? 999, $a->chapter_id ?? 0, $a->id] <=> [$b->chapter?->number ?? 999, $b->chapter_id ?? 0, $b->id]);

        return $picked;
    }

    /** Difficulty counts for $n questions (largest remainder). */
    private function targets(int $n, array $mix): array
    {
        $sum = array_sum($mix) ?: 1;
        $exact = array_map(fn ($p) => $n * $p / $sum, $mix);
        $out = array_map('floor', $exact);
        $rest = $n - array_sum($out);
        arsort($exact);
        foreach (array_keys($exact) as $d) {
            if ($rest-- <= 0) {
                break;
            }
            $out[$d]++;
        }

        return array_map('intval', $out);
    }

    /** Version B/C: same questions in a different order (options are shuffled in toPaper). */
    private function shuffled(array $questions): array
    {
        shuffle($questions);

        return $questions;
    }

    /** A bank question in the paper editor's format. */
    public function toPaper(BankQuestion $q, mixed $marks = null, bool $shuffleOptions = false): array
    {
        $type = self::PAPER_TYPE[$q->type] ?? 'short';
        $item = [
            'id' => (string) Str::ulid(), 'type' => $type, 'marks' => is_numeric($marks) && $marks > 0 ? (float) $marks : (float) $q->marks,
            'text' => (string) $q->text, 'text_ur' => (string) $q->text_ur, 'image' => null,
            'lines' => match ($type) {
                'long' => 8, 'short' => 3, default => 0
            },
            'bank_id' => $q->id, 'custom' => false, 'answer' => (string) $q->answer, 'answer_index' => $q->answer_index,
        ];
        if ($type === 'mcq') {
            $opts = array_values(array_map(fn ($o) => ['text' => (string) ($o['text'] ?? ''), 'text_ur' => (string) ($o['text_ur'] ?? '')], (array) $q->options));
            if ($shuffleOptions && count($opts) > 1) {
                $order = array_keys($opts);
                shuffle($order);
                $item['answer_index'] = $q->answer_index === null ? null : array_search($q->answer_index, $order, true);
                $opts = array_map(fn ($i) => $opts[$i], $order);
            }
            $item['options'] = $opts;
            if ($item['answer_index'] !== null && isset($opts[$item['answer_index']])) {
                $item['answer'] = $item['answer'] ?: $opts[$item['answer_index']]['text'];
            }
        } elseif ($type === 'true_false') {
            $item['options'] = [['text' => 'True', 'text_ur' => 'درست'], ['text' => 'False', 'text_ur' => 'غلط']];
            $item['answer'] = $item['answer'] ?: ($q->answer_index === 0 ? 'True' : ($q->answer_index === 1 ? 'False' : ''));
        }

        return $item;
    }

    /** Count these questions as used by this school now (and once more overall). */
    public function recordUsage(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            return;
        }
        $ids = BankQuestion::query()->visibleTo($this->institutionId)->whereIn('id', $ids)->pluck('id')->all();
        $now = now();
        foreach (array_chunk($ids, 200) as $chunk) {
            DB::table('qb_question_usage')->upsert(
                array_map(fn ($id) => ['institution_id' => $this->institutionId, 'question_id' => $id, 'used_count' => 1, 'last_used_at' => $now], $chunk),
                ['institution_id', 'question_id'],
                ['used_count' => DB::raw('used_count + 1'), 'last_used_at' => $now],
            );
            BankQuestion::query()->whereIn('id', $chunk)->toBase()->update(['used_count' => DB::raw('used_count + 1'), 'last_used_at' => $now]);
        }
    }

    /** Bank question ids in a paper's content. */
    public static function bankIds(array $content): array
    {
        return collect($content['sections'] ?? [])->flatMap(fn ($s) => collect($s['questions'] ?? [])->pluck('bank_id'))->filter()->map(fn ($i) => (int) $i)->unique()->values()->all();
    }
}
