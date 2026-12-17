import { Link, router, useForm } from '@inertiajs/react';
import { BarChart3, BookOpen, Check, CheckCircle2, ChevronDown, Clock, Copy, FileQuestion, ListChecks, Pencil, Plus, School, Search, Send, Sparkles, Trash2, Upload, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { StatCard } from '@/components/stat-card';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { sendJson } from '@/lib/http';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/pagination';

export type Option = { text: string; text_ur?: string };
export type Chapter = { id: number; number: number; title: string; title_ur?: string | null; shared: boolean; questions: number; topics: { id: number; title: string }[] };
export type Question = {
    id: number; text: string; text_ur: string | null; type: string; type_label: string; difficulty: string; marks: number;
    subject_id: number; subject: string | null; level: number; level_label: string; chapter_id: number | null; chapter: string | null; topic_id: number | null; topic: string | null;
    options: Option[] | null; answer_index: number | null; answer: string | null; explanation: string | null;
    source: 'shared' | 'school'; origin: string; status: string; share_status: string | null; used: number; by: string | null; created_at: string | null;
    editable: boolean; deletable: boolean;
};
export type Filters = { subject: number | null; level: number | null; chapter: number | null; topic: number | null; type: string | null; difficulty: string | null; status: string | null; source: string | null; marks: number | null; search: string };
export type Can = { create: boolean; edit: boolean; delete: boolean; approve: boolean; share: boolean; manage: boolean };
export type BankProps = {
    filters: Filters;
    summary: { total: number; mcq: number; short: number; long: number; pending: number; own: number; recent: number };
    questions: Paginated<Question>;
    subjects: { id: number; name: string; name_ur?: string | null }[];
    levels: { value: number; label: string }[];
    types: Record<string, string>;
    difficulties: Record<string, string>;
    classLevels: { name: string; level: number }[];
    filterChapters: Chapter[];
    can: Can;
};

/** A level's label with the school's own class names, e.g. "Class 5 — your 5-A, 5-B". */
export function levelLabel(levels: BankProps['levels'], classLevels: BankProps['classLevels'], value: number) {
    const base = levels.find((l) => l.value === value)?.label ?? String(value);
    const own = classLevels.filter((c) => c.level === value).map((c) => c.name);
    return own.length ? `${base} — your ${own.slice(0, 3).join(', ')}` : base;
}

const typeTone: Record<string, string> = { mcq: 'bg-info/10 text-info', short: 'bg-primary/10 text-primary', long: 'bg-accent/15 text-amber-700 dark:text-accent', true_false: 'bg-secondary/10 text-secondary', fill_blank: 'bg-secondary/10 text-secondary', numerical: 'bg-primary/10 text-primary', diagram: 'bg-accent/15 text-amber-700 dark:text-accent' };
const diffTone: Record<string, string> = { easy: 'text-success', medium: 'text-warning', hard: 'text-destructive' };

async function getChapters(base: string, subject: number, level: number): Promise<Chapter[]> {
    const r = await fetch(`${base}/chapters?subject=${subject}&level=${level}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!r.ok) return [];
    return ((await r.json()) as { chapters: Chapter[] }).chapters;
}

/** The question bank: summary, filters, list and the add/edit form. Used by schools and by the platform. */
export function QuestionBank({ base, props, mode }: { base: string; props: BankProps; mode: 'school' | 'platform' }) {
    const { filters, summary, questions, subjects, levels, types, difficulties, classLevels, filterChapters, can } = props;
    const confirm = useConfirm();
    const [search, setSearch] = useState(filters.search ?? '');
    const [editing, setEditing] = useState<Partial<Question> | null>(null);
    const [chapterDialog, setChapterDialog] = useState(false);
    const [open, setOpen] = useState<number | null>(null);
    const filter = (patch: Partial<Filters>) => router.get(base, { ...filters, ...patch, page: undefined }, { preserveState: true, preserveScroll: true, replace: true });
    const active = Object.entries(filters).some(([k, v]) => k !== 'search' && v !== null && v !== '') || !!filters.search;

    const remove = async (q: Question) => {
        if (await confirm({ title: 'Delete this question?', description: 'Papers already made keep their copy.', confirmText: 'Delete', tone: 'danger' })) router.delete(`${base}/${q.id}`, { preserveScroll: true });
    };
    const decide = (q: Question, decision: 'approve' | 'reject') => router.post(`${base}/${q.id}/approve`, { decision }, { preserveScroll: true });
    const share = async (q: Question) => {
        if (await confirm({ title: 'Send to the shared bank?', description: 'After review, every school using TaleemERP can use this question. Your school keeps it either way.', confirmText: 'Send' })) router.post(`${base}/${q.id}/share`, {}, { preserveScroll: true });
    };

    return (
        <div className="space-y-6">
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                <StatCard label="Total questions" value={summary.total} icon={BookOpen} />
                <StatCard label="MCQs" value={summary.mcq} icon={ListChecks} tone="info" />
                <StatCard label="Short questions" value={summary.short} icon={FileQuestion} tone="secondary" />
                <StatCard label="Long questions" value={summary.long} icon={FileQuestion} tone="accent" />
                {mode === 'school'
                    ? <StatCard label="Our school's questions" value={summary.own} icon={School} tone="warning" />
                    : <StatCard label="Pending review" value={summary.pending} icon={Clock} tone="warning" />}
                <StatCard label="Added this week" value={summary.recent} icon={Sparkles} tone="success" />
            </div>

            <div className="space-y-3 rounded-lg border bg-card p-3">
                <div className="flex flex-wrap items-center gap-2">
                    <form className="relative min-w-0 flex-1 sm:max-w-sm" onSubmit={(e) => { e.preventDefault(); filter({ search }); }}>
                        <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                        <Input className="pl-8" placeholder="Search question text or words" value={search} onChange={(e) => setSearch(e.target.value)} aria-label="Search" />
                    </form>
                    {can.create && <Button onClick={() => setEditing({ subject_id: filters.subject ?? undefined, level: filters.level ?? undefined, chapter_id: filters.chapter, type: filters.type ?? 'short', difficulty: 'medium', marks: 2 })}><Plus /> Add question</Button>}
                    <Button variant="outline" asChild><Link href={`${base}/reports${filters.subject ? `?subject=${filters.subject}${filters.level !== null ? `&level=${filters.level}` : ''}` : ''}`}><BarChart3 /> Reports</Link></Button>
                    {can.create && <Button variant="outline" asChild><Link href={`${base}/import${filters.subject ? `?subject=${filters.subject}${filters.level !== null ? `&level=${filters.level}` : ''}` : ''}`}><Upload /> Import many</Link></Button>}
                    {can.create && <Button variant="outline" onClick={() => setChapterDialog(true)}><BookOpen /> Chapters</Button>}
                </div>
                <div className="flex flex-wrap gap-2">
                    <NativeSelect aria-label="Subject" className="w-44" value={filters.subject ?? ''} onChange={(e) => filter({ subject: e.target.value ? Number(e.target.value) : null, chapter: null, topic: null })}>
                        <option value="">All subjects</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                    </NativeSelect>
                    <NativeSelect aria-label="Class" className="w-44" value={filters.level ?? ''} onChange={(e) => filter({ level: e.target.value === '' ? null : Number(e.target.value), chapter: null, topic: null })}>
                        <option value="">All classes</option>{levels.map((l) => <option key={l.value} value={l.value}>{levelLabel(levels, classLevels, l.value)}</option>)}
                    </NativeSelect>
                    {filterChapters.length > 0 && (
                        <NativeSelect aria-label="Chapter" className="w-52" value={filters.chapter ?? ''} onChange={(e) => filter({ chapter: e.target.value ? Number(e.target.value) : null, topic: null })}>
                            <option value="">All chapters</option>{filterChapters.map((c) => <option key={c.id} value={c.id}>{c.number ? `${c.number}. ` : ''}{c.title} ({c.questions})</option>)}
                        </NativeSelect>
                    )}
                    {filters.chapter && (filterChapters.find((c) => c.id === filters.chapter)?.topics.length ?? 0) > 0 && (
                        <NativeSelect aria-label="Topic" className="w-44" value={filters.topic ?? ''} onChange={(e) => filter({ topic: e.target.value ? Number(e.target.value) : null })}>
                            <option value="">All topics</option>{filterChapters.find((c) => c.id === filters.chapter)?.topics.map((t) => <option key={t.id} value={t.id}>{t.title}</option>)}
                        </NativeSelect>
                    )}
                    <NativeSelect aria-label="Question type" className="w-40" value={filters.type ?? ''} onChange={(e) => filter({ type: e.target.value || null })}>
                        <option value="">All types</option>{Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                    </NativeSelect>
                    <NativeSelect aria-label="Difficulty" className="w-36" value={filters.difficulty ?? ''} onChange={(e) => filter({ difficulty: e.target.value || null })}>
                        <option value="">Any difficulty</option>{Object.entries(difficulties).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                    </NativeSelect>
                    <NativeSelect aria-label="Marks" className="w-36" value={filters.marks ?? ''} onChange={(e) => filter({ marks: e.target.value ? Number(e.target.value) : null })}>
                        <option value="">Any marks</option>{[1, 2, 3, 4, 5, 6, 8, 10].map((m) => <option key={m} value={m}>{m} {m === 1 ? 'mark' : 'marks'}</option>)}
                    </NativeSelect>
                    {mode === 'platform' && (
                        <NativeSelect aria-label="Status" className="w-36" value={filters.status ?? ''} onChange={(e) => filter({ status: e.target.value || null })}>
                            <option value="">Any status</option><option value="approved">Approved</option><option value="pending">Pending review</option><option value="rejected">Rejected</option>
                        </NativeSelect>
                    )}
                    {mode === 'school' && (
                        <NativeSelect aria-label="Source" className="w-40" value={filters.source ?? ''} onChange={(e) => filter({ source: e.target.value || null })}>
                            <option value="">All sources</option><option value="shared">Shared bank</option><option value="school">Our school</option>
                        </NativeSelect>
                    )}
                    {active && <Button variant="ghost" onClick={() => { setSearch(''); router.get(base, {}, { preserveState: true, replace: true }); }}><X /> Clear</Button>}
                </div>
            </div>

            {questions.data.length === 0 ? (
                <EmptyState icon={FileQuestion} title={active ? 'No questions match' : 'No questions yet'}
                    description={active ? 'Try fewer filters.' : can.create ? 'Add questions one by one. Every question is checked so the same one is never added twice.' : undefined}
                    action={can.create && !active ? <Button onClick={() => setEditing({ type: 'short', difficulty: 'medium', marks: 2 })}><Plus /> Add question</Button> : undefined} />
            ) : (
                <ul className="divide-y overflow-hidden rounded-lg border bg-card">
                    {questions.data.map((q, i) => (
                        <li key={q.id} className="px-4 py-3">
                            <div className="flex items-start gap-3">
                                <span className="mt-0.5 w-6 shrink-0 text-small text-muted-foreground tabular-nums">{(questions.from ?? 1) + i}.</span>
                                <button type="button" className="min-w-0 flex-1 text-left" onClick={() => setOpen(open === q.id ? null : q.id)} aria-expanded={open === q.id}>
                                    {q.text && <div className="leading-relaxed [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5" dangerouslySetInnerHTML={{ __html: q.text }} />}
                                    {q.text_ur && <div dir="rtl" className="font-urdu text-lg leading-loose">{q.text_ur}</div>}
                                    {q.type === 'mcq' && q.options && (
                                        <ol className="mt-1 grid gap-x-6 gap-y-0.5 text-small sm:grid-cols-2">
                                            {q.options.map((o, k) => (
                                                <li key={k} className={cn('flex gap-1.5', open === q.id && q.answer_index === k && 'font-semibold text-success')}>
                                                    <span className="text-muted-foreground">({String.fromCharCode(97 + k)})</span>{o.text}{o.text_ur && <span dir="rtl" className="font-urdu">{o.text_ur}</span>}
                                                    {open === q.id && q.answer_index === k && <Check className="size-4" />}
                                                </li>
                                            ))}
                                        </ol>
                                    )}
                                    <div className="mt-1.5 flex flex-wrap items-center gap-1.5 text-small">
                                        <span className={cn('rounded-full px-2 py-0.5 text-xs font-medium', typeTone[q.type])}>{q.type_label}</span>
                                        <span className={cn('text-xs font-medium', diffTone[q.difficulty])}>{difficulties[q.difficulty]}</span>
                                        <span className="text-muted-foreground">· {q.marks} {q.marks === 1 ? 'mark' : 'marks'} · {q.subject} · {q.level_label}{q.chapter ? ` · ${q.chapter}` : ''}{q.topic ? ` › ${q.topic}` : ''}</span>
                                        {mode === 'school' && <Badge variant="outline" className="text-xs">{q.source === 'shared' ? 'Shared bank' : 'Our school'}</Badge>}
                                        {mode === 'platform' && q.status !== 'approved' && <StatusBadge status={q.status} label={q.status === 'pending' ? 'Pending review' : undefined} />}
                                        <ChevronDown className={cn('size-4 text-muted-foreground transition-transform', open === q.id && 'rotate-180')} />
                                    </div>
                                </button>
                            </div>
                            {open === q.id && (
                                <div className="mt-3 ml-9 space-y-3 rounded-md bg-muted/50 p-3 text-small">
                                    {q.type === 'true_false' && <p><span className="font-medium">Answer:</span> {q.answer_index === 0 ? 'True' : 'False'}</p>}
                                    {q.answer && <p className="whitespace-pre-line"><span className="font-medium">Answer:</span> {q.answer}</p>}
                                    {q.explanation && <p className="whitespace-pre-line text-muted-foreground"><span className="font-medium text-foreground">Explanation:</span> {q.explanation}</p>}
                                    {!q.answer && !q.explanation && q.type !== 'mcq' && q.type !== 'true_false' && <p className="text-muted-foreground">No answer written yet.</p>}
                                    <p className="text-xs text-muted-foreground">{q.by ? `Added by ${q.by}` : q.source === 'shared' ? 'Shared bank' : ''}{q.used ? ` · used in ${q.used} ${q.used === 1 ? 'paper' : 'papers'}` : ' · not used in a paper yet'}</p>
                                    <div className="flex flex-wrap gap-2">
                                        {q.editable && <Button size="sm" variant="outline" onClick={() => setEditing(q)}><Pencil /> Edit</Button>}
                                        {can.create && <Button size="sm" variant="outline" onClick={() => setEditing({ ...q, id: undefined })}><Copy /> Use as a starting point</Button>}
                                        {can.approve && q.editable && q.status === 'pending' && <>
                                            <Button size="sm" onClick={() => decide(q, 'approve')}><CheckCircle2 /> Approve</Button>
                                            <Button size="sm" variant="outline" onClick={() => decide(q, 'reject')}><X /> Reject</Button>
                                        </>}
                                        {mode === 'school' && can.share && q.source === 'school' && q.status === 'approved' && !q.share_status && <Button size="sm" variant="outline" onClick={() => share(q)}><Send /> Send to shared bank</Button>}
                                        {q.deletable && <Button size="sm" variant="ghost" className="text-destructive" onClick={() => remove(q)}><Trash2 /> Delete</Button>}
                                    </div>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <Pagination page={questions} />

            {editing && <QuestionForm base={base} start={editing} props={props} onClose={() => setEditing(null)} />}
            {chapterDialog && <ChapterDialog base={base} props={props} mode={mode} onClose={() => setChapterDialog(false)} />}
        </div>
    );
}

type Check = { same: { id: number; text: string; shared: boolean } | null; similar: { id: number; text: string; score: number; shared: boolean }[] };

/** Add or edit a question. Checks for the same question (asked any way) while typing. */
export function QuestionForm({ base, start, props, onClose, submitTo, submitLabel }: { base: string; start: Partial<Question>; props: BankProps; onClose: () => void; submitTo?: string; submitLabel?: string }) {
    const { subjects, levels, types, difficulties, classLevels } = props;
    const editing = !!start.id;
    const form = useForm({
        subject_id: start.subject_id ?? '' as number | '', level: start.level ?? ('' as number | ''), chapter_id: start.chapter_id ?? ('' as number | ''), topic_id: start.topic_id ?? ('' as number | ''),
        type: start.type ?? 'short', difficulty: start.difficulty ?? 'medium', marks: start.marks ?? 2,
        text: start.text ?? '', text_ur: start.text_ur ?? '', options: (start.options?.length ? start.options : [{ text: '' }, { text: '' }, { text: '' }, { text: '' }]) as Option[],
        answer_index: start.answer_index ?? ('' as number | ''), answer: start.answer ?? '', explanation: start.explanation ?? '', force: false,
    });
    const d = form.data;
    const [chapters, setChapters] = useState<Chapter[]>([]);
    const [check, setCheck] = useState<Check | null>(null);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => {
        if (d.subject_id === '' || d.level === '') { setChapters([]); return; }
        void getChapters(base, Number(d.subject_id), Number(d.level)).then(setChapters);
    }, [base, d.subject_id, d.level]);

    // The duplicate check while typing (nothing is saved).
    useEffect(() => {
        window.clearTimeout(timer.current);
        const ready = d.subject_id !== '' && d.level !== '' && (d.text.trim().length > 3 || d.text_ur.trim().length > 3);
        if (!ready) { setCheck(null); return; }
        timer.current = window.setTimeout(() => {
            sendJson<Check>(`${base}/check${editing && !submitTo ? `?ignore=${start.id}` : ''}`, 'POST', { ...d, answer_index: d.type === 'mcq' ? (d.answer_index === '' ? 0 : d.answer_index) : d.answer_index === '' ? 0 : d.answer_index })
                .then(setCheck).catch(() => setCheck(null));
        }, 700);
        return () => window.clearTimeout(timer.current);
    }, [base, editing, submitTo, start.id, d.subject_id, d.level, d.type, d.text, d.text_ur, JSON.stringify(d.options)]); // eslint-disable-line react-hooks/exhaustive-deps

    const topics = useMemo(() => chapters.find((c) => c.id === Number(d.chapter_id))?.topics ?? [], [chapters, d.chapter_id]);
    const setOption = (k: number, text: string) => form.setData('options', d.options.map((o, i) => (i === k ? { ...o, text } : o)));
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => onClose() };
        if (submitTo) form.post(submitTo, opts);
        else if (editing) form.put(`${base}/${start.id}`, opts);
        else form.post(base, opts);
    };
    const err = form.errors as Record<string, string | undefined>;

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{editing ? 'Edit question' : 'Add question'}</DialogTitle>
                        <DialogDescription>Each question is checked against the bank, so the same question (even asked differently) is never added twice.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Subject" htmlFor="qb_s" error={err.subject_id} required>
                            <NativeSelect id="qb_s" value={d.subject_id} onChange={(e) => form.setData((x) => ({ ...x, subject_id: e.target.value ? Number(e.target.value) : '', chapter_id: '', topic_id: '' }))}>
                                <option value="">Choose…</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Class" htmlFor="qb_l" error={err.level} required>
                            <NativeSelect id="qb_l" value={d.level} onChange={(e) => form.setData((x) => ({ ...x, level: e.target.value === '' ? '' : Number(e.target.value), chapter_id: '', topic_id: '' }))}>
                                <option value="">Choose…</option>{levels.map((l) => <option key={l.value} value={l.value}>{levelLabel(levels, classLevels, l.value)}</option>)}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Chapter" htmlFor="qb_c" error={err.chapter_id} hint={d.subject_id !== '' && d.level !== '' && chapters.length === 0 ? 'No chapters yet: add them with “Chapters”.' : undefined}>
                            <NativeSelect id="qb_c" value={d.chapter_id} disabled={chapters.length === 0} onChange={(e) => form.setData((x) => ({ ...x, chapter_id: e.target.value ? Number(e.target.value) : '', topic_id: '' }))}>
                                <option value="">—</option>{chapters.map((c) => <option key={c.id} value={c.id}>{c.number ? `${c.number}. ` : ''}{c.title}</option>)}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Topic" htmlFor="qb_t" error={err.topic_id}>
                            <NativeSelect id="qb_t" value={d.topic_id} disabled={topics.length === 0} onChange={(e) => form.setData('topic_id', e.target.value ? Number(e.target.value) : '')}>
                                <option value="">—</option>{topics.map((t) => <option key={t.id} value={t.id}>{t.title}</option>)}
                            </NativeSelect>
                        </FormField>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <FormField label="Type" htmlFor="qb_ty" error={err.type} required>
                            <NativeSelect id="qb_ty" value={d.type} onChange={(e) => form.setData((x) => ({ ...x, type: e.target.value, answer_index: '' }))}>
                                {Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Difficulty" htmlFor="qb_d" error={err.difficulty} required>
                            <NativeSelect id="qb_d" value={d.difficulty} onChange={(e) => form.setData('difficulty', e.target.value)}>
                                {Object.entries(difficulties).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Marks" htmlFor="qb_m" error={err.marks} required>
                            <Input id="qb_m" type="number" min={0.25} step={0.25} value={d.marks} onChange={(e) => form.setData('marks', Number(e.target.value))} />
                        </FormField>
                    </div>
                    <FormField label={d.type === 'fill_blank' ? 'Question (use ____ for the blank)' : 'Question'} htmlFor="qb_q" error={err.text}>
                        <Textarea id="qb_q" rows={3} value={d.text} onChange={(e) => form.setData('text', e.target.value)} placeholder={d.type === 'mcq' ? 'e.g. Which gas do plants take in for photosynthesis?' : 'e.g. Define photosynthesis.'} />
                    </FormField>
                    {(check?.same || err.duplicate) && (
                        <div role="alert" className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-small">
                            <p className="font-medium text-destructive">Already in the {check?.same?.shared ? 'shared bank' : 'bank'}</p>
                            <p className="mt-1">{check?.same ? `“${check.same.text}”` : err.duplicate}</p>
                            <p className="mt-1 text-muted-foreground">The same question, asked this way or differently, can't be added twice.</p>
                        </div>
                    )}
                    {!check?.same && (check?.similar.length || err.similar) ? (
                        <div className="rounded-md border border-warning/40 bg-warning/5 p-3 text-small">
                            <p className="font-medium">Very similar question{(check?.similar.length ?? 0) > 1 ? 's' : ''} already in the bank</p>
                            <ul className="mt-1 list-disc space-y-0.5 pl-5">{check?.similar.map((s) => <li key={s.id}>“{s.text}” <span className="text-muted-foreground">({s.score}% alike)</span></li>)}</ul>
                            {!check?.similar.length && err.similar && <p className="mt-1">{err.similar}</p>}
                            <label className="mt-2 flex items-center gap-2"><Checkbox checked={d.force} onCheckedChange={(v) => form.setData('force', v === true)} /> Mine is a different question — save anyway</label>
                        </div>
                    ) : null}

                    <FormField label="Question in Urdu (optional)" htmlFor="qb_qu" error={err.text_ur}>
                        <Textarea id="qb_qu" dir="rtl" rows={2} className="font-urdu text-lg" value={d.text_ur} onChange={(e) => form.setData('text_ur', e.target.value)} />
                    </FormField>

                    {d.type === 'mcq' && (
                        <fieldset className="space-y-2">
                            <legend className="mb-1 text-small font-medium">Options <span className="font-normal text-muted-foreground">(tick the correct one)</span></legend>
                            {d.options.map((o, k) => (
                                <div key={k} className="flex items-center gap-2">
                                    <input type="radio" name="qb_ans" aria-label={`Option ${String.fromCharCode(65 + k)} is correct`} className="size-4 accent-[var(--primary)]" checked={d.answer_index === k} onChange={() => form.setData('answer_index', k)} />
                                    <span className="w-5 text-small text-muted-foreground">{String.fromCharCode(65 + k)}</span>
                                    <Input value={o.text} onChange={(e) => setOption(k, e.target.value)} aria-label={`Option ${String.fromCharCode(65 + k)}`} />
                                    {d.options.length > 2 && <Button type="button" variant="ghost" size="icon" aria-label="Remove option" onClick={() => form.setData((x) => ({ ...x, options: x.options.filter((_, i) => i !== k), answer_index: x.answer_index === k ? '' : x.answer_index !== '' && x.answer_index > k ? x.answer_index - 1 : x.answer_index }))}><X /></Button>}
                                </div>
                            ))}
                            {d.options.length < 6 && <Button type="button" variant="outline" size="sm" onClick={() => form.setData('options', [...d.options, { text: '' }])}><Plus /> Option</Button>}
                            {(err.options || err.answer_index) && <p className="text-small text-destructive">{err.options ?? err.answer_index}</p>}
                        </fieldset>
                    )}
                    {d.type === 'true_false' && (
                        <FormField label="Answer" htmlFor="qb_tf" error={err.answer_index} required>
                            <NativeSelect id="qb_tf" value={d.answer_index} onChange={(e) => form.setData('answer_index', e.target.value === '' ? '' : Number(e.target.value))}>
                                <option value="">Choose…</option><option value={0}>True</option><option value={1}>False</option>
                            </NativeSelect>
                        </FormField>
                    )}
                    {d.type !== 'mcq' && d.type !== 'true_false' && (
                        <FormField label="Answer (optional, for the answer key)" htmlFor="qb_a" error={err.answer}>
                            <Textarea id="qb_a" rows={2} value={d.answer} onChange={(e) => form.setData('answer', e.target.value)} />
                        </FormField>
                    )}
                    <FormField label="Explanation (optional)" htmlFor="qb_e" error={err.explanation}>
                        <Textarea id="qb_e" rows={2} value={d.explanation} onChange={(e) => form.setData('explanation', e.target.value)} />
                    </FormField>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
                        <Button type="submit" loading={form.processing} disabled={!!check?.same}>{submitLabel ?? (editing ? 'Save' : 'Add to bank')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Chapters and topics of a subject at a class level (shared ones, plus the school's own). */
export function ChapterDialog({ base, props, mode, onClose }: { base: string; props: BankProps; mode: 'school' | 'platform'; onClose: () => void }) {
    const { subjects, levels, classLevels, filters } = props;
    const [subject, setSubject] = useState<number | ''>(filters.subject ?? '');
    const [level, setLevel] = useState<number | ''>(filters.level ?? '');
    const [chapters, setChapters] = useState<Chapter[]>([]);
    const [topicFor, setTopicFor] = useState<number | null>(null);
    const [topic, setTopic] = useState('');
    const form = useForm({ number: '' as number | '', title: '', title_ur: '' });
    const load = () => { if (subject !== '' && level !== '') void getChapters(base, Number(subject), Number(level)).then(setChapters); else setChapters([]); };
    useEffect(load, [base, subject, level]); // eslint-disable-line react-hooks/exhaustive-deps

    const add = (e: FormEvent) => {
        e.preventDefault();
        form.transform((x) => ({ ...x, subject_id: subject, level }));
        form.post(`${base}/chapters`, { preserveScroll: true, preserveState: true, onSuccess: () => { form.reset(); load(); } });
    };
    const addTopic = (chapterId: number) => {
        if (!topic.trim()) return;
        router.post(`${base}/topics`, { chapter_id: chapterId, title: topic }, { preserveScroll: true, preserveState: true, onSuccess: () => { setTopic(''); setTopicFor(null); load(); } });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Chapters and topics</DialogTitle>
                    <DialogDescription>{mode === 'platform' ? 'Chapters here are shared with every school.' : 'Shared chapters come from TaleemERP. You can add your own chapters and topics too.'}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-3 sm:grid-cols-2">
                    <FormField label="Subject" htmlFor="ch_s"><NativeSelect id="ch_s" value={subject} onChange={(e) => setSubject(e.target.value ? Number(e.target.value) : '')}><option value="">Choose…</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                    <FormField label="Class" htmlFor="ch_l"><NativeSelect id="ch_l" value={level} onChange={(e) => setLevel(e.target.value === '' ? '' : Number(e.target.value))}><option value="">Choose…</option>{levels.map((l) => <option key={l.value} value={l.value}>{levelLabel(levels, classLevels, l.value)}</option>)}</NativeSelect></FormField>
                </div>
                {subject !== '' && level !== '' && (
                    <div className="space-y-3">
                        {chapters.length === 0 ? <p className="text-small text-muted-foreground">No chapters yet for this subject and class.</p> : (
                            <ul className="divide-y rounded-md border">
                                {chapters.map((c) => (
                                    <li key={c.id} className="px-3 py-2 text-small">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-medium">{c.number ? `${c.number}. ` : ''}{c.title} <span className="font-normal text-muted-foreground">· {c.questions} questions{mode === 'school' ? (c.shared ? ' · shared' : ' · our school') : ''}</span></span>
                                            <span className="flex gap-1">
                                                <Button size="sm" variant="ghost" onClick={() => setTopicFor(topicFor === c.id ? null : c.id)}><Plus /> Topic</Button>
                                                {mode === 'platform' && <Button size="sm" variant="ghost" className="text-destructive" aria-label="Delete chapter" onClick={() => router.delete(`${base}/chapters/${c.id}`, { preserveScroll: true, preserveState: true, onSuccess: load })}><Trash2 /></Button>}
                                            </span>
                                        </div>
                                        {c.topics.length > 0 && <p className="mt-0.5 text-muted-foreground">{c.topics.map((t) => t.title).join(' · ')}</p>}
                                        {topicFor === c.id && (
                                            <div className="mt-2 flex gap-2"><Input autoFocus placeholder="Topic name" value={topic} onChange={(e) => setTopic(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); addTopic(c.id); } }} /><Button size="sm" onClick={() => addTopic(c.id)}>Add</Button></div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <form onSubmit={add} className="grid gap-2 sm:grid-cols-[5rem_1fr_auto] sm:items-end">
                            <FormField label="No." htmlFor="ch_n"><Input id="ch_n" type="number" min={0} value={form.data.number} onChange={(e) => form.setData('number', e.target.value === '' ? '' : Number(e.target.value))} /></FormField>
                            <FormField label="New chapter" htmlFor="ch_t" error={form.errors.title}><Input id="ch_t" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} placeholder="e.g. Plants and their parts" /></FormField>
                            <Button type="submit" loading={form.processing}><Plus /> Add</Button>
                        </form>
                    </div>
                )}
                <DialogFooter><Button variant="outline" onClick={onClose}>Done</Button></DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
