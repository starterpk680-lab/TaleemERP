import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, BarChart3, ClipboardCheck, HandCoins, Award, BookOpen, CalendarDays, CalendarHeart, Megaphone, NotebookPen, NotebookText, Pin, ReceiptText, Search, CheckCircle2, Circle, GraduationCap, IdCard, Layers, School, Sparkles, UserCog, UserPlus, Users } from 'lucide-react';
import { ActivityFeed } from '@/components/activity-feed';
import { ResponsiveBarChart } from '@/components/charts/responsive-bar-chart';
import { HeroBanner, heroLinkClass, heroPrimaryClass } from '@/components/dashboard/hero-banner';
import { StatCard } from '@/components/stat-card';
import { useCan } from '@/hooks/use-can';
import { useBreadcrumbs } from '@/lib/page-meta';
import { formatDate, formatMoney } from '@/lib/format';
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
    mySchedule: { time: string; subject: string | null; section: string | null; room: string | null; section_id: number; period_id: number; marked: boolean }[] | null;
    today: string;
    workingToday: boolean;
    classChart: { class: string; sections?: number; boys?: number; girls?: number }[];
    chartKind: 'students' | 'sections';
    canViewActivity: boolean;
    activity: ActivityItem[];
    roleLabel: string | null;
    quickSearch: boolean;
    myWork: { marks: { exam_id: number; paper_id: number; exam: string; label: string; entered: number; students: number }[]; marksMore: number; homework: { id: number; title: string; class: string; due_on: string; checked: number }[]; canHomework: boolean } | null;
    recentPayments: { group: string; receipt_no: string; student: string; amount: number; method: string }[] | null;
    exams: { id: number; name: string; papers: number; entered: number; results: number; published: boolean; start_date: string | null }[] | null;
    notices: { id: number; title: string; publish_on: string; is_pinned: boolean; audience: string }[] | null;
    events: { id: number; title: string; type: string; starts_on: string; ends_on: string }[] | null;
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

