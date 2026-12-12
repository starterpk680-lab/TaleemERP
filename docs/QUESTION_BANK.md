# Question bank and paper generator

## Plan (light on shared hosting, no paid AI)

| Phase | What | Status |
|---|---|---|
| 1 | Question bank: shared bank (super admin) + each school's bank; summary cards, filters, search; add, edit, approve, delete; chapters and topics; duplicate check that catches the same question asked differently; school questions offered to the shared bank and reviewed | Done |
| 2 | Import: Excel/CSV template and "paste many questions", with a review screen (every row marked new / already in bank / very similar / repeated / needs fixing; edit, tick, check again). Missing chapters and topics named in the file are created | This PR |
| 3 | Paper generator: 4 steps (basics → chapters → how many of each type → options). Avoids recently used questions, balances difficulty, covers chapters, Paper A/B/C versions; opens in the existing Question papers editor with "Replace this question" and "Save to bank" | |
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
