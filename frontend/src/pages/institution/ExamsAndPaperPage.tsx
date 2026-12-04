import React, { useState } from 'react';
import { Plus, Printer, Sparkles, ArrowUp, ArrowDown, CheckCircle2, KeyRound } from 'lucide-react';
import { INITIAL_STUDENTS } from './institutionMockData';
import { useToast } from '../../context/ToastContext';
import { useTenantWorkspace } from './InstitutionLayout';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

interface QuestionItem {
  id: number;
  subject_name: string;
  chapter: string;
  question_type: 'mcq' | 'short' | 'long' | 'math';
  difficulty: 'easy' | 'medium' | 'hard';
  marks: number;
  language_mode: 'en' | 'ur' | 'bilingual';
  question_text_en: string;
  question_text_ur: string;
  options?: string[];
  correct_answer?: string;
}

const INITIAL_QUESTIONS: QuestionItem[] = [
  {
    id: 1,
    subject_name: 'Physics',
    chapter: 'Dynamics',
    question_type: 'mcq',
    difficulty: 'easy',
    marks: 1,
    language_mode: 'bilingual',
    question_text_en: 'The SI unit of Force is:',
    question_text_ur: 'قوت (Force) کا ایس آئی یونٹ کیا ہے؟',
    options: ['Joule', 'Newton', 'Watt', 'Pascal'],
    correct_answer: 'Newton',
  },
  {
    id: 2,
    subject_name: 'Physics',
    chapter: 'Dynamics',
    question_type: 'short',
    difficulty: 'medium',
    marks: 2,
    language_mode: 'bilingual',
    question_text_en: "State Newton's Second Law of Motion and write its formula.",
    question_text_ur: 'نیوٹن کے حرکت کے دوسرے قانون کی تعریف کریں اور اس کا فارمولا لکھیں۔',
    correct_answer: 'F = ma',
  },
  {
    id: 3,
    subject_name: 'Physics',
    chapter: 'Kinematics',
    question_type: 'long',
    difficulty: 'hard',
    marks: 5,
    language_mode: 'bilingual',
    question_text_en: 'Derive the second equation of motion graphically: S = vit + 1/2 at².',
    question_text_ur: 'گراف کی مدد سے حرکت کی دوسری مساوات اخذ کریں: S = vit + 1/2 at²۔',
  },
];

