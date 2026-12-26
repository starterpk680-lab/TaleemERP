import { Head, Link, router, usePage } from '@inertiajs/react';
import { BarChart3, Calculator, CircleCheck, CircleX, Download, Trophy, Users, FileText, Lock, MessageSquareText, Printer } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { NativeSelect } from '@/components/form/native-select';
import { StatCard } from '@/components/stat-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Result = {
    id: number; student_id: number; name: string | null; admission_no: string | null; roll_no: number | null; section: string | null;
    obtained: number; total: number; percentage: number; grade: string; result: 'pass' | 'fail' | 'incomplete'; failed_subjects: number;
    position_class: number | null; position_section: number | null; marks: Record<number, number | 'A' | null>; failed: number[];
    attendance: { percent: number | null } | null; remarks: string | null;
};
type Props = {
    exam: { id: number; name: string; published: boolean; published_at: string | null };
    classes: { id: number; name: string }[];
    classId: number | null;
    subjects: { paper_id: number; name: string | null; total: number }[];
    results: Result[];
    summary: { students: number; pass: number; fail: number; incomplete: number; average: number | null; highest: number | null; calculated_at: string | null };
    can: { calculate: boolean; publish: boolean; print: boolean; remarks: boolean };
};

const n = (v: number) => String(Number(v));