export default function TenantDashboard({ feesSummary, attendanceToday, stats, session, activeBranch, branchCount, setup, mySchedule, today, workingToday, classChart, chartKind, canViewActivity, activity, roleLabel, quickSearch, myWork, recentPayments, exams, notices, events }: Props) {
    const { auth, tenant } = usePage().props;
    const slug = tenant?.slug ?? '';
    useBreadcrumbs([{ title: tenant?.name ?? 'School' }, { title: 'Dashboard' }]);
    const done = setup?.filter((s) => s.done).length ?? 0;
    const showSetup = setup && done < setup.length;
    const can = useCan();
    // The banner's main button: the most useful next step for this person.
    const nextSetup = setup?.find((x) => !x.done);
    const options = [
        showSetup && nextSetup ? { label: `Next: ${nextSetup.label}`, href: nextSetup.href, icon: CheckCircle2 } : null,
        can(['attendance.mark', 'attendance.mark_all']) ? { label: 'Take attendance', href: tenantUrl(slug, 'attendance'), icon: ClipboardCheck } : null,
        can(['fees.collect']) && tenant?.modules?.includes('fees') ? { label: 'Collect fee', href: tenantUrl(slug, 'fees/collect'), icon: HandCoins } : null,
        can(['students.create']) ? { label: 'New admission', href: tenantUrl(slug, 'students/create'), icon: UserPlus } : null,
        can(['reports.view', 'students.view']) ? { label: 'Open reports', href: tenantUrl(slug, 'reports'), icon: BarChart3 } : null,
    ].filter((o): o is { label: string; href: string; icon: typeof UserPlus } => o !== null);
    const [primary, secondary] = options;

    return (
        <>
            <Head title="Dashboard" />
            <div className="space-y-6 lg:space-y-8">
                <HeroBanner
                    eyebrow={<>{greeting()}, <span className="font-semibold text-white">{auth.user?.name}</span>{roleLabel && <span className="text-white/60"> · {roleLabel}</span>}</>}
                    meta={
                        <>
                            {tenant?.name}
                            {activeBranch && branchCount > 1 ? <> · <span className="font-medium text-white">{activeBranch.name}</span></> : null}
                            {session ? <> · Session <span className="font-medium text-white">{session.name}</span></> : null}
                        </>
                    }
                    actions={
                        primary && (
                            <>
                                <Link href={primary.href} className={heroPrimaryClass}>
                                    <primary.icon className="size-4" /> {primary.label}
                                </Link>
                                {secondary && (
                                    <Link href={secondary.href} className={heroLinkClass}>
                                        {secondary.label} <ArrowRight className="size-4 transition-transform group-hover:translate-x-0.5" />
                                    </Link>
                                )}
                            </>
                        )
                    }
                    aside={
                        showSetup ? (
                            <div className="rounded-xl bg-white/10 px-4 py-3 text-small ring-1 ring-white/10 backdrop-blur-sm">
                                <p className="font-medium text-white">Setup {done} of {setup!.length} done</p>
                                <div className="mt-2 h-1.5 w-48 overflow-hidden rounded-full bg-white/15"><div className="h-full rounded-full bg-accent transition-all" style={{ width: `${(done / setup!.length) * 100}%` }} /></div>
                            </div>
                        ) : quickSearch ? (
                            <form onSubmit={(e) => { e.preventDefault(); const q = new FormData(e.currentTarget).get('q'); if (q) router.get(tenantUrl(slug, 'students'), { search: String(q) }); }} className="relative w-full lg:w-72">
                                <Search className="absolute top-3 left-3.5 size-4 text-white/60" />
                                <input name="q" aria-label="Find a student" placeholder="Find a student (name, adm. no., phone)" className="h-10 w-full rounded-full bg-white/10 pr-4 pl-10 text-small text-white ring-1 ring-white/15 outline-none placeholder:text-white/55 focus:ring-white/40" />
                            </form>
                        ) : null
                    }
                />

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
                        {myWork && (myWork.marks.length > 0 || myWork.homework.length > 0 || myWork.canHomework) && (
                            <section className="surface-card p-5">
                                <h2 className="mb-3 text-h4 font-heading">My work</h2>
                                {myWork.marks.length > 0 && (
                                    <div className="mb-4">
                                        <p className="mb-2 flex items-center gap-2 text-small font-medium"><NotebookPen className="size-4 text-primary" /> Marks to enter</p>
                                        <ul className="divide-y rounded-lg border">{myWork.marks.map((m) => <li key={m.paper_id}><Link href={tenantUrl(slug, `exams/${m.exam_id}/papers/${m.paper_id}/marks`)} className="flex justify-between gap-2 px-3 py-2 text-small hover:bg-muted/40"><span><b>{m.label}</b> <span className="text-muted-foreground">· {m.exam}</span></span><span className="tabular-nums text-muted-foreground">{m.entered}/{m.students}</span></Link></li>)}</ul>
                                        {myWork.marksMore > 0 && <p className="mt-1 text-xs text-muted-foreground">+{myWork.marksMore} more in Exams & marks</p>}
                                    </div>
                                )}
                                {myWork.canHomework && (
                                    <div>
                                        <p className="mb-2 flex items-center justify-between gap-2 text-small font-medium"><span className="flex items-center gap-2"><NotebookText className="size-4 text-primary" /> My homework this week</span><Link href={tenantUrl(slug, 'homework')} className="font-normal text-primary hover:underline">Set homework</Link></p>
                                        {myWork.homework.length === 0 ? <p className="text-small text-muted-foreground">No homework due around today.</p> : <ul className="divide-y rounded-lg border">{myWork.homework.map((h) => <li key={h.id}><Link href={tenantUrl(slug, `homework/${h.id}/check`)} className="flex justify-between gap-2 px-3 py-2 text-small hover:bg-muted/40"><span><b>{h.title}</b> <span className="text-muted-foreground">· {h.class}</span></span><span className="shrink-0 text-muted-foreground">due {formatDate(h.due_on)}{h.checked ? ` · ${h.checked} checked` : ''}</span></Link></li>)}</ul>}
                                    </div>
                                )}
                                {myWork.marks.length === 0 && !myWork.canHomework && <p className="text-small text-muted-foreground">No marks waiting for you.</p>}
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
                                                {(tenant?.attendance_mode ?? 'daily') !== 'daily' && <Link href={tenantUrl(slug, `attendance/periods/${l.section_id}/${l.period_id}`)} className={`rounded-md border px-2 py-0.5 text-xs ${l.marked ? 'text-success' : 'border-primary text-primary'}`}>{l.marked ? 'Marked' : 'Take attendance'}</Link>}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        )}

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
                        {recentPayments && recentPayments.length > 0 && (
                            <section className="surface-card p-5">
                                <div className="mb-2 flex items-center justify-between"><h2 className="flex items-center gap-2 text-h4 font-heading"><ReceiptText className="size-5 text-primary" /> Today’s receipts</h2><Link href={tenantUrl(slug, 'fees/payments')} className="text-small text-primary hover:underline">All receipts</Link></div>
                                <ul className="divide-y">{recentPayments.map((r) => <li key={r.group} className="flex justify-between gap-2 py-2 text-small"><a href={tenantUrl(slug, `fees/receipts/${r.group}`)} target="_blank" rel="noopener" className="min-w-0 hover:underline"><b>{r.receipt_no}</b> <span className="text-muted-foreground">· {r.student}</span></a><span className="shrink-0 tabular-nums">{formatMoney(r.amount)} <span className="text-muted-foreground">{r.method}</span></span></li>)}</ul>
                            </section>
                        )}
                        {exams && exams.length > 0 && (
                            <section className="surface-card p-5">
                                <div className="mb-2 flex items-center justify-between"><h2 className="flex items-center gap-2 text-h4 font-heading"><Award className="size-5 text-primary" /> Exams</h2><Link href={tenantUrl(slug, 'exams')} className="text-small text-primary hover:underline">All exams</Link></div>
                                <ul className="divide-y">{exams.map((e) => <li key={e.id}><Link href={tenantUrl(slug, `exams/${e.id}`)} className="flex flex-wrap justify-between gap-2 py-2 text-small hover:underline"><span className="font-medium">{e.name}</span><span className="text-muted-foreground">{e.papers} papers · {e.entered} marks · {e.published ? 'published' : e.results ? 'results calculated' : 'in progress'}</span></Link></li>)}</ul>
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
                                <p className="mt-1 text-small text-muted-foreground">Follow these steps once; the dashboard fills in as you go.</p>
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

                        {classChart.length > 0 && (
                            <section className="surface-card p-5">
                                <div className="mb-3 flex items-baseline justify-between">
                                    <h2 className="text-h4 font-heading">{chartKind === 'students' ? `Students per class${session ? ` · ${session.name}` : ''}` : 'Sections per class'}</h2>
                                    <Link href={tenantUrl(slug, chartKind === 'students' ? 'students' : 'academics/classes')} className="text-small text-primary hover:underline">{chartKind === 'students' ? 'All students' : 'Manage'}</Link>
                                </div>
                                <ResponsiveBarChart data={classChart} xKey="class" series={chartKind === 'students' ? [{ key: 'boys', label: 'Boys' }, { key: 'girls', label: 'Girls' }] : [{ key: 'sections', label: 'Sections' }]} height={220} />
                            </section>
                        )}

                        {!showSetup && !mySchedule && !myWork && !feesSummary && classChart.length === 0 && (
                            <section className="surface-card flex items-center gap-4 p-6">
                                <Users className="size-8 text-primary" />
                                <p className="text-muted-foreground">Nothing needs your attention right now.</p>
                            </section>
                        )}
                    </div>
                    <div className="space-y-6 lg:col-span-2">
                        {notices && (
                            <section className="surface-card p-5">
                                <div className="mb-2 flex items-center justify-between"><h2 className="flex items-center gap-2 text-h4 font-heading"><Megaphone className="size-5 text-primary" /> Notices</h2><Link href={tenantUrl(slug, 'notices')} className="text-small text-primary hover:underline">All</Link></div>
                                {notices.length === 0 ? <p className="text-small text-muted-foreground">No current notices.</p> : <ul className="divide-y">{notices.map((n) => <li key={n.id} className="flex justify-between gap-2 py-2 text-small"><span className="flex min-w-0 items-center gap-1.5">{n.is_pinned && <Pin className="size-3.5 shrink-0 text-primary" />}<span className="truncate">{n.title}</span></span><span className="shrink-0 text-muted-foreground">{formatDate(n.publish_on)}</span></li>)}</ul>}
                            </section>
                        )}
                        {events && (
                            <section className="surface-card p-5">
                                <div className="mb-2 flex items-center justify-between"><h2 className="flex items-center gap-2 text-h4 font-heading"><CalendarHeart className="size-5 text-primary" /> Coming up</h2><Link href={tenantUrl(slug, 'calendar')} className="text-small text-primary hover:underline">Calendar</Link></div>
                                {events.length === 0 ? <p className="text-small text-muted-foreground">Nothing in the next 30 days.</p> : <ul className="divide-y">{events.map((e) => <li key={e.id} className="flex justify-between gap-2 py-2 text-small"><span className="truncate">{e.title}</span><span className="shrink-0 text-muted-foreground">{formatDate(e.starts_on)}{e.ends_on !== e.starts_on ? ` – ${formatDate(e.ends_on)}` : ''}</span></li>)}</ul>}
                            </section>
                        )}
                        {canViewActivity && (
                            <section className="surface-card p-5">
                                <h2 className="mb-3 text-h4 font-heading">Recent activity</h2>
                                <ActivityFeed items={activity} />
                            </section>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}
