import { Head, useForm, usePage } from '@inertiajs/react';
import { Building2, Pencil } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Branch = { id: number; name: string; code: string; phone: string | null; address: string | null; is_main: boolean; status: string };

export default function Branches({ campuses: branches, limit, canEdit }: { campuses: Branch[]; limit: { used: number; limit: number | null }; canEdit: boolean }) {
    useBreadcrumbs([{ title: 'Institution' }, { title: 'Branches' }]);
    const { tenant, branches: shared } = usePage().props;
    const [editing, setEditing] = useState<Branch | null>(null);
    const form = useForm({ name: '', phone: '', address: '' });
    const open = (b: Branch) => { form.clearErrors(); form.setData({ name: b.name, phone: b.phone ?? '', address: b.address ?? '' }); setEditing(b); };
    const save = (e: FormEvent) => { e.preventDefault(); form.put(tenantUrl(tenant?.slug ?? '', `branches/${editing!.id}`), { preserveScroll: true, onSuccess: () => setEditing(null) }); };

    return (
        <>
            <Head title="Branches" />
            <div className="space-y-6">
                <PageHeader title="Branches" description={`Your campuses. Use the branch switcher in the header to work in another branch. New branches are added by the TaleemERP team (plan allows ${limit.limit ?? 'unlimited'}, using ${limit.used}).`} />
                <div className="grid grid-cols-[minmax(0,1fr)] gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {branches.map((b) => (
                        <article key={b.id} className="surface-card flex flex-col p-5">
                            <div className="flex items-start gap-3">
                                <span className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary"><Building2 className="size-5" /></span>
                                <div className="min-w-0 flex-1">
                                    <h2 className="font-heading text-h4">{b.name}</h2>
                                    <p className="text-small text-muted-foreground">Code {b.code}{b.is_main ? ' · Main campus' : ''}</p>
                                </div>
                                {shared?.active_id === b.id ? <StatusBadge status="active" label="Working here" /> : <StatusBadge status={b.status} />}
                            </div>
                            <dl className="mt-4 space-y-1 text-small">
                                <div className="flex gap-2"><dt className="w-16 text-muted-foreground">Phone</dt><dd>{b.phone ?? '—'}</dd></div>
                                <div className="flex gap-2"><dt className="w-16 shrink-0 text-muted-foreground">Address</dt><dd>{b.address ?? '—'}</dd></div>
                            </dl>
                            {canEdit && <Button variant="outline" size="sm" className="mt-4 w-fit" onClick={() => open(b)}><Pencil /> Edit details</Button>}
                        </article>
                    ))}
                </div>
            </div>
            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Edit {editing?.name}</DialogTitle></DialogHeader>
                    <form onSubmit={save} className="grid gap-4" noValidate>
                        <FormField label="Name" htmlFor="b_name" error={form.errors.name} required><Input id="b_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                        <FormField label="Phone" htmlFor="b_phone" error={form.errors.phone}><Input id="b_phone" type="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></FormField>
                        <FormField label="Address" htmlFor="b_addr" error={form.errors.address}><Textarea id="b_addr" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} /></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