export default function ExamResults({ exam, classes, classId, subjects, results, summary, can }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const examUrl = tenantUrl(slug, `exams/${exam.id}`);
    useBreadcrumbs([{ title: 'Exams', href: tenantUrl(slug, 'exams') }, { title: exam.name, href: examUrl }, { title: 'Results' }]);
    const [editing, setEditing] = useState(false);
    const [remarks, setRemarks] = useState<Record<number, string>>(() => Object.fromEntries(results.map((r) => [r.id, r.remarks ?? ''])));
    const [busy, setBusy] = useState(false);
    const className = classes.find((c) => c.id === classId)?.name ?? '';

    const calculate = (all: boolean) => router.post(`${examUrl}/results/calculate`, all ? {} : { class_id: classId }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const saveRemarks = () => router.post(`${examUrl}/results/remarks`, { remarks }, { preserveScroll: true, onSuccess: () => setEditing(false) });

    return (
        <>
            <Head title={`Results · ${exam.name}`} />
            <div className="space-y-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="flex flex-wrap items-center gap-2 text-h2 font-semibold">Results · {exam.name} {exam.published ? <StatusBadge status="published" /> : <StatusBadge status="draft" label="Not published" />}</h1>
                        <p className="text-small text-muted-foreground">{summary.calculated_at ? `Last calculated ${formatDate(summary.calculated_at, true)}.` : 'Not calculated yet.'} Recalculate after changing marks.</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {can.calculate && !exam.published && <>
                            <Button onClick={() => calculate(false)} loading={busy} disabled={!classId}><Calculator /> Calculate {className}</Button>
                            {classes.length > 1 && <Button variant="outline" onClick={() => calculate(true)} disabled={busy}>All classes</Button>}
                        </>}
                    </div>
                </div>
                {exam.published && <Alert><Lock /><AlertDescription>Results are published{exam.published_at ? ` (${formatDate(exam.published_at)})` : ''}. To recalculate, unpublish from the exam page first.</AlertDescription></Alert>}

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <NativeSelect aria-label="Class" className="w-full sm:w-56" value={classId ?? ''} onChange={(e) => router.get(`${examUrl}/results`, { class: e.target.value }, { preserveState: false })}>
                        {classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                    </NativeSelect>
                    {results.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            {can.remarks && !editing && <Button variant="outline" size="sm" onClick={() => setEditing(true)}><MessageSquareText /> Remarks</Button>}
                            {editing && <><Button size="sm" onClick={saveRemarks}>Save remarks</Button><Button size="sm" variant="ghost" onClick={() => setEditing(false)}>Cancel</Button></>}
                            <Button variant="outline" size="sm" asChild><a href={`${examUrl}/results/export?class=${classId}`}><Download /> Excel</a></Button>
                            {can.print && <>
                                <Button variant="outline" size="sm" asChild><a href={`${examUrl}/report-cards?class=${classId}`} target="_blank" rel="noopener"><Printer /> Report cards</a></Button>
                                <Button variant="outline" size="sm" asChild><a href={`${examUrl}/report-cards?class=${classId}&pdf=1`} target="_blank" rel="noopener"><FileText /> PDF</a></Button>
                            </>}
                        </div>
                    )}
                </div>

                {results.length === 0 ? (
                    <EmptyState icon={Calculator} title={`No results for ${className || 'this class'} yet`} description={can.calculate ? 'Enter marks, then press Calculate. Totals, grades, pass/fail and positions are worked out from Settings → Grading.' : 'Results appear here once they are calculated.'} action={can.calculate && !exam.published && classId ? <Button onClick={() => calculate(false)} loading={busy}><Calculator /> Calculate</Button> : undefined} />
                ) : (
                    <>
                        <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
                            <StatCard label="Students" value={summary.students} icon={Users} />
                            <StatCard label="Passed" value={summary.pass} icon={CircleCheck} tone="success" />
                            <StatCard label="Failed" value={summary.fail} icon={CircleX} tone="danger" />
                            <StatCard label="Class average" value={summary.average ?? 0} icon={BarChart3} tone="info" format={(v) => `${v.toFixed(1)}%`} />
                            <StatCard label="Highest" value={summary.highest ?? 0} icon={Trophy} tone="accent" format={(v) => `${v.toFixed(1)}%`} />
                        </div>
                        {summary.incomplete > 0 && <Alert><AlertDescription>{summary.incomplete} {summary.incomplete === 1 ? 'student has' : 'students have'} missing marks (shown as “Incomplete”). Enter the missing marks, or mark them absent, then calculate again.</AlertDescription></Alert>}
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-small">
                                <thead className="border-b bg-muted/40 text-left text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Pos.</th><th className="px-3 py-2 font-medium">Student</th>
                                        {subjects.map((s) => <th key={s.paper_id} className="px-2 py-2 text-center font-medium whitespace-nowrap">{s.name}<span className="block text-xs font-normal">/{n(s.total)}</span></th>)}
                                        <th className="px-2 py-2 text-right font-medium">Total</th><th className="px-2 py-2 text-right font-medium">%</th><th className="px-2 py-2 text-center font-medium">Grade</th><th className="px-3 py-2 font-medium">Result</th>
                                        {editing ? <th className="min-w-56 px-3 py-2 font-medium">Remarks</th> : can.print && <th className="px-2 py-2" />}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {results.map((r) => (
                                        <tr key={r.id}>
                                            <td className="px-3 py-2 font-semibold tabular-nums">{r.position_class ?? '—'}{r.position_section && r.section ? <span className="block text-xs font-normal text-muted-foreground">{r.section}: {r.position_section}</span> : null}</td>
                                            <td className="px-3 py-2"><Link href={tenantUrl(slug, `students/${r.student_id}`)} className="font-medium hover:underline">{r.name}</Link><span className="block text-xs text-muted-foreground">{r.roll_no ? `Roll ${r.roll_no} · ` : ''}{r.admission_no}{r.section ? ` · ${r.section}` : ''}</span></td>
                                            {subjects.map((s) => {
                                                const v = r.marks[s.paper_id];
                                                return <td key={s.paper_id} className={cn('px-2 py-2 text-center tabular-nums', r.failed.includes(s.paper_id) && 'font-semibold text-destructive')}>{v === undefined || v === null ? <span className="text-muted-foreground">—</span> : v === 'A' ? <span className="text-destructive">Abs</span> : n(v)}</td>;
                                            })}
                                            <td className="px-2 py-2 text-right tabular-nums whitespace-nowrap">{n(r.obtained)}/{n(r.total)}</td>
                                            <td className="px-2 py-2 text-right tabular-nums">{n(r.percentage)}</td>
                                            <td className="px-2 py-2 text-center font-semibold">{r.grade}</td>
                                            <td className="px-3 py-2"><StatusBadge status={r.result} /></td>
                                            {editing ? <td className="px-3 py-1.5"><Input value={remarks[r.id] ?? ''} maxLength={500} onChange={(e) => setRemarks((m) => ({ ...m, [r.id]: e.target.value }))} placeholder="e.g. Hardworking, needs to improve in Maths." /></td>
                                                : can.print && <td className="px-2 py-2 text-right"><Button variant="ghost" size="icon" asChild aria-label={`Report card for ${r.name}`}><a href={`${examUrl}/report-cards?student=${r.student_id}`} target="_blank" rel="noopener"><Printer /></a></Button></td>}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}
