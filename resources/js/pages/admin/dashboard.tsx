import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { ArrowRight, AlarmClock, Building2, CircleCheck, CirclePause, ClipboardList, FileQuestion, Hourglass, Receipt, Users, type LucideIcon } from 'lucide-react';
import { ActivityFeed } from '@/components/activity-feed';
import { ResponsiveBarChart } from '@/components/charts/responsive-bar-chart';
import { HeroBanner, heroLinkClass, heroPrimaryClass } from '@/components/dashboard/hero-banner';
import { StatCard } from '@/components/stat-card';
import { StatusBadge } from '@/components/status-badge';
import { formatDate, timeAgo } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import type { ActivityItem } from '@/types';

type Props = {
    stats: {
        institutions: number; active: number; trial: number; expiring: number; expired: number; suspended: number;
        pending_applications: number; new_quotations: number; pending_payments: number; users: number; students: number | null;
    };
    growth: { month: string; institutions: number; applications: number }[];
    byPlan: { plan: string; institutions: number }[];
    pending: { uuid: string; institution_name: string; city: string | null; created_at: string }[];
    expiringSoon: { id: number; name: string; status: string; ends_at: string | null }[];
    activity: ActivityItem[];
};

function ActionTile({ href, icon: Icon, label, count }: { href: string; icon: LucideIcon; label: string; count: number }) {
    const hot = count > 0;
    return (
        <Link
            href={href}
            className={`surface-card flex items-center gap-4 p-4 transition-all hover:-translate-y-0.5 hover:shadow-md ${hot ? 'ring-1 ring-primary/30' : ''}`}
        >
            <span className={`flex size-10 items-center justify-center rounded-xl ${hot ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'}`}>
                <Icon className="size-5" />
            </span>
            <span className="flex-1">
                <span className="block text-h4 font-heading tabular-nums">{count}</span>
                <span className="text-small text-muted-foreground">{label}</span>
            </span>
        </Link>
    );
}

function greeting(): string {
    const h = Number(new Intl.DateTimeFormat('en-GB', { hour: 'numeric', hour12: false, timeZone: 'Asia/Karachi' }).format(new Date()));
    return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening';
}

export default function AdminDashboard({ stats, growth, byPlan, pending, expiringSoon, activity }: Props) {
    // Keep the numbers live: new applications and payments appear without refreshing.
    // Polling pauses automatically while the tab is in the background.
    usePoll(30000, { only: ['stats', 'pending', 'activity'] });
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Dashboard' }]);
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Super Admin" />
            <div className="space-y-6 lg:space-y-8">
                <HeroBanner
                    eyebrow={<>{greeting()}, <span className="font-semibold text-white">{auth.user?.name}</span> · Super Admin</>}
                    meta="Platform overview — live figures from every institution on TaleemERP."
                    actions={
                        <>
                            <Link href="/admin/applications" className={heroPrimaryClass}><ClipboardList className="size-4" /> Review applications{stats.pending_applications ? ` (${stats.pending_applications})` : ''}</Link>
                            <Link href="/admin/payments" className={heroLinkClass}>Payments to verify <ArrowRight className="size-4 transition-transform group-hover:translate-x-0.5" /></Link>
                        </>
                    }
                />

                <div className="grid gap-3 sm:grid-cols-3">
                    <ActionTile href="/admin/applications" icon={ClipboardList} label="Applications to review" count={stats.pending_applications} />
                    <ActionTile href="/admin/payments" icon={Receipt} label="Payments to verify" count={stats.pending_payments} />
                    <ActionTile href="/admin/quotations?status=new" icon={FileQuestion} label="New quote requests" count={stats.new_quotations} />
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Institutions" value={stats.institutions} icon={Building2} hint={`${stats.users} institution users${stats.students !== null ? ` · ${stats.students} students` : ''}`} />
                    <StatCard label="Paid & active" value={stats.active} icon={CircleCheck} tone="success" hint={stats.expiring ? `${stats.expiring} expiring within 7 days` : undefined} />
                    <StatCard label="On trial" value={stats.trial} icon={Hourglass} tone="info" />
                    <StatCard label="Expired / suspended" value={stats.expired + stats.suspended} icon={CirclePause} tone="danger" hint={`${stats.expired} expired · ${stats.suspended} suspended`} />
                </div>

                <div className="grid grid-cols-1 gap-6 xl:grid-cols-5">
                    <section className="surface-card p-5 xl:col-span-3">
                        <div className="mb-4 flex items-baseline justify-between">
                            <h2 className="text-h4 font-heading">Applications & approvals</h2>
                            <span className="text-small text-muted-foreground">Last 6 months</span>
                        </div>
                        <ResponsiveBarChart
                            data={growth}
                            xKey="month"
                            series={[
                                { key: 'applications', label: 'Applications' },
                                { key: 'institutions', label: 'New institutions' },
                            ]}
                        />
                    </section>
                    <section className="surface-card p-5 xl:col-span-2">
                        <h2 className="mb-4 text-h4 font-heading">Institutions by plan</h2>
                        {byPlan.length === 0 ? (
                            <p className="text-small text-muted-foreground">No plans yet.</p>
                        ) : (
                            <ResponsiveBarChart data={byPlan} xKey="plan" series={[{ key: 'institutions', label: 'Institutions' }]} />
                        )}
                    </section>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <section className="surface-card p-5">
                        <div className="mb-3 flex items-center justify-between">
                            <h2 className="text-h4 font-heading">Waiting for approval</h2>
                            <Link href="/admin/applications" className="text-small text-primary hover:underline">All</Link>
                        </div>
                        {pending.length === 0 ? (
                            <p className="py-6 text-center text-small text-muted-foreground">No pending applications.</p>
                        ) : (
                            <ul className="divide-y">
                                {pending.map((a) => (
                                    <li key={a.uuid}>
                                        <Link href={`/admin/applications/${a.uuid}`} className="flex items-center justify-between gap-3 py-2.5 hover:text-primary">
                                            <span className="min-w-0">
                                                <span className="block truncate font-medium">{a.institution_name}</span>
                                                <span className="text-small text-muted-foreground">{a.city ?? ''}</span>
                                            </span>
                                            <span className="shrink-0 text-small text-muted-foreground">{timeAgo(a.created_at)}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                    <section className="surface-card p-5">
                        <h2 className="mb-3 flex items-center gap-2 text-h4 font-heading">
                            <AlarmClock className="size-4 text-destructive" /> Expiring & in grace
                        </h2>
                        {expiringSoon.length === 0 ? (
                            <p className="py-6 text-center text-small text-muted-foreground">Nothing expiring in the next 7 days.</p>
                        ) : (
                            <ul className="divide-y">
                                {expiringSoon.map((i) => (
                                    <li key={i.id}>
                                        <Link href={`/admin/institutions/${i.id}`} className="flex items-center justify-between gap-3 py-2.5 hover:text-primary">
                                            <span className="min-w-0">
                                                <span className="block truncate font-medium">{i.name}</span>
                                                <span className="text-small text-muted-foreground">until {formatDate(i.ends_at)}</span>
                                            </span>
                                            <StatusBadge status={i.status} />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                    <section className="surface-card p-5">
                        <h2 className="mb-3 flex items-center gap-2 text-h4 font-heading">
                            <Users className="size-4 text-primary" /> Recent activity
                        </h2>
                        <ActivityFeed items={activity} showInstitution />
                    </section>
                </div>
            </div>
        </>
    );
}
