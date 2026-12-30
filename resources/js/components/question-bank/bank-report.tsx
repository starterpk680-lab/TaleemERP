import { Link, router } from '@inertiajs/react';
import { ArrowLeft, BarChart3, BookOpenCheck, FileText, Library, School } from 'lucide-react';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';

type GridRow = { subject_id: number; subject: string; level: number; level_name: string; total: number; objective: number; short: number; long: number };
export type Report = {
    total: number; byType: Record<string, number>; byDifficulty: Record<string, number>; own: number | null; grid: GridRow[];
    thin: { id: number; title: string; subject: string; level_name: string; count: number }[];
    usedYear: number; neverUsed: number; papers: number;
    top: { id: number; text: string; type: string | null; used: number; last_used: string | null }[];
    schools?: { name: string; count: number; waiting: number }[];
};
type Props = {
    report: Report; filters: { subject: number | null; level: number | null };
    subjects: { id: number; name: string }[]; levels: { value: number; label: string }[];
    types: Record<string, string>; difficulties: Record<string, string>;
    base: string; platform?: boolean;
};

const DIFF_TONE: Record<string, string> = { easy: 'bg-emerald-500', medium: 'bg-sky-500', hard: 'bg-rose-500' };

/** Horizontal bars: one row per key, longest bar = largest value. */
function Bars({ data, labels, tone }: { data: Record<string, number>; labels: Record<string, string>; tone?: Record<string, string> }) {
    const max = Math.max(1, ...Object.values(data));
    const keys = Object.keys(labels).filter((k) => data[k]);
    if (!keys.length) return <p className="text-small text-muted-foreground">No questions yet.</p>;
    return (
        <ul className="space-y-2">
            {keys.map((k) => (
                <li key={k} className="grid grid-cols-[8rem_1fr_3rem] items-center gap-2 text-small">
                    <span className="truncate">{labels[k]}</span>
                    <span className="h-2.5 overflow-hidden rounded-full bg-muted"><span className={cn('block h-full rounded-full', tone?.[k] ?? 'bg-primary')} style={{ width: `${(data[k] / max) * 100}%` }} /></span>
                    <span className="text-right tabular-nums text-muted-foreground">{data[k].toLocaleString()}</span>
                </li>
            ))}
        </ul>
    );
}

