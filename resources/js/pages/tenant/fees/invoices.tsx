import { Head, Link, router, usePage } from '@inertiajs/react';
import { FilePlus2, FileText, HandCoins, Printer } from 'lucide-react';
import { DataTable } from '@/components/data/data-table';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/pagination';

export type InvoiceRow = { id: number; invoice_no: string; title: string; period: string | null; due_date: string; total: number; paid: number; balance: number; status: string; overdue: boolean; student: { id: number; name: string; admission_no: string; father_name: string | null } | null; class: string };
type Filters = { search: string; status: string; period: string | null; class: number | null; section: number | null };
type Props = { items: Paginated<InvoiceRow>; filters: Filters; summary: { count: number; total: number; paid: number; balance: number }; classes: { id: number; name: string; sections: { id: number; name: string }[] }[]; periods: string[]; can: { generate: boolean; collect: boolean; cancel: boolean } };

export const INVOICE_STATUS: Record<string, string> = { unpaid: 'Unpaid', partial: 'Partly paid', paid: 'Paid', cancelled: 'Cancelled' };
const STATUS_TONE: Record<string, string> = { unpaid: 'unpaid', partial: 'partial', paid: 'paid', cancelled: 'cancelled' };
export const monthLabel = (p: string) => new Date(`${p}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' });

export function InvoiceStatus({ row }: { row: Pick<InvoiceRow, 'status' | 'overdue'> }) {
    return row.overdue ? <StatusBadge status="overdue" label={row.status === 'partial' ? 'Overdue (part paid)' : 'Overdue'} /> : <StatusBadge status={STATUS_TONE[row.status] ?? row.status} label={INVOICE_STATUS[row.status]} />;
}

export default function Invoices({ items, filters, summary, classes, periods, can }: Props) {
    useBreadcrumbs([{ title: 'Fees' }, { title: 'Invoices' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'fees');
    const cls = classes.find((c) => c.id === filters.class);
    const go = (next: Partial<Filters>) => router.get(`${base}/invoices`, { ...filters, ...next, page: undefined }, { preserveState: true, preserveScroll: true, replace: true });
    const voucherQuery = new URLSearchParams(Object.entries({ status: filters.status, period: filters.period, class: filters.class, section: filters.section }).filter(([, v]) => v !== null && v !== '').map(([k, v]) => [k, String(v)])).toString();

    return (
        <>
            <Head title="Fee invoices" />
            <div className="space-y-6">
                <PageHeader title="Fee invoices" description="Vouchers generated for students. Collect payments from the Collect fee screen."
                    actions={<div className="flex gap-2">{can.collect && <Button variant="outline" asChild><Link href={`${base}/collect`}><HandCoins /> Collect fee</Link></Button>}{can.generate && <Button asChild><Link href={`${base}/generate`}><FilePlus2 /> Generate</Link></Button>}</div>} />

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[['Invoices', String(summary.count)], ['Billed', formatMoney(summary.total)], ['Received', formatMoney(summary.paid)], ['Balance', formatMoney(summary.balance)]].map(([l, v], i) => (
                        <div key={l} className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">{l}</p><p className={cn('text-h3 font-semibold tabular-nums', i === 3 && summary.balance > 0 && 'text-destructive')}>{v}</p></div>
                    ))}
                </div>

                <FilterBar url={`${base}/invoices`} filters={filters} searchPlaceholder="Invoice no., student, admission no., father, parent mobile…" tabs={{ key: 'status', items: [{ value: 'open', label: 'Open' }, { value: 'overdue', label: 'Overdue' }, { value: 'paid', label: 'Paid' }, { value: 'cancelled', label: 'Cancelled' }, { value: 'all', label: 'All' }] }}>
                    <NativeSelect aria-label="Month" value={filters.period ?? ''} onChange={(e) => go({ period: e.target.value || null })} className="sm:w-36"><option value="">All months</option>{periods.map((p) => <option key={p} value={p}>{monthLabel(p)}</option>)}</NativeSelect>
                    <NativeSelect aria-label="Class" value={filters.class ?? ''} onChange={(e) => go({ class: e.target.value ? Number(e.target.value) : null, section: null })} className="sm:w-36"><option value="">All classes</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect>
                    {cls && cls.sections.length > 1 && <NativeSelect aria-label="Section" value={filters.section ?? ''} onChange={(e) => go({ section: e.target.value ? Number(e.target.value) : null })} className="sm:w-28"><option value="">All</option>{cls.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect>}
                </FilterBar>

                {(filters.period || filters.class || filters.section) && items.data.length > 0 && (
                    <div className="flex justify-end"><Button variant="outline" size="sm" asChild><a href={`${base}/vouchers?${voucherQuery}`} target="_blank" rel="noopener"><Printer /> Print vouchers ({items.total})</a></Button></div>
                )}

                {items.data.length === 0 && filters.status === 'open' && !filters.search && !filters.period && !filters.class ? (
                    <EmptyState icon={FileText} title="No open invoices" description={can.generate ? 'Generate this month’s fees to create vouchers for all students.' : 'Nothing is due right now.'} action={can.generate && <Button asChild><Link href={`${base}/generate`}><FilePlus2 /> Generate fees</Link></Button>} />
                ) : (
                    <DataTable rows={items.data} rowKey={(r) => r.id} emptyTitle="No invoices match" columns={[
                        { key: 'student', header: 'Student', mobile: true, cell: (r) => r.student ? <Link href={`${base}/invoices/${r.id}`} className="hover:underline"><span className="block font-medium">{r.student.name}</span><span className="text-small text-muted-foreground">{r.student.admission_no}{r.class ? ` · ${r.class}` : ''}</span></Link> : '—' },
                        { key: 'title', header: 'For', mobile: true, cell: (r) => <span><span className="block">{r.title}</span><span className="text-small text-muted-foreground">{r.invoice_no} · due {formatDate(r.due_date)}</span></span> },
                        { key: 'total', header: 'Amount', className: 'text-right', mobile: true, cell: (r) => <span className="tabular-nums">{formatMoney(r.total)}</span> },
                        { key: 'balance', header: 'Balance', className: 'text-right', mobile: true, cell: (r) => <b className={cn('tabular-nums', r.balance > 0 && r.overdue && 'text-destructive')}>{formatMoney(r.balance)}</b> },
                        { key: 'status', header: 'Status', mobile: true, cell: (r) => <InvoiceStatus row={r} /> },
                    ]} actions={(r) => (
                        <div className="flex justify-end gap-1">
                            {can.collect && r.balance > 0 && r.student && <Button size="sm" variant="ghost" asChild><Link href={`${base}/collect?student=${r.student.id}`}>Collect</Link></Button>}
                            <Button size="sm" variant="ghost" asChild><Link href={`${base}/invoices/${r.id}`}>Open</Link></Button>
                        </div>
                    )} />
                )}
                <Pagination page={items} />
            </div>
        </>
    );
}
