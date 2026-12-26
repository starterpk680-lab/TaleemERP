<?php

namespace App\Modules\Exams;

use App\Models\Exams\QuestionPaper;
use App\Models\StoredFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Normalises and sanitises question paper JSON coming from the editor.
 * Rich text keeps only b, i, u, sup, sub, br, ul, ol, li (no attributes);
 * Urdu fields are plain text. Images must be files of this institution.
 */
class QuestionPaperContent
{
    private const TAGS = ['b', 'strong', 'i', 'em', 'u', 'sup', 'sub', 'br', 'ul', 'ol', 'li'];

    private const MAX_SECTIONS = 20;

    private const MAX_QUESTIONS = 80;

    public function __construct(private ?int $institutionId) {}

    public static function emptyHeader(string $title = ''): array
    {
        return ['exam_title' => $title, 'time_allowed' => '', 'date' => '', 'show_logo' => true, 'show_student_fields' => true, 'show_answer_lines' => true, 'instructions' => '', 'instructions_ur' => '', 'urdu_first' => false];
    }

    public static function emptyContent(): array
    {
        return ['sections' => [['id' => (string) Str::ulid(), 'title' => 'Section A', 'title_ur' => '', 'instructions' => '', 'instructions_ur' => '', 'questions' => []]]];
    }

    public function header(array $h): array
    {
        return [
            'exam_title' => $this->plain($h['exam_title'] ?? '', 150),
            'time_allowed' => $this->plain($h['time_allowed'] ?? '', 40),
            'date' => $this->plain($h['date'] ?? '', 40),
            'show_logo' => (bool) ($h['show_logo'] ?? true),
            'show_student_fields' => (bool) ($h['show_student_fields'] ?? true),
            // Off when students write on a separate answer sheet (older classes).
            'show_answer_lines' => (bool) ($h['show_answer_lines'] ?? true),
            'instructions' => $this->rich($h['instructions'] ?? '', 2000),
            'instructions_ur' => $this->plain($h['instructions_ur'] ?? '', 2000, true),
            'urdu_first' => (bool) ($h['urdu_first'] ?? false),
        ];
    }

    /** @return array{content: array, total: float} */
    public function content(array $c): array
    {
        $total = 0.0;
        $sections = [];
        $count = 0;
        foreach (array_slice((array) ($c['sections'] ?? []), 0, self::MAX_SECTIONS) as $s) {
            $questions = [];
            foreach ((array) ($s['questions'] ?? []) as $q) {
                if (++$count > self::MAX_QUESTIONS) {
                    break;
                }
                $type = array_key_exists($q['type'] ?? '', QuestionPaper::QUESTION_TYPES) ? $q['type'] : 'short';
                $marks = is_numeric($q['marks'] ?? null) ? max(0, min(999, round((float) $q['marks'], 2))) : 0;
                $item = [
                    'id' => $this->id($q['id'] ?? null), 'type' => $type, 'marks' => $marks,
                    'text' => $this->rich($q['text'] ?? '', 3000), 'text_ur' => $this->plain($q['text_ur'] ?? '', 3000, true),
                    'image' => $this->image($q['image'] ?? null),
                    'lines' => max(0, min(30, (int) ($q['lines'] ?? 0))),
                ];
                if (in_array($type, ['mcq', 'true_false'], true)) {
                    $opts = $type === 'true_false' && empty($q['options']) ? [['text' => 'True', 'text_ur' => 'درست'], ['text' => 'False', 'text_ur' => 'غلط']] : (array) ($q['options'] ?? []);
                    $item['options'] = collect(array_slice($opts, 0, 6))->map(fn ($o) => ['text' => $this->plain($o['text'] ?? '', 300), 'text_ur' => $this->plain($o['text_ur'] ?? '', 300, true)])->values()->all();
                }
                // Link to the bank question it came from (for "Replace") and the answer (not printed on the paper).
                $item['bank_id'] = is_numeric($q['bank_id'] ?? null) && (int) $q['bank_id'] > 0 ? (int) $q['bank_id'] : null;
                $item['custom'] = (bool) ($q['custom'] ?? false);
                $item['answer'] = $this->plain($q['answer'] ?? '', 3000, true);
                $item['answer_index'] = is_numeric($q['answer_index'] ?? null) && (int) $q['answer_index'] >= 0 && (int) $q['answer_index'] < count($item['options'] ?? []) ? (int) $q['answer_index'] : null;
                if ($type === 'matching') {
                    $item['pairs'] = collect(array_slice((array) ($q['pairs'] ?? []), 0, 12))->map(fn ($p) => ['left' => $this->plain($p['left'] ?? '', 200), 'right' => $this->plain($p['right'] ?? '', 200), 'left_ur' => $this->plain($p['left_ur'] ?? '', 200, true), 'right_ur' => $this->plain($p['right_ur'] ?? '', 200, true)])->values()->all();
                }
                $questions[] = $item;
                $total += $marks;
            }
            $sections[] = [
                'id' => $this->id($s['id'] ?? null),
                'title' => $this->plain($s['title'] ?? '', 120), 'title_ur' => $this->plain($s['title_ur'] ?? '', 120, true),
                'instructions' => $this->rich($s['instructions'] ?? '', 1000), 'instructions_ur' => $this->plain($s['instructions_ur'] ?? '', 1000, true),
                'attempt' => $this->plain($s['attempt'] ?? '', 80),
                'questions' => $questions,
            ];
        }

        return ['content' => ['sections' => $sections], 'total' => round($total, 2)];
    }

