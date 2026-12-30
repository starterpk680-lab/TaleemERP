<?php

namespace App\Modules\QuestionBank;

use App\Models\QuestionBank\BankChapter;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankSubject;
use App\Models\QuestionBank\BankTopic;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Many questions at once, from an Excel/CSV file (our template) or pasted text.
 * Nothing is saved until the person has seen the review: each row is marked new, already in the bank
 * (asked any way), very similar, repeated in the same list, or needing a fix.
 */
class QuestionImport
{
    public const MAX_ROWS = 500;

    /** Template columns (header → key). Headers are matched loosely ("Option A", "option_a", "A" …). */
    public const COLUMNS = [
        'type' => 'Type', 'question' => 'Question', 'question_urdu' => 'Question (Urdu)',
        'option_a' => 'Option A', 'option_b' => 'Option B', 'option_c' => 'Option C', 'option_d' => 'Option D',
        'correct' => 'Correct', 'answer' => 'Answer', 'explanation' => 'Explanation', 'marks' => 'Marks', 'difficulty' => 'Difficulty',
        'chapter' => 'Chapter', 'topic' => 'Topic', 'subject' => 'Subject', 'class' => 'Class',
    ];

    private const TYPE_WORDS = [
        'mcq' => 'mcq', 'mcqs' => 'mcq', 'multiple choice' => 'mcq', 'objective' => 'mcq', 'short' => 'short', 'short question' => 'short', 'short answer' => 'short',
        'long' => 'long', 'long question' => 'long', 'long answer' => 'long', 'essay' => 'long', 'true false' => 'true_false', 'true/false' => 'true_false', 'tf' => 'true_false',
        'true_false' => 'true_false', 'fill in the blank' => 'fill_blank', 'fill in the blanks' => 'fill_blank', 'fill blank' => 'fill_blank', 'fill_blank' => 'fill_blank', 'blank' => 'fill_blank',
        'numerical' => 'numerical', 'numeric' => 'numerical', 'sum' => 'numerical', 'diagram' => 'diagram', 'definition' => 'short',
    ];

    public function __construct(private QuestionBank $bank) {}

    /* ------------------------------------------------------------------ Reading */

