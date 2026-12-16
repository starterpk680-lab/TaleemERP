<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Subject;
use App\Models\Exams\QuestionPaper;
use App\Models\Institution;
use App\Models\QuestionBank\BankChapter;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankSubject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaperGeneratorTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private int $science;

    private array $chapters = [];

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->science = BankSubject::query()->where('slug', 'general-science')->value('id');
        foreach ([1 => 'Plants', 2 => 'Animals', 3 => 'Matter'] as $no => $title) {
            $this->chapters[$no] = BankChapter::query()->create(['subject_id' => $this->science, 'level' => 5, 'number' => $no, 'title' => $title])->id;
        }
    }

    private function url(string $p = ''): string
    {
        return '/app/al-noor/question-papers'.($p ? "/{$p}" : '');
    }

    /** A bank question straight in the table (the duplicate check is tested elsewhere). */
    private function bq(array $over = []): BankQuestion
    {
        $i = ++$this->n;
        $type = $over['type'] ?? 'short';

        return BankQuestion::query()->create([
            'institution_id' => null, 'scope_key' => 0, 'subject_id' => $this->science, 'level' => 5, 'chapter_id' => $this->chapters[1], 'type' => $type,
            'difficulty' => 'medium', 'marks' => 2, 'text' => "Question number {$i}", 'status' => 'approved', 'source' => 'platform', 'fingerprint' => sha1("q{$i}"), 'keywords' => "q{$i}",
            ...($type === 'mcq' ? ['options' => [['text' => 'A'.$i, 'text_ur' => ''], ['text' => 'B'.$i, 'text_ur' => ''], ['text' => 'C'.$i, 'text_ur' => ''], ['text' => 'D'.$i, 'text_ur' => '']], 'answer_index' => 2] : []),
            ...$over,
        ]);
    }

    private function request(array $over = []): array
    {
        return ['title' => 'Class 5 Science', 'bank_subject_id' => $this->science, 'bank_level' => 5, 'chapters' => [], 'mix' => 'any', 'avoid_days' => 90, 'source' => 'all',
            'versions' => 1, 'version_mode' => 'shuffle', 'sections' => [['type' => 'mcq', 'count' => 4, 'marks' => 1], ['type' => 'short', 'count' => 3, 'marks' => 2]], ...$over];
    }

    public function test_it_generates_a_paper_from_the_chosen_chapters_and_skips_recently_used_questions(): void
    {
        foreach ($this->chapters as $no => $ch) {
            foreach (range(1, 3) as $_) {
                $this->bq(['type' => 'mcq', 'chapter_id' => $ch]);
                $this->bq(['type' => 'short', 'chapter_id' => $ch]);
            }
        }
        // Another school's question is never used.
        [$other] = $this->makeInstitution('Other School', 'other');
        $this->bq(['type' => 'short', 'chapter_id' => $this->chapters[1], 'institution_id' => $other->id, 'scope_key' => $other->id, 'text' => 'Secret question']);

        $this->actingAs($this->owner)->get($this->url('generate'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/question-papers/generate'));
        $this->actingAs($this->owner)->getJson($this->url('bank/chapters').'?subject='.$this->science.'&level=5')->assertOk()
            ->assertJsonCount(3, 'chapters')->assertJsonPath('chapters.0.counts.mcq', 3)->assertJsonPath('chapters.0.counts.short', 3);

        // Chapters 1 and 2 only.
        $r = $this->actingAs($this->owner)->postJson($this->url('generate'), $this->request(['chapters' => [$this->chapters[1], $this->chapters[2]]]))->assertOk();
        $paper = QuestionPaper::query()->findOrFail($r->json('papers.0.id'));
        $this->assertSame($this->school->id, $paper->institution_id);
        $this->assertCount(2, $paper->content['sections']);
        $this->assertCount(4, $paper->content['sections'][0]['questions']);
        $this->assertCount(3, $paper->content['sections'][1]['questions']);
        $this->assertEquals(10, $paper->total_marks);
        $ids = collect($paper->content['sections'])->flatMap(fn ($s) => collect($s['questions'])->pluck('bank_id'));
        $used = BankQuestion::query()->whereIn('id', $ids)->get();
        $this->assertTrue($used->every(fn ($q) => in_array($q->chapter_id, [$this->chapters[1], $this->chapters[2]], true) && $q->scope_key === 0));
        // Spread over both chapters, and the MCQ answer travels with the question.
        $this->assertCount(2, $used->pluck('chapter_id')->unique());
        $mcq = $paper->content['sections'][0]['questions'][0];
        $this->assertSame(2, $mcq['answer_index']);
        $this->assertSame(7, DB::table('qb_question_usage')->where('institution_id', $this->school->id)->count());

        // The next paper from the same chapters avoids the 7 just used while others remain (12 in those chapters).
        $r2 = $this->actingAs($this->owner)->postJson($this->url('generate'), $this->request(['chapters' => [$this->chapters[1], $this->chapters[2]], 'sections' => [['type' => 'mcq', 'count' => 2, 'marks' => 1], ['type' => 'short', 'count' => 3, 'marks' => 2]]]))->assertOk();
        $ids2 = collect(QuestionPaper::query()->findOrFail($r2->json('papers.0.id'))->content['sections'])->flatMap(fn ($s) => collect($s['questions'])->pluck('bank_id'));
        $this->assertCount(0, $ids2->intersect($ids));

        // Asking for more than the bank has: makes what it can and says so.
        $r3 = $this->actingAs($this->owner)->postJson($this->url('generate'), $this->request(['sections' => [['type' => 'long', 'count' => 2, 'marks' => 5], ['type' => 'mcq', 'count' => 1, 'marks' => 1]]]))->assertOk();
        $this->assertStringContainsString('Only 0', $r3->json('warnings.0'));
        // Nothing at all: refused.
        $this->actingAs($this->owner)->postJson($this->url('generate'), $this->request(['sections' => [['type' => 'long', 'count' => 2, 'marks' => 5]]]))->assertStatus(422)->assertJsonValidationErrors('sections');
        // Chapters of another subject are refused.
        $math = BankChapter::query()->create(['subject_id' => BankSubject::query()->where('slug', 'mathematics')->value('id'), 'level' => 5, 'number' => 1, 'title' => 'Numbers'])->id;
        $this->actingAs($this->owner)->postJson($this->url('generate'), $this->request(['chapters' => [$math]]))->assertStatus(422)->assertJsonValidationErrors('chapters');
    }

    public function test_versions_shuffle_the_same_questions_or_use_different_ones(): void
    {
        foreach (range(1, 8) as $_) {
            $this->bq(['type' => 'mcq']);
        }
        $r = $this->actingAs($this->owner)->postJson($this->url('generate'), $this->request(['versions' => 3, 'sections' => [['type' => 'mcq', 'count' => 4, 'marks' => 1]]]))->assertOk()->assertJsonCount(3, 'papers');
        $papers = QuestionPaper::query()->whereIn('id', collect($r->json('papers'))->pluck('id'))->orderBy('id')->get();
        $this->assertSame(['A', 'B', 'C'], $papers->pluck('version')->all());
        $sets = $papers->map(fn ($p) => collect($p->content['sections'][0]['questions'])->pluck('bank_id')->sort()->values()->all());
        $this->assertSame($sets[0], $sets[1]);
        $this->assertSame($sets[0], $sets[2]);
        // Options may move, but the marked answer still points at the right option ("C…").
        foreach ($papers as $p) {
            foreach ($p->content['sections'][0]['questions'] as $q) {
                $this->assertStringStartsWith('C', $q['options'][$q['answer_index']]['text']);
            }
        }

        $r = $this->actingAs($this->owner)->postJson($this->url('generate'), $this->request(['versions' => 2, 'version_mode' => 'different', 'avoid_days' => 0, 'sections' => [['type' => 'mcq', 'count' => 4, 'marks' => 1]]]))->assertOk();
        [$a, $b] = collect($r->json('papers'))->map(fn ($p) => collect(QuestionPaper::query()->find($p['id'])->content['sections'][0]['questions'])->pluck('bank_id'))->all();
        $this->assertCount(0, $a->intersect($b));
    }

    public function test_editor_replaces_adds_and_saves_questions_to_the_bank(): void
    {
        $one = $this->bq(['type' => 'short', 'chapter_id' => $this->chapters[1]]);
        $two = $this->bq(['type' => 'short', 'chapter_id' => $this->chapters[1]]);
        $this->bq(['type' => 'mcq']);
        $base = ['subject' => $this->science, 'level' => 5];

        // Quick replace gives another question of the same type, never one already on the paper.
        $this->actingAs($this->owner)->getJson($this->url('bank/swap').'?'.http_build_query($base + ['type' => 'short', 'like' => $one->id, 'exclude' => $one->id]))
            ->assertOk()->assertJsonPath('question.bank_id', $two->id)->assertJsonPath('question.question.type', 'short');
        $this->actingAs($this->owner)->getJson($this->url('bank/swap').'?'.http_build_query($base + ['type' => 'short', 'exclude' => "{$one->id},{$two->id}"]))->assertNotFound();
        // The list for "Choose" / "Add from bank".
        $this->actingAs($this->owner)->getJson($this->url('bank/questions').'?'.http_build_query($base + ['type' => 'short']))->assertOk()->assertJsonPath('total', 2);
        $this->actingAs($this->owner)->getJson($this->url('bank/questions').'?'.http_build_query($base))->assertOk()->assertJsonPath('total', 3);

        // A blank paper for class "Class 5" and subject "Science" finds its bank subject and level on its own.
        [$class, $subject] = app(TenantContext::class)->runAs($this->school, fn () => [
            SchoolClass::query()->create(['name' => 'Class 5', 'sort_order' => 5]),
            Subject::query()->create(['name' => 'Science', 'code' => 'SCI', 'type' => 'theory']),
        ]);
        $this->actingAs($this->owner)->post($this->url(), ['title' => 'Test', 'class_id' => $class->id, 'subject_id' => $subject->id]);
        $paper = QuestionPaper::query()->latest('id')->firstOrFail();
        $this->actingAs($this->owner)->get($this->url($paper->id))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/question-papers/edit')
            ->where('paper.bank.subject_id', $this->science)->where('paper.bank.level', 5)->where('can.save_to_bank', true));

        // Saving the paper keeps the bank link and counts the question as used.
        $section = ['id' => 'sec1', 'title' => 'A', 'questions' => [['id' => 'qq1', 'type' => 'short', 'marks' => 2, 'text' => 'Question number 1', 'bank_id' => $one->id, 'answer' => 'An answer']]];
        $this->actingAs($this->owner)->putJson($this->url($paper->id), ['title' => 'Test', 'header' => [], 'content' => ['sections' => [$section]], 'bank_subject_id' => $this->science, 'bank_level' => 5])->assertOk();
        $paper->refresh();
        $this->assertSame($one->id, $paper->content['sections'][0]['questions'][0]['bank_id']);
        $this->assertSame('An answer', $paper->content['sections'][0]['questions'][0]['answer']);
        $this->assertSame(1, (int) DB::table('qb_question_usage')->where('question_id', $one->id)->value('used_count'));

        // A teacher's own question goes into the school bank; the same one again is refused.
        $teacher = $this->makeStaff($this->school, 'teacher');
        $own = ['subject_id' => $this->science, 'level' => 5, 'chapter_id' => $this->chapters[2], 'difficulty' => 'easy', 'question' => ['type' => 'mcq', 'marks' => 1, 'text' => 'Which animal gives us wool?', 'options' => [['text' => 'Sheep'], ['text' => 'Cow']], 'answer_index' => 0]];
        $id = $this->actingAs($teacher)->postJson($this->url('bank/save'), $own)->assertOk()->json('bank_id');
        $saved = BankQuestion::query()->findOrFail($id);
        $this->assertSame($this->school->id, $saved->scope_key);
        $this->assertSame('paper', $saved->source);
        $this->actingAs($teacher)->postJson($this->url('bank/save'), $own)->assertStatus(422)->assertJsonValidationErrors('duplicate');
        $this->actingAs($teacher)->postJson($this->url('bank/save'), ['question' => ['type' => 'matching']] + $own)->assertStatus(422);
    }
}
