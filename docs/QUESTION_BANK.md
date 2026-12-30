# Question bank and paper generator

## Plan (light on shared hosting, no paid AI)

| Phase | What | Status |
|---|---|---|
| 1 | Question bank: shared bank (super admin) + each school's bank; summary cards, filters, search; add, edit, approve, delete; chapters and topics; duplicate check that catches the same question asked differently; school questions offered to the shared bank and reviewed | Done |
| 2 | Import: Excel/CSV template and "paste many questions", with a review screen (every row marked new / already in bank / very similar / repeated / needs fixing; edit, tick, check again). Missing chapters and topics named in the file are created | Done |
| 3 | Paper generator: 4 steps (basics → chapters → how many of each type → options). Avoids recently used questions, balances difficulty, covers chapters, Paper A/B/C versions; opens in the existing Question papers editor with "Replace this question" and "Save to bank" | Done |
| 4 | Answer key and marking scheme, saved templates (Monthly / Midterm / Annual), bank analytics (most used, never used, by chapter) | |

Left out on purpose:
- AI-written questions: needs a paid service and API key, and can produce wrong questions. It can be added later as an option.
- PDF and Word import: unreliable on shared hosting, and MCQ options and Urdu often come out jumbled. Excel/CSV and paste are accurate.
- A math engine: images cover equations and diagrams.

## How it works

- **Two banks.** `qb_questions.institution_id` is null for the shared bank, which only the super admin manages (`/admin/question-bank`). Otherwise the row is a school's own question (`/app/{school}/question-bank`). A school sees the approved shared bank plus its own questions, and can't change shared questions.
- **Classes by level.** Schools name classes differently, so questions use a level (Playgroup, Nursery, Prep/KG, Class 1–12). The school page shows its own class names next to each level (`BankQuestion::levelOf`). Subjects come from one shared list (`qb_subjects`).
- **No approval at the school.** A school's new question (added or imported) can be used straight away. The school is never shown a review status.
- **Every new school question reaches the platform.** It is marked `share_status = pending` automatically and appears under "From schools". The super admin adds it as it is, **corrects it first** ("Edit, then add"), or declines. The school's own copy never changes.
- **Permissions.** `question_bank.view/create/edit/delete/approve`, plus `platform.question_bank.manage`. Teachers can view, add and import, and correct their own questions (not delete). Principals and exam controllers get all of them.

## Duplicate check (no AI)

`App\Modules\QuestionBank\QuestionMatcher`:
- **Fingerprint**: the exact text, ignoring case, spaces, punctuation, HTML and Urdu spelling variants (ی/ي, ک/ك, ہ/ة, zer/zabar). It is stored with a unique index per bank. For MCQs the options are part of it.
- **Keywords**: meaning words only. Question framing ("what is", "define", "explain", "write a short note on", "کیا ہے", "تعریف کریں" …) and filler words are dropped, plurals and -ing/-ed are trimmed, and words are sorted.
- **Similarity**: keyword overlap. If one question's words all sit inside the other's, the score is 0.65, which means "very similar" but never "the same". MCQs also compare their options.
- **Same** (≥ 0.85, same type) is refused. **Very similar** (≥ 0.6) is shown, and saving needs "save anyway".
- The form checks while typing (`POST …/question-bank/check`), and saving checks again on the server.

## Import (phase 2)

`App\Modules\QuestionBank\QuestionImport`, used through the `ImportsQuestions` controller trait at `…/question-bank/import`.

- **Defaults** (subject, class, chapter, type, difficulty, marks) apply to every row. A file can override them per row with its own Subject, Class, Chapter, Topic, Type, Marks or Difficulty columns.
- **Excel/CSV**: our template (`…/import/template?format=xlsx|csv`). Headers are matched loosely, only the first sheet is read, and up to 500 rows are allowed.
- **Paste**:
  - numbered questions (`1.`, `2)`, `Q3.`);
  - options `a) … b) …` on one line or separate lines;
  - the right option marked with `*` / `(correct)` / `✓`, or given as `Answer: b`;
  - `(2 marks)` and `(True/False)`, blanks `____`, Urdu lines, and an `Explanation:` line.
