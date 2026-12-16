import { AlertTriangle, Check, Loader2, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { getJson, sendJson, type HttpError } from '@/lib/http';
import { cn } from '@/lib/utils';

/** A question in the paper editor's format (as the server sends it). */
export type PaperQuestion = {
    id: string; type: string; marks: number; text: string; text_ur: string; image: string | null; lines: number;
    options?: { text: string; text_ur: string }[]; pairs?: unknown[];
    bank_id?: number | null; custom?: boolean; answer?: string; answer_index?: number | null;
};
export type BankItem = { question: PaperQuestion; bank_id: number; type: string; difficulty: string; marks: number; chapter_id: number | null; chapter: string | null; shared: boolean; last_used: string | null };
export type BankContext = { subject_id: number | null; level: number | null };
type Opt = { id: number; name: string };
type Chapter = { id: number; number: number | null; title: string };

/** Paper types that have bank questions. */
export const BANK_PAPER_TYPES: Record<string, string> = { mcq: 'MCQ', true_false: 'True / false', fill_blank: 'Fill in the blank', short: 'Short question', long: 'Long question' };
const DIFF: Record<string, string> = { easy: 'Easy', medium: 'Medium', hard: 'Hard' };
const DIFF_TONE: Record<string, string> = { easy: 'bg-emerald-50 text-emerald-700', medium: 'bg-sky-50 text-sky-700', hard: 'bg-rose-50 text-rose-700' };
const letters = 'abcdef';

export const plainText = (html: string) => new DOMParser().parseFromString(html || '', 'text/html').body.textContent?.trim() ?? '';

function useChapters(base: string, subject: number | null, level: number | null) {
    const [chapters, setChapters] = useState<Chapter[]>([]);
    useEffect(() => {
        setChapters([]);
        if (!subject || level === null) return;
        let live = true;
        getJson<{ chapters: Chapter[] }>(`${base}/bank/chapters`, { subject, level }).then((r) => live && setChapters(r.chapters)).catch(() => undefined);
        return () => { live = false; };
    }, [base, subject, level]);
    return chapters;
}

function QuestionPreview({ q }: { q: PaperQuestion }) {
    return (
        <div className="min-w-0 text-small">
            {plainText(q.text) && <div className="[&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5" dangerouslySetInnerHTML={{ __html: q.text }} />}
            {q.text_ur && <div dir="rtl" lang="ur" className="font-urdu text-base leading-loose">{q.text_ur}</div>}
            {q.type === 'mcq' && q.options && (
                <div className="mt-1 grid gap-x-4 gap-y-0.5 sm:grid-cols-2">
                    {q.options.map((o, i) => <span key={i} className={cn(q.answer_index === i && 'font-medium text-emerald-700')}>({letters[i]}) {o.text}{o.text_ur && <span dir="rtl" lang="ur" className="font-urdu"> {o.text_ur}</span>}{q.answer_index === i && <Check className="ml-1 inline size-3.5" />}</span>)}
                </div>
            )}
            {q.type !== 'mcq' && q.answer && <div className="mt-1 text-xs text-muted-foreground">Answer: {q.answer}</div>}
        </div>
    );
}

/**
 * Pick questions from the bank: one to replace a question, or several to add to a section.
 * Filters start from the paper's subject/class and the question's type.
 */
export function BankPicker({ open, onClose, base, context, onContext, bankSubjects, levels, mode, type, exclude, onPick }: {
    open: boolean; onClose: () => void; base: string; context: BankContext; onContext: (c: BankContext) => void;
    bankSubjects: Opt[]; levels: Opt[]; mode: 'replace' | 'add'; type: string | null; exclude: number[]; onPick: (items: BankItem[]) => void;
}) {
    const [f, setF] = useState({ type: type ?? '', chapter: '', difficulty: '', search: '' });
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [data, setData] = useState<{ data: BankItem[]; last_page: number; total: number } | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [chosen, setChosen] = useState<BankItem[]>([]);
    const chapters = useChapters(base, context.subject_id, context.level);

    useEffect(() => { if (open) { setF({ type: type ?? '', chapter: '', difficulty: '', search: '' }); setSearch(''); setPage(1); setChosen([]); } }, [open, type]);

    useEffect(() => {
        if (!open || !context.subject_id || context.level === null) { setData(null); return; }
        let live = true;
        setLoading(true);
        setError(null);
        getJson<{ data: BankItem[]; last_page: number; total: number }>(`${base}/bank/questions`, { subject: context.subject_id, level: context.level, type: f.type, chapter: f.chapter, difficulty: f.difficulty, search: f.search, exclude: exclude.join(','), page })
            .then((r) => live && setData(r))
            .catch((e: HttpError) => live && setError(e.message))
            .finally(() => live && setLoading(false));
        return () => { live = false; };
    }, [open, base, context.subject_id, context.level, f, page, exclude]);

    const setFilter = (patch: Partial<typeof f>) => { setF((x) => ({ ...x, ...patch })); setPage(1); };
    const toggle = (it: BankItem) => setChosen((c) => (c.some((x) => x.bank_id === it.bank_id) ? c.filter((x) => x.bank_id !== it.bank_id) : [...c, it]));

    return (
        <Dialog open={open} onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="flex max-h-[90vh] flex-col sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{mode === 'replace' ? 'Choose another question' : 'Add questions from the bank'}</DialogTitle>
                    <DialogDescription>{mode === 'replace' ? 'The new question keeps this one\'s marks and place on the paper.' : 'Tick the questions to add to this section.'}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-2 sm:grid-cols-3">
                    <NativeSelect aria-label="Bank subject" value={context.subject_id ?? ''} onChange={(e) => onContext({ ...context, subject_id: e.target.value ? Number(e.target.value) : null })}><option value="">Subject…</option>{bankSubjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect>
                    <NativeSelect aria-label="Bank class level" value={context.level ?? ''} onChange={(e) => onContext({ ...context, level: e.target.value === '' ? null : Number(e.target.value) })}><option value="">Class…</option>{levels.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}</NativeSelect>
                    <NativeSelect aria-label="Chapter" value={f.chapter} onChange={(e) => setFilter({ chapter: e.target.value })}><option value="">All chapters</option>{chapters.map((c) => <option key={c.id} value={c.id}>{c.number ? `${c.number}. ` : ''}{c.title}</option>)}</NativeSelect>
                    <NativeSelect aria-label="Type" value={f.type} disabled={mode === 'replace' && !!type} onChange={(e) => setFilter({ type: e.target.value })}><option value="">All types</option>{Object.entries(BANK_PAPER_TYPES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect>
                    <NativeSelect aria-label="Difficulty" value={f.difficulty} onChange={(e) => setFilter({ difficulty: e.target.value })}><option value="">Any difficulty</option>{Object.entries(DIFF).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect>
                    <form className="relative" onSubmit={(e) => { e.preventDefault(); setFilter({ search }); }}>
                        <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                        <Input className="pl-8" placeholder="Search words" aria-label="Search" value={search} onChange={(e) => setSearch(e.target.value)} onBlur={() => search !== f.search && setFilter({ search })} />
                    </form>
                </div>
                <div className="-mx-1 min-h-48 flex-1 overflow-y-auto px-1">
                    {error && <Alert variant="destructive"><AlertTriangle /><AlertDescription>{error}</AlertDescription></Alert>}
                    {!context.subject_id || context.level === null ? (
                        <p className="py-10 text-center text-small text-muted-foreground">Choose the subject and class to see bank questions.</p>
                    ) : loading && !data ? (
                        <p className="flex items-center justify-center gap-2 py-10 text-small text-muted-foreground"><Loader2 className="size-4 animate-spin" /> Loading…</p>
                    ) : data && data.data.length === 0 ? (
                        <p className="py-10 text-center text-small text-muted-foreground">No questions match. Try another chapter or type.</p>
                    ) : (
                        <ul className={cn('space-y-2', loading && 'opacity-60')}>
                            {data?.data.map((it) => {
                                const on = chosen.some((x) => x.bank_id === it.bank_id);
                                return (
                                    <li key={it.bank_id} className={cn('flex gap-3 rounded-md border p-3', on && 'border-primary bg-primary/5')}>
                                        {mode === 'add' && <Checkbox className="mt-0.5" checked={on} onCheckedChange={() => toggle(it)} aria-label="Choose this question" />}
                                        <div className="min-w-0 flex-1">
                                            <QuestionPreview q={it.question} />
                                            <div className="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                                                <span className="rounded bg-muted px-1.5 py-0.5">{BANK_PAPER_TYPES[it.question.type] ?? it.type}</span>
                                                <span className={cn('rounded px-1.5 py-0.5', DIFF_TONE[it.difficulty])}>{DIFF[it.difficulty]}</span>
                                                <span>{Number(it.marks)} {Number(it.marks) === 1 ? 'mark' : 'marks'}</span>
                                                {it.chapter && <span>· {it.chapter}</span>}
                                                <span>· {it.shared ? 'Shared bank' : 'Our question'}</span>
                                                {it.last_used && <span className="text-amber-700">· used {new Date(it.last_used).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })}</span>}
                                            </div>
                                        </div>
                                        {mode === 'replace' && <Button size="sm" className="shrink-0 self-start" onClick={() => onPick([it])}>Use this</Button>}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
                {data && data.last_page > 1 && (
                    <div className="flex items-center justify-between text-small text-muted-foreground">
                        <span>{data.total} questions</span>
                        <span className="flex items-center gap-2"><Button size="sm" variant="outline" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>{page} / {data.last_page}<Button size="sm" variant="outline" disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>Next</Button></span>
                    </div>
                )}
                {mode === 'add' && (
                    <DialogFooter><Button variant="outline" onClick={onClose}>Cancel</Button><Button disabled={!chosen.length} onClick={() => onPick(chosen)}>Add {chosen.length || ''} {chosen.length === 1 ? 'question' : 'questions'}</Button></DialogFooter>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** Save a question the teacher wrote or changed into the school's own bank (duplicate check included). */
export function SaveToBankDialog({ question, onClose, base, context, bankSubjects, levels, onSaved }: {
    question: PaperQuestion | null; onClose: () => void; base: string; context: BankContext; bankSubjects: Opt[]; levels: Opt[]; onSaved: (bankId: number) => void;
}) {
    const [f, setF] = useState({ subject_id: context.subject_id, level: context.level, chapter_id: '', difficulty: 'medium', answer_index: null as number | null, answer: '' });
    const [force, setForce] = useState(false);
    const [error, setError] = useState<{ message: string; similar: boolean } | null>(null);
    const [busy, setBusy] = useState(false);
    const chapters = useChapters(base, f.subject_id, f.level);
    useEffect(() => {
        if (question) {
            setF({ subject_id: context.subject_id, level: context.level, chapter_id: '', difficulty: 'medium', answer_index: question.answer_index ?? (question.type === 'true_false' ? 0 : null), answer: question.answer ?? '' });
            setForce(false);
            setError(null);
        }
    }, [question, context.subject_id, context.level]);
    if (!question) return null;

    const save = async () => {
        setBusy(true);
        setError(null);
        try {
            const r = await sendJson<{ bank_id: number }>(`${base}/bank/save`, 'POST', {
                subject_id: f.subject_id, level: f.level, chapter_id: f.chapter_id ? Number(f.chapter_id) : null, difficulty: f.difficulty, force,
                question: { ...question, answer_index: f.answer_index, answer: f.answer },
            });
            onSaved(r.bank_id);
        } catch (e) {
            const err = e as HttpError & { errors?: Record<string, string[]> };
            setError({ message: err.message, similar: !!err.errors?.similar });
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader><DialogTitle>Save to our question bank</DialogTitle><DialogDescription>Then any teacher in your school can use it in other papers.</DialogDescription></DialogHeader>
                <div className="max-h-32 overflow-y-auto rounded-md bg-muted/50 px-3 py-2"><QuestionPreview q={{ ...question, answer_index: null, answer: '' }} /></div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <FormField label="Subject" htmlFor="sb_s" required><NativeSelect id="sb_s" value={f.subject_id ?? ''} onChange={(e) => setF({ ...f, subject_id: e.target.value ? Number(e.target.value) : null, chapter_id: '' })}><option value="">Choose</option>{bankSubjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                    <FormField label="Class" htmlFor="sb_l" required><NativeSelect id="sb_l" value={f.level ?? ''} onChange={(e) => setF({ ...f, level: e.target.value === '' ? null : Number(e.target.value), chapter_id: '' })}><option value="">Choose</option>{levels.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}</NativeSelect></FormField>
                    <FormField label="Chapter" htmlFor="sb_c"><NativeSelect id="sb_c" value={f.chapter_id} onChange={(e) => setF({ ...f, chapter_id: e.target.value })}><option value="">No chapter</option>{chapters.map((c) => <option key={c.id} value={c.id}>{c.number ? `${c.number}. ` : ''}{c.title}</option>)}</NativeSelect></FormField>
                    <FormField label="Difficulty" htmlFor="sb_d"><NativeSelect id="sb_d" value={f.difficulty} onChange={(e) => setF({ ...f, difficulty: e.target.value })}>{Object.entries(DIFF).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect></FormField>
                    {question.type === 'mcq' && (
                        <FormField label="Correct option" htmlFor="sb_a" required className="sm:col-span-2"><NativeSelect id="sb_a" value={f.answer_index ?? ''} onChange={(e) => setF({ ...f, answer_index: e.target.value === '' ? null : Number(e.target.value) })}><option value="">Choose</option>{(question.options ?? []).map((o, i) => <option key={i} value={i}>({letters[i]}) {o.text || o.text_ur}</option>)}</NativeSelect></FormField>
                    )}
                    {question.type === 'true_false' && (
                        <FormField label="The statement is" htmlFor="sb_tf" required className="sm:col-span-2"><NativeSelect id="sb_tf" value={f.answer_index ?? 0} onChange={(e) => setF({ ...f, answer_index: Number(e.target.value) })}><option value={0}>True</option><option value={1}>False</option></NativeSelect></FormField>
                    )}
                    {!['mcq', 'true_false'].includes(question.type) && (
                        <FormField label="Answer" htmlFor="sb_ans" className="sm:col-span-2" hint="Optional. Used for the answer key."><Textarea id="sb_ans" className="min-h-16" value={f.answer} onChange={(e) => setF({ ...f, answer: e.target.value })} /></FormField>
                    )}
                </div>
                {error && (
                    <Alert variant={error.similar ? 'default' : 'destructive'}><AlertTriangle /><AlertDescription>
                        {error.message}
                        {error.similar && <label className="mt-2 flex items-center gap-2 font-medium"><Checkbox checked={force} onCheckedChange={(v) => setForce(!!v)} /> Mine is different, save anyway</label>}
                    </AlertDescription></Alert>
                )}
                <DialogFooter><Button variant="outline" onClick={onClose}>Cancel</Button><Button loading={busy} disabled={!f.subject_id || f.level === null} onClick={() => void save()}>Save to bank</Button></DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