export const ExamsAndPaperPage: React.FC = () => {
  const { slug } = useTenantWorkspace();
  const { showToast } = useToast();
  const [tab, setTab] = useState<'bank' | 'generator' | 'marks'>('generator');
  const [questions, setQuestions] = useLiveModuleState<QuestionItem[]>(`tenant:${slug}`, 'exam_questions', INITIAL_QUESTIONS);

  // Question Bank form
  const [newQ, setNewQ] = useState({
    subject_name: 'Physics',
    chapter: 'Dynamics',
    question_type: 'short' as QuestionItem['question_type'],
    difficulty: 'medium' as QuestionItem['difficulty'],
    marks: 2,
    language_mode: 'bilingual' as QuestionItem['language_mode'],
    question_text_en: '',
    question_text_ur: '',
  });

  // Paper Generator state
  const [paperTitle, setPaperTitle] = useState('Mid-Term Examination — Physics (Class 9)');
  const [duration, setDuration] = useState(90);
  const [layoutMode, setLayoutMode] = useState<'en' | 'ur' | 'bilingual'>('bilingual');
  const [selectedIds, setSelectedIds] = useState<number[]>([1, 2, 3]);
  const [showAnswerKey, setShowAnswerKey] = useState(false);

  // Marks state
  const [marks, setMarks] = useLiveModuleState<Record<number, number>>(`tenant:${slug}`, 'exam_marks', { 1: 44, 2: 38, 3: 41 });

  const selectedQuestions = selectedIds
    .map((id) => questions.find((q) => q.id === id))
    .filter((q): q is QuestionItem => Boolean(q));
  const totalPaperMarks = selectedQuestions.reduce((sum, q) => sum + q.marks, 0);

  const toggleQuestionInPaper = (id: number) => {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  const moveQuestion = (idx: number, dir: -1 | 1) => {
    const target = idx + dir;
    if (target < 0 || target >= selectedIds.length) return;
    const next = [...selectedIds];
    [next[idx], next[target]] = [next[target], next[idx]];
    setSelectedIds(next);
  };

  const handleAddQuestion = (e: React.FormEvent) => {
    e.preventDefault();
    if (!newQ.question_text_en.trim() && !newQ.question_text_ur.trim()) {
      showToast('error', 'Question Required', 'Enter question text in English and/or Urdu.');
      return;
    }
    const created: QuestionItem = { id: Date.now(), ...newQ };
    setQuestions((prev) => [created, ...prev]);
    setSelectedIds((prev) => [...prev, created.id]);
    setNewQ({ ...newQ, question_text_en: '', question_text_ur: '' });
    showToast('success', 'Question Added', 'Added to Question Bank and selected for paper.');
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Examinations &amp; Bilingual Paper Generator</h1>
          <p className="text-sm text-slate-500">
            Question Bank, English/Urdu/Bilingual A4 Paper Generator, and Marks &amp; Merit Lists.
          </p>
        </div>

        <div className="inline-flex rounded-xl border border-slate-200 bg-white p-1">
          {([
            ['bank', 'Question Bank'],
            ['generator', 'Paper Generator (EN / Urdu)'],
            ['marks', 'Marks & Merit List'],
          ] as const).map(([key, label]) => (
            <button
              key={key}
              type="button"
              onClick={() => setTab(key)}
              className={`rounded-lg px-3.5 py-1.5 text-xs font-semibold ${
                tab === key ? 'bg-blue-600 text-white' : 'text-slate-600'
              }`}
            >
              {label}
            </button>
          ))}
        </div>
      </div>

      {tab === 'bank' && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <form onSubmit={handleAddQuestion} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
            <h2 className="font-display text-base font-bold text-slate-900">Add Question (EN / Urdu / Bilingual)</h2>
            <div className="grid grid-cols-2 gap-2">
              <input value={newQ.subject_name} onChange={(e) => setNewQ({ ...newQ, subject_name: e.target.value })} placeholder="Subject" className="rounded-xl border border-slate-300 px-3 py-2 text-xs" />
              <select value={newQ.question_type} onChange={(e) => setNewQ({ ...newQ, question_type: e.target.value as QuestionItem['question_type'] })} className="rounded-xl border border-slate-300 px-3 py-2 text-xs">
                <option value="mcq">MCQ</option>
                <option value="short">Short Question</option>
                <option value="long">Long Question</option>
                <option value="math">Mathematical</option>
              </select>
            </div>
            <div className="grid grid-cols-3 gap-2">
              <select value={newQ.difficulty} onChange={(e) => setNewQ({ ...newQ, difficulty: e.target.value as QuestionItem['difficulty'] })} className="rounded-xl border border-slate-300 px-2.5 py-2 text-xs">
                <option value="easy">Easy</option>
                <option value="medium">Medium</option>
                <option value="hard">Hard</option>
              </select>
              <input type="number" min={1} value={newQ.marks} onChange={(e) => setNewQ({ ...newQ, marks: Number(e.target.value) })} className="rounded-xl border border-slate-300 px-2.5 py-2 text-xs" placeholder="Marks" />
              <select value={newQ.language_mode} onChange={(e) => setNewQ({ ...newQ, language_mode: e.target.value as QuestionItem['language_mode'] })} className="rounded-xl border border-slate-300 px-2.5 py-2 text-xs">
                <option value="bilingual">Bilingual</option>
                <option value="en">English Only</option>
                <option value="ur">Urdu Only</option>
              </select>
            </div>
            {(newQ.language_mode === 'en' || newQ.language_mode === 'bilingual') && (
              <textarea rows={2} value={newQ.question_text_en} onChange={(e) => setNewQ({ ...newQ, question_text_en: e.target.value })} placeholder="Question in English (LTR)..." className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            )}
            {(newQ.language_mode === 'ur' || newQ.language_mode === 'bilingual') && (
              <textarea dir="rtl" rows={2} value={newQ.question_text_ur} onChange={(e) => setNewQ({ ...newQ, question_text_ur: e.target.value })} placeholder="سوال اردو میں لکھیں..." className="font-urdu w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            )}
            <button type="submit" className="inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-blue-600 py-2.5 text-xs font-semibold text-white">
              <Plus className="h-4 w-4" /> Save to Question Bank
            </button>
          </form>

          <div className="lg:col-span-2 space-y-3">
            {questions.map((q) => (
              <div key={q.id} className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2">
                <div className="flex items-center justify-between text-xs">
                  <span className="font-semibold text-blue-600 uppercase">{q.subject_name} • {q.question_type} • {q.marks} Marks</span>
                  <span className="rounded-full bg-slate-100 px-2.5 py-0.5 font-semibold capitalize text-slate-700">{q.difficulty}</span>
                </div>
                {q.question_text_en && <p className="text-sm font-medium text-slate-900">{q.question_text_en}</p>}
                {q.question_text_ur && <p dir="rtl" className="font-urdu text-sm text-slate-800">{q.question_text_ur}</p>}
              </div>
            ))}
          </div>
        </div>
      )}

      {tab === 'generator' && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
          {/* Controls */}
          <div className="lg:col-span-5 space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 className="font-display text-base font-bold text-slate-900">Paper Configuration</h2>
            <div>
              <label className="block text-xs font-semibold text-slate-700">Paper Title</label>
              <input value={paperTitle} onChange={(e) => setPaperTitle(e.target.value)} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700">Duration (mins)</label>
                <input type="number" value={duration} onChange={(e) => setDuration(Number(e.target.value))} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700">Paper Language</label>
                <select value={layoutMode} onChange={(e) => setLayoutMode(e.target.value as 'en' | 'ur' | 'bilingual')} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                  <option value="bilingual">Bilingual (EN + Urdu)</option>
                  <option value="en">English Only (LTR)</option>
                  <option value="ur">Urdu Only (RTL)</option>
                </select>
              </div>
            </div>

            <div className="flex flex-wrap gap-2 pt-1">
              <button
                type="button"
                onClick={() => {
                  setSelectedIds(questions.map((q) => q.id));
                  showToast('success', 'Auto-Generated', 'Selected unique questions from Question Bank.');
                }}
                className="inline-flex items-center gap-1.5 rounded-xl bg-violet-600 px-3.5 py-2 text-xs font-semibold text-white"
              >
                <Sparkles className="h-3.5 w-3.5" /> Auto-Select Unique
              </button>
              <button
                type="button"
                onClick={() => setShowAnswerKey((v) => !v)}
                className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-semibold text-slate-700"
              >
                <KeyRound className="h-3.5 w-3.5" /> {showAnswerKey ? 'Hide Answer Key' : 'Show Answer Key'}
              </button>
              <button
                type="button"
                onClick={() => window.print()}
                className="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-3.5 py-2 text-xs font-semibold text-white"
              >
                <Printer className="h-3.5 w-3.5" /> Print A4 PDF
              </button>
            </div>

            <div className="border-t border-slate-100 pt-3 space-y-2">
              <p className="text-xs font-bold uppercase text-slate-500">Select &amp; Reorder Questions</p>
              {questions.map((q) => {
                const idx = selectedIds.indexOf(q.id);
                const included = idx !== -1;
                return (
                  <div key={q.id} className="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-xs">
                    <label className="flex items-center gap-2 flex-1 truncate cursor-pointer">
                      <input type="checkbox" checked={included} onChange={() => toggleQuestionInPaper(q.id)} />
                      <span className="truncate font-medium">{q.question_text_en || q.question_text_ur}</span>
                    </label>
                    {included && (
                      <div className="flex items-center gap-1">
                        <button type="button" onClick={() => moveQuestion(idx, -1)} className="rounded border bg-white p-1"><ArrowUp className="h-3 w-3" /></button>
                        <button type="button" onClick={() => moveQuestion(idx, 1)} className="rounded border bg-white p-1"><ArrowDown className="h-3 w-3" /></button>
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </div>

          {/* A4 Paper Live Preview */}
          <div className="lg:col-span-7 rounded-2xl border border-slate-300 bg-white p-8 shadow-md">
            <div className="border-b-2 border-slate-900 pb-4 text-center">
              <h3 className="font-display text-xl font-bold text-slate-900">{paperTitle}</h3>
              <div className="mt-2 flex justify-between text-xs font-semibold text-slate-700">
                <span>Time Allowed: {duration} Minutes</span>
                <span>Total Marks: {totalPaperMarks}</span>
              </div>
            </div>

            <div className="mt-6 space-y-5">
              {selectedQuestions.map((q, index) => (
                <div key={q.id} className="border-b border-slate-100 pb-4 space-y-2">
                  <div className="flex items-start justify-between gap-4">
                    <div className="flex-1 space-y-1">
                      {(layoutMode === 'en' || layoutMode === 'bilingual') && q.question_text_en && (
                        <p className="text-sm font-semibold text-slate-900">
                          Q{index + 1}. {q.question_text_en}
                        </p>
                      )}
                      {(layoutMode === 'ur' || layoutMode === 'bilingual') && q.question_text_ur && (
                        <p dir="rtl" className="font-urdu text-base text-slate-900">
                          سوال {index + 1}: {q.question_text_ur}
                        </p>
                      )}
                    </div>
                    <span className="shrink-0 text-xs font-bold text-slate-600">[{q.marks} Marks]</span>
                  </div>

                  {q.options && (
                    <div className="grid grid-cols-2 gap-2 pl-4 text-xs text-slate-700">
                      {q.options.map((opt, i) => (
                        <span key={opt}>({String.fromCharCode(65 + i)}) {opt}</span>
                      ))}
                    </div>
                  )}

                  {showAnswerKey && q.correct_answer && (
                    <p className="text-xs font-semibold text-emerald-700">Answer Key: {q.correct_answer}</p>
                  )}
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      {tab === 'marks' && (
        <div className="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-sm">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th className="px-4 py-3">Student</th>
                <th className="px-4 py-3">Obtained Marks (Out of 50)</th>
                <th className="px-4 py-3">Percentage</th>
                <th className="px-4 py-3">Grade</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {INITIAL_STUDENTS.map((s) => {
                const obt = marks[s.id] ?? 0;
                const pct = Math.round((obt / 50) * 100);
                const grade = pct >= 80 ? 'A+' : pct >= 70 ? 'A' : pct >= 60 ? 'B' : pct >= 50 ? 'C' : 'F';
                return (
                  <tr key={s.id}>
                    <td className="px-4 py-3 font-semibold text-slate-900">{s.full_name} ({s.admission_no})</td>
                    <td className="px-4 py-3">
                      <input
                        type="number"
                        min={0}
                        max={50}
                        value={obt}
                        onChange={(e) => setMarks((prev) => ({ ...prev, [s.id]: Math.min(50, Math.max(0, Number(e.target.value))) }))}
                        className="w-24 rounded-lg border border-slate-300 px-2.5 py-1 text-sm"
                      />
                    </td>
                    <td className="px-4 py-3 font-semibold">{pct}%</td>
                    <td className="px-4 py-3">
                      <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-bold text-blue-700">{grade}</span>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
          <div className="flex justify-end border-t border-slate-100 p-4">
            <button
              type="button"
              onClick={() => showToast('success', 'Results Approved', 'Marks saved and report cards ready.')}
              className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-5 py-2 text-xs font-semibold text-white"
            >
              <CheckCircle2 className="h-4 w-4" /> Approve &amp; Publish Results
            </button>
          </div>
        </div>
      )}
    </div>
  );
};