export function BankReport({ report, filters, subjects, levels, types, difficulties, base, platform = false }: Props) {
    const go = (patch: Partial<Props['filters']>) => {
        const next = { ...filters, ...patch };
        router.get(`${base}/reports`, Object.fromEntries(Object.entries(next).filter(([, v]) => v !== null && v !== undefined)), { preserveScroll: true, preserveState: true });
    };
    const scoped = filters.subject !== null || filters.level !== null;

    return (
        <div className="space-y-5">
            <PageHeader title="Question bank reports" description={platform ? 'What the shared bank holds, where it is thin, and which questions schools use most.' : 'What your school can use, where the bank is thin, and which questions your school uses most.'}
                actions={<Button variant="outline" asChild><Link href={base}><ArrowLeft /> Question bank</Link></Button>} />

            <div className="flex flex-wrap gap-2">
                <NativeSelect aria-label="Subject" className="w-48" value={filters.subject ?? ''} onChange={(e) => go({ subject: e.target.value ? Number(e.target.value) : null })}><option value="">All subjects</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect>
                <NativeSelect aria-label="Class" className="w-40" value={filters.level ?? ''} onChange={(e) => go({ level: e.target.value === '' ? null : Number(e.target.value) })}><option value="">All classes</option>{levels.map((l) => <option key={l.value} value={l.value}>{l.label}</option>)}</NativeSelect>
            </div>

            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label={platform ? 'Questions in shared bank' : 'Questions you can use'} value={report.total} icon={Library} />
                {report.own !== null ? <StatCard label="Written by your school" value={report.own} icon={School} tone="info" /> : <StatCard label="Never used yet" value={report.neverUsed} icon={BookOpenCheck} tone="warning" />}
                <StatCard label={platform ? 'Used in the last year' : 'Used by you in the last year'} value={report.usedYear} icon={BarChart3} tone="success" />
                <StatCard label="Papers made from the bank" value={report.papers} icon={FileText} hint="Last 12 months" />
            </div>

            <div className="grid gap-5 lg:grid-cols-2">
                <SectionCard title="By type"><Bars data={report.byType} labels={types} /></SectionCard>
                <SectionCard title="By difficulty" description="A balanced bank has more medium questions than easy or hard ones."><Bars data={report.byDifficulty} labels={difficulties} tone={DIFF_TONE} /></SectionCard>
            </div>

            <SectionCard title="Chapters that need more questions" description={`Chapters with fewer than 5 questions, fewest first. A chapter needs enough questions for papers to change from term to term.`}>
                {!scoped ? (
                    <p className="text-small text-muted-foreground">Choose a subject or class above to see its chapters.</p>
                ) : report.thin.length === 0 ? (
                    <p className="text-small text-muted-foreground">Every chapter here has at least 5 questions.</p>
                ) : (
                    <ul className="divide-y rounded-md border">
                        {report.thin.map((c) => (
                            <li key={c.id} className="flex items-center justify-between gap-3 px-3 py-2 text-small">
                                <span className="min-w-0"><span className="block truncate font-medium">{c.title}</span><span className="text-xs text-muted-foreground">{c.subject} · {c.level_name}</span></span>
                                <span className={cn('shrink-0 rounded px-2 py-0.5 text-xs font-medium tabular-nums', c.count === 0 ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800')}>{c.count === 0 ? 'No questions' : `${c.count} ${c.count === 1 ? 'question' : 'questions'}`}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>

            <SectionCard title="Questions per class and subject" description="Objective = MCQ, true/false and fill in the blank. A class needs a few dozen of each kind for full papers.">
                {report.grid.length === 0 ? <p className="text-small text-muted-foreground">No questions yet.</p> : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-small">
                            <thead className="bg-muted/40 text-left text-xs text-muted-foreground"><tr><th className="px-3 py-2">Class</th><th className="px-3 py-2">Subject</th><th className="px-3 py-2 text-right">Objective</th><th className="px-3 py-2 text-right">Short</th><th className="px-3 py-2 text-right">Long</th><th className="px-3 py-2 text-right">Total</th></tr></thead>
                            <tbody className="divide-y">
                                {report.grid.map((r) => (
                                    <tr key={`${r.subject_id}-${r.level}`} className="hover:bg-muted/30">
                                        <td className="px-3 py-2">{r.level_name}</td>
                                        <td className="px-3 py-2"><button type="button" className="text-left hover:underline" onClick={() => go({ subject: r.subject_id, level: r.level })}>{r.subject}</button></td>
                                        {(['objective', 'short', 'long'] as const).map((k) => <td key={k} className={cn('px-3 py-2 text-right tabular-nums', r[k] < 10 && 'text-amber-700')}>{r[k]}</td>)}
                                        <td className="px-3 py-2 text-right font-medium tabular-nums">{r.total}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </SectionCard>

            <div className={cn('grid gap-5', report.schools && 'lg:grid-cols-2')}>
                <SectionCard title={platform ? 'Most used questions (all schools)' : 'Your most used questions'} description={platform ? undefined : 'Students may already know these. The generator skips recently used ones.'}>
                    {report.top.length === 0 ? <p className="text-small text-muted-foreground">No questions used in papers yet.</p> : (
                        <ol className="divide-y">
                            {report.top.map((t) => (
                                <li key={t.id} className="flex items-start justify-between gap-3 py-2 text-small">
                                    <span className="min-w-0"><span className="block">{t.text}</span><span className="text-xs text-muted-foreground">{t.type ? types[t.type] : ''}{t.last_used ? ` · last used ${formatDate(t.last_used)}` : ''}</span></span>
                                    <span className="shrink-0 rounded bg-muted px-2 py-0.5 text-xs tabular-nums">{t.used}×</span>
                                </li>
                            ))}
                        </ol>
                    )}
                </SectionCard>
                {report.schools && (
                    <SectionCard title="Questions written by schools" description="Waiting = new questions not yet added to the shared bank (see From schools).">
                        {report.schools.length === 0 ? <p className="text-small text-muted-foreground">No school has written questions yet.</p> : (
                            <ul className="divide-y">
                                {report.schools.map((s) => (
                                    <li key={s.name} className="flex items-center justify-between gap-3 py-2 text-small"><span className="truncate">{s.name}</span><span className="shrink-0 tabular-nums text-muted-foreground">{s.count}{s.waiting > 0 && <span className="ml-2 rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-800">{s.waiting} waiting</span>}</span></li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                )}
            </div>
        </div>
    );
}
