<?php

namespace Tests\Feature;

use App\Models\QuestionBank\BankChapter;
use App\Models\QuestionBank\BankQuestion;
use App\Models\QuestionBank\BankSubject;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class QuestionImportTest extends TestCase
{
    private int $science;

    private array $defaults;

    protected function setUp(): void
    {
        parent::setUp();
        $this->science = BankSubject::query()->where('slug', 'general-science')->value('id');
        $this->defaults = ['subject_id' => $this->science, 'level' => 5, 'type' => 'short', 'difficulty' => 'medium', 'marks' => 2];
    }

    public function test_pasted_questions_are_read_and_checked_before_saving(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/question-bank', ['subject_id' => $this->science, 'level' => 5, 'type' => 'short', 'difficulty' => 'easy', 'marks' => 2, 'text' => 'Define photosynthesis.'])->assertSessionHasNoErrors();

        $text = <<<'TXT'
        Chapter 3 test
        1. Which gas do plants take in for photosynthesis?
        a) Oxygen  b) Carbon dioxide*  c) Nitrogen  d) Hydrogen
        2. What is meant by photosynthesis? (3 marks)
        3. Explain photosynthesis in green plants.
        4) Roots absorb water from the soil. (True/False)
        Answer: True
        Q5. Water boils at ____ °C.
        Answer: 100
        6. Which gas do plants take in for photosynthesis?
        (a) Oxygen
        (b) Carbon dioxide
        Answer: b
        7. Which part makes food?
        a) Root b) Leaf
        8. پودوں کے حصوں کے نام لکھیں۔ (2 نمبر)
        TXT;
        $rows = $this->actingAs($admin)->postJson('/admin/question-bank/import/preview', ['defaults' => $this->defaults, 'text' => $text])->assertOk()->json('rows');

        $this->assertCount(8, $rows);
        $this->assertSame(['mcq', 1, 'new'], [$rows[0]['type'], $rows[0]['answer_index'], $rows[0]['status']]);
        $this->assertSame(['same', 3.0], [$rows[1]['status'], (float) $rows[1]['marks']]);   // asked differently, already in the bank
        $this->assertSame('similar', $rows[2]['status']);
        $this->assertSame(['true_false', 0], [$rows[3]['type'], $rows[3]['answer_index']]);
        $this->assertSame(['fill_blank', '100'], [$rows[4]['type'], $rows[4]['answer']]);
        $this->assertSame('repeat', $rows[5]['status']);                                // same as row 1 in this list
        $this->assertSame('fix', $rows[6]['status']);                                   // MCQ without the right option
        $this->assertSame(['new', 'پودوں کے حصوں کے نام لکھیں۔'], [$rows[7]['status'], $rows[7]['text_ur']]);
        $this->assertFalse($rows[2]['include']);
        $this->assertSame(0, BankQuestion::query()->where('source', 'import')->count()); // nothing saved yet

        // The person fixes row 7 on the review screen and ticks the similar one; repeats and "already in the bank" are still skipped.
        $rows[6]['answer_index'] = 1;
        $rows[6]['include'] = true;
        $rows[2]['include'] = true;
        $rows[1]['include'] = true;
        $res = $this->actingAs($admin)->postJson('/admin/question-bank/import', ['defaults' => $this->defaults, 'rows' => $rows])->assertOk()->json();
        $this->assertSame(6, $res['added']);
        $this->assertSame(1, $res['skipped']);
        $this->assertSame(7, BankQuestion::query()->where('scope_key', 0)->count());
    }

    public function test_excel_file_with_chapters_subjects_and_classes(): void
    {
        [$school, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $path = tempnam(sys_get_temp_dir(), 'qb').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        $w->addRow(Row::fromValues(['Type', 'Question', 'Question (Urdu)', 'Option A', 'Option B', 'Option C', 'Option D', 'Correct', 'Answer', 'Explanation', 'Marks', 'Difficulty', 'Chapter', 'Topic', 'Subject', 'Class']));
        $w->addRow(Row::fromValues(['MCQ', 'Which planet is closest to the Sun?', '', 'Venus', 'Mercury', 'Earth', 'Mars', 'B', '', '', '1', 'Easy', 'The Solar System', 'Planets', '', '']));
        $w->addRow(Row::fromValues(['Long', 'Describe the water cycle with a diagram.', '', '', '', '', '', '', '', '', '5', 'Hard', 'Water', '', '', '']));
        $w->addRow(Row::fromValues(['Short', 'What is a fraction?', '', '', '', '', '', '', 'A part of a whole.', '', '2', 'Easy', '', '', 'Mathematics', 'Grade 4']));
        $w->addRow(Row::fromValues(['', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '']));
        $w->close();
        $file = new UploadedFile($path, 'questions.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $rows = $this->actingAs($owner)->post('/app/al-noor/question-bank/import/preview', ['defaults' => $this->defaults, 'file' => $file], ['Accept' => 'application/json'])->assertOk()->json('rows');
        $this->assertCount(3, $rows);
        $this->assertSame([1, 'The Solar System', 'Planets'], [$rows[0]['answer_index'], $rows[0]['new_chapter'], $rows[0]['new_topic']]);
        $this->assertSame(['long', 5.0, 'hard'], [$rows[1]['type'], (float) $rows[1]['marks'], $rows[1]['difficulty']]);
        $this->assertSame([BankSubject::query()->where('slug', 'mathematics')->value('id'), 4], [$rows[2]['subject_id'], $rows[2]['level']]);

        $this->actingAs($owner)->postJson('/app/al-noor/question-bank/import', ['defaults' => $this->defaults, 'rows' => $rows])->assertOk()->assertJsonPath('added', 3);
        // Missing chapters/topics were created in the school's own list; every imported question also reaches the platform.
        $ch = BankChapter::query()->where('title', 'The Solar System')->sole();
        $this->assertSame([$school->id, 1], [$ch->institution_id, $ch->topics()->count()]);
        $this->assertSame(3, BankQuestion::query()->where('scope_key', $school->id)->where('source', 'import')->where('status', 'approved')->where('share_status', 'pending')->count());

        // A file that is not our template is refused with a clear message; teachers without the permission cannot import.
        $bad = UploadedFile::fake()->createWithContent('x.csv', "Name,Age\nAli,9\n");
        $this->actingAs($owner)->post('/app/al-noor/question-bank/import/preview', ['defaults' => $this->defaults, 'file' => $bad], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
        $student = $this->makeStaff($school, 'accountant');
        $this->actingAs($student)->get('/app/al-noor/question-bank/import')->assertForbidden();
        $this->actingAs($owner)->get('/app/al-noor/question-bank/import/template?format=csv')->assertOk();
    }
}
