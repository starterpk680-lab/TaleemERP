import { Head, useForm } from '@inertiajs/react';
import { Copy, FileQuestion, Mail, MessageCircle, Phone } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatMoney, timeAgo } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import type { Paginated } from '@/types/pagination';

type Row = {
    uuid: string; institution_name: string; institution_type: string | null; contact_person: string; email: string | null; phone: string; whatsapp: string | null; city: string | null;
    students_estimate: number | null; branches: number | null; message: string | null; status: string; internal_notes: string | null; plan: string | null;
    quoted_amount: number | null; handler: string | null; contacted_at: string | null; created_at: string;
};

export default function Quotations({ items, filters, statuses, newCount }: { items: Paginated<Row>; filters: { status: string; search: string }; statuses: Record<string, string>; newCount: number }) {
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Quotations' }]);
    const [editing, setEditing] = useState<Row | null>(null);
    const form = useForm({ status: 'new', quoted_amount: '', internal_notes: '' });

    const open = (r: Row) => {
        form.clearErrors();
        form.setData({ status: r.status === 'new' ? 'contacted' : r.status, quoted_amount: r.quoted_amount?.toString() ?? '', internal_notes: r.internal_notes ?? '' });
        setEditing(r);
    };
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, quoted_amount: d.quoted_amount === '' ? null : d.quoted_amount }));
        form.put(`/admin/quotations/${editing!.uuid}`, { preserveScroll: true, onSuccess: () => setEditing(null) });
    };

    return (
        <>
            <Head title="Quotations" />
            <div className="space-y-6">
                <PageHeader title="Quote requests" description={`Schools that asked for pricing from the website.${newCount ? ` ${newCount} new.` : ''} Quoted amounts are private and never shown publicly.`} />
                <FilterBar
                    url="/admin/quotations"
                    filters={filters}
                    searchPlaceholder="Institution, contact person, city…"
                    tabs={{ key: 'status', items: [{ value: 'open', label: 'Open' }, ...Object.entries(statuses).map(([value, label]) => ({ value, label, count: value === 'new' ? newCount : undefined })), { value: 'all', label: 'All' }] }}
                />
                {items.data.length === 0 ? (
                    <EmptyState icon={FileQuestion} title="No quote requests" description="Requests from the website's “Request a quote” form appear here." />
                ) : (
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-2">
                        {items.data.map((r) => (
                            <article key={r.uuid} className="surface-card flex flex-col p-5">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <h2 className="truncate font-heading text-h4">{r.institution_name}</h2>
                                        <p className="text-small text-muted-foreground">
                                            {[r.institution_type, r.city].filter(Boolean).join(' · ')} · {timeAgo(r.created_at)}
                                        </p>
                                    </div>
                                    <StatusBadge status={r.status} label={statuses[r.status]} />
                                </div>
                                <dl className="mt-4 grid grid-cols-2 gap-x-4 gap-y-2 text-small sm:grid-cols-3">
                                    <div><dt className="text-muted-foreground">Contact</dt><dd className="font-medium">{r.contact_person}</dd></div>
                                    <div><dt className="text-muted-foreground">Students</dt><dd className="font-medium">{r.students_estimate ?? '—'}</dd></div>
                                    <div><dt className="text-muted-foreground">Branches</dt><dd className="font-medium">{r.branches ?? '—'}</dd></div>
                                    <div><dt className="text-muted-foreground">Plan interest</dt><dd className="font-medium">{r.plan ?? '—'}</dd></div>
                                    <div><dt className="text-muted-foreground">Quoted</dt><dd className="font-medium">{r.quoted_amount !== null ? formatMoney(r.quoted_amount) : '—'}</dd></div>
                                    <div><dt className="text-muted-foreground">Handled by</dt><dd className="font-medium">{r.handler ?? '—'}</dd></div>
                                </dl>
                                {r.message && <p className="mt-3 rounded-lg bg-muted/60 p-3 text-small whitespace-pre-line">{r.message}</p>}
                                {r.internal_notes && <p className="mt-2 text-small text-muted-foreground"><span className="font-medium text-foreground">Notes:</span> {r.internal_notes}</p>}
                                <div className="mt-auto flex flex-wrap gap-2 pt-4">
                                    <Button asChild size="sm" variant="outline"><a href={`tel:${r.phone.replace(/\s/g, '')}`}><Phone /> {r.phone}</a></Button>
                                    {r.whatsapp && <Button asChild size="sm" variant="outline"><a href={`https://wa.me/${r.whatsapp}`} target="_blank" rel="noreferrer"><MessageCircle /> WhatsApp</a></Button>}
                                    {r.email && <Button asChild size="sm" variant="outline"><a href={`mailto:${r.email}`}><Mail /> Email</a></Button>}
                                    <Button size="sm" variant="ghost" aria-label="Copy phone" onClick={() => navigator.clipboard.writeText(r.phone).then(() => toast.success('Phone copied'))}><Copy /></Button>
                                    <Button size="sm" className="ml-auto" onClick={() => open(r)}>Update</Button>
                                </div>
                            </article>
                        ))}
                    </div>
                )}
                <Pagination page={items} />
            </div>

            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{editing?.institution_name}</DialogTitle>
                        <DialogDescription>Track the conversation. These fields are only visible to Super Admins.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={save} className="grid gap-4" noValidate>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Status" htmlFor="q_status" error={form.errors.status} required>
                                <NativeSelect id="q_status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                                    {Object.entries(statuses).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                                </NativeSelect>
                            </FormField>
                            <FormField label="Quoted amount (PKR)" htmlFor="q_amount" error={form.errors.quoted_amount}>
                                <Input id="q_amount" type="number" min={0} value={form.data.quoted_amount} onChange={(e) => form.setData('quoted_amount', e.target.value)} />
                            </FormField>
                        </div>
                        <FormField label="Internal notes" htmlFor="q_notes" error={form.errors.internal_notes}>
                            <Textarea id="q_notes" value={form.data.internal_notes} onChange={(e) => form.setData('internal_notes', e.target.value)} placeholder="Call summary, follow-up date, decision maker…" />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button>
                            <Button type="submit" loading={form.processing}>Save</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
