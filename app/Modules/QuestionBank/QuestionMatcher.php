<?php

namespace App\Modules\QuestionBank;

/**
 * Finds the same question even when it is asked differently, without any AI service:
 *
 *  - fingerprint(): the exact question, ignoring case, spaces, punctuation, HTML and Urdu spelling variants;
 *  - keywords(): the meaning words only. Question framing ("what is", "define", "explain", "write a note on",
 *    "کیا ہے", "تعریف کریں" …) and filler words are dropped, simple plurals and -ing/-ed endings are trimmed,
 *    and the words are sorted, so word order does not matter;
 *  - similarity(): how much two keyword sets overlap (0–1). For MCQs the options are compared too.
 *
 * "Define photosynthesis." and "What is meant by photosynthesis?" have the same keywords → duplicate.
 * "Explain the process of photosynthesis." shares most of them → flagged as similar for a person to decide.
 */
class QuestionMatcher
{
    /** At or above this, the question is treated as the same one asked differently. */
    public const SAME = 0.85;

    /** At or above this, it is shown as "very similar" (a person decides). */
    public const SIMILAR = 0.6;

    /** Words that frame the question or carry no meaning on their own (English). */
    private const STOP_EN = [
        'a', 'an', 'the', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 'am', 'of', 'to', 'in', 'on', 'at', 'for', 'by', 'with', 'from', 'into',
        'and', 'or', 'but', 'as', 'it', 'its', 'this', 'that', 'these', 'those', 'there', 'their', 'them', 'they', 'his', 'her', 'he', 'she', 'you',
        'your', 'we', 'our', 'i', 'me', 'my', 'do', 'does', 'did', 'can', 'could', 'will', 'would', 'shall', 'should', 'may', 'might', 'must', 'has',
        'have', 'had', 'not', 'no', 'yes', 'if', 'so', 'than', 'then', 'also', 'any', 'some', 'all', 'each', 'about', 'between', 'its', 'own',
        // question framing
        'what', 'which', 'who', 'whom', 'whose', 'when', 'where', 'why', 'how', 'define', 'definition', 'defined', 'explain', 'explained', 'describe',
        'described', 'discuss', 'elaborate', 'write', 'state', 'give', 'mention', 'list', 'name', 'identify', 'briefly', 'brief', 'short', 'shortly',
        'detail', 'detailed', 'details', 'note', 'notes', 'meant', 'mean', 'meaning', 'term', 'terms', 'understand', 'understood', 'following', 'below',
        'above', 'statement', 'question', 'answer', 'correct', 'right', 'choose', 'select', 'tick', 'option', 'options', 'fill', 'blank', 'blanks',
        'true', 'false', 'kind', 'type', 'types', 'example', 'examples', 'e', 'g', 'eg', 'etc', 'please', 'one', 'word', 'words', 'sentence', 'sentences',
        'concept', 'idea', 'called', 'known', 'refer', 'refers', 'referred', 'different', 'various', 'main', 'important', 'major', 'basic',
        'kinds',
    ];

    /** Urdu framing and filler words (after spelling is normalised). */
    private const STOP_UR = [
        'کیا', 'ہے', 'ہیں', 'تھا', 'تھے', 'تھی', 'ہو', 'ہوتا', 'ہوتی', 'ہوتے', 'کی', 'کے', 'کا', 'کو', 'میں', 'سے', 'پر', 'تک', 'اور', 'یا', 'بھی', 'نہ',
        'نہیں', 'یہ', 'وہ', 'اس', 'ان', 'جو', 'جس', 'جن', 'کون', 'کونسا', 'کونسی', 'کیوں', 'کیسے', 'کب', 'کہاں', 'کتنے', 'کتنی', 'کریں', 'کیجئے',
        'کیجیے', 'لکھیں', 'لکھئے', 'لکھیے', 'بیان', 'وضاحت', 'تعریف', 'مراد', 'مختصر', 'تفصیل', 'تفصیلی', 'جواب', 'سوال', 'درست', 'صحیح', 'غلط',
        'خالی', 'جگہ', 'پر', 'کریں', 'دیں', 'دیجئے', 'نوٹ', 'مندرجہ', 'ذیل', 'ایک', 'لفظ', 'جملہ', 'جملے', 'گا', 'گی', 'گے', 'والا', 'والی', 'والے',
    ];

