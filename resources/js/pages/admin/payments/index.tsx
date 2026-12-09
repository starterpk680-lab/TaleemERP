import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { DataTable } from '@/components/data/data-table';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { formatDate, formatMoney, timeAgo } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import type { Paginated } from '@/types/pagination';

type Row = { uuid: string; institution: { id: number; name: string; slug: string } | null; plan: string | null; amount: number; method: string; transaction_ref: string; duration_days: number; paid_on: string; status: string; created_at: string };

export default function Payments({ items, filters, counts }: { items: Paginated<Row>; filters: { status: string }; counts: Record<'submitted' | 'approved' | 'rejected', number> }) {
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Payments' }]);
    return (
        <>
            <Head title="Payments" />
            <div className="space-y-6">
                <PageHeader title="Payments" description="Manual payments submitted by institutions. Check the receipt against your JazzCash, Easypaisa or bank statement before approving." />
                <FilterBar
                    url="/admin/payments"
                    filters={filters}
                    search={false}
                    tabs={{
                        key: 'status',
                        items: [
                            { value: 'submitted', label: 'Awaiting review', count: counts.submitted },
                            { value: 'approved', label: 'Approved', count: counts.approved },
                            { value: 'rejected', label: 'Rejected', count: counts.rejected },
                            { value: 'all', label: 'All' },
                        ],
                    }}
                />
                <DataTable
                    rows={items.data}
                    rowKey={(r) => r.uuid}
                    emptyTitle={filters.status === 'submitted' ? 'Nothing to review' : 'No payments'}
                    emptyDescription="Payments appear here when an institution submits a receipt from its Subscription page."
                    columns={[
                        {
                            key: 'inst',
                            header: 'Institution',
                            cell: (r) => (
                                <Link href={`/admin/payments/${r.uuid}`} className="font-medium hover:text-primary">
                                    {r.institution?.name ?? '—'}
                                    <span className="block text-small font-normal text-muted-foreground">submitted {timeAgo(r.created_at)}</span>
                                </Link>
                            ),
                        },
                        { key: 'amount', header: 'Amount', align: 'right', cell: (r) => <span className="font-medium tabular-nums">{formatMoney(r.amount)}</span> },
                        { key: 'method', header: 'Method / Ref', cell: (r) => <span>{r.method}<span className="block font-mono text-small text-muted-foreground">{r.transaction_ref}</span></span> },
                        { key: 'period', header: 'For', cell: (r) => `${r.plan ?? '—'} · ${r.duration_days} days` },
                        { key: 'paid', header: 'Paid on', cell: (r) => formatDate(r.paid_on) },
                        { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
                    ]}
                    actions={(r) => (
                        <Link href={`/admin/payments/${r.uuid}`} className="inline-flex items-center gap-1 text-small font-medium text-primary">
                            {r.status === 'submitted' ? 'Review' : 'View'} <ChevronRight className="size-4" />
                        </Link>
                    )}
                />
                <Pagination page={items} />
            </div>
        </>
    );
}
