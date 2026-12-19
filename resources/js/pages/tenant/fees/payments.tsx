import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Printer, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/data/data-table';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import type { Paginated } from '@/types/pagination';

type Row = { id: number; receipt_no: string; receipt_group: string; paid_on: string; amount: number; discount: number; method: string; reference: string | null; status: string; reverse_reason: string | null; student: { id: number; name: string; admission_no: string } | null; by: string | null };
type Filters = { search: string; from: string; to: string; method: string | null; status: string };
type Props = { items: Paginated<Row>; filters: Filters; methods: Record<string, string>; totals: { amount: number; discount: number; count: number }; can: { reverse: boolean } };

export default function Payments({ items, filters, methods, totals, can }: Props) {
    useBreadcrumbs([{ title: 'Fees' }, { title: 'Receipts' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'fees');
    const [reversing, setReversing] = useState<Row | null>(null);
    const form = useForm({ reason: '' });
    const go = (next: Partial<Filters>) => router.get(`${base}/payments`, { ...filters, ...next, page: undefined }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <>
            <Head title="Receipts" />
            <div className="space-y-6">
                <PageHeader title="Fee receipts" description={`${totals.count} receipts · ${formatMoney(totals.amount)} received${totals.discount ? ` · ${formatMoney(totals.discount)} discount` : ''} in this period (reversed receipts not counted).`} />
                <FilterBar url={`${base}/payments`} filters={filters} searchPlaceholder="Receipt no., transaction ID, student…" tabs={{ key: 'status', items: [{ value: 'all', label: 'All' }, { value: 'valid', label: 'Valid' }, { value: 'reversed', label: 'Reversed' }] }}>
                    <Input type="date" aria-label="From" value={filters.from} onChange={(e) => go({ from: e.target.value })} className="sm:w-40" />
                    <Input type="date" aria-label="To" value={filters.to} onChange={(e) => go({ to: e.target.value })} className="sm:w-40" />
                    <NativeSelect aria-label="Method" value={filters.method ?? ''} onChange={(e) => go({ method: e.target.value || null })} className="sm:w-40"><option value="">All methods</option>{Object.entries(methods).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect>
                </FilterBar>
                <DataTable rows={items.data} rowKey={(r) => r.id} emptyTitle="No receipts in this period" columns={[
                    { key: 'receipt', header: 'Receipt', mobile: true, cell: (r) => <span><b>{r.receipt_no}</b><span className="block text-small text-muted-foreground">{formatDate(r.paid_on)}{r.by ? ` · ${r.by}` : ''}</span></span> },
                    { key: 'student', header: 'Student', mobile: true, cell: (r) => r.student ? <Link href={tenantUrl(slug, `students/${r.student.id}#fees`)} className="hover:underline">{r.student.name}<span className="block text-small text-muted-foreground">{r.student.admission_no}</span></Link> : '—' },
                    { key: 'method', header: 'Method', cell: (r) => <span>{r.method}{r.reference ? <span className="block text-small text-muted-foreground">{r.reference}</span> : null}</span> },
                    { key: 'amount', header: 'Amount', className: 'text-right', mobile: true, cell: (r) => <span className={r.status === 'reversed' ? 'tabular-nums line-through text-muted-foreground' : 'font-medium tabular-nums'}>{formatMoney(r.amount)}</span> },
                    { key: 'status', header: 'Status', mobile: true, cell: (r) => r.status === 'reversed' ? <span title={r.reverse_reason ?? ''}><StatusBadge status="reversed" /></span> : <StatusBadge status="valid" /> },
                ]} actions={(r) => (
                    <div className="flex justify-end gap-1">
                        <Button size="sm" variant="ghost" asChild><a href={`${base}/receipts/${r.receipt_group}`} target="_blank" rel="noopener" aria-label="Print"><Printer /></a></Button>
                        {can.reverse && r.status === 'valid' && <Button size="sm" variant="ghost" onClick={() => setReversing(r)}><Undo2 /> Reverse</Button>}
                    </div>
                )} />
                <Pagination page={items} />
            </div>
            <Dialog open={reversing !== null} onOpenChange={(o) => !o && setReversing(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>Reverse receipt {reversing?.receipt_group}?</DialogTitle><DialogDescription>The receipt stays on record, marked reversed, and the invoices it paid become due again. If the receipt covered several brothers and sisters, all of them are reversed.</DialogDescription></DialogHeader>
                    <form onSubmit={(e) => { e.preventDefault(); form.post(`${base}/receipts/${reversing?.receipt_group}/reverse`, { preserveScroll: true, onSuccess: () => { form.reset(); setReversing(null); } }); }} className="grid gap-3" noValidate>
                        <FormField label="Reason" htmlFor="rv_reason" error={form.errors.reason} required><Input id="rv_reason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="e.g. Wrong student selected" /></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setReversing(null)}>Cancel</Button><Button type="submit" variant="destructive" loading={form.processing}>Reverse</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
