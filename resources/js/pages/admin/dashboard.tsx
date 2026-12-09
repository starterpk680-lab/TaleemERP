import { Head } from '@inertiajs/react';
import { Building2, CircleCheck, CirclePause, Users } from 'lucide-react';
import { ActivityFeed } from '@/components/activity-feed';
import { ResponsiveBarChart } from '@/components/charts/responsive-bar-chart';
import { DataTable } from '@/components/data/data-table';
import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import type { ActivityItem } from '@/types';

type Institution = { id: number; name: string; slug: string; type: string; city: string | null; status: string; created_at: string | null };

type Props = {
    stats: { institutions: number; active: number; suspended: number; users: number };
    growth: { month: string; institutions: number }[];
    recentInstitutions: Institution[];
    activity: ActivityItem[];
};

export default function AdminDashboard({ stats, growth, recentInstitutions, activity }: Props) {
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Dashboard' }]);

    return (
        <>
            <Head title="Super Admin" />
            <div className="space-y-6 lg:space-y-8">
                <PageHeader eyebrow="Super Admin" title="Platform overview" description="Live figures from every institution on TaleemERP." />

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Institutions" value={stats.institutions} icon={Building2} />
                    <StatCard label="Active" value={stats.active} icon={CircleCheck} tone="success" />
                    <StatCard label="Suspended" value={stats.suspended} icon={CirclePause} tone="warning" />
                    <StatCard label="Institution users" value={stats.users} icon={Users} tone="secondary" />
                </div>

                <div className="grid grid-cols-1 gap-6 xl:grid-cols-5">
                    <section className="surface-card p-5 xl:col-span-3">
                        <div className="mb-4 flex items-baseline justify-between">
                            <h2 className="text-h4 font-heading">New institutions</h2>
                            <span className="text-small text-muted-foreground">Last 6 months</span>
                        </div>
                        <ResponsiveBarChart data={growth} xKey="month" series={[{ key: 'institutions', label: 'Institutions' }]} />
                    </section>
                    <section className="surface-card p-5 xl:col-span-2">
                        <h2 className="mb-3 text-h4 font-heading">Recent activity</h2>
                        <ActivityFeed items={activity} showInstitution />
                    </section>
                </div>

                <section className="surface-card p-5">
                    <h2 className="mb-4 text-h4 font-heading">Latest institutions</h2>
                    <DataTable
                        rows={recentInstitutions}
                        rowKey={(r) => r.id}
                        emptyTitle="No institutions yet"
                        emptyDescription="Approved applications will appear here (registration workflow arrives in Phase 2)."
                        columns={[
                            { key: 'name', header: 'Institution', cell: (r) => <span className="font-medium">{r.name}</span>, sortValue: (r) => r.name },
                            { key: 'slug', header: 'Address', cell: (r) => <code className="text-small text-muted-foreground">/app/{r.slug}</code> },
                            { key: 'type', header: 'Type', cell: (r) => <span className="capitalize">{r.type}</span> },
                            { key: 'city', header: 'City', cell: (r) => r.city ?? '—' },
                            {
                                key: 'status',
                                header: 'Status',
                                cell: (r) => (
                                    <Badge variant="outline" className={r.status === 'active' ? 'border-success/30 bg-success/10 text-success' : 'border-warning/30 bg-warning/10 text-warning'}>
                                        {r.status}
                                    </Badge>
                                ),
                            },
                            { key: 'created', header: 'Created', cell: (r) => formatDate(r.created_at), sortValue: (r) => r.created_at ?? '' },
                        ]}
                    />
                </section>
            </div>
        </>
    );
}
