import { Head, Link, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, ArrowRight, Bookmark, Check, FileText, Loader2, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { getJson, sendJson, type HttpError } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Opt = { id: number; name: string };
type Props = {
    classes: { id: number; name: string; level: number | null }[];
    subjects: { id: number; name: string; bank_subject_id: number | null }[];
    bankSubjects: Opt[]; levels: Opt[]; exams: Opt[];
    types: Record<string, string>;
    presets: Preset[];
    templates: Template[];
};
type TplSettings = { sections: { type: string; count: number; marks: number | null }[]; mix: string; avoid_days?: number; source?: string; versions?: number; version_mode?: 'shuffle' | 'different'; time_allowed?: string };
type Preset = { key: string; name: string; settings: TplSettings };
type Template = { id: number; name: string; settings: TplSettings };
type Chapter = { id: number; number: number | null; title: string; title_ur: string | null; counts: Record<string, number> };
type Row = { type: string; count: number; marks: number };
type Made = { id: number; title: string; version: string | null; total_marks: number; questions: number; url: string };

const STEPS = ['Paper', 'Chapters', 'Questions', 'Versions'];
const DEFAULT_ROWS: Row[] = [
    { type: 'mcq', count: 10, marks: 1 }, { type: 'true_false', count: 0, marks: 1 }, { type: 'fill_blank', count: 0, marks: 1 },
    { type: 'short', count: 6, marks: 2 }, { type: 'numerical', count: 0, marks: 3 }, { type: 'long', count: 3, marks: 5 }, { type: 'diagram', count: 0, marks: 5 },
];
const MIXES = [
    { id: 'balanced', name: 'Balanced', hint: '30% easy · 50% medium · 20% hard' },
    { id: 'easy', name: 'Mostly easy', hint: '60% easy · 30% medium · 10% hard' },
    { id: 'hard', name: 'Mostly hard', hint: '10% easy · 40% medium · 50% hard' },
    { id: 'any', name: 'Any', hint: 'Ignore difficulty' },
];

export default function GeneratePaper({ classes, subjects, bankSubjects, levels, exams, types, presets, templates: initialTemplates }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'question-papers');
    useBreadcrumbs([{ title: 'Question papers', href: base }, { title: 'Generate from bank' }]);

    const [step, setStep] = useState(0);
    const [f, setF] = useState({ title: '', exam_title: '', time_allowed: '', class_id: '', subject_id: '', exam_id: '', bank_subject_id: '', bank_level: '' });
    const set = (patch: Partial<typeof f>) => setF((x) => ({ ...x, ...patch }));
    const [chapters, setChapters] = useState<Chapter[] | null>(null);
    const [picked, setPicked] = useState<number[]>([]);
    const [rows, setRows] = useState<Row[]>(DEFAULT_ROWS);
    const [opts, setOpts] = useState({ mix: 'balanced', avoid_days: 90, source: 'all', versions: 1, version_mode: 'shuffle' as 'shuffle' | 'different' });
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [made, setMade] = useState<{ papers: Made[]; warnings: string[] } | null>(null);
    const [templates, setTemplates] = useState<Template[]>(initialTemplates);
    const [usedTpl, setUsedTpl] = useState<string | null>(null);
    const [tplName, setTplName] = useState('');
    const [tplMsg, setTplMsg] = useState<string | null>(null);

    /** Fill the questions step from a ready-made start or a saved template. */
    const useTemplate = (key: string, t: TplSettings) => {
        setRows(DEFAULT_ROWS.map((r) => {
            const hit = t.sections.find((x) => x.type === r.type);
            return { ...r, count: hit?.count ?? 0, marks: hit?.marks ?? r.marks };
        }));
        setOpts((o) => ({ ...o, mix: t.mix ?? o.mix, avoid_days: t.avoid_days ?? o.avoid_days, source: t.source ?? o.source, versions: t.versions ?? o.versions, version_mode: t.version_mode ?? o.version_mode }));
        if (t.time_allowed) set({ time_allowed: t.time_allowed });
        setUsedTpl(key);
    };
    const saveTemplate = async () => {
        setTplMsg(null);
        try {
            const r = await sendJson<{ template: Template }>(`${base}/templates`, 'POST', {
                name: tplName.trim(),
                settings: { sections: rows.filter((x) => x.count > 0).map((x) => ({ type: x.type, count: x.count, marks: x.marks || null })), ...opts, time_allowed: f.time_allowed },
            });
            setTemplates((ts) => [...ts.filter((x) => x.id !== r.template.id), r.template].sort((a, b) => a.name.localeCompare(b.name)));
            setTplMsg(`Saved as “${r.template.name}”. Choose it next time under “Start from”.`);
            setTplName('');
        } catch (e) {
            setTplMsg((e as HttpError).message);
        }
    };
    const removeTemplate = async (t: Template) => {
        try {
            await sendJson(`${base}/templates/${t.id}`, 'DELETE', {});
            setTemplates((ts) => ts.filter((x) => x.id !== t.id));
        } catch (e) {
            setError((e as HttpError).message);
        }
    };

    // Load chapters (with counts) for the bank subject and class.
    useEffect(() => {
        setChapters(null);
        setPicked([]);
        if (!f.bank_subject_id || f.bank_level === '') return;
        let live = true;
        getJson<{ chapters: Chapter[] }>(`${base}/bank/chapters`, { subject: f.bank_subject_id, level: f.bank_level })
            .then((r) => { if (live) { setChapters(r.chapters); setPicked(r.chapters.map((c) => c.id)); } })
            .catch((e: HttpError) => live && setError(e.message));
        return () => { live = false; };
    }, [base, f.bank_subject_id, f.bank_level]);

    const available = useMemo(() => {
        const out: Record<string, number> = {};
        (chapters ?? []).filter((c) => picked.includes(c.id)).forEach((c) => Object.entries(c.counts).forEach(([t, n]) => { out[t] = (out[t] ?? 0) + n; }));
        return out;
    }, [chapters, picked]);
    const totalQ = rows.reduce((n, r) => n + (r.count || 0), 0);
    const totalMarks = Math.round(rows.reduce((n, r) => n + (r.count || 0) * (r.marks || 0), 0) * 100) / 100;
    const shortBy = rows.filter((r) => r.count > (available[r.type] ?? 0));
    const bankName = bankSubjects.find((s) => String(s.id) === f.bank_subject_id)?.name;
    const levelName = levels.find((l) => String(l.id) === f.bank_level)?.name;

    const canNext = [
        f.title.trim() !== '' && f.bank_subject_id !== '' && f.bank_level !== '',
        chapters !== null && picked.length > 0,
        totalQ > 0 && totalQ <= 80,
        true,
    ][step];

    const pickClass = (id: string) => {
        const c = classes.find((x) => String(x.id) === id);
        set({ class_id: id, ...(c && c.level !== null ? { bank_level: String(c.level) } : {}) });
    };
    const pickSubject = (id: string) => {
        const s = subjects.find((x) => String(x.id) === id);
        set({ subject_id: id, ...(s?.bank_subject_id ? { bank_subject_id: String(s.bank_subject_id) } : {}) });
    };
    const setRow = (i: number, patch: Partial<Row>) => setRows((rs) => rs.map((r, j) => (j === i ? { ...r, ...patch } : r)));

    const generate = async () => {
        setBusy(true);
        setError(null);
        try {
            const num = (v: string) => (v === '' ? null : Number(v));
            const r = await sendJson<{ papers: Made[]; warnings: string[] }>(`${base}/generate`, 'POST', {
                title: f.title, exam_title: f.exam_title || null, time_allowed: f.time_allowed || null,
                class_id: num(f.class_id), subject_id: num(f.subject_id), exam_id: num(f.exam_id),
                bank_subject_id: Number(f.bank_subject_id), bank_level: Number(f.bank_level),
                chapters: picked.length === (chapters?.length ?? 0) ? [] : picked,
                sections: rows.filter((r) => r.count > 0).map((r) => ({ type: r.type, count: r.count, marks: r.marks || null })),
                ...opts,
            });
            if (r.papers.length === 1 && r.warnings.length === 0) { window.location.href = r.papers[0].url; return; }
            setMade(r);
        } catch (e) {
            setError((e as HttpError).message);
        } finally {
            setBusy(false);
        }
    };

    if (made) {
        return (
            <>
                <Head title="Paper generated" />
                <div className="mx-auto max-w-2xl space-y-4">
                    <PageHeader title={made.papers.length > 1 ? `${made.papers.length} papers made` : 'Paper made'} description="Open a paper to check it. You can replace any question with another from the bank, or change it yourself, before printing." />
                    {made.warnings.length > 0 && (
                        <Alert><AlertTriangle /><AlertDescription><ul className="list-disc space-y-0.5 pl-4">{made.warnings.map((w) => <li key={w}>{w}</li>)}</ul></AlertDescription></Alert>
                    )}
                    <ul className="divide-y overflow-hidden rounded-lg border">
                        {made.papers.map((p) => (
                            <li key={p.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                                <span className="flex min-w-0 items-center gap-3">
                                    <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-primary/10 font-semibold text-primary">{p.version ?? <FileText className="size-4" />}</span>
                                    <span className="min-w-0"><span className="block truncate font-medium">{p.title}</span><span className="text-small text-muted-foreground">{p.questions} questions · {Number(p.total_marks)} marks</span></span>
                                </span>
                                <Button size="sm" asChild><a href={p.url}>Open and edit</a></Button>
                            </li>
                        ))}
                    </ul>
                    <div className="flex gap-2"><Button variant="outline" onClick={() => { setMade(null); setStep(2); }}>Make another</Button><Button variant="ghost" asChild><Link href={base}>All question papers</Link></Button></div>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Generate a paper" />
            <div className="mx-auto max-w-3xl space-y-5">
                <PageHeader title="Generate a paper from the question bank" description="Choose the class, subject, chapters and how many questions of each kind. Every question can be replaced or changed afterwards." />

                <ol className="grid grid-cols-4 gap-2" aria-label="Steps">
                    {STEPS.map((s, i) => (
                        <li key={s}>
                            <button type="button" disabled={i > step && !canNext} onClick={() => i < step && setStep(i)}
                                className={cn('flex w-full items-center gap-2 rounded-md border px-2.5 py-2 text-left text-small', i === step ? 'border-primary bg-primary/5 font-semibold text-primary' : i < step ? 'text-foreground hover:bg-muted' : 'text-muted-foreground')}>
                                <span className={cn('flex size-5 shrink-0 items-center justify-center rounded-full text-xs', i < step ? 'bg-primary text-primary-foreground' : i === step ? 'border-2 border-primary' : 'border')}>{i < step ? <Check className="size-3" /> : i + 1}</span>
                                <span className="truncate">{s}</span>
                            </button>
                        </li>
                    ))}
                </ol>

                {error && <Alert variant="destructive"><AlertTriangle /><AlertDescription>{error}</AlertDescription></Alert>}

                {step === 0 && (
                    <SectionCard title="About the paper">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <FormField label="Paper name" htmlFor="g_t" required className="sm:col-span-2" hint="For your list of papers, e.g. Class 8 Science — First term"><Input id="g_t" autoFocus value={f.title} onChange={(e) => set({ title: e.target.value })} /></FormField>
                            <FormField label="Class" htmlFor="g_c"><NativeSelect id="g_c" value={f.class_id} onChange={(e) => pickClass(e.target.value)}><option value="">—</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                            <FormField label="Subject" htmlFor="g_s"><NativeSelect id="g_s" value={f.subject_id} onChange={(e) => pickSubject(e.target.value)}><option value="">—</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                            <FormField label="Bank class level" htmlFor="g_l" required hint="Filled in from the class. Change it if it's wrong."><NativeSelect id="g_l" value={f.bank_level} onChange={(e) => set({ bank_level: e.target.value })}><option value="">Choose</option>{levels.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}</NativeSelect></FormField>
                            <FormField label="Bank subject" htmlFor="g_bs" required hint="Filled in from the subject."><NativeSelect id="g_bs" value={f.bank_subject_id} onChange={(e) => set({ bank_subject_id: e.target.value })}><option value="">Choose</option>{bankSubjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                            <FormField label="Heading on paper" htmlFor="g_h" hint="Leave empty to use the paper name"><Input id="g_h" value={f.exam_title} onChange={(e) => set({ exam_title: e.target.value })} placeholder="e.g. First Term Examination 2027" /></FormField>
                            <FormField label="Time allowed" htmlFor="g_ta"><Input id="g_ta" value={f.time_allowed} onChange={(e) => set({ time_allowed: e.target.value })} placeholder="e.g. 2 hours" /></FormField>
                            <FormField label="Exam (optional)" htmlFor="g_e" className="sm:col-span-2"><NativeSelect id="g_e" value={f.exam_id} onChange={(e) => set({ exam_id: e.target.value })}><option value="">—</option>{exams.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</NativeSelect></FormField>
                        </div>
                    </SectionCard>
                )}

                {step === 1 && (
                    <SectionCard title={`Chapters · ${bankName ?? ''} ${levelName ?? ''}`} description="Questions come only from the ticked chapters, spread evenly over them."
                        actions={chapters && chapters.length > 0 && <Button size="sm" variant="ghost" onClick={() => setPicked(picked.length === chapters.length ? [] : chapters.map((c) => c.id))}>{picked.length === chapters.length ? 'Untick all' : 'Tick all'}</Button>}>
                        {chapters === null ? (
                            <p className="flex items-center gap-2 py-6 text-small text-muted-foreground"><Loader2 className="size-4 animate-spin" /> Loading chapters…</p>
                        ) : chapters.length === 0 ? (
                            <p className="py-6 text-small text-muted-foreground">The bank has no chapters or questions for this subject and class yet. Add questions in the question bank first, or choose another class or subject.</p>
                        ) : (
                            <ul className="divide-y rounded-md border">
                                {chapters.map((c) => {
                                    const n = Object.values(c.counts).reduce((a, b) => a + b, 0);
                                    return (
                                        <li key={c.id}>
                                            <label className="flex cursor-pointer items-center gap-3 px-3 py-2.5 hover:bg-muted/50">
                                                <Checkbox checked={picked.includes(c.id)} onCheckedChange={(v) => setPicked((p) => (v ? [...p, c.id] : p.filter((x) => x !== c.id)))} />
                                                <span className="min-w-0 flex-1"><span className="block text-small font-medium">{c.number ? `${c.number}. ` : ''}{c.title}</span>
                                                    <span className="text-xs text-muted-foreground">{n === 0 ? 'No questions yet' : Object.entries(c.counts).map(([t, k]) => `${k} ${types[t] ?? t}`).join(' · ')}</span></span>
                                                {c.title_ur && <span dir="rtl" lang="ur" className="hidden font-urdu text-small text-muted-foreground sm:block">{c.title_ur}</span>}
                                            </label>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </SectionCard>
                )}

                {step === 2 && (
                    <>
                        <div className="rounded-lg border bg-muted/30 px-4 py-3">
                            <p className="mb-2 text-small font-medium">Start from</p>
                            <div className="flex flex-wrap gap-1.5">
                                {presets.map((p) => (
                                    <button key={p.key} type="button" aria-pressed={usedTpl === p.key} onClick={() => useTemplate(p.key, p.settings)}
                                        className={cn('rounded-full border bg-background px-3 py-1 text-small', usedTpl === p.key ? 'border-primary font-medium text-primary ring-1 ring-primary' : 'hover:bg-muted')}>{p.name}</button>
                                ))}
                                {templates.map((t) => (
                                    <span key={t.id} className={cn('inline-flex items-center rounded-full border bg-background text-small', usedTpl === `t${t.id}` ? 'border-primary text-primary ring-1 ring-primary' : '')}>
                                        <button type="button" aria-pressed={usedTpl === `t${t.id}`} onClick={() => useTemplate(`t${t.id}`, t.settings)} className="flex items-center gap-1 py-1 pr-1 pl-3 font-medium"><Bookmark className="size-3.5" /> {t.name}</button>
                                        <button type="button" aria-label={`Delete template ${t.name}`} title="Delete template" onClick={() => void removeTemplate(t)} className="rounded-full p-1 pr-2 text-muted-foreground hover:text-destructive"><X className="size-3.5" /></button>
                                    </span>
                                ))}
                            </div>
                            <p className="mt-1.5 text-xs text-muted-foreground">Fills in the counts and marks below. You can still change them. Save your own on the last step.</p>
                        </div>
                        <SectionCard title="How many questions" description="Each kind becomes its own section on the paper. Leave a kind at 0 to skip it.">
                            <div className="divide-y rounded-md border">
                                <div className="grid grid-cols-[1fr_5.5rem_5.5rem_5rem] gap-2 bg-muted/40 px-3 py-2 text-xs font-medium text-muted-foreground"><span>Kind</span><span>Questions</span><span>Marks each</span><span className="text-right">In bank</span></div>
                                {rows.map((r, i) => {
                                    const have = available[r.type] ?? 0;
                                    return (
                                        <div key={r.type} className={cn('grid grid-cols-[1fr_5.5rem_5.5rem_5rem] items-center gap-2 px-3 py-2', r.count === 0 && 'text-muted-foreground')}>
                                            <span className="text-small font-medium">{types[r.type]}</span>
                                            <Input aria-label={`${types[r.type]} count`} type="number" min={0} max={50} className="h-8" value={r.count} onChange={(e) => setRow(i, { count: Math.max(0, Math.min(50, Number(e.target.value) || 0)) })} />
                                            <Input aria-label={`${types[r.type]} marks each`} type="number" min={0.25} max={100} step="0.5" className="h-8" value={r.marks} onChange={(e) => setRow(i, { marks: Number(e.target.value) || 0 })} />
                                            <span className={cn('text-right text-small', r.count > have ? 'font-medium text-amber-600' : 'text-muted-foreground')}>{have}</span>
                                        </div>
                                    );
                                })}
                                <div className="grid grid-cols-[1fr_5.5rem_5.5rem_5rem] gap-2 bg-muted/40 px-3 py-2 text-small font-semibold"><span>Total</span><span>{totalQ}</span><span>{totalMarks} marks</span><span /></div>
                            </div>
                            {shortBy.length > 0 && <p className="mt-2 flex items-start gap-1.5 text-small text-amber-700"><AlertTriangle className="mt-0.5 size-4 shrink-0" /> The bank has fewer {shortBy.map((r) => types[r.type]).join(', ')} than you asked for in these chapters. The paper will use what's there, and you can add your own afterwards.</p>}
                            {totalQ > 80 && <p className="mt-2 text-small text-destructive">A paper can hold up to 80 questions.</p>}
                        </SectionCard>
                        <SectionCard title="Choosing questions">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <fieldset className="sm:col-span-2">
                                    <legend className="mb-1.5 text-small font-medium">Difficulty</legend>
                                    <div className="grid gap-2 sm:grid-cols-4">
                                        {MIXES.map((m) => (
                                            <button key={m.id} type="button" onClick={() => setOpts((o) => ({ ...o, mix: m.id }))} aria-pressed={opts.mix === m.id}
                                                className={cn('rounded-md border px-3 py-2 text-left', opts.mix === m.id ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'hover:bg-muted')}>
                                                <span className="block text-small font-medium">{m.name}</span><span className="text-xs text-muted-foreground">{m.hint}</span>
                                            </button>
                                        ))}
                                    </div>
                                </fieldset>
                                <FormField label="Skip questions we used in the last" htmlFor="g_av" hint="Used ones are picked only when nothing else is left.">
                                    <NativeSelect id="g_av" value={opts.avoid_days} onChange={(e) => setOpts((o) => ({ ...o, avoid_days: Number(e.target.value) }))}>
                                        <option value={0}>Don't skip any</option><option value={30}>30 days</option><option value={60}>2 months</option><option value={90}>3 months</option><option value={180}>6 months</option><option value={365}>1 year</option>
                                    </NativeSelect>
                                </FormField>
                                <FormField label="Take questions from" htmlFor="g_src">
                                    <NativeSelect id="g_src" value={opts.source} onChange={(e) => setOpts((o) => ({ ...o, source: e.target.value }))}>
                                        <option value="all">Shared bank and our questions</option><option value="shared">Shared bank only</option><option value="school">Our school's questions only</option>
                                    </NativeSelect>
                                </FormField>
                            </div>
                        </SectionCard>
                    </>
                )}

                {step === 3 && (
                    <SectionCard title="Paper versions" description="Different versions stop students copying from the person next to them.">
                        <div className="grid gap-2 sm:grid-cols-3">
                            {[1, 2, 3].map((v) => (
                                <button key={v} type="button" aria-pressed={opts.versions === v} onClick={() => setOpts((o) => ({ ...o, versions: v }))}
                                    className={cn('rounded-md border px-3 py-3 text-left', opts.versions === v ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'hover:bg-muted')}>
                                    <span className="block font-semibold">{v === 1 ? 'One paper' : v === 2 ? 'Paper A and B' : 'Paper A, B and C'}</span>
                                </button>
                            ))}
                        </div>
                        {opts.versions > 1 && (
                            <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                {([['shuffle', 'Same questions, mixed up', 'Questions and MCQ options in a different order. Fair: everyone gets the same questions.'], ['different', 'Different questions', 'Each version gets other questions from the same chapters, as far as the bank allows.']] as const).map(([k, t, d]) => (
                                    <button key={k} type="button" aria-pressed={opts.version_mode === k} onClick={() => setOpts((o) => ({ ...o, version_mode: k }))}
                                        className={cn('rounded-md border px-3 py-2.5 text-left', opts.version_mode === k ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'hover:bg-muted')}>
                                        <span className="block text-small font-medium">{t}</span><span className="text-xs text-muted-foreground">{d}</span>
                                    </button>
                                ))}
                            </div>
                        )}
                        <div className="mt-4 flex flex-wrap items-end gap-2 border-t pt-4">
                            <FormField label="Save these settings as a template" htmlFor="g_tpl" className="min-w-56 flex-1" hint="Question counts, marks, difficulty and versions. Not the class or chapters.">
                                <Input id="g_tpl" value={tplName} maxLength={80} placeholder="e.g. Monthly test Class 6–8" onChange={(e) => setTplName(e.target.value)} />
                            </FormField>
                            <Button variant="outline" disabled={!tplName.trim()} onClick={() => void saveTemplate()}><Bookmark /> Save template</Button>
                        </div>
                        {tplMsg && <p className="mt-1.5 text-small text-muted-foreground" role="status">{tplMsg}</p>}
                        <div className="mt-4 rounded-md bg-muted/50 px-3 py-2.5 text-small">
                            <b>{f.title}</b> · {bankName} · {levelName} · {picked.length === chapters?.length ? 'all chapters' : `${picked.length} chapters`} · {totalQ} questions · {totalMarks} marks{opts.versions > 1 ? ` · ${opts.versions} versions` : ''}
                        </div>
                    </SectionCard>
                )}

                <div className="flex items-center justify-between gap-2">
                    {step > 0 ? <Button variant="outline" onClick={() => setStep(step - 1)}><ArrowLeft /> Back</Button> : <Button variant="ghost" asChild><Link href={base}>Cancel</Link></Button>}
                    {step < 3
                        ? <Button disabled={!canNext} onClick={() => { setError(null); setStep(step + 1); }}>Next <ArrowRight /></Button>
                        : <Button loading={busy} onClick={() => void generate()}><FileText /> Generate {opts.versions > 1 ? `${opts.versions} papers` : 'paper'}</Button>}
                </div>
            </div>
        </>
    );
}
