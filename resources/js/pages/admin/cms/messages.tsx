import { Head, useForm } from '@inertiajs/react';
import { Inbox, Mail, MessageCircle, Phone } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, timeAgo } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import type { Paginated } from '@/types/pagination';

type Msg = { uuid: string; name: string; email: string | null; phone: string | null; whatsapp: string | null; institution: string | null; subject: string | null; message: string; status: string; internal_notes: string | null; handler: string | null; created_at: string };
const tone: Record<string, string> = { new: 'new', read: 'contacted', replied: 'accepted', archived: 'inactive' };

export default function Messages({ items, filters, statuses, newCount }: { items: Paginated<Msg>; filters: { status: string; search: string }; statuses: Record<string, string>; newCount: number }) {
    useBreadcrumbs([{ title: 'Website' }, { title: 'Inbox' }]);
    const [open, setOpen] = useState<Msg | null>(null);
    const form = useForm({ status: 'read', internal_notes: '' });

    const view = (m: Msg) => {
        setOpen(m);
        form.setData({ status: m.status === 'new' ? 'read' : m.status, internal_notes: m.internal_notes ?? '' });
    };
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/admin/website/messages/${open!.uuid}`, { preserveScroll: true, onSuccess: () => setOpen(null) });
    };

    return (
        <>
            <Head title="Inbox" />
            <div className="space-y-6">
                <PageHeader title="Inbox" description={`Messages from the website contact form.${newCount ? ` ${newCount} new.` : ''}`} />
                <FilterBar url="/admin/website/messages" filters={filters} searchPlaceholder="Name, institution, email, message…" tabs={{ key: 'status', items: [{ value: 'open', label: 'Open' }, ...Object.entries(statuses).map(([value, label]) => ({ value, label, count: value === 'new' ? newCount : undefined })), { value: 'all', label: 'All' }] }} />
                {items.data.length === 0 ? (
                    <EmptyState icon={Inbox} title="No messages" description="Messages sent from the Contact page appear here, and Super Admins are emailed about each one." />
                ) : (
                    <ul className="surface-card divide-y overflow-hidden">
                        {items.data.map((m) => (
                            <li key={m.uuid}>
                                <button type="button" onClick={() => view(m)} className="flex w-full items-start gap-4 px-5 py-4 text-left hover:bg-muted/50">
                                    <span className={`mt-2 size-2 shrink-0 rounded-full ${m.status === 'new' ? 'bg-primary' : 'bg-transparent'}`} />
                                    <span className="min-w-0 flex-1">
                                        <span className="flex flex-wrap items-center gap-x-2">
                                            <span className={m.status === 'new' ? 'font-semibold' : 'font-medium'}>{m.name}</span>
                                            {m.institution && <span className="text-small text-muted-foreground">· {m.institution}</span>}
                                        </span>
                                        <span className="mt-0.5 line-clamp-2 block text-small text-muted-foreground">{m.message || 'No message: please call back.'}</span>
                                    </span>
                                    <span className="flex shrink-0 flex-col items-end gap-1.5">
                                        <span className="text-[12px] text-muted-foreground">{timeAgo(m.created_at)}</span>
                                        <StatusBadge status={tone[m.status] ?? m.status} label={statuses[m.status]} />
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination page={items} />
            </div>

            <Dialog open={open !== null} onOpenChange={(o) => !o && setOpen(null)}>
                <DialogContent className="sm:max-w-xl">
                    {open && (
                        <>
                            <DialogHeader>
                                <DialogTitle>{open.name}{open.institution ? ` · ${open.institution}` : ''}</DialogTitle>
                                <DialogDescription>{formatDate(open.created_at, true)}</DialogDescription>
                            </DialogHeader>
                            <p className="max-h-64 overflow-y-auto rounded-lg bg-muted/60 p-4 whitespace-pre-line">{open.message || 'No message was written. They asked you to get in touch.'}</p>
                            <div className="flex flex-wrap gap-2">
                                {open.phone && <Button asChild size="sm" variant="outline"><a href={`tel:${open.phone.replace(/[^0-9+]/g, '')}`}><Phone /> {open.phone}</a></Button>}
                                {open.whatsapp && <Button asChild size="sm" variant="outline"><a href={`https://wa.me/${open.whatsapp}`} target="_blank" rel="noreferrer"><MessageCircle /> WhatsApp</a></Button>}
                                {open.email && <Button asChild size="sm" variant="outline"><a href={`mailto:${open.email}?subject=${encodeURIComponent('Re: your message to TaleemERP')}`}><Mail /> Reply by email</a></Button>}
                            </div>
                            <form onSubmit={save} className="grid gap-4" noValidate>
                                <FormField label="Status" htmlFor="msg_status">
                                    <NativeSelect id="msg_status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                                        {Object.entries(statuses).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                                    </NativeSelect>
                                </FormField>
                                <FormField label="Internal notes" htmlFor="msg_notes" error={form.errors.internal_notes}>
                                    <Textarea id="msg_notes" value={form.data.internal_notes} onChange={(e) => form.setData('internal_notes', e.target.value)} />
                                </FormField>
                                <DialogFooter>
                                    <Button type="button" variant="outline" onClick={() => setOpen(null)}>Close</Button>
                                    <Button type="submit" loading={form.processing}>Save</Button>
                                </DialogFooter>
                            </form>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
