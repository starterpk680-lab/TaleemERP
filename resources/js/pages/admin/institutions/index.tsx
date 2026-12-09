import { Head, Link, router } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { DataTable } from '@/components/data/data-table';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import type { Paginated } from '@/types/pagination';

type Row = { id: number; name: string; slug: string; type: string; city: string | null; plan: string | null; status: string; ends_at: string | null; created_at: string };
type Filters = { search: string; status: string; plan: string | null };

export default function Institutions({ items, filters, plans }: { items: Paginated<Row>; filters: Filters; plans: { id: number; name: string }[] }) {
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Institutions' }]);

    return (
        <>
            <Head title="Institutions" />
            <div className="space-y-6">
                <PageHeader title="Institutions" description="Every school and academy on TaleemERP, with live subscription status." />
                <FilterBar
                    url="/admin/institutions"
                    filters={filters}
                    searchPlaceholder="Name, address, city, email…"
                    tabs={{
                        key: 'status',
                        items: [
                            { value: 'all', label: 'All' },
                            { value: 'trial', label: 'Trial' },
                            { value: 'active', label: 'Active' },
                            { value: 'expiring', label: 'Expiring' },
                            { value: 'grace', label: 'Grace' },
                            { value: 'locked', label: 'Locked' },
                            { value: 'suspended', label: 'Suspended' },
                        ],
                    }}
                >
                    <NativeSelect
                        aria-label="Filter by plan"
                        value={filters.plan ?? ''}
                        onChange={(e) => router.get('/admin/institutions', { ...filters, plan: e.target.value || undefined }, { preserveState: true, replace: true, only: ['items', 'filters'] })}
                        className="sm:w-40"
                    >
                        <option value="">All plans</option>
                        {plans.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </NativeSelect>
                </FilterBar>
                <DataTable
                    rows={items.data}
                    rowKey={(r) => r.id}
                    emptyTitle="No institutions found"
                    emptyDescription="Approved applications become institutions."
                    columns={[
                        {
                            key: 'name',
                            header: 'Institution',
                            cell: (r) => (
                                <Link href={`/admin/institutions/${r.id}`} className="font-medium hover:text-primary">
                                    {r.name}
                                    <span className="block text-small font-normal text-muted-foreground">/app/{r.slug}</span>
                                </Link>
                            ),
                        },
                        { key: 'type', header: 'Type', cell: (r) => <span>{r.type}<span className="block text-small text-muted-foreground">{r.city ?? ''}</span></span> },
                        { key: 'plan', header: 'Plan', cell: (r) => r.plan ?? '—' },
                        { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
                        { key: 'ends', header: 'Access until', cell: (r) => formatDate(r.ends_at) },
                    ]}
                    actions={(r) => (
                        <Link href={`/admin/institutions/${r.id}`} className="inline-flex items-center gap-1 text-small font-medium text-primary">
                            Manage <ChevronRight className="size-4" />
                        </Link>
                    )}
                />
                <Pagination page={items} />
            </div>
        </>
    );
}
