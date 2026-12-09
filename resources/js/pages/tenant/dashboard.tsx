import { Head, Link, usePage } from '@inertiajs/react';
import { BookOpen, CalendarDays, CheckCircle2, Circle, GraduationCap, IdCard, Layers, School, Sparkles, UserCog, UserPlus, Users } from 'lucide-react';
import { ActivityFeed } from '@/components/activity-feed';
import { ResponsiveBarChart } from '@/components/charts/responsive-bar-chart';
import { StatCard } from '@/components/stat-card';
import { useBreadcrumbs } from '@/lib/page-meta';
import { formatMoney } from '@/lib/format';
import { tenantUrl } from '@/lib/urls';
import type { ActivityItem } from '@/types';

type AttendanceToday = { scope: 'all' | 'mine'; sections: number; taken: number; present: number; absent: number; leave: number; percent: number | null; pending: { id: number; label: string }[]; staff: { present: number; total: number } | null };
type FeesSummary = { today: number; month: number; outstanding: number; overdueStudents: number; expensesMonth: number | null; pendingExpenses: number };
type Props = {
    feesSummary: FeesSummary | null;
    attendanceToday: AttendanceToday | null;
    stats: Partial<Record<'students' | 'admissions' | 'staff' | 'teachers' | 'classes' | 'sections' | 'subjects' | 'users', number>>;
    session: { id: number; name: string } | null;
    activeBranch: { id: number; name: string; code: string } | null;
    branchCount: number;
    setup: { key: string; label: string; done: boolean; href: string }[] | null;
    mySchedule: { time: string; subject: string | null; section: string | null; room: string | null }[] | null;
    today: string;
    workingToday: boolean;
    classChart: { class: string; sections?: number; boys?: number; girls?: number }[];
    chartKind: 'students' | 'sections';
    canViewActivity: boolean;
    activity: ActivityItem[];
};

function greeting(): string {
    const h = Number(new Intl.DateTimeFormat('en-GB', { hour: 'numeric', hour12: false, timeZone: 'Asia/Karachi' }).format(new Date()));
    return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening';
}

const CARDS = [
    ['students', 'Active students', Users, 'primary', 'students'],
    ['admissions', 'Admissions this month', UserPlus, 'success', 'students?status=all'],
    ['staff', 'Active staff', IdCard, 'primary', 'staff'],
    ['teachers', 'Teachers', GraduationCap, 'success', 'staff?role=teachers'],
    ['classes', 'Classes', School, 'secondary', 'academics/classes'],
    ['sections', 'Sections', Layers, 'info', 'academics/classes'],
    ['subjects', 'Subjects', BookOpen, 'accent', 'academics/subjects'],
    ['users', 'User accounts', UserCog, 'warning', 'users'],
] as const;

