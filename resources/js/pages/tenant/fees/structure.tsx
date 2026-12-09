import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Save, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Head_ = { id: number; name: string; code: string; frequency: string; is_active: boolean; is_refundable: boolean };
type Props = { sessions: { id: number; name: string; is_current: boolean }[]; session: { id: number; name: string } | null; heads: Head_[]; frequencies: Record<string, string>; classes: { id: number; name: string }[]; amounts: Record<string, number>; canEdit: boolean };

export default function FeeStructure({ sessions, session, heads, frequencies, classes, amounts, canEdit }: Props) {
    useBreadcrumbs([{ title: 'Fees' }, { title: 'Fee structure' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'fees/structure');
    const confirm = useConfirm();
    const active = heads.filter((h) => h.is_active);
    const grid = useForm({ session_id: session?.id ?? 0, amounts: Object.fromEntries(classes.flatMap((c) => active.map((h) => [`${c.id}-${h.id}`, amounts[`${c.id}-${h.id}`] !== undefined ? String(amounts[`${c.id}-${h.id}`]) : '']))) as Record<string, string> });
    const [editing, setEditing] = useState<Head_ | 'new' | null>(null);
    const headForm = useForm({ name: '', code: '', frequency: 'monthly', is_active: true, is_refundable: false });

    const openHead = (h: Head_ | 'new') => { headForm.clearErrors(); headForm.setData(h === 'new' ? { name: '', code: '', frequency: 'monthly', is_active: true, is_refundable: false } : { name: h.name, code: h.code, frequency: h.frequency, is_active: h.is_active, is_refundable: h.is_refundable }); setEditing(h); };
    const saveHead = (e: FormEvent) => { e.preventDefault(); const o = { preserveScroll: true, onSuccess: () => setEditing(null) }; editing === 'new' ? headForm.post(tenantUrl(slug, 'fees/heads'), o) : headForm.put(tenantUrl(slug, `fees/heads/${(editing as Head_).id}`), o); };
    const removeHead = async (h: Head_) => { if (await confirm({ title: `Delete ${h.name}?`, confirmText: 'Delete', tone: 'danger' })) router.delete(tenantUrl(slug, `fees/heads/${h.id}`), { preserveScroll: true }); };
    const saveGrid = (e: FormEvent) => { e.preventDefault(); grid.transform((d) => ({ ...d, amounts: Object.fromEntries(Object.entries(d.amounts).map(([k, v]) => [k, v === '' ? null : v])) })); grid.put(tenantUrl(slug, 'fees/class-defaults'), { preserveScroll: true }); };

    return (
        <>
            <Head title="Fee structure" />
            <div className="space-y-6">
                <PageHeader title="Fee structure" description="Default fees for each class. They pre-fill new admissions — each student keeps their own fee, so changing a class fee here never changes existing students." />

                <SectionCard title="Fee heads" description="Types of fee you charge." actions={canEdit && <Button size="sm" variant="outline" onClick={() => openHead('new')}><Plus /> Add fee head</Button>}>
                    <ul className="divide-y">
                        {heads.map((h) => (
                            <li key={h.id} className="flex items-center justify-between gap-3 py-2.5">
                                <span><span className="font-medium">{h.name}</span> <span className="text-small text-muted-foreground">· {h.code} · {frequencies[h.frequency] ?? h.frequency}{!h.is_active ? ' · off' : ''}</span></span>
                                {canEdit && <span className="flex gap-1"><Button variant="ghost" size="icon-sm" onClick={() => openHead(h)} aria-label={`Edit ${h.name}`}><Pencil /></Button><Button variant="ghost" size="icon-sm" onClick={() => removeHead(h)} aria-label={`Delete ${h.name}`}><Trash2 /></Button></span>}
                            </li>
                        ))}
                    </ul>
                </SectionCard>

                <SectionCard title="Class fees" description={session ? `Session ${session.name}. Leave a box empty if the class does not pay that fee.` : 'Create an academic session first.'} actions={sessions.length > 1 && <NativeSelect aria-label="Session" value={session?.id ?? ''} onChange={(e) => router.get(url, { session: e.target.value })} className="w-40">{sessions.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect>}>
                    {classes.length === 0 || !session ? <p className="text-small text-muted-foreground">Add classes under Academics → Classes first.</p> : (
                        <form onSubmit={saveGrid}>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[32rem] text-small">
                                    <thead><tr className="text-left text-muted-foreground"><th className="py-2 pr-3 font-medium">Class</th>{active.map((h) => <th key={h.id} className="px-2 py-2 font-medium">{h.name}<span className="block font-normal">{frequencies[h.frequency]?.split(' (')[0]}</span></th>)}</tr></thead>
                                    <tbody className="divide-y">
                                        {classes.map((c) => (
                                            <tr key={c.id}>
                                                <th className="py-2 pr-3 text-left font-medium">{c.name}</th>
                                                {active.map((h) => { const k = `${c.id}-${h.id}`; return <td key={h.id} className="px-2 py-1.5"><Input aria-label={`${c.name} ${h.name}`} type="number" min={0} inputMode="numeric" disabled={!canEdit} value={grid.data.amounts[k] ?? ''} onChange={(e) => grid.setData('amounts', { ...grid.data.amounts, [k]: e.target.value })} className="h-9 w-28" /></td>; })}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {canEdit && <div className="mt-4 flex justify-end"><Button type="submit" loading={grid.processing} disabled={!grid.isDirty}><Save /> Save class fees</Button></div>}
                        </form>
                    )}
                </SectionCard>
            </div>

            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>{editing === 'new' ? 'Add fee head' : 'Edit fee head'}</DialogTitle><DialogDescription>For example: Transport, Computer lab, Sports.</DialogDescription></DialogHeader>
                    <form onSubmit={saveHead} className="grid gap-3" noValidate>
                        <FormField label="Name" htmlFor="fh_name" error={headForm.errors.name} required><Input id="fh_name" value={headForm.data.name} onChange={(e) => headForm.setData('name', e.target.value)} /></FormField>
                        <FormField label="Short code" htmlFor="fh_code" error={headForm.errors.code} required hint="Letters and numbers, e.g. TRANSPORT"><Input id="fh_code" value={headForm.data.code} onChange={(e) => headForm.setData('code', e.target.value.toUpperCase())} /></FormField>
                        <FormField label="How often" htmlFor="fh_freq" error={headForm.errors.frequency}><NativeSelect id="fh_freq" value={headForm.data.frequency} onChange={(e) => headForm.setData('frequency', e.target.value)}>{Object.entries(frequencies).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                        <label className="flex items-center justify-between gap-3 rounded-lg border p-3 text-small"><span>In use</span><Switch checked={headForm.data.is_active} onCheckedChange={(c) => headForm.setData('is_active', c)} /></label>
                        <label className="flex items-center justify-between gap-3 rounded-lg border p-3 text-small"><span>Refundable (e.g. security deposit)</span><Switch checked={headForm.data.is_refundable} onCheckedChange={(c) => headForm.setData('is_refundable', c)} /></label>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button><Button type="submit" loading={headForm.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
