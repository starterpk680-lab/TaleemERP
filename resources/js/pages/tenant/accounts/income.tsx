import { Head, router, usePage } from '@inertiajs/react';
import { Landmark, Paperclip, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { EntryDialog, type Entry } from '@/components/accounts/entry-dialog';
import { DataTable } from '@/components/data/data-table';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import type { Paginated } from '@/types/pagination';

type Row = { id: number; received_on: string; amount: number; category: string | null; category_id: number; payer: string | null; method: string; reference: string | null; description: string | null; attachment: string | null; by: string | null };
type Filters = { from: string; to: string; category: number | null; search: string };
type Props = { items: Paginated<Row>; total: number; filters: Filters; categories: { id: number; name: string }[]; methods: Record<string, string>; can: { create: boolean; edit: boolean; delete: boolean } };

export default function Income({ items, total, filters, categories, methods, can }: Props) {
    useBreadcrumbs([{ title: 'Accounts' }, { title: 'Other income' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'accounts/income');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Entry | 'new' | null>(null);
    const go = (next: Partial<Filters>) => router.get(url, { ...filters, ...next, page: undefined }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <>
            <Head title="Other income" />
            <div className="space-y-6">
                <PageHeader title="Other income" description={`Money received other than student fees. ${formatMoney(total)} in this period.`} actions={can.create && <Button onClick={() => setEditing('new')}><Plus /> Add income</Button>} />
                <FilterBar url={url} filters={filters} searchPlaceholder="Received from, details…">
                    <Input type="date" aria-label="From" value={filters.from} onChange={(e) => go({ from: e.target.value })} className="sm:w-40" />
                    <Input type="date" aria-label="To" value={filters.to} onChange={(e) => go({ to: e.target.value })} className="sm:w-40" />
                    <NativeSelect aria-label="Category" value={filters.category ?? ''} onChange={(e) => go({ category: e.target.value ? Number(e.target.value) : null })} className="sm:w-44"><option value="">All categories</option>{categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect>
                </FilterBar>
                {items.data.length === 0 && !filters.search && !filters.category ? <EmptyState icon={Landmark} title="No other income in this period" description="Donations, canteen rent, sale of books or uniforms…" action={can.create && <Button onClick={() => setEditing('new')}><Plus /> Add income</Button>} /> : (
                    <DataTable rows={items.data} rowKey={(r) => r.id} emptyTitle="No entries match" columns={[
                        { key: 'date', header: 'Date', mobile: true, cell: (r) => formatDate(r.received_on) },
                        { key: 'cat', header: 'Category', mobile: true, cell: (r) => <span><span className="block font-medium">{r.category}</span><span className="text-small text-muted-foreground">{[r.payer, r.description].filter(Boolean).join(' · ')}</span></span> },
                        { key: 'method', header: 'Method', cell: (r) => methods[r.method] ?? r.method },
                        { key: 'amount', header: 'Amount', className: 'text-right', mobile: true, cell: (r) => <b className="tabular-nums">{formatMoney(r.amount)}</b> },
                    ]} actions={(r) => (
                        <div className="flex justify-end gap-1">
                            {r.attachment && <Button size="icon-sm" variant="ghost" asChild><a href={r.attachment} target="_blank" rel="noopener" aria-label="Attachment"><Paperclip /></a></Button>}
                            {can.edit && <Button size="icon-sm" variant="ghost" aria-label="Edit" onClick={() => setEditing({ id: r.id, date: r.received_on, amount: r.amount, category_id: r.category_id, party: r.payer, method: r.method, reference: r.reference, description: r.description })}><Pencil /></Button>}
                            {can.delete && <Button size="icon-sm" variant="ghost" aria-label="Delete" onClick={async () => { if (await confirm({ title: 'Delete this entry?', description: `${r.category} · ${formatMoney(r.amount)}`, confirmText: 'Delete', tone: 'danger' })) router.delete(`${url}/${r.id}`, { preserveScroll: true }); }}><Trash2 /></Button>}
                        </div>
                    )} />
                )}
                <Pagination page={items} />
            </div>
            {editing && <EntryDialog kind="income" entry={editing === 'new' ? null : editing} url={url} categoryUrl={tenantUrl(slug, 'accounts/income-categories')} categories={categories} methods={methods} onClose={() => setEditing(null)} />}
        </>
    );
}
