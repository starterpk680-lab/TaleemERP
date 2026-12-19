import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Save, Trash2, TrendingUp } from 'lucide-react';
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
type Sch = { id: number; name: string; discount_type: 'percent' | 'fixed'; discount_value: number; fee_head_ids: number[]; is_active: boolean; label: string; students: number };
type Props = { scholarships: Sch[]; sessions: { id: number; name: string; is_current: boolean }[]; session: { id: number; name: string } | null; heads: Head_[]; frequencies: Record<string, string>; classes: { id: number; name: string }[]; amounts: Record<string, number>; canEdit: boolean };

export default function FeeStructure({ scholarships, sessions, session, heads, frequencies, classes, amounts, canEdit }: Props) {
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
                <PageHeader title="Fee structure" description="Default fees for each class. They pre-fill new admissions — each student keeps their own fee, so changing a class fee here never changes existing students. To raise or lower existing students' fees, use Increase / decrease fees."
                    actions={canEdit && <Button variant="outline" asChild><Link href={tenantUrl(slug, 'fees/increase')}><TrendingUp /> Increase / decrease fees</Link></Button>} />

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

            <ScholarshipsCard scholarships={scholarships} heads={heads} canEdit={canEdit} base={tenantUrl(slug, 'fees/scholarships')} />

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

function ScholarshipsCard({ scholarships, heads, canEdit, base }: { scholarships: Sch[]; heads: Head_[]; canEdit: boolean; base: string }) {
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Sch | 'new' | null>(null);
    const form = useForm({ name: '', discount_type: 'percent' as 'percent' | 'fixed', discount_value: '', fee_head_ids: [] as number[], is_active: true });
    const open = (s: Sch | 'new') => { form.clearErrors(); form.setData(s === 'new' ? { name: '', discount_type: 'percent', discount_value: '', fee_head_ids: [], is_active: true } : { name: s.name, discount_type: s.discount_type, discount_value: String(s.discount_value), fee_head_ids: s.fee_head_ids, is_active: s.is_active }); setEditing(s); };
    const save = (e: FormEvent) => { e.preventDefault(); const o = { preserveScroll: true, onSuccess: () => setEditing(null) }; editing === 'new' ? form.post(base, o) : form.put(`${base}/${(editing as Sch).id}`, o); };
    return (
        <div className="mt-6">
            <SectionCard title="Scholarships" description="Named discounts such as “Hafiz-e-Quran 50%” or “Staff child Rs 1,000”. Grant them from a student’s profile → Fees." actions={canEdit && <Button size="sm" variant="outline" onClick={() => open('new')}><Plus /> Add scholarship</Button>}>
                {scholarships.length === 0 ? <p className="text-small text-muted-foreground">No scholarships yet.</p> : (
                    <ul className="divide-y">
                        {scholarships.map((s) => (
                            <li key={s.id} className="flex items-center justify-between gap-3 py-2.5">
                                <span><span className="font-medium">{s.name}</span> <span className="text-small text-muted-foreground">· {s.label} on {s.fee_head_ids.length ? heads.filter((h) => s.fee_head_ids.includes(h.id)).map((h) => h.name).join(', ') : 'tuition'} · {s.students} {s.students === 1 ? 'student' : 'students'}{!s.is_active ? ' · off' : ''}</span></span>
                                {canEdit && <span className="flex gap-1"><Button variant="ghost" size="icon-sm" onClick={() => open(s)} aria-label={`Edit ${s.name}`}><Pencil /></Button><Button variant="ghost" size="icon-sm" aria-label={`Delete ${s.name}`} onClick={async () => { if (await confirm({ title: `Delete ${s.name}?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`${base}/${s.id}`, { preserveScroll: true }); }}><Trash2 /></Button></span>}
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>{editing === 'new' ? 'Add scholarship' : 'Edit scholarship'}</DialogTitle></DialogHeader>
                    <form onSubmit={save} className="grid gap-3" noValidate>
                        <FormField label="Name" htmlFor="sc_name" error={form.errors.name} required><Input id="sc_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="e.g. Hafiz-e-Quran" /></FormField>
                        <div className="grid grid-cols-2 gap-3">
                            <FormField label="Type" htmlFor="sc_type"><NativeSelect id="sc_type" value={form.data.discount_type} onChange={(e) => form.setData('discount_type', e.target.value as 'percent' | 'fixed')}><option value="percent">Percent</option><option value="fixed">Fixed (Rs)</option></NativeSelect></FormField>
                            <FormField label={form.data.discount_type === 'percent' ? 'Percent' : 'Rs off'} htmlFor="sc_val" error={form.errors.discount_value} required><Input id="sc_val" type="number" min={0} value={form.data.discount_value} onChange={(e) => form.setData('discount_value', e.target.value)} /></FormField>
                        </div>
                        <fieldset className="grid gap-1.5 text-small"><legend className="mb-1 font-medium">Applies to</legend>{heads.filter((h) => h.is_active).map((h) => <label key={h.id} className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-[var(--primary)]" checked={form.data.fee_head_ids.includes(h.id)} onChange={(e) => form.setData('fee_head_ids', e.target.checked ? [...form.data.fee_head_ids, h.id] : form.data.fee_head_ids.filter((x) => x !== h.id))} />{h.name}</label>)}<span className="text-muted-foreground">None ticked = tuition fee only.</span></fieldset>
                        <label className="flex items-center justify-between gap-3 rounded-lg border p-3 text-small"><span>In use</span><Switch checked={form.data.is_active} onCheckedChange={(c) => form.setData('is_active', c)} /></label>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