    /** @return list<array<string, mixed>> raw rows from our template */
    public function readFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $reader = $ext === 'csv' || $ext === 'txt' ? new CsvReader : new XlsxReader;
        $reader->open($file->getRealPath());
        $keys = null;
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = array_map(fn ($c) => $c instanceof \DateTimeInterface ? $c->format('Y-m-d') : trim((string) $c), $row->toArray());
                if ($keys === null) {
                    $keys = $this->headers($cells);
                    if (! in_array('question', $keys, true) && ! in_array('question_urdu', $keys, true)) {
                        $reader->close();
                        throw ValidationException::withMessages(['file' => 'The first row must be the column names from our template (Type, Question, Option A …).']);
                    }

                    continue;
                }
                if (implode('', $cells) === '') {
                    continue;
                }
                $r = [];
                foreach ($keys as $i => $k) {
                    if ($k !== null && isset($cells[$i])) {
                        $r[$k] = $cells[$i];
                    }
                }
                $rows[] = $this->fromColumns($r);
                if (count($rows) > self::MAX_ROWS) {
                    $reader->close();
                    throw ValidationException::withMessages(['file' => 'Up to '.self::MAX_ROWS.' questions at a time. Split the file into smaller ones.']);
                }
            }
            break; // first sheet only
        }
        $reader->close();

        return $rows;
    }

    /** @return list<?string> */
    private function headers(array $cells): array
    {
        $map = [];
        foreach (self::COLUMNS as $key => $label) {
            $map[$this->slug($label)] = $key;
            $map[$this->slug($key)] = $key;
        }
        $map += ['a' => 'option_a', 'b' => 'option_b', 'c' => 'option_c', 'd' => 'option_d', 'urdu' => 'question_urdu', 'questionur' => 'question_urdu',
            'correctoption' => 'correct', 'correctanswer' => 'correct', 'key' => 'correct', 'level' => 'class', 'grade' => 'class', 'questiontype' => 'type', 'optione' => 'option_e', 'optionf' => 'option_f'];

        return array_map(fn ($h) => $map[$this->slug($h)] ?? null, $cells);
    }

    private function slug(string $s): string
    {
        return preg_replace('/[^a-z]/', '', strtolower($s)) ?? '';
    }

    /** One template row → a question draft. */
    private function fromColumns(array $r): array
    {
        $options = [];
        foreach (['option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'option_f'] as $k) {
            if (($r[$k] ?? '') !== '') {
                $options[] = $this->isUrdu($r[$k]) ? ['text' => '', 'text_ur' => $r[$k]] : ['text' => $r[$k], 'text_ur' => ''];
            }
        }
        $correct = strtolower(trim((string) ($r['correct'] ?? '')));

        return [
            'type' => $this->type($r['type'] ?? ''), 'text' => $r['question'] ?? '', 'text_ur' => $r['question_urdu'] ?? '', 'options' => $options,
            'correct' => $correct, 'answer' => $r['answer'] ?? '', 'explanation' => $r['explanation'] ?? '', 'marks' => $r['marks'] ?? '',
            'difficulty' => strtolower(trim((string) ($r['difficulty'] ?? ''))), 'chapter' => $r['chapter'] ?? '', 'topic' => $r['topic'] ?? '',
            'subject' => $r['subject'] ?? '', 'class' => $r['class'] ?? '',
        ];
    }

    /**
     * Pasted text → question drafts. Understands numbered questions ("1." "Q2)" "3-"), options on their own
     * lines or on one line ("a) … b) …"), the right option marked with * or "Answer: b", "(2 marks)",
     * True/False answers, blanks (____) and Urdu lines.
     *
     * @return list<array<string, mixed>>
     */
    public function readText(string $text): array
    {
        $rows = [];
        $cur = null;
        $push = function () use (&$cur, &$rows) {
            if ($cur && (trim($cur['text']) !== '' || trim($cur['text_ur']) !== '')) {
                $rows[] = $cur;
            }
            $cur = null;
        };
        foreach (preg_split('/\R/u', str_replace("\t", ' ', $text)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            // A new question: "1." "1)" "Q1." "Q 1:" "Question 1 -"
            if (preg_match('/^(?:q(?:uestion)?\s*)?(\d{1,3})\s*[\.\):\-]\s*(.+)$/iu', $line, $m)) {
                $push();
                $cur = ['type' => '', 'text' => '', 'text_ur' => '', 'options' => [], 'correct' => '', 'answer' => '', 'explanation' => '', 'marks' => '', 'difficulty' => '', 'chapter' => '', 'topic' => '', 'subject' => '', 'class' => ''];
                $this->addText($cur, $m[2]);

                continue;
            }
            if ($cur === null) {
                continue; // text before the first numbered question (titles, instructions)
            }
            if (preg_match('/^(?:ans(?:wer)?|correct(?:\s+answer)?|key)\s*[:\-–]\s*(.+)$/iu', $line, $m)) {
                $cur['correct'] = trim($m[1]);

                continue;
            }
            if (preg_match('/^(?:explanation|reason)\s*[:\-–]\s*(.+)$/iu', $line, $m)) {
                $cur['explanation'] = trim($m[1]);

                continue;
            }
            // Options: "(a) …", "a) …", "A. …", several on one line too.
            if (preg_match('/^[\(\[]?[a-fA-F][\)\]\.]\s+/u', $line)) {
                foreach (preg_split('/(?:^|\s+)[\(\[]?([a-fA-F])[\)\]\.]\s+/u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $opt) {
                    $opt = trim($opt);
                    $right = (bool) preg_match('/(\*|\(correct\)|✓|✔)\s*$/iu', $opt);
                    $opt = trim(preg_replace('/(\*|\(correct\)|✓|✔)\s*$/iu', '', $opt) ?? $opt);
                    if ($opt === '') {
                        continue;
                    }
                    $cur['options'][] = $this->isUrdu($opt) ? ['text' => '', 'text_ur' => $opt] : ['text' => $opt, 'text_ur' => ''];
                    if ($right) {
                        $cur['correct'] = chr(96 + count($cur['options']));
                    }
                }

                continue;
            }
            $this->addText($cur, $line); // a question running onto more lines, or its Urdu line
        }
        $push();
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['text' => 'Up to '.self::MAX_ROWS.' questions at a time.']);
        }

        return $rows;
    }

    private function addText(array &$cur, string $line): void
    {
        // "(2 marks)" / "[3]" at the end sets the marks.
        if (preg_match('/[\(\[]\s*(\d+(?:\.\d+)?)\s*(?:marks?|نمبر)?\s*[\)\]]\s*$/iu', $line, $m)) {
            $cur['marks'] = $m[1];
            $line = trim(substr($line, 0, -strlen($m[0])));
        }
        if (preg_match('/\(\s*true\s*\/\s*false\s*\)\s*$/iu', $line)) {
            $cur['type'] = 'true_false';
            $line = trim(preg_replace('/\(\s*true\s*\/\s*false\s*\)\s*$/iu', '', $line) ?? $line);
        }
        $key = $this->isUrdu($line) ? 'text_ur' : 'text';
        $cur[$key] = trim($cur[$key].($cur[$key] === '' ? '' : ' ').$line);
    }

    private function isUrdu(string $s): bool
    {
        return (bool) preg_match('/\p{Arabic}/u', $s);
    }

    private function type(string $word): string
    {
        $w = strtolower(trim(preg_replace('/\s+/', ' ', $word) ?? ''));

        return self::TYPE_WORDS[$w] ?? (array_key_exists($w, BankQuestion::TYPES) ? $w : '');
    }

    /* ------------------------------------------------------------------ Review */

    /**
     * Turns drafts into reviewed rows: defaults filled in, chapters matched, checked against the bank
     * and against each other. Nothing is saved.
     *
     * @param  array{subject_id:int, level:int, chapter_id:?int, type:string, difficulty:string, marks:float}  $defaults
     * @return list<array<string, mixed>>
     */
    public function review(array $drafts, array $defaults, int $scope): array
    {
        $subjects = BankSubject::query()->get(['id', 'name', 'slug']);
        $chapters = BankChapter::query()->where(fn ($q) => $q->whereNull('institution_id')->when($scope, fn ($w) => $w->orWhere('institution_id', $scope)))->with('topics:id,chapter_id,title')->get();
        $seen = [];
        $out = [];
        foreach (array_values($drafts) as $i => $d) {
            $issues = [];
            $subject = (int) ($d['subject_id'] ?? 0) ?: $defaults['subject_id'];
            if (($d['subject'] ?? '') !== '') {
                $match = $subjects->first(fn ($s) => strtolower($s->name) === strtolower(trim($d['subject'])) || $s->slug === str($d['subject'])->slug()->toString());
                if ($match) {
                    $subject = $match->id;
                } else {
                    $issues[] = "Subject “{$d['subject']}” is not in the list; using the one you chose.";
                }
            }
            $level = array_key_exists('level', $d) && $d['level'] !== '' && $d['level'] !== null ? (int) $d['level'] : $defaults['level'];
            if (($d['class'] ?? '') !== '') {
                $lv = is_numeric($d['class']) ? (int) $d['class'] : BankQuestion::levelOf((string) $d['class']);
                if ($lv !== null && $lv >= -2 && $lv <= 12) {
                    $level = $lv;
                } else {
                    $issues[] = "Class “{$d['class']}” was not understood; using the one you chose.";
                }
            }
            $type = $d['type'] ?: '';
            $options = array_values(array_filter($d['options'] ?? [], fn ($o) => trim(($o['text'] ?? '').($o['text_ur'] ?? '')) !== ''));
            if ($type === '') {
                $type = count($options) >= 2 ? 'mcq' : (in_array(strtolower((string) ($d['correct'] ?? '')), ['true', 'false', 't', 'f', 'درست', 'غلط'], true) ? 'true_false'
                    : (preg_match('/_{3,}|\.{5,}/', (string) ($d['text'] ?? '')) ? 'fill_blank' : $defaults['type']));
            }
            [$answerIndex, $answer] = $this->answer($type, (string) ($d['correct'] ?? ''), (string) ($d['answer'] ?? ''), $options);
            // A row edited on the review screen already has its answer.
            if (isset($d['answer_index']) && $d['answer_index'] !== '' && in_array($type, ['mcq', 'true_false'], true)) {
                $answerIndex = (int) $d['answer_index'];
            }
            $d['chapter'] = ($d['chapter'] ?? '') !== '' ? $d['chapter'] : ($d['new_chapter'] ?? '');
            $d['topic'] = ($d['topic'] ?? '') !== '' ? $d['topic'] : ($d['new_topic'] ?? '');
            $chapterId = isset($d['chapter_id']) && $d['chapter_id'] !== '' ? (int) $d['chapter_id'] : null;
            $newChapter = null;
            if (! $chapterId && ($d['chapter'] ?? '') !== '') {
                $name = trim($d['chapter']);
                $c = $chapters->first(fn ($c) => $c->subject_id === $subject && $c->level === $level && (strtolower($c->title) === strtolower($name) || (ctype_digit($name) && $c->number === (int) $name)));
                $c ? $chapterId = $c->id : $newChapter = $name;
            }
            $chapterId ??= $newChapter ? null : (($subject === $defaults['subject_id'] && $level === $defaults['level']) ? $defaults['chapter_id'] : null);
            $topicId = isset($d['topic_id']) && $d['topic_id'] !== '' ? (int) $d['topic_id'] : null;
            if (! $topicId && ($d['topic'] ?? '') !== '' && $chapterId) {
                $topicId = $chapters->firstWhere('id', $chapterId)?->topics->first(fn ($t) => strtolower($t->title) === strtolower(trim($d['topic'])))?->id;
            }
            $row = [
                'subject_id' => $subject, 'level' => $level, 'chapter_id' => $chapterId, 'topic_id' => $topicId, 'new_chapter' => $newChapter, 'new_topic' => ! $topicId && ($d['topic'] ?? '') !== '' ? trim($d['topic']) : null,
                'type' => $type, 'difficulty' => array_key_exists($d['difficulty'] ?? '', BankQuestion::DIFFICULTIES) ? $d['difficulty'] : $defaults['difficulty'],
                'marks' => is_numeric($d['marks'] ?? null) && (float) $d['marks'] > 0 ? (float) $d['marks'] : $defaults['marks'],
                'text' => (string) ($d['text'] ?? ''), 'text_ur' => (string) ($d['text_ur'] ?? ''), 'options' => $options ?: null,
                'answer_index' => $answerIndex, 'answer' => $answer, 'explanation' => (string) ($d['explanation'] ?? ''),
            ];
            // The bank's own rules (MCQ needs options and the right one, etc.).
            try {
                $checked = $this->bank->validateData([...$row, 'chapter_id' => $row['chapter_id'] ?: null, 'topic_id' => $row['topic_id'] ?: null], $scope);
            } catch (ValidationException $e) {
                $checked = null;
                $issues = array_merge($issues, array_map(fn ($m) => $m[0], $e->errors()));
            }
            $status = 'new';
            $note = null;
            if ($checked === null) {
                $status = 'fix';
            } else {
                $fp = QuestionMatcher::fingerprint($checked['text'], $checked['text_ur'], $checked['type'] === 'mcq' ? $checked['options'] : []);
                $kw = QuestionMatcher::keywords($checked['text'], $checked['text_ur']);
                foreach ($seen as $j => [$sfp, $skw, $stype, $sopts]) {
                    if ($sfp === $fp || ($stype === $checked['type'] && QuestionMatcher::similarity($kw, $skw, $checked['type'] === 'mcq' ? $checked['options'] : [], $sopts) >= QuestionMatcher::SAME)) {
                        $status = 'repeat';
                        $note = 'Same as question '.($j + 1).' in this list.';
                        break;
                    }
                }
                if ($status === 'new') {
                    $m = $this->bank->matches($checked, $scope);
                    if ($m['same']) {
                        $status = 'same';
                        $note = 'Already in the bank: “'.$this->bank->short($m['same']).'”';
                    } elseif ($m['similar']) {
                        $status = 'similar';
                        $note = 'Very similar to “'.$this->bank->short($m['similar'][0]['question']).'” ('.(int) round($m['similar'][0]['score'] * 100).'% alike)';
                    }
                    $seen[$i] = [$fp, $kw, $checked['type'], $checked['type'] === 'mcq' ? $checked['options'] : []];
                }
            }
            $out[] = [...$row, 'row' => $i + 1, 'status' => $status, 'note' => $note, 'issues' => array_values(array_unique($issues)), 'include' => $status === 'new'];
        }

        return $out;
    }

    /** @return array{0: ?int, 1: string} answer index (MCQ / true-false) and written answer */
    private function answer(string $type, string $correct, string $answer, array $options): array
    {
        $c = strtolower(trim($correct));
        if ($type === 'mcq') {
            if (preg_match('/^\(?([a-f])\)?\.?$/', $c, $m)) {
                return [ord($m[1]) - 97, $answer];
            }
            if (ctype_digit($c) && (int) $c >= 1) {
                return [(int) $c - 1, $answer];
            }
            foreach ($options as $k => $o) {
                if ($c !== '' && (strtolower(trim($o['text'] ?? '')) === $c || trim($o['text_ur'] ?? '') === trim($correct))) {
                    return [$k, $answer];
                }
            }

            return [null, $answer];
        }
        if ($type === 'true_false') {
            return [in_array($c, ['true', 't', 'yes', 'درست', 'صحیح'], true) ? 0 : (in_array($c, ['false', 'f', 'no', 'غلط'], true) ? 1 : null), $answer];
        }

        return [null, $answer !== '' ? $answer : $correct];
    }

    /* ------------------------------------------------------------------ Saving */

    /**
     * Saves the ticked rows. Repeats and "already in the bank" are always skipped; very similar ones are
     * saved because the person ticked them. Missing chapters/topics named in the file are created.
     *
     * @return array{added: int, skipped: int, failed: list<string>}
     */
    public function import(array $rows, array $defaults, int $scope, User $by): array
    {
        $reviewed = $this->review($rows, $defaults, $scope);
        $added = 0;
        $skipped = 0;
        $failed = [];
        foreach ($reviewed as $k => $r) {
            if (empty($rows[$k]['include'])) {
                continue;
            }
            if (in_array($r['status'], ['same', 'repeat', 'fix'], true)) {
                $skipped++;
                if ($r['status'] === 'fix') {
                    $failed[] = "Question {$r['row']}: ".implode(' ', $r['issues']);
                }

                continue;
            }
            try {
                if ($r['new_chapter']) {
                    $r['chapter_id'] = BankChapter::query()->firstOrCreate(['institution_id' => $scope ?: null, 'subject_id' => $r['subject_id'], 'level' => $r['level'], 'title' => $r['new_chapter']], ['number' => 0])->id;
                }
                if ($r['new_topic'] && $r['chapter_id']) {
                    $r['topic_id'] = BankTopic::query()->firstOrCreate(['chapter_id' => $r['chapter_id'], 'title' => $r['new_topic']])->id;
                }
                $data = $this->bank->validateData($r, $scope);
                $data['force'] = true; // very similar ones were ticked by the person
                $this->bank->save($data, $scope, $by, null, 'import', 'approved');
                $added++;
            } catch (ValidationException $e) {
                $skipped++;
                $failed[] = "Question {$r['row']}: ".collect($e->errors())->flatten()->first();
            }
        }

        return ['added' => $added, 'skipped' => $skipped, 'failed' => array_slice($failed, 0, 20)];
    }

    /* ------------------------------------------------------------------ Template */

    public function template(string $format): StreamedResponse
    {
        $xlsx = $format !== 'csv';

        return response()->streamDownload(function () use ($xlsx) {
            $w = $xlsx ? new XlsxWriter : new CsvWriter;
            $w->openToFile('php://output');
            $w->addRow(Row::fromValues(array_values(self::COLUMNS)));
            $w->addRow(Row::fromValues(['MCQ', 'Which gas do plants take in for photosynthesis?', '', 'Oxygen', 'Carbon dioxide', 'Nitrogen', 'Hydrogen', 'B', '', '', '1', 'Easy', 'Plants', 'Photosynthesis', '', '']));
            $w->addRow(Row::fromValues(['Short', 'Define photosynthesis.', 'ضیائی تالیف کی تعریف کریں۔', '', '', '', '', '', 'The process by which green plants make food using sunlight.', '', '2', 'Easy', 'Plants', '', '', '']));
            $w->addRow(Row::fromValues(['True/False', 'Roots absorb water from the soil.', '', '', '', '', '', 'True', '', '', '1', 'Easy', 'Plants', '', '', '']));
            $w->addRow(Row::fromValues(['Fill in the blank', 'Water boils at ____ °C.', '', '', '', '', '', '', '100', '', '1', 'Easy', 'Matter', '', '', '']));
            $w->addRow(Row::fromValues(['Long', 'Describe the parts of a plant and the work of each part.', '', '', '', '', '', '', '', '', '5', 'Medium', 'Plants', '', '', '']));
            $w->close();
        }, 'question-bank-template.'.($xlsx ? 'xlsx' : 'csv'));
    }
}
