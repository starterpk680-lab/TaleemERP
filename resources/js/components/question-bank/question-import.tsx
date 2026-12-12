import { Link } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, CheckCircle2, ChevronDown, ClipboardPaste, Download, FileSpreadsheet, RefreshCw, Upload, X, XCircle } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { levelLabel, type Chapter, type Option } from '@/components/question-bank/question-bank';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { postForm, sendJson } from '@/lib/http';
import { cn } from '@/lib/utils';

export type ImportProps = {
    subjects: { id: number; name: string }[];
    levels: { value: number; label: string }[];
    classLevels: { name: string; level: number }[];
    types: Record<string, string>;
    difficulties: Record<string, string>;
    maxRows: number;
    start: { subject_id: number | null; level: number | null };
};
type Row = {
    row: number; subject_id: number; level: number; chapter_id: number | null; topic_id: number | null; new_chapter: string | null; new_topic: string | null;
    type: string; difficulty: string; marks: number; text: string; text_ur: string; options: Option[] | null; answer_index: number | null; answer: string; explanation: string;
    status: 'new' | 'similar' | 'same' | 'repeat' | 'fix'; note: string | null; issues: string[]; include: boolean;
};
type Result = { added: number; skipped: number; failed: string[] };

const STATUS: Record<Row['status'], { label: string; tone: string; icon: typeof CheckCircle2 }> = {
    new: { label: 'New', tone: 'bg-success/10 text-success', icon: CheckCircle2 },
    similar: { label: 'Very similar', tone: 'bg-warning/15 text-warning', icon: AlertTriangle },
    same: { label: 'Already in bank', tone: 'bg-destructive/10 text-destructive', icon: XCircle },
    repeat: { label: 'Repeated in list', tone: 'bg-destructive/10 text-destructive', icon: XCircle },
    fix: { label: 'Needs fixing', tone: 'bg-destructive/10 text-destructive', icon: AlertTriangle },
};

const EXAMPLE = `1. Which gas do plants take in for photosynthesis?
a) Oxygen  b) Carbon dioxide*  c) Nitrogen  d) Hydrogen
2. Define photosynthesis. (2 marks)
ضیائی تالیف کی تعریف کریں۔
Answer: The process by which green plants make food using sunlight.
3. Roots absorb water from the soil. (True/False)
Answer: True
4. Water boils at ____ °C.
Answer: 100`;