    public function plain(mixed $v, int $max, bool $multiline = false): string
    {
        $v = html_entity_decode(strip_tags((string) $v), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $v = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}]/u', '', $v) ?? '';
        $v = $multiline ? preg_replace("/\r\n?/", "\n", $v) : preg_replace('/\s+/u', ' ', $v);

        return mb_substr(trim((string) $v), 0, $max);
    }

    /** Allow-list HTML sanitiser for the small rich-text editor. */
    public function rich(mixed $html, int $max): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }
        $html = mb_substr($html, 0, $max * 3);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('__root') ?? $doc->documentElement;
        $out = $root ? $this->walk($root) : '';
        $out = preg_replace('/(<br>\s*){3,}/', '<br><br>', $out) ?? $out;
        $out = preg_replace('/^(<br>)+|(<br>)+$/', '', trim($out)) ?? $out;

        return mb_strlen(strip_tags($out)) > $max ? e(mb_substr(strip_tags($out), 0, $max)) : $out;
    }

    private function walk(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $out .= htmlspecialchars($child->nodeValue ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');

                continue;
            }
            if (! $child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'template', 'svg', 'math'], true)) {
                continue;
            }
            $inner = $this->walk($child);
            $tag = ['strong' => 'b', 'em' => 'i'][$tag] ?? $tag;
            if ($tag === 'br') {
                $out .= '<br>';
            } elseif (in_array($tag, self::TAGS, true)) {
                $out .= "<{$tag}>{$inner}</{$tag}>";
            } elseif (in_array($tag, ['div', 'p'], true)) {
                $out .= ($out !== '' ? '<br>' : '').$inner; // block → line break
            } else {
                $out .= $inner; // unknown tag: keep its text only
            }
        }

        return $out;
    }

    private function id(mixed $v): string
    {
        return is_string($v) && preg_match('/^[A-Za-z0-9_-]{4,40}$/', $v) ? $v : (string) Str::ulid();
    }

    /** Keep an image only if it is a stored image of this institution. */
    private function image(mixed $uuid): ?string
    {
        if (! is_string($uuid) || ! preg_match('/^[0-9A-Za-z-]{20,40}$/', $uuid)) {
            return null;
        }

        return StoredFile::query()->where('uuid', $uuid)->where('institution_id', $this->institutionId)->where('purpose', 'image')->exists() ? $uuid : null;
    }

    /** Base64 data URI for PDF rendering (mPDF cannot use the authenticated file route). */
    public function dataUri(?string $uuid): ?string
    {
        if (! $uuid) {
            return null;
        }
        $f = StoredFile::query()->where('uuid', $uuid)->where('institution_id', $this->institutionId)->first();
        if (! $f || ! Storage::disk($f->disk)->exists($f->path)) {
            return null;
        }

        return 'data:'.$f->mime.';base64,'.base64_encode(Storage::disk($f->disk)->get($f->path));
    }
}