export default function TenantDashboard({ feesSummary, attendanceToday, stats, session, activeBranch, branchCount, setup, mySchedule, today, workingToday, classChart, chartKind, canViewActivity, activity }: Props) {
    const { auth, tenant } = usePage().props;
    const slug = tenant?.slug ?? '';
    useBreadcrumbs([{ title: tenant?.name ?? 'School' }, { title: 'Dashboard' }]);
    const done = setup?.filter((s) => s.done).length ?? 0;
    const showSetup = setup && done < setup.length;

    return (
        <>
            <Head title="Dashboard" />
            <div className="space-y-6 lg:space-y-8">
                <section className="relative overflow-hidden rounded-2xl bg-sidebar p-6 text-sidebar-foreground sm:p-8">
                    <div className="bg-grid pointer-events-none absolute inset-0 opacity-[0.07]" />
                    <div className="pointer-events-none absolute -top-24 right-0 size-72 rounded-full bg-primary/40 blur-[90px]" />
                    <div className="relative flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div className="space-y-2">
                            <p className="flex items-center gap-2 text-small font-medium text-accent"><Sparkles className="size-4" /> {greeting()}</p>
                            <h1 className="text-h2 font-heading text-white">{auth.user?.name}</h1>
                            <p className="max-w-xl text-sidebar-foreground/80">
                                {tenant?.name}
                                {activeBranch && branchCount > 1 ? <> · <span className="font-medium text-white">{activeBranch.name}</span></> : null}
                                {session ? <> · Session <span className="font-medium text-white">{session.name}</span></> : null}
                            </p>
                        </div>
                        {showSetup && (
                            <div className="rounded-xl bg-white/10 px-4 py-3 text-small ring-1 ring-white/10">
                                <p className="font-medium text-white">Setup {done} of {setup!.length} done</p>
                                <div className="mt-2 h-1.5 w-48 overflow-hidden rounded-full bg-white/15"><div className="h-full rounded-full bg-accent transition-all" style={{ width: `${(done / setup!.length) * 100}%` }} /></div>
                            </div>
                        )}
                    </div>
                </section>

                {Object.keys(stats).length > 0 && (
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
                        {CARDS.filter(([k]) => stats[k] !== undefined).map(([k, label, icon, tone, href]) => (
                            <Link key={k} href={tenantUrl(slug, href)} className="rounded-xl outline-none focus-visible:ring-[3px] focus-visible:ring-ring/40">
                                <StatCard label={label} value={stats[k] ?? 0} icon={icon} tone={tone} className="h-full transition-shadow hover:shadow-md" />
                            </Link>
                        ))}
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-5">
                    <div className="space-y-6 lg:col-span-3">
                        {feesSummary && (
                            <section className="surface-card p-5">
                                <div className="mb-3 flex items-center justify-between gap-2">
                                    <h2 className="text-h4 font-heading">Fees</h2>
                                    <div className="flex gap-3 text-small"><Link href={tenantUrl(slug, 'fees/collect')} className="text-primary hover:underline">Collect fee</Link><Link href={tenantUrl(slug, 'accounts/reports?tab=defaulters')} className="text-primary hover:underline">Defaulters</Link></div>
                                </div>
                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                    <div><p className="text-small text-muted-foreground">Collected today</p><p className="text-h3 font-semibold tabular-nums">{formatMoney(feesSummary.today)}</p></div>
                                    <div><p className="text-small text-muted-foreground">This month</p><p className="text-h3 font-semibold tabular-nums">{formatMoney(feesSummary.month)}</p></div>
                                    <div><p className="text-small text-muted-foreground">Outstanding</p><p className="text-h3 font-semibold tabular-nums text-destructive">{formatMoney(feesSummary.outstanding)}</p></div>
                                    <div><p className="text-small text-muted-foreground">Students overdue</p><p className="text-h3 font-semibold tabular-nums">{feesSummary.overdueStudents}</p></div>
                                </div>
                                {(feesSummary.expensesMonth !== null || feesSummary.pendingExpenses > 0) && (
                                    <p className="mt-3 text-small text-muted-foreground">
                                        {feesSummary.expensesMonth !== null && <>Expenses this month: {formatMoney(feesSummary.expensesMonth)}. </>}
                                        {feesSummary.pendingExpenses > 0 && <Link href={tenantUrl(slug, 'accounts/expenses?status=pending')} className="text-primary hover:underline">{feesSummary.pendingExpenses} {feesSummary.pendingExpenses === 1 ? 'expense waits' : 'expenses wait'} for approval</Link>}
                                    </p>
                                )}
                            </section>
                        )}
                        {attendanceToday && attendanceToday.sections > 0 && (
                            <section className="surface-card p-5">
                                <div className="mb-3 flex items-center justify-between gap-2">
                                    <h2 className="text-h4 font-heading">{attendanceToday.scope === 'mine' ? 'My sections today' : 'Attendance today'}</h2>
                                    <Link href={tenantUrl(slug, 'attendance')} className="text-small text-primary hover:underline">Open attendance</Link>
                                </div>
                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                    <div><p className="text-small text-muted-foreground">Sections marked</p><p className="text-h3 font-semibold tabular-nums">{attendanceToday.taken} / {attendanceToday.sections}</p></div>
                                    <div><p className="text-small text-muted-foreground">Students present</p><p className="text-h3 font-semibold tabular-nums">{attendanceToday.percent !== null ? `${attendanceToday.percent}%` : '—'}</p></div>
                                    <div><p className="text-small text-muted-foreground">Absent</p><p className="text-h3 font-semibold tabular-nums text-destructive">{attendanceToday.absent}</p></div>
                                    {attendanceToday.staff && <div><p className="text-small text-muted-foreground">Staff present</p><p className="text-h3 font-semibold tabular-nums">{attendanceToday.staff.present} / {attendanceToday.staff.total}</p></div>}
                                </div>
                                {attendanceToday.pending.length > 0 && workingToday && (
                                    <div className="mt-4">
                                        <p className="mb-2 text-small text-muted-foreground">Not marked yet:</p>
                                        <div className="flex flex-wrap gap-2">{attendanceToday.pending.map((p) => <Link key={p.id} href={tenantUrl(slug, `attendance/sections/${p.id}`)} className="rounded-full border px-3 py-1 text-small hover:border-primary/40 hover:bg-primary/5">{p.label}</Link>)}{attendanceToday.sections - attendanceToday.taken > attendanceToday.pending.length && <span className="px-1 py-1 text-small text-muted-foreground">+{attendanceToday.sections - attendanceToday.taken - attendanceToday.pending.length} more</span>}</div>
                                    </div>
                                )}
                            </section>
                        )}
                        {showSetup && (
                            <section className="surface-card p-5">
                                <h2 className="text-h4 font-heading">Set up your institution</h2>
                                <p className="mt-1 text-small text-muted-foreground">Follow these steps once; the dashboard fills in as you go. Exam widgets appear when that module arrives.</p>
                                <ol className="mt-4 grid gap-2 sm:grid-cols-2">
                                    {setup!.map((s) => (
                                        <li key={s.key}>
                                            <Link href={tenantUrl(slug, s.href)} className={`flex items-center gap-3 rounded-xl border p-3 text-small transition-colors hover:border-primary/40 hover:bg-primary/5 ${s.done ? 'text-muted-foreground' : ''}`}>
                                                {s.done ? <CheckCircle2 className="size-5 shrink-0 text-success" /> : <Circle className="size-5 shrink-0 text-muted-foreground/60" />}
                                                <span className={s.done ? 'line-through decoration-muted-foreground/40' : 'font-medium'}>{s.label}</span>
                                            </Link>
                                        </li>
                                    ))}
                                </ol>
                            </section>
                        )}

                        {mySchedule && (
                            <section className="surface-card p-5">
                                <h2 className="flex items-center gap-2 text-h4 font-heading"><CalendarDays className="size-5 text-primary" /> My lessons today · {today}</h2>
                                {!workingToday ? (
                                    <p className="mt-3 text-small text-muted-foreground">Today is not a working day.</p>
                                ) : mySchedule.length === 0 ? (
                                    <p className="mt-3 text-small text-muted-foreground">No lessons in the timetable for you today.</p>
                                ) : (
                                    <ul className="mt-3 divide-y">
                                        {mySchedule.map((l, i) => (
                                            <li key={i} className="flex items-center gap-4 py-2.5">
                                                <span className="w-24 shrink-0 font-mono text-small text-muted-foreground">{l.time}</span>
                                                <span className="flex-1 font-medium">{l.subject ?? '—'}</span>
                                                <span className="text-small text-muted-foreground">{l.section}{l.room ? ` · ${l.room}` : ''}</span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        )}

                        {classChart.length > 0 && (
                            <section className="surface-card p-5">
                                <div className="mb-3 flex items-baseline justify-between">
                                    <h2 className="text-h4 font-heading">{chartKind === 'students' ? `Students per class${session ? ` · ${session.name}` : ''}` : 'Sections per class'}</h2>
                                    <Link href={tenantUrl(slug, chartKind === 'students' ? 'students' : 'academics/classes')} className="text-small text-primary hover:underline">{chartKind === 'students' ? 'All students' : 'Manage'}</Link>
                                </div>
                                <ResponsiveBarChart data={classChart} xKey="class" series={chartKind === 'students' ? [{ key: 'boys', label: 'Boys' }, { key: 'girls', label: 'Girls' }] : [{ key: 'sections', label: 'Sections' }]} height={220} />
                            </section>
                        )}

                        {!showSetup && !mySchedule && classChart.length === 0 && (
                            <section className="surface-card flex items-center gap-4 p-6">
                                <Users className="size-8 text-primary" />
                                <p className="text-muted-foreground">More widgets — exam results — appear here as those modules are added.</p>
                            </section>
                        )}
                    </div>
                    <section className="surface-card p-5 lg:col-span-2">
                        <h2 className="mb-3 text-h4 font-heading">Recent activity</h2>
                        {canViewActivity ? <ActivityFeed items={activity} /> : <p className="text-small text-muted-foreground">Your role does not include the activity log.</p>}
                    </section>
                </div>
            </div>
        </>
    );
}
