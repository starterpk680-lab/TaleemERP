import { Head, Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2, ClipboardCheck, Lock, TriangleAlert } from 'lucide-react';
import { DateNav } from '@/components/attendance/date-nav';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Row = { section_id: number; class: string; section: string; teacher: string | null; strength: number; can_mark: boolean; sheet: { present: number; absent: number; late: number; leave: number; percent: number | null; locked: boolean; by: string | null; at: string | null } | null };
type Props = { date: string; today: string; workingDay: boolean; session: { id: number; name: string } | null; rows: Row[]; summary: { sections: number; taken: number; present: number; absent: number; late: number; leave: number; percent: number | null }; mineOnly: boolean };

export default function AttendanceIndex({ date, today, workingDay, session, rows, summary, mineOnly }: Props) {
    useBreadcrumbs([{ title: 'Attendance' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'attendance');
    const go = (d: string) => router.get(base, { date: d }, { preserveScroll: true, preserveState: true, replace: true });
    const pending = rows.filter((r) => !r.sheet);

    return (
        <>
            <Head title="Attendance" />
            <div className="space-y-6">
                <PageHeader title="Student attendance" description={mineOnly ? 'Your sections. Tap a section to mark attendance.' : 'Every section for the day. Tap a section to mark or view its attendance.'} actions={<DateNav date={date} today={today} onChange={go} />} />

                {!session && <Alert variant="destructive"><AlertDescription>Create the current academic session first (Academics → Sessions).</AlertDescription></Alert>}
                {!workingDay && <Alert><TriangleAlert className="size-4" /><AlertDescription>{formatDate(date)} is not a working day in Settings → School day. You can still mark attendance if school was open.</AlertDescription></Alert>}

                {rows.length > 0 && (
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <Tile label="Sections marked" value={`${summary.taken} / ${summary.sections}`} />
                        <Tile label="Present (incl. late)" value={summary.present + summary.late} tone="success" />
                        <Tile label="Absent" value={summary.absent} tone="danger" />
                        <Tile label="Attendance" value={summary.percent !== null ? `${summary.percent}%` : '—'} />
                    </div>
                )}

                {rows.length === 0 ? (
                    <EmptyState icon={ClipboardCheck} title={mineOnly ? 'No sections assigned to you' : 'No sections yet'} description={mineOnly ? 'Ask the administrator to make you class teacher of a section, or assign you a subject in Academics → Class subjects.' : 'Add classes and sections under Academics first.'} />
                ) : (
                    <>
                        {pending.length > 0 && date === today && <p className="text-small text-muted-foreground">{pending.length} {pending.length === 1 ? 'section has' : 'sections have'} not been marked yet today.</p>}
                        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {rows.map((r) => {
                                const href = `${base}/sections/${r.section_id}?date=${date}`;
                                const s = r.sheet;
                                return (
                                    <li key={r.section_id} className={cn('flex flex-col justify-between gap-3 rounded-xl border bg-card p-4', !s && r.can_mark && 'border-dashed')}>
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <p className="font-semibold">{r.class} <span className="text-muted-foreground">·</span> {r.section}</p>
                                                <p className="text-small text-muted-foreground">{r.strength} {r.strength === 1 ? 'student' : 'students'}{r.teacher ? ` · ${r.teacher}` : ''}</p>
                                            </div>
                                            {s ? <span className="inline-flex items-center gap-1 rounded-full bg-success/10 px-2 py-0.5 text-small font-medium text-success">{s.locked ? <Lock className="size-3" /> : <CheckCircle2 className="size-3.5" />} Marked</span> : <span className="rounded-full bg-muted px-2 py-0.5 text-small text-muted-foreground">Not marked</span>}
                                        </div>
                                        {s ? (
                                            <div>
                                                <div className="flex h-2 overflow-hidden rounded-full bg-muted" aria-hidden>
                                                    {(['present', 'late', 'leave', 'absent'] as const).map((k) => s[k] > 0 && <span key={k} className={{ present: 'bg-success', late: 'bg-warning', leave: 'bg-info', absent: 'bg-destructive' }[k]} style={{ width: `${(s[k] * 100) / (s.present + s.absent + s.late + s.leave)}%` }} />)}
                                                </div>
                                                <p className="mt-2 text-small"><b className="tabular-nums">{s.percent ?? 0}%</b> · {s.present} P · {s.absent} A{s.late ? ` · ${s.late} L` : ''}{s.leave ? ` · ${s.leave} Lv` : ''}</p>
                                                {s.by && <p className="text-small text-muted-foreground">by {s.by}</p>}
                                            </div>
                                        ) : null}
                                        {r.strength === 0 && !s ? (
                                            <p className="text-small text-muted-foreground">No active students.</p>
                                        ) : (r.can_mark || s) && (
                                            <Button size="sm" variant={s ? 'outline' : 'default'} asChild>
                                                <Link href={href}>{s ? (r.can_mark ? 'View / edit' : 'View') : 'Mark attendance'}</Link>
                                            </Button>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </>
                )}
            </div>
        </>
    );
}

function Tile({ label, value, tone }: { label: string; value: string | number; tone?: 'success' | 'danger' }) {
    return (
        <div className="rounded-xl border bg-card p-4">
            <p className="text-small text-muted-foreground">{label}</p>
            <p className={cn('text-h3 font-semibold tabular-nums', tone === 'success' && 'text-success', tone === 'danger' && 'text-destructive')}>{value}</p>
        </div>
    );
}