/** Bulk import: choose defaults, upload a file or paste, review every row (duplicates marked), then save. */
export function QuestionImport({ base, props }: { base: string; props: ImportProps }) {
    const { subjects, levels, classLevels, types, difficulties, maxRows, start } = props;
    const [defaults, setDefaults] = useState({ subject_id: start.subject_id ?? ('' as number | ''), level: start.level ?? ('' as number | ''), chapter_id: '' as number | '', type: 'short', difficulty: 'medium', marks: 2 });
    const [chapters, setChapters] = useState<Chapter[]>([]);
    const [method, setMethod] = useState<'file' | 'paste'>('file');
    const [file, setFile] = useState<File | null>(null);
    const [text, setText] = useState('');
    const [rows, setRows] = useState<Row[] | null>(null);
    const [open, setOpen] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<Result | null>(null);
    const ready = defaults.subject_id !== '' && defaults.level !== '';

    useEffect(() => {
        if (!ready) { setChapters([]); return; }
        void fetch(`${base}/chapters?subject=${defaults.subject_id}&level=${defaults.level}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : { chapters: [] })).then((j: { chapters: Chapter[] }) => setChapters(j.chapters));
    }, [base, ready, defaults.subject_id, defaults.level]);

    const payloadDefaults = { ...defaults, chapter_id: defaults.chapter_id === '' ? null : defaults.chapter_id };
    const read = async () => {
        setError(null); setBusy(true);
        try {
            const body = new FormData();
            Object.entries(payloadDefaults).forEach(([k, v]) => v !== null && body.append(`defaults[${k}]`, String(v)));
            if (method === 'file' && file) body.append('file', file); else body.append('text', text);
            const res = await postForm<{ rows: Row[] }>(`${base}/import/preview`, body);
            setRows(res.rows); setOpen(null);
        } catch (e) { setError((e as Error).message); } finally { setBusy(false); }
    };
    const recheck = async () => {
        if (!rows) return;
        setError(null); setBusy(true);
        try {
            const res = await sendJson<{ rows: Row[] }>(`${base}/import/preview`, 'POST', { defaults: payloadDefaults, rows });
            // Keep the person's ticks where the row is still allowed.
            setRows(res.rows.map((r, i) => ({ ...r, include: ['new', 'similar'].includes(r.status) ? (rows[i]?.include ?? r.include) || r.status === 'new' : false })));
        } catch (e) { setError((e as Error).message); } finally { setBusy(false); }
    };
    const save = async () => {
        if (!rows) return;
        setError(null); setBusy(true);
        try {
            setResult(await sendJson<Result>(`${base}/import`, 'POST', { defaults: payloadDefaults, rows }));
        } catch (e) { setError((e as Error).message); } finally { setBusy(false); }
    };
    const edit = (i: number, patch: Partial<Row>) => setRows((rs) => rs!.map((r, k) => (k === i ? { ...r, ...patch } : r)));
    const counts = useMemo(() => (rows ?? []).reduce<Record<string, number>>((a, r) => ({ ...a, [r.status]: (a[r.status] ?? 0) + 1 }), {}), [rows]);
    const picked = (rows ?? []).filter((r) => r.include && ['new', 'similar'].includes(r.status)).length;
    const chapterName = (r: Row) => r.new_chapter ? `New chapter: ${r.new_chapter}` : chapters.find((c) => c.id === r.chapter_id)?.title ?? (r.chapter_id ? 'Chapter' : '—');

    if (result) {
        return (
            <div className="mx-auto max-w-lg space-y-4 rounded-lg border bg-card p-6 text-center">
                <CheckCircle2 className="mx-auto size-12 text-success" />
                <p className="text-lg font-semibold">{result.added} {result.added === 1 ? 'question' : 'questions'} added</p>
                {result.skipped > 0 && <p className="text-small text-muted-foreground">{result.skipped} skipped (already in the bank, repeated, or needing a fix).</p>}
                {result.failed.length > 0 && <ul className="space-y-1 text-left text-small text-destructive">{result.failed.map((f) => <li key={f}>{f}</li>)}</ul>}
                <div className="flex justify-center gap-2">
                    <Button asChild><Link href={base}>Open the question bank</Link></Button>
                    <Button variant="outline" onClick={() => { setResult(null); setRows(null); setFile(null); setText(''); }}>Import more</Button>
                </div>
            </div>
        );
    }

    return (
        <div className="space-y-6">
            <section className="space-y-3 rounded-lg border bg-card p-4">
                <h2 className="font-semibold">1. What are these questions for?</h2>
                <p className="text-small text-muted-foreground">Used for every question unless the file has its own Subject, Class, Chapter, Type, Marks or Difficulty for that row.</p>
                <div className="grid gap-3 sm:grid-cols-3">
                    <FormField label="Subject" htmlFor="im_s" required><NativeSelect id="im_s" value={defaults.subject_id} onChange={(e) => setDefaults((d) => ({ ...d, subject_id: e.target.value ? Number(e.target.value) : '', chapter_id: '' }))}><option value="">Choose…</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                    <FormField label="Class" htmlFor="im_l" required><NativeSelect id="im_l" value={defaults.level} onChange={(e) => setDefaults((d) => ({ ...d, level: e.target.value === '' ? '' : Number(e.target.value), chapter_id: '' }))}><option value="">Choose…</option>{levels.map((l) => <option key={l.value} value={l.value}>{levelLabel(levels, classLevels, l.value)}</option>)}</NativeSelect></FormField>
                    <FormField label="Chapter" htmlFor="im_c"><NativeSelect id="im_c" value={defaults.chapter_id} disabled={chapters.length === 0} onChange={(e) => setDefaults((d) => ({ ...d, chapter_id: e.target.value ? Number(e.target.value) : '' }))}><option value="">— or from the file —</option>{chapters.map((c) => <option key={c.id} value={c.id}>{c.number ? `${c.number}. ` : ''}{c.title}</option>)}</NativeSelect></FormField>
                    <FormField label="Type when not given" htmlFor="im_t"><NativeSelect id="im_t" value={defaults.type} onChange={(e) => setDefaults((d) => ({ ...d, type: e.target.value }))}>{Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect></FormField>
                    <FormField label="Difficulty" htmlFor="im_d"><NativeSelect id="im_d" value={defaults.difficulty} onChange={(e) => setDefaults((d) => ({ ...d, difficulty: e.target.value }))}>{Object.entries(difficulties).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect></FormField>
                    <FormField label="Marks when not given" htmlFor="im_m"><Input id="im_m" type="number" min={0.25} step={0.25} value={defaults.marks} onChange={(e) => setDefaults((d) => ({ ...d, marks: Number(e.target.value) }))} /></FormField>
                </div>
            </section>

            <section className="space-y-3 rounded-lg border bg-card p-4">
                <h2 className="font-semibold">2. Add the questions</h2>
                <Tabs value={method} onValueChange={(v) => setMethod(v as 'file' | 'paste')}>
                    <TabsList><TabsTrigger value="file"><FileSpreadsheet /> Excel / CSV file</TabsTrigger><TabsTrigger value="paste"><ClipboardPaste /> Paste many</TabsTrigger></TabsList>
                    <TabsContent value="file" className="mt-3 space-y-3">
                        <p className="text-small text-muted-foreground">Download our template, fill one question per row, and upload it. Columns: Type, Question, Question (Urdu), Option A–D, Correct (A–D or True/False), Answer, Explanation, Marks, Difficulty, Chapter, Topic, and optionally Subject and Class. Up to {maxRows} questions.</p>
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild><a href={`${base}/import/template?format=xlsx`}><Download /> Excel template</a></Button>
                            <Button variant="outline" asChild><a href={`${base}/import/template?format=csv`}><Download /> CSV template</a></Button>
                        </div>
                        <label className={cn('flex cursor-pointer flex-col items-center gap-2 rounded-lg border-2 border-dashed p-6 text-center text-small', file ? 'border-primary/50 bg-primary/5' : 'text-muted-foreground')}>
                            <Upload className="size-6" />
                            {file ? <span className="font-medium text-foreground">{file.name}</span> : <span>Choose the filled .xlsx or .csv file</span>}
                            <input type="file" accept=".xlsx,.csv" className="sr-only" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
                        </label>
                    </TabsContent>
                    <TabsContent value="paste" className="mt-3 space-y-2">
                        <p className="text-small text-muted-foreground">Number each question (1. 2. 3.). Options as a) b) c) d) on one line or separate lines; mark the right one with * or write “Answer: b”. Add “(2 marks)”, “(True/False)”, ____ for blanks, and Urdu on its own line.</p>
                        <Textarea rows={12} value={text} onChange={(e) => setText(e.target.value)} placeholder={EXAMPLE} className="font-mono text-small" />
                        {!text && <Button variant="ghost" size="sm" onClick={() => setText(EXAMPLE)}>Fill with the example</Button>}
                    </TabsContent>
                </Tabs>
                {error && <p role="alert" className="text-small text-destructive">{error}</p>}
                <Button onClick={read} loading={busy && !rows} disabled={!ready || busy || (method === 'file' ? !file : text.trim() === '')}>Read questions</Button>
                {!ready && <p className="text-small text-muted-foreground">Choose the subject and class first.</p>}
            </section>

            {rows && (
                <section className="space-y-3 rounded-lg border bg-card p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-semibold">3. Check, then add · {rows.length} found</h2>
                        <div className="flex flex-wrap gap-1.5 text-xs">
                            {(Object.keys(STATUS) as Row['status'][]).filter((k) => counts[k]).map((k) => <span key={k} className={cn('rounded-full px-2 py-0.5 font-medium', STATUS[k].tone)}>{counts[k]} {STATUS[k].label.toLowerCase()}</span>)}
                        </div>
                    </div>
                    <p className="text-small text-muted-foreground">New questions are ticked. Very similar ones are left for you to decide. Questions already in the bank or repeated in this list are never added. Open a row to correct it, then “Check again”.</p>
                    <ul className="divide-y rounded-md border">
                        {rows.map((r, i) => {
                            const st = STATUS[r.status];
                            const allowed = r.status === 'new' || r.status === 'similar';
                            return (
                                <li key={i} className="px-3 py-2.5">
                                    <div className="flex items-start gap-3">
                                        <Checkbox className="mt-1" checked={r.include && allowed} disabled={!allowed} onCheckedChange={(v) => edit(i, { include: v === true })} aria-label={`Include question ${r.row}`} />
                                        <button type="button" className="min-w-0 flex-1 text-left" onClick={() => setOpen(open === i ? null : i)} aria-expanded={open === i}>
                                            <p className="text-small"><span className="text-muted-foreground">{r.row}.</span> {r.text || <span dir="rtl" className="font-urdu">{r.text_ur}</span>}</p>
                                            {r.options && <p className="text-xs text-muted-foreground">{r.options.map((o, k) => `${String.fromCharCode(97 + k)}) ${o.text || o.text_ur}${r.answer_index === k ? ' ✓' : ''}`).join('   ')}</p>}
                                            <p className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                                                <span className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-medium', st.tone)}><st.icon className="size-3" />{st.label}</span>
                                                {types[r.type]} · {r.marks} {r.marks === 1 ? 'mark' : 'marks'} · {difficulties[r.difficulty]} · {chapterName(r)}
                                                <ChevronDown className={cn('size-3.5 transition-transform', open === i && 'rotate-180')} />
                                            </p>
                                            {(r.note || r.issues.length > 0) && <p className={cn('mt-0.5 text-xs', r.status === 'similar' ? 'text-warning' : 'text-destructive')}>{[r.note, ...r.issues].filter(Boolean).join(' ')}</p>}
                                        </button>
                                    </div>
                                    {open === i && <RowEditor row={r} types={types} difficulties={difficulties} onChange={(p) => edit(i, p)} />}
                                </li>
                            );
                        })}
                    </ul>
                    {error && <p role="alert" className="text-small text-destructive">{error}</p>}
                    <div className="flex flex-wrap gap-2">
                        <Button onClick={save} loading={busy} disabled={busy || picked === 0}>Add {picked} {picked === 1 ? 'question' : 'questions'} to the bank</Button>
                        <Button variant="outline" onClick={recheck} disabled={busy}><RefreshCw /> Check again</Button>
                        <Button variant="ghost" onClick={() => setRows(null)}><X /> Start over</Button>
                    </div>
                </section>
            )}
            <Button variant="ghost" asChild><Link href={base} onClick={(e) => { if (rows && !window.confirm('Leave without adding these questions?')) e.preventDefault(); }}><ArrowLeft /> Back to the question bank</Link></Button>
        </div>
    );
}

/** Correct one imported row before adding it. */
function RowEditor({ row, types, difficulties, onChange }: { row: Row; types: Record<string, string>; difficulties: Record<string, string>; onChange: (p: Partial<Row>) => void }) {
    const opts = row.options ?? [];
    return (
        <div className="mt-2 ml-8 space-y-2 rounded-md bg-muted/50 p-3">
            <Textarea rows={2} value={row.text} onChange={(e) => onChange({ text: e.target.value })} aria-label="Question" />
            <Textarea rows={1} dir="rtl" className="font-urdu" value={row.text_ur} onChange={(e) => onChange({ text_ur: e.target.value })} aria-label="Question in Urdu" placeholder="اردو (اختیاری)" />
            <div className="grid gap-2 sm:grid-cols-3">
                <NativeSelect aria-label="Type" value={row.type} onChange={(e) => onChange({ type: e.target.value, answer_index: null, options: e.target.value === 'mcq' ? (opts.length ? opts : [{ text: '' }, { text: '' }, { text: '' }, { text: '' }]) : row.options })}>{Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect>
                <NativeSelect aria-label="Difficulty" value={row.difficulty} onChange={(e) => onChange({ difficulty: e.target.value })}>{Object.entries(difficulties).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect>
                <Input aria-label="Marks" type="number" min={0.25} step={0.25} value={row.marks} onChange={(e) => onChange({ marks: Number(e.target.value) })} />
            </div>
            {row.type === 'mcq' && opts.map((o, k) => (
                <div key={k} className="flex items-center gap-2">
                    <input type="radio" name={`ans_${row.row}`} className="size-4" checked={row.answer_index === k} onChange={() => onChange({ answer_index: k })} aria-label={`Option ${String.fromCharCode(65 + k)} is correct`} />
                    <Input value={o.text || o.text_ur || ''} onChange={(e) => onChange({ options: opts.map((x, j) => (j === k ? { ...x, text: e.target.value, text_ur: '' } : x)) })} aria-label={`Option ${String.fromCharCode(65 + k)}`} />
                </div>
            ))}
            {row.type === 'true_false' && (
                <NativeSelect aria-label="Answer" value={row.answer_index ?? ''} onChange={(e) => onChange({ answer_index: e.target.value === '' ? null : Number(e.target.value) })}><option value="">Answer…</option><option value={0}>True</option><option value={1}>False</option></NativeSelect>
            )}
            {row.type !== 'mcq' && row.type !== 'true_false' && <Input value={row.answer} onChange={(e) => onChange({ answer: e.target.value })} aria-label="Answer" placeholder="Answer (optional)" />}
        </div>
    );
}
