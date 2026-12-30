import { Link, usePage } from '@inertiajs/react';
import { Award, CalendarDays, ClipboardCheck, GraduationCap, Megaphone, NotebookText, Pin, Wallet } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { ChildAvatar, PortalPage, type Child, type PortalProps } from '@/components/portal/portal-page';
import { formatDate, formatMoney } from '@/lib/format';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Totals = { present: number; absent: number; late: number; leave: number; total: number; percent: number | null };
type Summary = { attendance: Totals & { today: string | null }; fees: { balance: number; overdue: number; next_due: string | null } | null; result: { exam: string; percentage: number; grade: string; result: string; position: number | null } | null };
type Props = PortalProps & {
    family: (Child & Summary & { homework_due: number | null })[];
    summary: { attendance: Totals & { today: string | null }; fees: { balance: number; overdue: number; next_due: string | null } | null; result: { exam: string; percentage: number; grade: string; result: string; position: number | null } | null } | null;
    today: { period: string | null; time: string; subject: string | null; teacher: string | null; room: string | null }[];
    homework: { id: number; title: string; subject: string | null; due_on: string; check: string | null }[];
    notices: { id: number; title: string; body: string; publish_on: string; is_pinned: boolean }[];
};

function Tile({ href, icon: Icon, label, value, hint, tone }: { href: string; icon: typeof Award; label: string; value: ReactNode; hint?: ReactNode; tone?: string }) {
    return (
        <Link href={href} className="rounded-xl border bg-card p-4 transition hover:border-primary/40 hover:shadow-sm">
            <span className="flex items-center justify-between text-small text-muted-foreground">{label}<Icon className={cn('size-5', tone ?? 'text-primary')} /></span>
            <span className="mt-1 block text-2xl font-semibold tabular-nums">{value}</span>
            {hint && <span className="block text-xs text-muted-foreground">{hint}</span>}
        </Link>
    );
}

const todayLabel: Record<string, string> = { present: 'Present today', absent: 'Absent today', late: 'Late today', leave: 'On leave today' };

