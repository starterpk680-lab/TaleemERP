import { usePage } from '@inertiajs/react';
import { Award, Download, Printer } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PortalPage, type PortalProps } from '@/components/portal/portal-page';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type R = { exam_id: number; exam: string; session: string | null; date: string | null; obtained: number; total: number; percentage: number; grade: string; result: string; position_class: number | null; position_section: number | null; attendance: { percent: number | null } | null; remarks: string | null; subjects: { subject: string; total: number; obtained: number | null; absent: boolean; grade: string; pass: boolean; entered: boolean }[] };
const n = (v: number | null) => (v === null ? '—' : String(Number(v)));

export default function PortalResults({ results }: PortalProps & { results: R[] }) {
    const slug = usePage().props.tenant?.slug ?? '';
    const [open, setOpen] = useState<number | null>(results[0]?.exam_id ?? null);
    return (
        <PortalPage title="Results" description="Published exam results and report cards.">
            {results.length === 0 ? <EmptyState icon={Award} title="No results yet" description="Results appear here when the school publishes them." /> : results.map((r) => {
                const card = tenantUrl(slug, `portal/results/${r.exam_id}/report-card`);
                return (
                    <section key={r.exam_id} className="overflow-hidden rounded-xl border bg-card">
                        <button type="button" onClick={() => setOpen(open === r.exam_id ? null : r.exam_id)} className="flex w-full flex-wrap items-center justify-between gap-2 p-4 text-left">
                            <span><span className="block font-semibold">{r.exam}</span><span className="text-xs text-muted-foreground">{[r.session, r.date && formatDate(r.date)].filter(Boolean).join(' · ')}</span></span>
                            <span className="flex items-center gap-3"><span className="text-xl font-semibold tabular-nums">{n(r.percentage)}%</span><span className="rounded-md bg-muted px-2 py-0.5 font-semibold">{r.grade}</span><StatusBadge status={r.result} /></span>
                        </button>
                        {open === r.exam_id && (
                            <div className="border-t p-4">
                                <div className="mb-3 flex flex-wrap gap-4 text-small">
                                    <span>Total <b>{n(r.obtained)}/{n(r.total)}</b></span>
                                    {r.position_class && <span>Class position <b>{r.position_class}</b></span>}
                                    {r.position_section && <span>Section position <b>{r.position_section}</b></span>}
                                    {r.attendance?.percent != null && <span>Attendance <b>{r.attendance.percent}%</b></span>}
                                </div>
                                <table className="w-full text-small">
                                    <thead className="text-left text-xs text-muted-foreground"><tr><th className="py-1 font-medium">Subject</th><th className="py-1 text-right font-medium">Marks</th><th className="py-1 text-right font-medium">Grade</th></tr></thead>
                                    <tbody className="divide-y">{r.subjects.map((s) => <tr key={s.subject}><td className="py-1.5">{s.subject}</td><td className={cn('py-1.5 text-right tabular-nums', s.entered && !s.pass && 'font-semibold text-destructive')}>{s.absent ? 'Absent' : s.entered ? `${n(s.obtained)}/${n(s.total)}` : '—'}</td><td className="py-1.5 text-right">{s.grade}</td></tr>)}</tbody>
                                </table>
                                {r.remarks && <p className="mt-3 rounded-md bg-muted/50 p-2 text-small"><b>Remarks:</b> {r.remarks}</p>}
                                <div className="mt-3 flex gap-2">
                                    <Button size="sm" variant="outline" asChild><a href={`${card}?pdf=1`} target="_blank" rel="noopener"><Download /> Report card PDF</a></Button>
                                    <Button size="sm" variant="ghost" asChild><a href={card} target="_blank" rel="noopener"><Printer /> Print</a></Button>
                                </div>
                            </div>
                        )}
                    </section>
                );
            })}
        </PortalPage>
    );
}