    /** Normalised text: lower case, Urdu letter variants unified, marks/punctuation removed, digits as 0-9. */
    public static function normalize(?string $text): string
    {
        $t = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</li>', '</p>'], ' ', (string) $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = mb_strtolower($t, 'UTF-8');
        // Arabic/Urdu letter variants → the Urdu letter; remove zer/zabar/pesh etc. and tatweel.
        $t = strtr($t, ['ي' => 'ی', 'ى' => 'ی', 'ئ' => 'ی', 'ك' => 'ک', 'ة' => 'ہ', 'ۀ' => 'ہ', 'ه' => 'ہ', 'ھ' => 'ہ', 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ؤ' => 'و', 'ـ' => '']);
        $t = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u', '', $t) ?? $t;
        // Urdu/Arabic digits → 0-9 (numbers matter in maths: 2+3 is not 3+4).
        $t = strtr($t, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        // Keep letters, digits and maths signs; everything else becomes a space.
        $t = preg_replace('/[^\p{L}\p{N}+\-*\/=<>%^×÷√]+/u', ' ', $t) ?? $t;

        return trim(preg_replace('/\s+/u', ' ', $t) ?? $t);
    }

    /** Same question exactly (any spacing, case, punctuation or Urdu spelling). MCQ options are part of it. */
    public static function fingerprint(?string $text, ?string $textUr = null, array $options = []): string
    {
        $opts = collect($options)->map(fn ($o) => self::normalize(is_array($o) ? ($o['text'] ?? '').' '.($o['text_ur'] ?? '') : (string) $o))->filter()->sort()->implode('|');

        return sha1(self::normalize($text).'#'.self::normalize($textUr).'#'.$opts);
    }

    /** @return list<string> meaning words, unique and sorted */
    public static function tokens(?string $text, ?string $textUr = null): array
    {
        static $stop = null;
        $stop ??= array_fill_keys(array_merge(self::STOP_EN, array_map(fn ($w) => self::normalize($w), self::STOP_UR)), true);
        $out = [];
        foreach (explode(' ', self::normalize($text.' '.$textUr)) as $w) {
            if ($w === '' || isset($stop[$w])) {
                continue;
            }
            $w = self::stem($w);
            if ($w !== '' && ! isset($stop[$w]) && (mb_strlen($w) > 1 || is_numeric($w))) {
                $out[$w] = true;
            }
        }
        $words = array_keys($out);
        sort($words, SORT_STRING);

        return $words;
    }

    public static function keywords(?string $text, ?string $textUr = null): string
    {
        return mb_substr(implode(' ', self::tokens($text, $textUr)), 0, 600);
    }

    /** Light English stemming: plurals and -ing/-ed, without breaking words like "photosynthesis" or "glass". */
    private static function stem(string $w): string
    {
        if (! preg_match('/^[a-z]+$/', $w) || strlen($w) < 5) {
            return $w;
        }
        foreach (['ing' => 6, 'ed' => 6] as $end => $min) {
            if (strlen($w) >= $min && str_ends_with($w, $end) && ! str_ends_with($w, 'eed')) {
                return substr($w, 0, -strlen($end));
            }
        }
        if (str_ends_with($w, 'ies')) {
            return substr($w, 0, -3).'y';
        }
        if (str_ends_with($w, 'es') && preg_match('/(sh|ch|x|ss)es$/', $w)) {
            return substr($w, 0, -2);
        }
        if (str_ends_with($w, 's') && ! preg_match('/(ss|is|us|ys|as)$/', $w)) {
            return substr($w, 0, -1);
        }

        return $w;
    }

    /** Overlap of two keyword lists (0–1): shared words ÷ all words, or 0.65 when one list sits inside the other. */
    public static function overlap(string $a, string $b): float
    {
        $x = $a === '' ? [] : array_flip(explode(' ', $a));
        $y = $b === '' ? [] : array_flip(explode(' ', $b));
        if (! $x || ! $y) {
            return 0.0;
        }
        $shared = count(array_intersect_key($x, $y));
        $jaccard = $shared / (count($x) + count($y) - $shared);
        // One question's words all inside the other's ("Define photosynthesis" inside "Explain photosynthesis
        // in plants") is very similar, but never "the same" on its own: capped below SAME.
        // Only when the two are of a like size: a one-word definition is not "very similar" to every
        // longer question that happens to use that word.
        $small = min(count($x), count($y));
        $contained = max(count($x), count($y)) <= 2 * $small + 1 ? $shared / $small : 0.0;

        return max($jaccard, 0.65 * $contained);
    }

    /**
     * How alike two questions are (0–1). MCQs compare their options too, so two MCQs with the same
     * stem but different options ("Which is a mammal?") are not counted as the same question.
     */
    public static function similarity(string $keywordsA, string $keywordsB, array $optionsA = [], array $optionsB = []): float
    {
        $text = self::overlap($keywordsA, $keywordsB);
        if ($optionsA && $optionsB) {
            $kw = fn (array $opts) => implode(' ', self::tokens(collect($opts)->map(fn ($o) => is_array($o) ? ($o['text'] ?? '').' '.($o['text_ur'] ?? '') : (string) $o)->implode(' ')));

            return round(0.7 * $text + 0.3 * self::overlap($kw($optionsA), $kw($optionsB)), 3);
        }

        return round($text, 3);
    }
}
