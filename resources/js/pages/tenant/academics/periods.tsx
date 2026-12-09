import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Clock, Coffee, Pencil, Plus, Trash2, Wand2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Period = { id: number; name: string; starts_at: string; ends_at: string; is_break: boolean; entries: number };
const mins = (a: string, b: string) => { const [h1, m1] = a.split(':').map(Number); const [h2, m2] = b.split(':').map(Number); return h2 * 60 + m2 - (h1 * 60 + m1); };

export default function Periods({ periods, branch, canEdit }: { periods: Period[]; branch: { id: number; name: string } | null; canEdit: boolean }) {
    useBreadcrumbs([{ title: 'Academics' }, { title: 'Periods' }]);
    const { tenant } = usePage().props;
    const base = tenantUrl(tenant?.slug ?? '', 'academics/periods');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Period | 'new' | null>(null);
    const [genOpen, setGenOpen] = useState(false);
    const form = useForm({ name: '', starts_at: '', ends_at: '', is_break: false });
    const gen = useForm({ starts_at: '08:00', count: 8, minutes: 40, break_after: 4, break_minutes: 20 });

    const open = (p: Period | 'new') => {
        form.clearErrors();
        const last = periods.at(-1);
        form.setData(p === 'new' ? { name: `Period ${periods.filter((x) => !x.is_break).length + 1}`, starts_at: last?.ends_at ?? '08:00', ends_at: '', is_break: false } : { name: p.name, starts_at: p.starts_at, ends_at: p.ends_at, is_break: p.is_break });
        setEditing(p);
    };
    const save = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        editing === 'new' ? form.post(base, opts) : form.put(`${base}/${(editing as Period).id}`, opts);
    };
    const remove = async (p: Period) => {
        if (await confirm({ title: `Delete ${p.name}?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`${base}/${p.id}`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Periods" />
            <div className="space-y-6">
                <PageHeader
                    title="Periods"
                    description={`The school day of ${branch?.name ?? 'this branch'}: lesson periods and breaks, used by the timetable.`}
                    actions={canEdit && <>{periods.length === 0 && <Button variant="outline" onClick={() => setGenOpen(true)}><Wand2 /> Quick setup</Button>}<Button onClick={() => open('new')}><Plus /> Add period</Button></>}
                />
                {periods.length === 0 ? (
                    <EmptyState icon={Clock} title="No periods yet" description="Use Quick setup to create a whole school day in one step." action={canEdit && <Button onClick={() => setGenOpen(true)}><Wand2 /> Quick setup</Button>} />
                ) : (
                    <ol className="surface-card divide-y overflow-hidden">
                        {periods.map((p) => (
                            <li key={p.id} className={`flex items-center gap-4 px-4 py-3 ${p.is_break ? 'bg-muted/50' : ''}`}>
                                <span className={`flex size-9 items-center justify-center rounded-lg ${p.is_break ? 'bg-accent/15 text-amber-700 dark:text-accent' : 'bg-primary/10 text-primary'}`}>{p.is_break ? <Coffee className="size-4" /> : <Clock className="size-4" />}</span>
                                <span className="min-w-0 flex-1">
                                    <span className="block font-medium">{p.name}</span>
                                    <span className="text-small text-muted-foreground">{p.starts_at} – {p.ends_at} · {mins(p.starts_at, p.ends_at)} min{p.entries ? ` · ${p.entries} lessons` : ''}</span>
                                </span>
                                {canEdit && <><Button variant="ghost" size="icon-sm" onClick={() => open(p)} aria-label={`Edit ${p.name}`}><Pencil /></Button><Button variant="ghost" size="icon-sm" onClick={() => remove(p)} aria-label={`Delete ${p.name}`}><Trash2 /></Button></>}
                            </li>
                        ))}
                    </ol>
                )}
            </div>

            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent>
                    <DialogHeader><DialogTitle>{editing === 'new' ? 'Add period' : 'Edit period'}</DialogTitle></DialogHeader>
                    <form onSubmit={save} className="grid gap-4" noValidate>
                        <FormField label="Name" htmlFor="p_name" error={form.errors.name} required><Input id="p_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Starts" htmlFor="p_s" error={form.errors.starts_at} required><Input id="p_s" type="time" value={form.data.starts_at} onChange={(e) => form.setData('starts_at', e.target.value)} /></FormField>
                            <FormField label="Ends" htmlFor="p_e" error={form.errors.ends_at} required><Input id="p_e" type="time" value={form.data.ends_at} onChange={(e) => form.setData('ends_at', e.target.value)} /></FormField>
                        </div>
                        <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">This is a break (no lessons) <Switch checked={form.data.is_break} onCheckedChange={(c) => form.setData('is_break', c)} /></label>
                        {form.errors.is_break && <p className="-mt-2 text-small text-destructive">{form.errors.is_break}</p>}
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={genOpen} onOpenChange={setGenOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Quick setup</DialogTitle>
                        <DialogDescription>Creates equal periods with one break. You can adjust any period afterwards.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={(e) => { e.preventDefault(); gen.post(`${base}/generate`, { preserveScroll: true, onSuccess: () => setGenOpen(false) }); }} className="grid gap-4" noValidate>
                        <div className="grid gap-4 sm:grid-cols-3">
                            <FormField label="First period starts" htmlFor="g_s" error={gen.errors.starts_at}><Input id="g_s" type="time" value={gen.data.starts_at} onChange={(e) => gen.setData('starts_at', e.target.value)} /></FormField>
                            <FormField label="Periods" htmlFor="g_c" error={gen.errors.count}><Input id="g_c" type="number" min={1} max={12} value={gen.data.count} onChange={(e) => gen.setData('count', Number(e.target.value))} /></FormField>
                            <FormField label="Minutes each" htmlFor="g_m" error={gen.errors.minutes}><Input id="g_m" type="number" min={20} max={120} value={gen.data.minutes} onChange={(e) => gen.setData('minutes', Number(e.target.value))} /></FormField>
                            <FormField label="Break after period" htmlFor="g_ba" error={gen.errors.break_after}><Input id="g_ba" type="number" min={0} value={gen.data.break_after} onChange={(e) => gen.setData('break_after', Number(e.target.value))} /></FormField>
                            <FormField label="Break minutes" htmlFor="g_bm" error={gen.errors.break_minutes}><Input id="g_bm" type="number" min={0} value={gen.data.break_minutes} onChange={(e) => gen.setData('break_minutes', Number(e.target.value))} /></FormField>
                        </div>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setGenOpen(false)}>Cancel</Button><Button type="submit" loading={gen.processing}>Create school day</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
