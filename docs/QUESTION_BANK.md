# Question bank and paper generator

## Plan (light on shared hosting, no paid AI)

| Phase | What | Status |
|---|---|---|
| 1 | Question bank: shared bank (super admin) + each school's bank; summary cards, filters, search; add, edit, approve, delete; chapters and topics; duplicate check that catches the same question asked differently; school questions offered to the shared bank and reviewed | This PR |
| 2 | Import: Excel/CSV template and "paste many questions", with a review screen (approve / edit / reject per row, duplicates marked) | Next |
| 3 | Paper generator: 4 steps (basics → chapters → how many of each type → options). Avoids recently used questions, balances difficulty, covers chapters, Paper A/B/C versions; opens in the existing Question papers editor with "Replace this question" and "Save to bank" | |
| 4 | Answer key and marking scheme, saved templates (Monthly / Midterm / Annual), bank analytics (most used, never used, by chapter) | |

Left out on purpose:
- AI-written questions: needs a paid service and API key, and can produce wrong questions. It can be added later as an option.
- PDF and Word import: unreliable on shared hosting, and MCQ options and Urdu often come out jumbled. Excel/CSV and paste are accurate.
- A math engine: images cover equations and diagrams.

## How it works

- **Two banks.** `qb_questions.institution_id` is null for the shared bank, which only the super admin manages (`/admin/question-bank`). Otherwise the row is a school's own question (`/app/{school}/question-bank`). A school sees the approved shared bank plus its own questions, and can't change shared questions.
- **Classes by level.** Schools name classes differently, so questions use a level (Playgroup, Nursery, Prep/KG, Class 1–12). The school page shows its own class names next to each level (`BankQuestion::levelOf`). Subjects come from one shared list (`qb_subjects`).
- **Approval.** A question added by someone without `question_bank.approve` stays *pending* until approved. Only approved questions will be used for papers.
- **Sharing.** A school can send an approved question to the shared bank (`share_status = pending`). The super admin sees it under "From schools" and either adds a copy or declines. The school always keeps its own question.
- **Permissions.** `question_bank.view/create/edit/delete/approve`, plus `platform.question_bank.manage`. Teachers can view and add (not delete). Principals and exam controllers get all of them.

## Duplicate check (no AI)

`App\Modules\QuestionBank\QuestionMatcher`:
- **Fingerprint**: the exact text, ignoring case, spaces, punctuation, HTML and Urdu spelling variants (ی/ي, ک/ك, ہ/ة, zer/zabar). It is stored with a unique index per bank. For MCQs the options are part of it.
- **Keywords**: meaning words only. Question framing ("what is", "define", "explain", "write a short note on", "کیا ہے", "تعریف کریں" …) and filler words are dropped, plurals and -ing/-ed are trimmed, and words are sorted.
- **Similarity**: keyword overlap. If one question's words all sit inside the other's, the score is 0.65, which means "very similar" but never "the same". MCQs also compare their options.
- **Same** (≥ 0.85, same type) is refused. **Very similar** (≥ 0.6) is shown, and saving needs "save anyway".
- The form checks while typing (`POST …/question-bank/check`), and saving checks again on the server.
