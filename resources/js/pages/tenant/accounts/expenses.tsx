import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Check, Paperclip, Pencil, Plus, Trash2, Wallet, X } from 'lucide-react';
import { useState } from 'react';
import { EntryDialog, type Entry } from '@/components/accounts/entry-dialog';
import { DataTable } from '@/components/data/data-table';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import type { Paginated } from '@/types/pagination';

type Row = { id: number; spent_on: string; amount: number; category: string | null; category_id: number; payee: string | null; method: string; reference: string | null; description: string | null; status: string; reject_reason: string | null; attachment: string | null; by: string | null; approved_by: string | null };
type Filters = { from: string; to: string; category: number | null; status: string; search: string };
type Props = { items: Paginated<Row>; totals: { approved: number; pending: number }; byCategory: { name: string; total: number }[]; filters: Filters; categories: { id: number; name: string }[]; methods: Record<string, string>; approval: boolean; can: { create: boolean; edit: boolean; delete: boolean; approve: boolean } };

export default function Expenses({ items, totals, byCategory, filters, categories, methods, approval, can }: Props) {
    useBreadcrumbs([{ title: 'Accounts' }, { title: 'Expenses' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'accounts/expenses');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Entry | 'new' | null>(null);
    const [rejecting, setRejecting] = useState<Row | null>(null);
    const reject = useForm({ decision: 'reject', reason: '' });
    const go = (next: Partial<Filters>) => router.get(url, { ...filters, ...next, page: undefined }, { preserveState: true, preserveScroll: true, replace: true });
    const toEntry = (r: Row): Entry => ({ id: r.id, date: r.spent_on, amount: r.amount, category_id: r.category_id, party: r.payee, method: r.method, reference: r.reference, description: r.description });

    return (
        <>
            <Head title="Expenses" />
            <div className="space-y-6">
                <PageHeader title="Expenses" description={approval ? 'Expenses added by staff wait for approval before they count in the cashbook.' : 'Every expense is counted in the cashbook straight away.'} actions={can.create && <Button onClick={() => setEditing('new')}><Plus /> Add expense</Button>} />
                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">Spent (approved)</p><p className="text-h3 font-semibold tabular-nums">{formatMoney(totals.approved)}</p></div>
                    {approval && <div className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">Waiting for approval</p><p className="text-h3 font-semibold tabular-nums">{formatMoney(totals.pending)}</p></div>}
                    {byCategory.length > 0 && <div className="rounded-xl border bg-card p-4 text-small"><p className="mb-1 text-muted-foreground">Top categories</p>{byCategory.slice(0, 3).map((c) => <p key={c.name} className="flex justify-between"><span>{c.name}</span><span className="tabular-nums">{formatMoney(c.total)}</span></p>)}</div>}
                </div>
                <FilterBar url={url} filters={filters} searchPlaceholder="Paid to, details, bill no.…" tabs={approval ? { key: 'status', items: [{ value: 'all', label: 'All' }, { value: 'pending', label: 'Pending' }, { value: 'approved', label: 'Approved' }, { value: 'rejected', label: 'Rejected' }] } : undefined}>
                    <Input type="date" aria-label="From" value={filters.from} onChange={(e) => go({ from: e.target.value })} className="sm:w-40" />
                    <Input type="date" aria-label="To" value={filters.to} onChange={(e) => go({ to: e.target.value })} className="sm:w-40" />
                    <NativeSelect aria-label="Category" value={filters.category ?? ''} onChange={(e) => go({ category: e.target.value ? Number(e.target.value) : null })} className="sm:w-44"><option value="">All categories</option>{categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect>
                </FilterBar>
                {items.data.length === 0 && !filters.search && !filters.category ? <EmptyState icon={Wallet} title="No expenses in this period" description="Record bills, salaries paid in cash, repairs and other spending." action={can.create && <Button onClick={() => setEditing('new')}><Plus /> Add expense</Button>} /> : (
                    <DataTable rows={items.data} rowKey={(r) => r.id} emptyTitle="No expenses match" columns={[
                        { key: 'date', header: 'Date', mobile: true, cell: (r) => formatDate(r.spent_on) },
                        { key: 'cat', header: 'Category', mobile: true, cell: (r) => <span><span className="block font-medium">{r.category}</span><span className="text-small text-muted-foreground">{[r.payee, r.description].filter(Boolean).join(' · ')}</span></span> },
                        { key: 'method', header: 'Method', cell: (r) => <span>{methods[r.method] ?? r.method}{r.reference ? <span className="block text-small text-muted-foreground">{r.reference}</span> : null}</span> },
                        { key: 'amount', header: 'Amount', className: 'text-right', mobile: true, cell: (r) => <b className="tabular-nums">{formatMoney(r.amount)}</b> },
                        { key: 'status', header: 'Status', mobile: true, cell: (r) => <span title={r.reject_reason ?? r.approved_by ?? ''}><StatusBadge status={r.status} /></span> },
                    ]} actions={(r) => (
                        <div className="flex justify-end gap-1">
                            {r.attachment && <Button size="icon-sm" variant="ghost" asChild><a href={r.attachment} target="_blank" rel="noopener" aria-label="Bill"><Paperclip /></a></Button>}
                            {can.approve && r.status === 'pending' && <><Button size="sm" variant="ghost" onClick={() => router.post(`${url}/${r.id}/decide`, { decision: 'approve' }, { preserveScroll: true })}><Check /> Approve</Button><Button size="icon-sm" variant="ghost" onClick={() => setRejecting(r)} aria-label="Reject"><X /></Button></>}
                            {can.edit && r.status !== 'rejected' && <Button size="icon-sm" variant="ghost" onClick={() => setEditing(toEntry(r))} aria-label="Edit"><Pencil /></Button>}
                            {can.delete && <Button size="icon-sm" variant="ghost" aria-label="Delete" onClick={async () => { if (await confirm({ title: 'Delete this expense?', description: `${r.category} · ${formatMoney(r.amount)}`, confirmText: 'Delete', tone: 'danger' })) router.delete(`${url}/${r.id}`, { preserveScroll: true }); }}><Trash2 /></Button>}
                        </div>
                    )} />
                )}
                <Pagination page={items} />
            </div>
            {editing && <EntryDialog kind="expense" entry={editing === 'new' ? null : editing} url={url} categoryUrl={tenantUrl(slug, 'accounts/expense-categories')} categories={categories} methods={methods} onClose={() => setEditing(null)} note={approval && !can.approve ? 'It will wait for approval.' : undefined} />}
            <Dialog open={rejecting !== null} onOpenChange={(o) => !o && setRejecting(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>Reject expense?</DialogTitle></DialogHeader>
                    <form onSubmit={(e) => { e.preventDefault(); reject.post(`${url}/${rejecting?.id}/decide`, { preserveScroll: true, onSuccess: () => { reject.reset(); setRejecting(null); } }); }} className="grid gap-3" noValidate>
                        <FormField label="Reason" htmlFor="rj" error={reject.errors.reason} required><Input id="rj" value={reject.data.reason} onChange={(e) => reject.setData('reason', e.target.value)} /></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setRejecting(null)}>Cancel</Button><Button type="submit" variant="destructive" loading={reject.processing}>Reject</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
