import { Head, Link, usePoll } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { DataTable } from '@/components/data/data-table';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { formatDate, timeAgo } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import type { Paginated } from '@/types/pagination';

type Row = { uuid: string; institution_name: string; institution_type: string; contact_person: string; phone: string; city: string; plan: string | null; status: string; created_at: string };

export default function Applications({ items, filters, counts }: { items: Paginated<Row>; filters: { status: string; search: string }; counts: Record<string, number> }) {
    usePoll(30000, { only: ['items', 'counts'] });
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Applications' }]);

    return (
        <>
            <Head title="Applications" />
            <div className="space-y-6">
                <PageHeader title="Institution applications" description="Review new registrations. After approval, the free trial starts when the owner first signs in." />
                <FilterBar
                    url="/admin/applications"
                    filters={filters}
                    searchPlaceholder="Name, contact, city, phone or TE-reference…"
                    tabs={{
                        key: 'status',
                        items: [
                            { value: 'pending', label: 'Pending', count: counts.pending },
                            { value: 'approved', label: 'Approved' },
                            { value: 'rejected', label: 'Rejected' },
                            { value: 'all', label: 'All' },
                        ],
                    }}
                />
                <DataTable
                    rows={items.data}
                    rowKey={(r) => r.uuid}
                    emptyTitle={filters.status === 'pending' ? 'No pending applications' : 'No applications found'}
                    emptyDescription="New registrations from the website appear here."
                    columns={[
                        {
                            key: 'name',
                            header: 'Institution',
                            cell: (r) => (
                                <Link href={`/admin/applications/${r.uuid}`} className="font-medium hover:text-primary">
                                    {r.institution_name}
                                    <span className="block text-small font-normal text-muted-foreground">
                                        {r.institution_type} · {r.city}
                                    </span>
                                </Link>
                            ),
                        },
                        { key: 'contact', header: 'Contact', cell: (r) => <span>{r.contact_person}<span className="block text-small text-muted-foreground">{r.phone}</span></span> },
                        { key: 'plan', header: 'Plan', cell: (r) => r.plan ?? '—' },
                        { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
                        { key: 'date', header: 'Received', cell: (r) => <span title={formatDate(r.created_at, true)}>{timeAgo(r.created_at)}</span> },
                    ]}
                    actions={(r) => (
                        <Link href={`/admin/applications/${r.uuid}`} className="inline-flex items-center gap-1 text-small font-medium text-primary">
                            Review <ChevronRight className="size-4" />
                        </Link>
                    )}
                />
                <Pagination page={items} />
            </div>
        </>
    );
}
