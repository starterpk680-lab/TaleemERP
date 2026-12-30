import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, FilePlus2, Loader2, Printer, Search, XCircle } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Run = { id: number; title: string; status: 'queued' | 'running' | 'done' | 'failed'; total: number; processed: number; created: number; skipped: number; error: string | null; at: string | null };
type HeadRow = { fee_head_id: number; source: 'profile' | 'fixed'; amount: string; on: boolean };
type Props = {
    session: { id: number; name: string } | null; classes: { id: number; name: string; sections: { id: number; name: string }[] }[];
    heads: { id: number; name: string; frequency: string }[]; defaults: { period: string; issue_date: string; due_date: string };
    student: { id: number; name: string; admission_no: string; class: string | null; monthly: { head: string; amount: number; net: number }[] } | null;
    run: Run | null; recentRuns: Run[]; periodsDone: Record<string, number>;
};

export default function Generate({ session, classes, heads, defaults, student, run: initialRun, recentRuns, periodsDone }: Props) {
    useBreadcrumbs([{ title: 'Fees' }, { title: 'Generate fees' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'fees');
    const [run, setRun] = useState<Run | null>(initialRun);

    const form = useForm({
        kind: 'monthly' as 'monthly' | 'one_off', period: defaults.period, title: '',
        scope: (student ? 'students' : 'all') as 'all' | 'class' | 'section' | 'students', class_id: '' as number | '', section_id: '' as number | '', student_ids: student ? [student.id] : ([] as number[]),
        heads: heads.filter((h) => h.frequency !== 'monthly').map((h) => ({ fee_head_id: h.id, source: 'profile', amount: '', on: false })) as HeadRow[],
        issue_date: defaults.issue_date, due_date: defaults.due_date,
    });
    const d = form.data;
    const cls = classes.find((c) => c.id === d.class_id);
    const err = form.errors as Record<string, string>;

    // Poll a queued run until it finishes.
    useEffect(() => {
        if (!run || run.status === 'done' || run.status === 'failed') return;
        const t = setInterval(() => fetch(`${base}/generate/runs/${run.id}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).then(setRun).catch(() => undefined), 3000);
        return () => clearInterval(t);
    }, [run, base]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((x) => ({ ...x, heads: x.kind === 'one_off' ? x.heads.filter((h) => h.on).map(({ on: _o, ...h }) => ({ ...h, amount: h.source === 'fixed' ? h.amount : null })) : [], class_id: x.class_id || null, section_id: x.section_id || null }));
        form.post(`${base}/generate`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Generate fees" />
            <div className="mx-auto max-w-4xl space-y-6">
                <PageHeader title="Generate fee invoices" description="Creates a voucher for each student from their own fee profile. Running it again for the same month only adds students who were missed — nobody is charged twice." />
                {!session && <Alert variant="destructive"><AlertDescription>Create the current academic session first.</AlertDescription></Alert>}

                {run && <RunCard run={run} base={base} />}

                <form onSubmit={submit} className="space-y-6" noValidate>
                    <SectionCard title="1. What to charge">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="flex gap-2 sm:col-span-2" role="radiogroup" aria-label="Type">
                                {[['monthly', 'Monthly fee', 'Tuition and other monthly fees'], ['one_off', 'One-off fee', 'Admission, exam, annual charges…']].map(([v, l, h]) => (
                                    <button key={v} type="button" role="radio" aria-checked={d.kind === v} onClick={() => form.setData('kind', v as 'monthly' | 'one_off')} className={cn('flex-1 rounded-lg border p-3 text-left transition-colors', d.kind === v ? 'border-primary bg-primary/5' : 'hover:bg-muted')}>
                                        <span className="block font-medium">{l}</span><span className="text-small text-muted-foreground">{h}</span>
                                    </button>
                                ))}
                            </div>
                            {d.kind === 'monthly' ? (
                                <FormField label="Month" htmlFor="g_period" error={err.period} hint={periodsDone[d.period] ? `${periodsDone[d.period]} invoices already exist for this month — only missing students will be added.` : undefined}>
                                    <Input id="g_period" type="month" value={d.period} onChange={(e) => form.setData('period', e.target.value)} />
                                </FormField>
                            ) : (
                                <div className="space-y-2 sm:col-span-2">
                                    <p className="text-small font-medium">Fees to charge {err.heads && <span className="text-destructive">— {err.heads}</span>}</p>
                                    {d.heads.map((h, i) => {
                                        const head = heads.find((x) => x.id === h.fee_head_id)!;
                                        const set = (p: Partial<HeadRow>) => form.setData('heads', d.heads.map((x, j) => (j === i ? { ...x, ...p } : x)));
                                        return (
                                            <div key={h.fee_head_id} className="flex flex-wrap items-center gap-3 rounded-lg border p-3">
                                                <label className="flex min-w-40 flex-1 items-center gap-2 text-small font-medium"><input type="checkbox" className="size-4 accent-[var(--primary)]" checked={h.on} onChange={(e) => set({ on: e.target.checked })} /> {head.name}</label>
                                                {h.on && (
                                                    <>
                                                        <NativeSelect aria-label="Amount from" value={h.source} onChange={(e) => set({ source: e.target.value as HeadRow['source'] })} className="w-56"><option value="profile">Each student’s own amount</option><option value="fixed">Same amount for everyone</option></NativeSelect>
                                                        {h.source === 'fixed' && <Input aria-label="Amount" type="number" min={1} placeholder="Rs" value={h.amount} onChange={(e) => set({ amount: e.target.value })} className={cn('w-28', err[`heads.${d.heads.filter((x) => x.on).indexOf(h)}.amount`] && 'border-destructive')} />}
                                                    </>
                                                )}
                                            </div>
                                        );
                                    })}
                                    <p className="text-small text-muted-foreground">“Own amount” charges only students who have that fee in their profile (set at admission or on the profile).</p>
                                    <FormField label="Title on the voucher" htmlFor="g_title" error={err.title} hint="Optional, e.g. “Mid-term exam fee 2026”"><Input id="g_title" value={d.title} onChange={(e) => form.setData('title', e.target.value)} /></FormField>
                                </div>
                            )}
                        </div>
                    </SectionCard>

                    <SectionCard title="2. For whom">
                        {student ? (
                            <p className="text-small">Only <b>{student.name}</b> ({student.admission_no}{student.class ? ` · ${student.class}` : ''}). {d.kind === 'monthly' && student.monthly.length > 0 && <span className="text-muted-foreground">Monthly: {student.monthly.map((m) => `${m.head} ${formatMoney(m.net)}`).join(', ')}.</span>} <Link href={`${base}/generate`} className="text-primary hover:underline">Generate for a class instead</Link></p>
                        ) : (
                            <div className="grid gap-4 sm:grid-cols-3">
                                <FormField label="Students" htmlFor="g_scope" error={err.scope}><NativeSelect id="g_scope" value={d.scope} onChange={(e) => form.setData('scope', e.target.value as typeof d.scope)}><option value="all">All active students</option><option value="class">One class</option><option value="section">One section</option><option value="students">One student</option></NativeSelect></FormField>
                                {d.scope === 'students' && (
                                    <div className="sm:col-span-2">
                                        <FormField label="Find the student" htmlFor="g_student" error={err.student_ids}>
                                            <OneStudent base={base} />
                                        </FormField>
                                    </div>
                                )}
                                {d.scope !== 'all' && d.scope !== 'students' && <FormField label="Class" htmlFor="g_class" error={err.class_id}><NativeSelect id="g_class" value={d.class_id} onChange={(e) => form.setData((x) => ({ ...x, class_id: e.target.value ? Number(e.target.value) : '', section_id: '' }))}><option value="">Choose</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>}
                                {d.scope === 'section' && <FormField label="Section" htmlFor="g_sec" error={err.section_id}><NativeSelect id="g_sec" value={d.section_id} disabled={!cls} onChange={(e) => form.setData('section_id', e.target.value ? Number(e.target.value) : '')}><option value="">Choose</option>{cls?.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>}
                            </div>
                        )}
                        <p className="mt-3 text-small text-muted-foreground">
                            Amounts come from each student’s own fee profile, so different students can pay different fees. To change one student’s fee or give a discount, open the student → <b>Fees</b> tab (or grant a scholarship there).
                        </p>
                    </SectionCard>

                    <SectionCard title="3. Dates">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Issue date" htmlFor="g_issue" error={err.issue_date}><Input id="g_issue" type="date" value={d.issue_date} onChange={(e) => form.setData('issue_date', e.target.value)} /></FormField>
                            <FormField label="Due date" htmlFor="g_due" error={err.due_date} hint="Late fee (Settings → Fees) applies after this date"><Input id="g_due" type="date" value={d.due_date} onChange={(e) => form.setData('due_date', e.target.value)} /></FormField>
                        </div>
                    </SectionCard>

                    <div className="flex justify-end"><Button type="submit" size="lg" loading={form.processing} disabled={!session || (run !== null && (run.status === 'queued' || run.status === 'running'))}><FilePlus2 /> Generate invoices</Button></div>
                </form>

                {recentRuns.length > 0 && (
                    <SectionCard title="Recent generations">
                        <ul className="divide-y text-small">
                            {recentRuns.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span><b>{r.title}</b> <span className="text-muted-foreground">· {formatDate(r.at, true)}</span></span>
                                    <span className="text-muted-foreground">{r.status === 'done' ? `${r.created} created · ${r.skipped} skipped` : r.status === 'failed' ? 'Failed' : `${r.processed} / ${r.total}…`}</span>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
            </div>
        </>
    );
}

function RunCard({ run, base }: { run: Run; base: string }) {
    const pct = run.total ? Math.round((run.processed * 100) / run.total) : 0;
    const busy = run.status === 'queued' || run.status === 'running';
    return (
        <div className={cn('rounded-xl border p-4', run.status === 'done' && 'border-success/40 bg-success/5', run.status === 'failed' && 'border-destructive/40 bg-destructive/5')}>
            <div className="flex items-center gap-2 font-medium">
                {busy ? <Loader2 className="size-4 animate-spin" /> : run.status === 'done' ? <CheckCircle2 className="size-4 text-success" /> : <XCircle className="size-4 text-destructive" />}
                {run.title}
            </div>
            {busy && (
                <>
                    <div className="mt-3 h-2 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary transition-all" style={{ width: `${pct}%` }} /></div>
                    <p className="mt-2 text-small text-muted-foreground">{run.status === 'queued' ? `Waiting to start (usually within a minute) · ${run.total} students` : `${run.processed} of ${run.total} students…`} You can leave this page; it keeps running.</p>
                </>
            )}
            {run.status === 'done' && (
                <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-small">
                    <span>{run.created} invoices created{run.skipped ? ` · ${run.skipped} skipped (already generated or nothing to charge)` : ''}.</span>
                    <span className="flex gap-2"><Button size="sm" variant="outline" asChild><Link href={`${base}/invoices?status=all`}>View invoices</Link></Button></span>
                </div>
            )}
            {run.status === 'failed' && <p className="mt-2 text-small text-destructive">{run.error ?? 'Something went wrong.'} Run it again — invoices already created are skipped.</p>}
            {run.status === 'done' && run.created > 0 && <p className="mt-1 text-small text-muted-foreground"><Printer className="mr-1 inline size-3.5" />Print vouchers from Invoices (filter by month or class, then “Print vouchers”).</p>}
        </div>
    );
}

/** Pick one student; the page reloads in single-student mode with their monthly fee preview. */
function OneStudent({ base }: { base: string }) {
    const [q, setQ] = useState('');
    const [found, setFound] = useState<{ id: number; name: string; admission_no: string; father_name: string | null; class: string | null }[] | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    useEffect(() => {
        clearTimeout(timer.current);
        if (q.trim().length < 2) {
            setFound(null);
            return;
        }
        timer.current = setTimeout(() => fetch(`${base}/collect/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).then((j) => setFound(j.students)).catch(() => setFound([])), 250);
        return () => clearTimeout(timer.current);
    }, [q, base]);
    return (
        <div className="relative">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input id="g_student" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Name, admission no. or father’s name…" className="pl-9" autoComplete="off" />
            {found && (
                <ul className="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-xl border bg-popover shadow-lg">
                    {found.length === 0 ? <li className="p-3 text-small text-muted-foreground">No student found.</li> : found.map((st) => (
                        <li key={st.id}>
                            <button type="button" className="block w-full px-3 py-2 text-left hover:bg-muted" onClick={() => router.get(`${base}/generate`, { student: st.id })}>
                                <span className="block font-medium">{st.name}</span>
                                <span className="block text-small text-muted-foreground">{st.admission_no}{st.class ? ` · ${st.class}` : ''}{st.father_name ? ` · ${st.father_name}` : ''}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
