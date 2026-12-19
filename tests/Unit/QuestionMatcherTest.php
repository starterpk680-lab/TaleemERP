<?php

namespace Tests\Unit;

use App\Modules\QuestionBank\QuestionMatcher as M;
use PHPUnit\Framework\TestCase;

class QuestionMatcherTest extends TestCase
{
    private function sim(string $a, string $b, array $oa = [], array $ob = []): float
    {
        return M::similarity(M::keywords($a), M::keywords($b), $oa, $ob);
    }

    public function test_exact_copy_ignores_case_spaces_punctuation_and_tags(): void
    {
        $this->assertSame(M::fingerprint('Define <b>photosynthesis</b>.'), M::fingerprint('  define   PHOTOSYNTHESIS ? '));
        $this->assertNotSame(M::fingerprint('Add 2 + 3'), M::fingerprint('Add 3 + 4')); // numbers matter
    }

    public function test_same_question_asked_differently(): void
    {
        $this->assertGreaterThanOrEqual(M::SAME, $this->sim('Define photosynthesis.', 'What is meant by photosynthesis?'));
        $this->assertGreaterThanOrEqual(M::SAME, $this->sim('What is a cell?', 'Define the term cell.'));
        $this->assertGreaterThanOrEqual(M::SAME, $this->sim('Write a short note on the water cycle.', 'Explain water cycle briefly.'));
        $this->assertGreaterThanOrEqual(M::SAME, $this->sim('Name the parts of a plant.', 'What are the different parts of plants?'));
        $this->assertGreaterThanOrEqual(M::SAME, $this->sim('Who was the founder of Pakistan?', 'Founder of Pakistan was who?'));
    }

    public function test_related_but_different_questions_are_only_similar_or_different(): void
    {
        $s = $this->sim('Define photosynthesis.', 'Explain the process of photosynthesis in plants.');
        $this->assertLessThan(M::SAME, $s);
        $this->assertLessThan(M::SIMILAR, $this->sim('What is photosynthesis?', 'What is respiration?'));
        $this->assertLessThan(M::SAME, $this->sim('Define water.', 'Write the importance of water.')); // a different question
        $this->assertGreaterThanOrEqual(M::SIMILAR, $this->sim('Define photosynthesis.', 'Explain photosynthesis in green plants.'));
        $this->assertLessThan(M::SIMILAR, $this->sim('Define photosynthesis.', 'Which gas do plants take in for photosynthesis?')); // just shares a word
        $this->assertLessThan(M::SIMILAR, $this->sim('Find the area of a square of side 4 cm.', 'Find the area of a circle of radius 4 cm.'));
    }

    public function test_urdu_spelling_variants_and_framing(): void
    {
        $this->assertSame(M::fingerprint(null, 'پاکستان کا دارالحکومت کیا ہے؟'), M::fingerprint(null, 'پاكستان كا دارالحكومت كيا ہے'));
        $this->assertGreaterThanOrEqual(M::SAME, M::similarity(M::keywords(null, 'ضیائی تالیف کی تعریف کریں۔'), M::keywords(null, 'ضیائی تالیف سے کیا مراد ہے؟')));
    }

    public function test_mcq_options_are_compared_too(): void
    {
        $a = [['text' => 'Cow'], ['text' => 'Hen'], ['text' => 'Fish'], ['text' => 'Frog']];
        $b = [['text' => 'Whale'], ['text' => 'Shark'], ['text' => 'Crow'], ['text' => 'Snake']];
        $this->assertGreaterThanOrEqual(M::SAME, $this->sim('Which of these is a mammal?', 'Which one is a mammal?', $a, $a));
        $this->assertLessThan(M::SAME, $this->sim('Which of these is a mammal?', 'Which one is a mammal?', $a, $b));
        $this->assertNotSame(M::fingerprint('Which is a mammal?', null, $a), M::fingerprint('Which is a mammal?', null, $b));
    }
}