export default function PortalHome({ portal, family, summary, today, homework, notices }: Props) {
    const { auth, tenant } = usePage().props;
    const slug = tenant?.slug ?? '';
    const t = (p: string) => tenantUrl(slug, `portal/${p}`);
    const parent = auth.user?.user_type === 'parent';
    const a = summary?.attendance;

    return (
        <PortalPage title={`Assalam-o-Alaikum, ${auth.user?.name?.split(' ')[0] ?? ''}`} description={parent ? 'Parent portal' : 'Student portal'}>
            {family.length > 1 && (
                <section>
                    <h2 className="mb-2 text-small font-semibold">My children ({family.length})</h2>
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-3 md:grid-cols-2">
                        {family.map((c) => {
                            const q = `?child=${c.id}`;
                            const sel = c.id === portal.child?.id;
                            return (
                                <div key={c.id} className={cn('rounded-xl border bg-card p-3', sel && 'border-primary ring-1 ring-primary/30')}>
                                    <Link href={tenantUrl(slug, 'portal') + q} preserveScroll className="flex items-center gap-3">
                                        <ChildAvatar child={c} />
                                        <span className="min-w-0 flex-1"><span className="block truncate font-semibold">{c.name}</span><span className="block truncate text-xs text-muted-foreground">{c.class ?? c.status}</span></span>
                                        {c.attendance.today && <span className={cn('rounded-full px-2 py-0.5 text-[11px] font-medium', c.attendance.today === 'absent' ? 'bg-destructive/10 text-destructive' : 'bg-success/10 text-success')}>{todayLabel[c.attendance.today]}</span>}
                                    </Link>
                                    <dl className="mt-3 grid grid-cols-3 gap-2 text-center text-xs">
                                        <div className="rounded-lg bg-muted/50 p-1.5"><dt className="text-muted-foreground">Attendance</dt><dd className="text-small font-semibold tabular-nums">{c.attendance.percent !== null ? `${c.attendance.percent}%` : '—'}</dd></div>
                                        {portal.modules.fees && <div className="rounded-lg bg-muted/50 p-1.5"><dt className="text-muted-foreground">Fee due</dt><dd className={cn('text-small font-semibold tabular-nums', (c.fees?.overdue ?? 0) > 0 && 'text-destructive')}>{c.fees ? formatMoney(c.fees.balance) : '—'}</dd></div>}
                                        {portal.modules.exams && <div className="rounded-lg bg-muted/50 p-1.5"><dt className="text-muted-foreground">Result</dt><dd className="text-small font-semibold tabular-nums">{c.result ? `${Number(c.result.percentage)}% ${c.result.grade}` : '—'}</dd></div>}
                                    </dl>
                                    <div className="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs">
                                        <Link href={t('attendance') + q} className="text-primary">Attendance</Link>
                                        {portal.modules.homework && <Link href={t('homework') + q} className="text-primary">Homework{c.homework_due ? ` (${c.homework_due})` : ''}</Link>}
                                        {portal.modules.exams && <Link href={t('results') + q} className="text-primary">Results & report card</Link>}
                                        {portal.modules.fees && <Link href={t('fees') + q} className="text-primary">Fees</Link>}
                                        <Link href={t('timetable') + q} className="text-primary">Timetable</Link>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                    {portal.child && <h2 className="mt-5 text-small font-semibold">Details for {portal.child.name}</h2>}
                </section>
            )}
            {!portal.child ? <EmptyState icon={GraduationCap} title={parent ? 'No children linked yet' : 'Your record is not linked yet'} description="Ask the school office to link your account. Then attendance, homework, results and fees appear here." /> : (
                <>
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                        <Tile href={t('attendance')} icon={ClipboardCheck} label="Attendance this month" value={a?.percent !== null && a?.percent !== undefined ? `${a.percent}%` : '—'} hint={a?.today ? todayLabel[a.today] : `${a?.absent ?? 0} absent`} tone={a?.today === 'absent' ? 'text-destructive' : undefined} />
                        {portal.modules.fees && summary?.fees && <Tile href={t('fees')} icon={Wallet} label="Fee due" value={formatMoney(summary.fees.balance)} hint={summary.fees.overdue > 0 ? `${formatMoney(summary.fees.overdue)} overdue` : summary.fees.next_due ? `next due ${formatDate(summary.fees.next_due)}` : 'All paid'} tone={summary.fees.overdue > 0 ? 'text-destructive' : 'text-success'} />}
                        {portal.modules.exams && <Tile href={t('results')} icon={Award} label="Latest result" value={summary?.result ? `${Number(summary.result.percentage)}%` : '—'} hint={summary?.result ? `${summary.result.exam} · ${summary.result.grade}${summary.result.position ? ` · position ${summary.result.position}` : ''}` : 'No results yet'} />}
                        {portal.modules.homework && <Tile href={t('homework')} icon={NotebookText} label="Homework due" value={homework.length} hint={homework[0] ? `next: ${formatDate(homework[0].due_on)}` : 'Nothing due'} />}
                    </div>

                    <div className="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-2">
                        <section className="rounded-xl border bg-card p-4">
                            <h2 className="mb-3 flex items-center justify-between font-semibold"><span className="flex items-center gap-2"><CalendarDays className="size-4" /> Today’s classes</span><Link href={t('timetable')} className="text-small font-normal text-primary">Week</Link></h2>
                            {today.length === 0 ? <p className="text-small text-muted-foreground">No classes on the timetable today.</p> : (
                                <ul className="divide-y">{today.map((p, i) => <li key={i} className="flex justify-between gap-2 py-2 text-small"><span><b>{p.subject ?? p.period}</b>{p.teacher && <span className="text-muted-foreground"> · {p.teacher}</span>}</span><span className="text-muted-foreground tabular-nums">{p.time}</span></li>)}</ul>
                            )}
                        </section>
                        {portal.modules.homework && (
                            <section className="rounded-xl border bg-card p-4">
                                <h2 className="mb-3 flex items-center justify-between font-semibold"><span className="flex items-center gap-2"><NotebookText className="size-4" /> Homework</span><Link href={t('homework')} className="text-small font-normal text-primary">All</Link></h2>
                                {homework.length === 0 ? <p className="text-small text-muted-foreground">No homework due.</p> : (
                                    <ul className="divide-y">{homework.map((h) => <li key={h.id} className="flex justify-between gap-2 py-2 text-small"><span><b>{h.title}</b>{h.subject && <span className="text-muted-foreground"> · {h.subject}</span>}</span><span className="shrink-0 text-muted-foreground">{formatDate(h.due_on)}</span></li>)}</ul>
                                )}
                            </section>
                        )}
                    </div>
                </>
            )}
            {portal.modules.notices && (
                <section className="rounded-xl border bg-card p-4">
                    <h2 className="mb-3 flex items-center justify-between font-semibold"><span className="flex items-center gap-2"><Megaphone className="size-4" /> Notices</span><Link href={t('notices')} className="text-small font-normal text-primary">All</Link></h2>
                    {notices.length === 0 ? <p className="text-small text-muted-foreground">No notices right now.</p> : (
                        <ul className="space-y-3">{notices.map((n) => <li key={n.id}><p className="flex items-center gap-1.5 font-medium">{n.is_pinned && <Pin className="size-3.5 text-primary" />}{n.title}<span className="ml-auto text-xs font-normal text-muted-foreground">{formatDate(n.publish_on)}</span></p><p dir="auto" className="line-clamp-2 text-small text-muted-foreground">{n.body}</p></li>)}</ul>
                    )}
                </section>
            )}
        </PortalPage>
    );
}
