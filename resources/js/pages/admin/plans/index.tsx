import { Head, router, useForm } from '@inertiajs/react';
import { Check, Layers, Pencil, Plus, Star, Trash2, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatNumber } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';

type Plan = {
    id: number; name: string; slug: string; description: string | null; features: string[]; modules: string[];
    max_students: number | null; max_staff: number | null; max_branches: number | null; storage_mb: number | null;
    duration_days: number; trial_days: number; is_public: boolean; is_featured: boolean; status: 'active' | 'inactive'; sort_order: number; institutions: number;
};
type Module = { key: string; name: string; core: boolean; description: string };

const limit = (v: number | null, unit = '') => (v === null ? 'Unlimited' : `${formatNumber(v)}${unit}`);

const blank = {
    name: '', description: '', features: [''] as string[], modules: [] as string[],
    max_students: '', max_staff: '', max_branches: '1', storage_mb: '1024',
    duration_days: '30', trial_days: '7', is_public: true, is_featured: false, status: 'active', sort_order: '0',
};

export default function Plans({ plans, modules }: { plans: Plan[]; modules: Module[] }) {
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Plans' }]);
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Plan | 'new' | null>(null);
    const form = useForm({ ...blank });
    const coreKeys = modules.filter((m) => m.core).map((m) => m.key);

    const openNew = () => {
        form.clearErrors();
        form.setData({ ...blank, modules: coreKeys });
        setEditing('new');
    };
    const openEdit = (p: Plan) => {
        form.clearErrors();
        form.setData({
            name: p.name, description: p.description ?? '', features: p.features.length ? p.features : [''], modules: p.modules,
            max_students: p.max_students?.toString() ?? '', max_staff: p.max_staff?.toString() ?? '', max_branches: p.max_branches?.toString() ?? '', storage_mb: p.storage_mb?.toString() ?? '',
            duration_days: String(p.duration_days), trial_days: String(p.trial_days), is_public: p.is_public, is_featured: p.is_featured, status: p.status, sort_order: String(p.sort_order),
        });
        setEditing(p);
    };
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => {
            const nul = (v: string) => (v.trim() === '' ? null : Number(v));
            return { ...d, max_students: nul(d.max_students), max_staff: nul(d.max_staff), max_branches: nul(d.max_branches), storage_mb: nul(d.storage_mb), features: d.features.filter((f) => f.trim()) };
        });
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        editing === 'new' ? form.post('/admin/plans', opts) : form.put(`/admin/plans/${(editing as Plan).id}`, opts);
    };
    const remove = async (p: Plan) => {
        const inUse = p.institutions > 0;
        if (
            await confirm({
                title: inUse ? `Deactivate ${p.name}?` : `Delete ${p.name}?`,
                description: inUse ? `${p.institutions} institution(s) use this plan, so it will be hidden and deactivated instead of deleted. They keep their current access.` : 'This plan is not used by any institution and will be removed.',
                confirmText: inUse ? 'Deactivate' : 'Delete',
                tone: 'danger',
            })
        )
            router.delete(`/admin/plans/${p.id}`, { preserveScroll: true });
    };
    const toggleModule = (key: string, on: boolean) => form.setData('modules', on ? [...form.data.modules, key] : form.data.modules.filter((k) => k !== key));
    const err = form.errors as Record<string, string>;

    return (
        <>
            <Head title="Plans" />
            <div className="space-y-6">
                <PageHeader
                    title="Plans"
                    description="Plans set limits and which modules an institution can use. Prices are never shown publicly — schools request a quote."
                    actions={
                        <Button onClick={openNew}>
                            <Plus /> New plan
                        </Button>
                    }
                />

                {plans.length === 0 ? (
                    <EmptyState icon={Layers} title="No plans yet" description="Create your first plan. New institutions start their trial on the first active plan." action={<Button onClick={openNew}><Plus /> New plan</Button>} />
                ) : (
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-5 md:grid-cols-2 xl:grid-cols-3">
                        {plans.map((p) => (
                            <article key={p.id} className={`surface-card flex flex-col p-5 ${p.status === 'inactive' ? 'opacity-70' : ''}`}>
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <h2 className="flex items-center gap-2 text-h4 font-heading">
                                            {p.name} {p.is_featured && <Star className="size-4 fill-accent text-accent" aria-label="Featured" />}
                                        </h2>
                                        <p className="mt-0.5 text-small text-muted-foreground">
                                            {p.institutions} institution{p.institutions === 1 ? '' : 's'} · {p.duration_days}-day billing · {p.trial_days}-day trial
                                        </p>
                                    </div>
                                    <div className="flex flex-col items-end gap-1">
                                        <StatusBadge status={p.status} />
                                        {!p.is_public && <span className="text-[11px] text-muted-foreground">Hidden</span>}
                                    </div>
                                </div>
                                {p.description && <p className="mt-3 text-small text-muted-foreground">{p.description}</p>}
                                <dl className="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-muted/60 p-3 text-small">
                                    <div><dt className="text-muted-foreground">Students</dt><dd className="font-medium">{limit(p.max_students)}</dd></div>
                                    <div><dt className="text-muted-foreground">Staff</dt><dd className="font-medium">{limit(p.max_staff)}</dd></div>
                                    <div><dt className="text-muted-foreground">Branches</dt><dd className="font-medium">{limit(p.max_branches)}</dd></div>
                                    <div><dt className="text-muted-foreground">Storage</dt><dd className="font-medium">{limit(p.storage_mb, ' MB')}</dd></div>
                                </dl>
                                {p.features.length > 0 && (
                                    <ul className="mt-4 space-y-1.5 text-small">
                                        {p.features.map((f) => (
                                            <li key={f} className="flex gap-2"><Check className="mt-0.5 size-4 shrink-0 text-success" />{f}</li>
                                        ))}
                                    </ul>
                                )}
                                <p className="mt-4 text-small text-muted-foreground">
                                    {p.modules.length} module{p.modules.length === 1 ? '' : 's'}: {modules.filter((m) => p.modules.includes(m.key)).map((m) => m.name).join(', ') || '—'}
                                </p>
                                <div className="mt-auto flex gap-2 pt-5">
                                    <Button variant="outline" size="sm" className="flex-1" onClick={() => openEdit(p)}>
                                        <Pencil /> Edit
                                    </Button>
                                    {p.status === 'active' && (
                                        <Button variant="ghost" size="sm" onClick={() => remove(p)} aria-label={`Remove ${p.name}`}>
                                            <Trash2 />
                                        </Button>
                                    )}
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </div>

            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent className="max-h-[92dvh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{editing === 'new' ? 'New plan' : `Edit ${(editing as Plan | null)?.name ?? ''}`}</DialogTitle>
                        <DialogDescription>Leave a limit empty for unlimited. Changes apply to every institution on this plan immediately.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={save} className="grid gap-5" noValidate>
                        <div className="grid gap-4 sm:grid-cols-[2fr_1fr]">
                            <FormField label="Name" htmlFor="pl_name" error={form.errors.name} required>
                                <Input id="pl_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            </FormField>
                            <FormField label="Display order" htmlFor="pl_sort" error={form.errors.sort_order}>
                                <Input id="pl_sort" type="number" min={0} value={form.data.sort_order} onChange={(e) => form.setData('sort_order', e.target.value)} />
                            </FormField>
                        </div>
                        <FormField label="Description" htmlFor="pl_desc" error={form.errors.description}>
                            <Textarea id="pl_desc" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} className="min-h-16" />
                        </FormField>

                        <fieldset className="grid gap-4 sm:grid-cols-4">
                            <legend className="mb-2 text-small font-medium">Limits</legend>
                            {([
                                ['max_students', 'Students'],
                                ['max_staff', 'Staff accounts'],
                                ['max_branches', 'Branches'],
                                ['storage_mb', 'Storage (MB)'],
                            ] as const).map(([k, l]) => (
                                <FormField key={k} label={l} htmlFor={`pl_${k}`} error={form.errors[k]}>
                                    <Input id={`pl_${k}`} type="number" min={0} placeholder="Unlimited" value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} />
                                </FormField>
                            ))}
                        </fieldset>

                        <div className="grid items-start gap-4 sm:grid-cols-2">
                            <FormField label="Billing period (days)" htmlFor="pl_dur" error={form.errors.duration_days} required>
                                <Input id="pl_dur" type="number" min={1} value={form.data.duration_days} onChange={(e) => form.setData('duration_days', e.target.value)} />
                            </FormField>
                            <FormField label="Trial length (days)" htmlFor="pl_trial" error={form.errors.trial_days} required hint="Starts only after approval.">
                                <Input id="pl_trial" type="number" min={1} max={90} value={form.data.trial_days} onChange={(e) => form.setData('trial_days', e.target.value)} />
                            </FormField>
                        </div>

                        <fieldset>
                            <legend className="mb-2 text-small font-medium">Modules included</legend>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {modules.map((m) => {
                                    const on = m.core || form.data.modules.includes(m.key);
                                    return (
                                        <label key={m.key} className={`flex cursor-pointer gap-3 rounded-lg border p-3 text-small transition-colors ${on ? 'border-primary/40 bg-primary/5' : 'border-border'} ${m.core ? 'cursor-not-allowed' : ''}`}>
                                            <Checkbox checked={on} disabled={m.core} onCheckedChange={(c) => toggleModule(m.key, c === true)} className="mt-0.5" />
                                            <span>
                                                <span className="font-medium">{m.name}</span>
                                                {m.core && <span className="ml-1.5 text-[11px] text-muted-foreground">(always on)</span>}
                                                <span className="block text-muted-foreground">{m.description}</span>
                                            </span>
                                        </label>
                                    );
                                })}
                            </div>
                        </fieldset>

                        <fieldset>
                            <legend className="mb-2 text-small font-medium">Features listed on the plan</legend>
                            <div className="space-y-2">
                                {form.data.features.map((f, idx) => (
                                    <div key={idx} className="flex gap-2">
                                        <Input
                                            aria-label={`Feature ${idx + 1}`}
                                            value={f}
                                            onChange={(e) => form.setData('features', form.data.features.map((x, j) => (j === idx ? e.target.value : x)))}
                                            placeholder="e.g. WhatsApp-ready fee reminders"
                                        />
                                        <Button type="button" variant="ghost" size="icon" aria-label="Remove feature" onClick={() => form.setData('features', form.data.features.filter((_, j) => j !== idx))}>
                                            <X />
                                        </Button>
                                    </div>
                                ))}
                                {form.data.features.length < 12 && (
                                    <Button type="button" variant="outline" size="sm" onClick={() => form.setData('features', [...form.data.features, ''])}>
                                        <Plus /> Add feature
                                    </Button>
                                )}
                                {err['features.0'] && <p className="text-small text-destructive">{err['features.0']}</p>}
                            </div>
                        </fieldset>

                        <div className="grid gap-3 sm:grid-cols-3">
                            <label className="flex items-center justify-between gap-3 rounded-lg border p-3 text-small">
                                Active <Switch checked={form.data.status === 'active'} onCheckedChange={(c) => form.setData('status', c ? 'active' : 'inactive')} />
                            </label>
                            <label className="flex items-center justify-between gap-3 rounded-lg border p-3 text-small">
                                Shown on website <Switch checked={form.data.is_public} onCheckedChange={(c) => form.setData('is_public', c)} />
                            </label>
                            <label className="flex items-center justify-between gap-3 rounded-lg border p-3 text-small">
                                Featured <Switch checked={form.data.is_featured} onCheckedChange={(c) => form.setData('is_featured', c)} />
                            </label>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button>
                            <Button type="submit" loading={form.processing}>{editing === 'new' ? 'Create plan' : 'Save changes'}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