- **Review (nothing saved)**: every row is marked new, already in the bank, very similar, repeated in this list, or needs fixing (the bank's own rules). New rows are ticked. Rows can be edited, then checked again.
- **Saving**: only ticked rows are saved. Repeats and "already in the bank" are always skipped. Missing chapters and topics are created in the right list (shared, or the school's own).

## Paper generator (phase 3)

Question papers → **Generate from bank**, four steps:

1. **Paper**: name, class and subject. The bank class level and bank subject are filled in from them (e.g. "Class 5" → level 5, "Science"/"Maths" → General Science/Mathematics) and can be changed.
2. **Chapters**: tick the chapters; each shows how many questions of each type the school can use.
3. **Questions**: how many of each type and marks each (each type becomes a section), with the bank count beside it. Difficulty mix (Balanced 30/50/20, Mostly easy, Mostly hard, Any), skip questions used in the last 30 days to 1 year, and source (shared + ours, shared only, ours only).
4. **Versions**: one paper, A+B, or A+B+C. "Same questions, mixed up" shuffles question order and MCQ options (the answer follows its option). "Different questions" gives each version other questions where the bank allows, and says where it had to repeat.

How questions are picked (`PaperGenerator::pick`, no AI): a greedy score per candidate: a large penalty if the school used it recently, a penalty per question already taken from the same chapter (so chapters are spread evenly), a bonus while its difficulty is still needed, plus a little randomness. Questions are then put in chapter order. If the bank has fewer than asked, the paper uses what is there and the result screen says so.

Usage is counted **per school** (`qb_question_usage`), so one school's papers never hide shared questions from another. A question counts as used when a paper is generated with it, or when a paper is saved with a bank question it did not have before.

In the paper editor every question from the bank shows **From bank** (or **Changed** once the teacher edits its wording) and has:
- **Replace**: puts another bank question of the same type in its place at once, preferring the same chapter and difficulty and one not used recently. Keeps the marks and answer lines. **Undo** in the message puts the old one back.
- **Choose**: the bank list (subject, class, chapter, type, difficulty, word search; shows the correct option and when the school last used it) to pick the replacement yourself.
- **Save to bank** (teachers with "create question bank" permission): for a question the teacher wrote or changed. Asks chapter, difficulty and the correct answer; the usual duplicate check applies.

Each section also has **From bank** to tick several bank questions and add them. Teachers can still change anything, add their own questions and print as before.

Papers keep `bank_subject_id`, `bank_level` and `version`; each question keeps `bank_id`, `answer` and `answer_index` (not printed; phase 4 uses them for the answer key).

## Answer key, templates and reports (phase 4)

**Answer key and marking scheme.** In the paper editor, tap the letter of the correct option for MCQs and true/false (it turns green; not printed on the paper). Other questions have **Add answer for the answer key**: the word for a blank, "1–c, 2–a" for matching, or the model answer and marking points for short and long questions. Questions from the bank bring their answer with them. **Answer key** (next to Print and PDF) prints a teachers-only page: a quick key line for objective questions, then every question with its answer and marks. Questions without an answer are listed in orange, and a note above the page says how many are missing (the note is not printed). Paper A/B/C each have their own key because options are shuffled. Only staff with question paper access can open it.

**Templates.** The generator's Questions step has **Start from**: three ready-made starting points (Monthly test 25 marks, Midterm 50, Annual 100) and the school's saved templates. On the last step, **Save template** keeps the question counts, marks, difficulty, skip setting, source, versions and time allowed under a name (saving the same name replaces it). Templates belong to one school (`qb_paper_templates`).

**Reports** (Question bank → Reports; super admin has the same page for the shared bank). Filters by subject and class. Shows how many questions there are by type and difficulty, a class × subject table (objective / short / long), chapters with fewer than 5 questions, and the most used questions. The school version counts the school's own use; the platform version also lists how many questions each school has written and how many are waiting under From schools.
