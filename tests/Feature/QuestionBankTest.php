<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\QuestionBank\BankChapter;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankSubject;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuestionBankTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private int $science;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->science = BankSubject::query()->where('slug', 'general-science')->value('id');
    }

    private function url(string $p = ''): string
    {
        return '/app/al-noor/question-bank'.($p ? "/{$p}" : '');
    }

    private function q(array $over = []): array
    {
        return ['subject_id' => $this->science, 'level' => 5, 'type' => 'short', 'difficulty' => 'easy', 'marks' => 2, 'text' => 'Define photosynthesis.', ...$over];
    }

    public function test_super_admin_builds_the_shared_bank_without_duplicates(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/question-bank/chapters', ['subject_id' => $this->science, 'level' => 5, 'number' => 3, 'title' => 'Plants'])->assertSessionHasNoErrors();
        $chapter = BankChapter::query()->firstOrFail();
        $this->actingAs($admin)->post('/admin/question-bank', $this->q(['chapter_id' => $chapter->id]))->assertSessionHasNoErrors();

        // The same question again, asked differently, is refused.
        $this->actingAs($admin)->post('/admin/question-bank', $this->q(['text' => 'What is meant by <b>photosynthesis</b>?']))->assertSessionHasErrors('duplicate');
        // A very similar one needs "save anyway".
        $this->actingAs($admin)->post('/admin/question-bank', $this->q(['text' => 'Explain photosynthesis in plants.']))->assertSessionHasErrors('similar');
        $this->actingAs($admin)->post('/admin/question-bank', $this->q(['text' => 'Explain photosynthesis in plants.', 'force' => true]))->assertSessionHasNoErrors();
        // The live check while typing says the same.
        $this->actingAs($admin)->postJson('/admin/question-bank/check', $this->q(['text' => 'define PHOTOSYNTHESIS']))->assertOk()->assertJsonPath('same.shared', true);

        // MCQs need options and a correct answer.
        $this->actingAs($admin)->post('/admin/question-bank', $this->q(['type' => 'mcq', 'text' => 'Which gas do plants take in?', 'options' => [['text' => 'Oxygen'], ['text' => 'Carbon dioxide']]]))->assertSessionHasErrors('answer_index');
        $this->actingAs($admin)->post('/admin/question-bank', $this->q(['type' => 'mcq', 'text' => 'Which gas do plants take in?', 'options' => [['text' => 'Oxygen'], ['text' => 'Carbon dioxide'], ['text' => '']], 'answer_index' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(2, count(BankQuestion::query()->where('type', 'mcq')->sole()->options));

        $this->actingAs($admin)->get('/admin/question-bank')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/question-bank/index')
            ->where('summary.total', 3)->where('summary.mcq', 1)->has('questions.data', 3));
        // Schools cannot open the platform bank.
        $this->actingAs($this->owner)->get('/admin/question-bank')->assertNotFound();
    }

    public function test_school_uses_the_shared_bank_and_adds_its_own(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/question-bank', $this->q())->assertSessionHasNoErrors();
        $shared = BankQuestion::query()->sole();

        // The school sees the shared question but cannot change it, and cannot add it again.
        $this->actingAs($this->owner)->get($this->url())->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/question-bank/index')
            ->where('summary.total', 1)->where('questions.data.0.source', 'shared')->where('questions.data.0.editable', false));
        $this->actingAs($this->owner)->put($this->url($shared->id), $this->q(['text' => 'Changed']))->assertNotFound();
        $this->actingAs($this->owner)->delete($this->url($shared->id))->assertNotFound();
        $this->actingAs($this->owner)->post($this->url(), $this->q(['text' => 'What is photosynthesis?']))->assertSessionHasErrors('duplicate');

        // A teacher adds a question: usable at once (no approval, no review label), and it quietly reaches the platform.
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($teacher)->post($this->url(), $this->q(['text' => 'Name the parts of a flower.', 'marks' => 3]))->assertSessionHasNoErrors();
        $own = BankQuestion::query()->where('scope_key', $this->school->id)->sole();
        $this->assertSame(['approved', 'pending'], [$own->status, $own->share_status]);
        $this->actingAs($teacher)->get($this->url())->assertInertia(fn (Assert $p) => $p->where('summary.own', 1)->where('questions.data.0.status', 'approved'));
        // The teacher can correct their own question, but cannot delete it.
        $this->actingAs($teacher)->put($this->url($own->id), $this->q(['text' => 'Name the four parts of a flower.', 'marks' => 3]))->assertSessionHasNoErrors();
        $this->actingAs($teacher)->delete($this->url($own->id))->assertForbidden();

        // Another school sees only the shared bank, not Al-Noor's own question.
        [, $otherOwner] = $this->makeInstitution('City School', 'city');
        $this->actingAs($otherOwner)->get('/app/city/question-bank')->assertInertia(fn (Assert $p) => $p->where('summary.total', 1));

        // The platform corrects it, then adds it: the shared copy has the fix, the school's copy is unchanged.
        $this->actingAs($admin)->get('/admin/question-bank?tab=requests')->assertInertia(fn (Assert $p) => $p->where('requestCount', 1)->where('requests.0.school', 'Al-Noor School'));
        $this->actingAs($admin)->post("/admin/question-bank/requests/{$own->id}?decision=approve&edited=1", $this->q(['text' => 'Name the four main parts of a flower.', 'marks' => 4]))->assertSessionHasNoErrors();
        $this->assertSame('approved', $own->fresh()->share_status);
        $this->assertSame('Name the four parts of a flower.', $own->fresh()->text);
        $this->assertSame(4.0, BankQuestion::query()->where('scope_key', 0)->where('source', 'school')->sole()->marks);
        $this->actingAs($otherOwner)->get('/app/city/question-bank')->assertInertia(fn (Assert $p) => $p->where('summary.total', 2));

        // Declining just closes it for the platform; the school keeps using its question.
        $this->actingAs($teacher)->post($this->url(), $this->q(['text' => 'Why do plants need sunlight?']))->assertSessionHasNoErrors();
        $second = BankQuestion::query()->where('scope_key', $this->school->id)->latest('id')->first();
        $this->actingAs($admin)->post("/admin/question-bank/requests/{$second->id}", ['decision' => 'reject'])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'rejected'], [$second->fresh()->status, $second->fresh()->share_status]);
    }

    public function test_school_chapters_and_levels_from_class_names(): void
    {
        $this->assertSame(5, BankQuestion::levelOf('Class 5'));
        $this->assertSame(5, BankQuestion::levelOf('Grade 5-A'));
        $this->assertSame(8, BankQuestion::levelOf('8th'));
        $this->assertSame(-1, BankQuestion::levelOf('Nursery'));
        $this->assertSame(0, BankQuestion::levelOf('KG'));
        $this->assertSame(11, BankQuestion::levelOf('1st Year (FSc)'));
        $this->assertSame(12, BankQuestion::levelOf('2nd Year'));

        $this->actingAs($this->owner)->post($this->url('chapters'), ['subject_id' => $this->science, 'level' => 5, 'title' => 'Our Environment'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post($this->url('chapters'), ['subject_id' => $this->science, 'level' => 5, 'title' => 'our environment '])->assertSessionHasErrors('title');
        $ch = BankChapter::query()->sole();
        $this->assertSame($this->school->id, $ch->institution_id);
        $this->actingAs($this->owner)->post($this->url('topics'), ['chapter_id' => $ch->id, 'title' => 'Pollution'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->getJson($this->url("chapters?subject={$this->science}&level=5"))->assertOk()->assertJsonPath('chapters.0.title', 'Our Environment')->assertJsonPath('chapters.0.topics.0.title', 'Pollution');
        // Another school does not see this school's chapter.
        [, $otherOwner] = $this->makeInstitution('City School', 'city');
        $this->actingAs($otherOwner)->getJson("/app/city/question-bank/chapters?subject={$this->science}&level=5")->assertJsonCount(0, 'chapters');
    }
}
