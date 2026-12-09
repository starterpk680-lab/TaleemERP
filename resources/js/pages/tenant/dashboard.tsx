import { Head, usePage } from '@inertiajs/react';
import { Building2, ShieldCheck, Sparkles, Users } from 'lucide-react';
import { ActivityFeed } from '@/components/activity-feed';
import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { useBreadcrumbs } from '@/lib/page-meta';
import type { ActivityItem } from '@/types';

type Props = {
    stats: { team: number; branches: number; roles: number };
    activeBranch: { id: number; name: string; code: string } | null;
    canViewActivity: boolean;
    activity: ActivityItem[];
};

function greeting(): string {
    const h = Number(new Intl.DateTimeFormat('en-GB', { hour: 'numeric', hour12: false, timeZone: 'Asia/Karachi' }).format(new Date()));
    return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening';
}

export default function TenantDashboard({ stats, activeBranch, canViewActivity, activity }: Props) {
    const { auth, tenant } = usePage().props;
    useBreadcrumbs([{ title: tenant?.name ?? 'School' }, { title: 'Dashboard' }]);

    return (
        <>
            <Head title="Dashboard" />
            <div className="space-y-6 lg:space-y-8">
                <section className="relative overflow-hidden rounded-2xl bg-sidebar p-6 text-sidebar-foreground sm:p-8">
                    <div className="bg-grid pointer-events-none absolute inset-0 opacity-[0.07]" />
                    <div className="pointer-events-none absolute -top-24 right-0 size-72 rounded-full bg-primary/40 blur-[90px]" />
                    <div className="relative flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div className="space-y-2">
                            <p className="flex items-center gap-2 text-small font-medium text-accent">
                                <Sparkles className="size-4" /> {greeting()}
                            </p>
                            <h1 className="text-h2 font-heading text-white">{auth.user?.name}</h1>
                            <p className="max-w-xl text-sidebar-foreground/80">
                                Welcome to <span className="font-medium text-white">{tenant?.name}</span>
                                {activeBranch ? (
                                    <>
                                        {' '}— working in <span className="font-medium text-white">{activeBranch.name}</span>.
                                    </>
                                ) : (
                                    '.'
                                )}
                            </p>
                        </div>
                    </div>
                </section>

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard label="Team members" value={stats.team} icon={Users} hint="Staff and teacher accounts" />
                    <StatCard label="Branches" value={stats.branches} icon={Building2} tone="secondary" hint="Campuses in your institution" />
                    <StatCard label="Roles" value={stats.roles} icon={ShieldCheck} tone="info" hint="Permission sets you can assign" />
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-5">
                    <section className="surface-card p-5 lg:col-span-3">
                        <PageHeader title="Getting started" description="Student, attendance, fee and exam widgets appear here as each module is switched on for your institution." />
                        <ol className="mt-5 grid gap-3 sm:grid-cols-2">
                            {[
                                ['Academic setup', 'Sessions, classes, sections, subjects'],
                                ['Students', 'Admissions with individual fee plans'],
                                ['Attendance', 'Mobile-first daily marking'],
                                ['Fees', 'Generation, collection and receipts'],
                            ].map(([title, text], i) => (
                                <li key={title} className="flex gap-3 rounded-xl border bg-muted/30 p-4">
                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-small font-semibold text-primary">{i + 1}</span>
                                    <span>
                                        <span className="block font-medium">{title}</span>
                                        <span className="text-small text-muted-foreground">{text}</span>
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </section>
                    <section className="surface-card p-5 lg:col-span-2">
                        <h2 className="mb-3 text-h4 font-heading">Recent activity</h2>
                        {canViewActivity ? <ActivityFeed items={activity} /> : <p className="text-small text-muted-foreground">Your role does not include the activity log.</p>}
                    </section>
                </div>
            </div>
        </>
    );
}
