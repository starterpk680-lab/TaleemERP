import { Head, router, useForm, usePage } from '@inertiajs/react';
import { BookOpen, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DataTable } from '@/components/data/data-table';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Subject = { id: number; name: string; code: string; type: string; is_optional: boolean; classes: number };
const COMMON: [string, string][] = [['English', 'ENG'], ['Urdu', 'URD'], ['Mathematics', 'MATH'], ['General Science', 'SCI'], ['Islamiyat', 'ISL'], ['Social Studies', 'SST'], ['Pakistan Studies', 'PST'], ['Computer Science', 'CS'], ['Physics', 'PHY'], ['Chemistry', 'CHEM'], ['Biology', 'BIO'], ['Nazra Quran', 'QUR']];

export default function Subjects({ subjects, types, can }: { subjects: Subject[]; types: Record<string, string>; can: { create: boolean; edit: boolean; delete: boolean } }) {
    useBreadcrumbs([{ title: 'Academics' }, { title: 'Subjects' }]);
    const { tenant } = usePage().props;
    const base = tenantUrl(tenant?.slug ?? '', 'academics/subjects');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Subject | 'new' | null>(null);
    const form = useForm({ name: '', code: '', type: 'theory', is_optional: false });
    const existing = new Set(subjects.map((s) => s.code));

    const open = (s: Subject | 'new', preset?: [string, string]) => {
        form.clearErrors();
        form.setData(s === 'new' ? { name: preset?.[0] ?? '', code: preset?.[1] ?? '', type: 'theory', is_optional: false } : { name: s.name, code: s.code, type: s.type, is_optional: s.is_optional });
        setEditing(s);
    };
    const save = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        editing === 'new' ? form.post(base, opts) : form.put(`${base}/${(editing as Subject).id}`, opts);
    };
    const quickAdd = (name: string, code: string) => router.post(base, { name, code, type: 'theory', is_optional: false }, { preserveScroll: true });
    const remove = async (s: Subject) => {
        if (await confirm({ title: `Delete ${s.name}?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`${base}/${s.id}`, { preserveScroll: true });
    };
    const suggestions = COMMON.filter(([, c]) => !existing.has(c));

    return (
        <>
            <Head title="Subjects" />
            <div className="space-y-6">
                <PageHeader title="Subjects" description="All subjects taught in your institution. Assign them to classes on the Class subjects page." actions={can.create && <Button onClick={() => open('new')}><Plus /> Add subject</Button>} />
                {can.create && suggestions.length > 0 && (
                    <div className="surface-card p-4">
                        <p className="mb-2 text-small font-medium">Quick add common subjects</p>
                        <div className="flex flex-wrap gap-2">
                            {suggestions.map(([n, c]) => <Button key={c} size="sm" variant="outline" onClick={() => quickAdd(n, c)}><Plus /> {n}</Button>)}
                        </div>
                    </div>
                )}
                {subjects.length === 0 ? (
                    <EmptyState icon={BookOpen} title="No subjects yet" description="Use quick add above, or add your own." />
                ) : (
                    <DataTable
                        rows={subjects}
                        rowKey={(r) => r.id}
                        columns={[
                            { key: 'name', header: 'Subject', cell: (r) => <span className="font-medium">{r.name}</span>, sortValue: (r) => r.name },
                            { key: 'code', header: 'Code', cell: (r) => <code className="text-small">{r.code}</code> },
                            { key: 'type', header: 'Type', cell: (r) => `${types[r.type] ?? r.type}${r.is_optional ? ' · optional' : ''}` },
                            { key: 'classes', header: 'Classes', cell: (r) => r.classes, align: 'right' },
                        ]}
                        actions={(r) => (
                            <div className="flex justify-end gap-1">
                                {can.edit && <Button variant="ghost" size="icon-sm" onClick={() => open(r)} aria-label={`Edit ${r.name}`}><Pencil /></Button>}
                                {can.delete && <Button variant="ghost" size="icon-sm" onClick={() => remove(r)} aria-label={`Delete ${r.name}`}><Trash2 /></Button>}
                            </div>
                        )}
                    />
                )}
            </div>
            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent>
                    <DialogHeader><DialogTitle>{editing === 'new' ? 'Add subject' : 'Edit subject'}</DialogTitle></DialogHeader>
                    <form onSubmit={save} className="grid gap-4" noValidate>
                        <div className="grid gap-4 sm:grid-cols-[1.6fr_1fr]">
                            <FormField label="Name" htmlFor="sb_name" error={form.errors.name} required><Input id="sb_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                            <FormField label="Code" htmlFor="sb_code" error={form.errors.code} required><Input id="sb_code" value={form.data.code} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} /></FormField>
                        </div>
                        <FormField label="Type" htmlFor="sb_type" error={form.errors.type}><NativeSelect id="sb_type" value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>{Object.entries(types).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                        <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">Optional / elective subject <Switch checked={form.data.is_optional} onCheckedChange={(c) => form.setData('is_optional', c)} /></label>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
