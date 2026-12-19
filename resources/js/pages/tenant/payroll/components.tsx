import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type C = { id: number; name: string; type: 'earning' | 'deduction'; calc: 'fixed' | 'percent'; default_value: number; is_active: boolean; employees: number };

export default function Components({ components }: { components: C[] }) {
    useBreadcrumbs([{ title: 'Payroll', href: tenantUrl(usePage().props.tenant?.slug ?? '', 'payroll') }, { title: 'Salary components' }]);
    const base = tenantUrl(usePage().props.tenant?.slug ?? '', 'payroll/components');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<C | 'new' | null>(null);
    const form = useForm({ name: '', type: 'earning' as C['type'], calc: 'fixed' as C['calc'], default_value: '', is_active: true });
    const open = (c: C | 'new') => { form.clearErrors(); form.setData(c === 'new' ? { name: '', type: 'earning', calc: 'fixed', default_value: '', is_active: true } : { name: c.name, type: c.type, calc: c.calc, default_value: String(c.default_value || ''), is_active: c.is_active }); setEditing(c); };
    const save = (e: FormEvent) => { e.preventDefault(); const o = { preserveScroll: true, onSuccess: () => setEditing(null) }; editing === 'new' ? form.post(base, o) : form.put(`${base}/${(editing as C).id}`, o); };
    const list = (type: C['type']) => components.filter((c) => c.type === type);

    return (
        <>
            <Head title="Salary components" />
            <div className="mx-auto max-w-3xl space-y-6">
                <PageHeader title="Salary components" description="Allowances and deductions you can give each staff member on their Salary tab — a fixed amount, or a percentage of basic salary." actions={<Button onClick={() => open('new')}><Plus /> Add component</Button>} />
                {(['earning', 'deduction'] as const).map((t) => (
                    <SectionCard key={t} title={t === 'earning' ? 'Allowances' : 'Deductions'}>
                        {list(t).length === 0 ? <p className="text-small text-muted-foreground">None.</p> : (
                            <ul className="divide-y">{list(t).map((c) => (
                                <li key={c.id} className="flex items-center justify-between gap-3 py-2.5">
                                    <span><span className="font-medium">{c.name}</span> <span className="text-small text-muted-foreground">· {c.calc === 'percent' ? '% of basic' : 'fixed Rs'} · {c.employees} staff{!c.is_active ? ' · off' : ''}</span></span>
                                    <span className="flex gap-1"><Button size="icon-sm" variant="ghost" onClick={() => open(c)} aria-label={`Edit ${c.name}`}><Pencil /></Button><Button size="icon-sm" variant="ghost" aria-label={`Delete ${c.name}`} onClick={async () => { if (await confirm({ title: `Delete ${c.name}?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`${base}/${c.id}`, { preserveScroll: true }); }}><Trash2 /></Button></span>
                                </li>
                            ))}</ul>
                        )}
                    </SectionCard>
                ))}
            </div>
            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>{editing === 'new' ? 'Add component' : 'Edit component'}</DialogTitle></DialogHeader>
                    <form onSubmit={save} className="grid gap-3" noValidate>
                        <FormField label="Name" htmlFor="c_name" error={form.errors.name} required><Input id="c_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="e.g. Fuel allowance" /></FormField>
                        <div className="grid grid-cols-2 gap-3">
                            <FormField label="Kind" htmlFor="c_type"><NativeSelect id="c_type" value={form.data.type} onChange={(e) => form.setData('type', e.target.value as C['type'])}><option value="earning">Allowance</option><option value="deduction">Deduction</option></NativeSelect></FormField>
                            <FormField label="Amount is" htmlFor="c_calc" error={form.errors.calc}><NativeSelect id="c_calc" value={form.data.calc} onChange={(e) => form.setData('calc', e.target.value as C['calc'])}><option value="fixed">Fixed Rs</option><option value="percent">% of basic</option></NativeSelect></FormField>
                        </div>
                        <label className="flex items-center justify-between gap-3 rounded-lg border p-3 text-small"><span>In use</span><Switch checked={form.data.is_active} onCheckedChange={(c) => form.setData('is_active', c)} /></label>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
