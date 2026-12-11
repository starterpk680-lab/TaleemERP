import { Head, router, useForm, usePage } from '@inertiajs/react';
import { MoreHorizontal, Pencil, Plus, School, Trash2, UserRound } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { SuggestInput } from '@/components/form/suggest-input';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Section = { id: number; name: string; capacity: number | null; room: string | null; class_teacher_id: number | null; class_teacher: string | null };
type Klass = { id: number; name: string; numeric_level: number; status: string; sections: Section[] };
type Can = { create: boolean; edit: boolean; delete: boolean; sections: boolean; deleteSection: boolean };

// Common class names in Pakistan. The school can still type any name of its own.
const year = (y: 1 | 2) => ['FSc Pre-Medical', 'FSc Pre-Engineering', 'ICS', 'I.Com', 'FA', 'General Science'].map((g) => `${g} ${y === 1 ? '1st' : '2nd'} Year`);
const PRESET_GROUPS: { label: string; level: (name: string) => number; items: string[] }[] = [
    { label: 'Early years', level: (n) => ({ Playgroup: -2, Nursery: -1, Prep: 0, KG: 0 })[n] ?? 0, items: ['Playgroup', 'Nursery', 'Prep', 'KG'] },
    { label: 'Primary', level: (n) => Number(n.replace(/\D/g, '')), items: [1, 2, 3, 4, 5].map((n) => `Class ${n}`) },
    { label: 'Middle', level: (n) => Number(n.replace(/\D/g, '')), items: [6, 7, 8].map((n) => `Class ${n}`) },
    { label: 'Matric — 9th', level: () => 9, items: ['9th Science (Biology)', '9th Science (Computer)', '9th Arts'] },
    { label: 'Matric — 10th', level: () => 10, items: ['10th Science (Biology)', '10th Science (Computer)', '10th Arts'] },
    { label: 'Intermediate — 1st year', level: () => 11, items: year(1) },
    { label: 'Intermediate — 2nd year', level: () => 12, items: year(2) },
];
const SUGGESTIONS = PRESET_GROUPS.map((g) => ({ label: g.label, items: g.items.map((n) => ({ value: n, hint: `Level ${g.level(n)}` })) }));
/** A sensible level for a class name; the school can still change it. */
const levelFor = (name: string) => {
    const preset = PRESET_GROUPS.find((g) => g.items.includes(name));
    if (preset) return preset.level(name);
    const n = name.toLowerCase();
    if (/(1st|first)\s*year|part\s*(i|1)\b|\bxi\b|11th/.test(n)) return 11;
    if (/(2nd|second)\s*year|part\s*(ii|2)\b|\bxii\b|12th/.test(n)) return 12;
    const d = n.match(/\d+/);
    if (d) return Number(d[0]);
    return n.includes('nursery') ? -1 : n.includes('play') ? -2 : 0;
};

export default function Classes({ classes, teachers, branch, can }: { classes: Klass[]; teachers: { id: number; name: string; designation: string | null }[]; branch: { id: number; name: string } | null; can: Can }) {
    useBreadcrumbs([{ title: 'Academics' }, { title: 'Classes & sections' }]);
    const { tenant } = usePage().props;
    const t = (p: string) => tenantUrl(tenant?.slug ?? '', `academics/${p}`);
    const confirm = useConfirm();
    const [classDialog, setClassDialog] = useState<Klass | 'new' | null>(null);
    const [sectionDialog, setSectionDialog] = useState<{ klass: Klass; section: Section | null } | null>(null);
    const cf = useForm({ name: '', numeric_level: 0, status: 'active', sections: 'A' });
    const sf = useForm({ name: '', capacity: '', room: '', class_teacher_id: '' });

    const openClass = (k: Klass | 'new') => {
        cf.clearErrors();
        cf.setData(k === 'new' ? { name: '', numeric_level: (classes.at(-1)?.numeric_level ?? 0) + 1, status: 'active', sections: 'A' } : { name: k.name, numeric_level: k.numeric_level, status: k.status, sections: '' });
        setClassDialog(k);
    };
    const saveClass = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setClassDialog(null) };
        if (classDialog === 'new') {
            cf.transform((d) => ({ ...d, sections: d.sections.split(/[,\s]+/).map((s) => s.trim()).filter(Boolean) }));
            cf.post(t('classes'), opts);
        } else {
            cf.transform(({ sections: _s, ...d }) => d);
            cf.put(t(`classes/${(classDialog as Klass).id}`), opts);
        }
    };
    const openSection = (klass: Klass, section: Section | null) => {
        sf.clearErrors();
        const next = String.fromCharCode(65 + klass.sections.length);
        sf.setData(section ? { name: section.name, capacity: section.capacity?.toString() ?? '', room: section.room ?? '', class_teacher_id: section.class_teacher_id?.toString() ?? '' } : { name: next, capacity: '', room: '', class_teacher_id: '' });
        setSectionDialog({ klass, section });
    };
    const saveSection = (e: FormEvent) => {
        e.preventDefault();
        sf.transform((d) => ({ ...d, capacity: d.capacity || null, class_teacher_id: d.class_teacher_id || null }));
        const opts = { preserveScroll: true, onSuccess: () => setSectionDialog(null) };
        sectionDialog!.section ? sf.put(t(`sections/${sectionDialog!.section.id}`), opts) : sf.post(t(`classes/${sectionDialog!.klass.id}/sections`), opts);
    };
    const removeClass = async (k: Klass) => {
        if (await confirm({ title: `Delete ${k.name}?`, description: `Its ${k.sections.length} section(s) will be deleted too.`, confirmText: 'Delete', tone: 'danger' })) router.delete(t(`classes/${k.id}`), { preserveScroll: true });
    };
    const removeSection = async (k: Klass, s: Section) => {
        if (await confirm({ title: `Delete section ${k.name} – ${s.name}?`, confirmText: 'Delete', tone: 'danger' })) router.delete(t(`sections/${s.id}`), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Classes & sections" />
            <div className="space-y-6">
                <PageHeader title="Classes & sections" description={`Classes of ${branch?.name ?? 'this branch'}, in promotion order. Each class has one or more sections.`} actions={can.create && <Button onClick={() => openClass('new')}><Plus /> Add class</Button>} />
                {classes.length === 0 ? (
                    <EmptyState icon={School} title="No classes yet" description="Add your classes — for example Playgroup to Class 10 — with their sections." action={can.create && <Button onClick={() => openClass('new')}><Plus /> Add class</Button>} />
                ) : (
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {classes.map((k) => (
                            <article key={k.id} className="surface-card flex flex-col p-4">
                                <div className="flex items-start gap-2">
                                    <div className="min-w-0 flex-1">
                                        <h2 className="font-heading text-h4">{k.name}</h2>
                                        <p className="text-[12px] text-muted-foreground">Level {k.numeric_level} · {k.sections.length} section{k.sections.length === 1 ? '' : 's'}</p>
                                    </div>
                                    {k.status !== 'active' && <StatusBadge status="inactive" />}
                                    {(can.edit || can.delete) && (
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild><Button variant="ghost" size="icon-sm" aria-label={`${k.name} actions`}><MoreHorizontal /></Button></DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                {can.edit && <DropdownMenuItem onSelect={() => openClass(k)}><Pencil /> Edit class</DropdownMenuItem>}
                                                {can.sections && <DropdownMenuItem onSelect={() => openSection(k, null)}><Plus /> Add section</DropdownMenuItem>}
                                                {can.delete && <><DropdownMenuSeparator /><DropdownMenuItem variant="destructive" onSelect={() => removeClass(k)}><Trash2 /> Delete class</DropdownMenuItem></>}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    )}
                                </div>
                                <ul className="mt-3 space-y-1.5">
                                    {k.sections.map((s) => (
                                        <li key={s.id} className="group flex items-center gap-3 rounded-lg border px-3 py-2 text-small">
                                            <span className="flex size-7 items-center justify-center rounded-md bg-primary/10 font-semibold text-primary">{s.name}</span>
                                            <span className="min-w-0 flex-1">
                                                <span className="flex items-center gap-1.5 truncate text-muted-foreground"><UserRound className="size-3.5" /> {s.class_teacher ?? 'No class teacher'}</span>
                                                {(s.room || s.capacity) && <span className="block text-[12px] text-muted-foreground">{[s.room && `Room ${s.room}`, s.capacity && `${s.capacity} seats`].filter(Boolean).join(' · ')}</span>}
                                            </span>
                                            {can.sections && <Button variant="ghost" size="icon-sm" onClick={() => openSection(k, s)} aria-label={`Edit section ${s.name}`}><Pencil /></Button>}
                                            {can.deleteSection && <Button variant="ghost" size="icon-sm" onClick={() => removeSection(k, s)} aria-label={`Delete section ${s.name}`}><Trash2 /></Button>}
                                        </li>
                                    ))}
                                </ul>
                                {can.sections && <Button variant="ghost" size="sm" className="mt-2 w-fit" onClick={() => openSection(k, null)}><Plus /> Section</Button>}
                            </article>
                        ))}
                    </div>
                )}
            </div>

            <Dialog open={classDialog !== null} onOpenChange={(o) => !o && setClassDialog(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{classDialog === 'new' ? 'Add class' : 'Edit class'}</DialogTitle>
                        <DialogDescription>The level number orders classes and is used when promoting students to the next class.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={saveClass} className="grid gap-4" noValidate>
                        <FormField label="Class name" htmlFor="c_name" error={cf.errors.name} required>
                            <SuggestInput id="c_name" placeholder="e.g. Class 5, 9th Science (Biology), ICS 1st Year" suggestions={SUGGESTIONS} value={cf.data.name} onValueChange={(v) => cf.setData({ ...cf.data, name: v, numeric_level: classDialog === 'new' ? levelFor(v) : cf.data.numeric_level })} />
                        </FormField>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Level" htmlFor="c_level" error={cf.errors.numeric_level} hint="Classes with the same level (e.g. ICS and FA 1st year) are side by side." required><Input id="c_level" type="number" min={-5} max={30} value={cf.data.numeric_level} onChange={(e) => cf.setData('numeric_level', Number(e.target.value))} /></FormField>
                            {classDialog !== 'new' && (
                                <FormField label="Status" htmlFor="c_status"><NativeSelect id="c_status" value={cf.data.status} onChange={(e) => cf.setData('status', e.target.value)}><option value="active">Active</option><option value="inactive">Inactive</option></NativeSelect></FormField>
                            )}
                        </div>
                        {classDialog === 'new' && (
                            <FormField label="Sections" htmlFor="c_sections" error={(cf.errors as Record<string, string>).sections ?? (cf.errors as Record<string, string>)['sections.0']} hint="Separate with commas, e.g. A, B, C. You can add more later.">
                                <Input id="c_sections" value={cf.data.sections} onChange={(e) => cf.setData('sections', e.target.value.toUpperCase())} />
                            </FormField>
                        )}
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setClassDialog(null)}>Cancel</Button><Button type="submit" loading={cf.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={sectionDialog !== null} onOpenChange={(o) => !o && setSectionDialog(null)}>
                <DialogContent>
                    <DialogHeader><DialogTitle>{sectionDialog?.section ? 'Edit section' : 'Add section'} · {sectionDialog?.klass.name}</DialogTitle></DialogHeader>
                    <form onSubmit={saveSection} className="grid gap-4" noValidate>
                        <div className="grid gap-4 sm:grid-cols-3">
                            <FormField label="Section" htmlFor="sc_name" error={sf.errors.name} required><Input id="sc_name" value={sf.data.name} onChange={(e) => sf.setData('name', e.target.value.toUpperCase())} /></FormField>
                            <FormField label="Room" htmlFor="sc_room" error={sf.errors.room}><Input id="sc_room" value={sf.data.room} onChange={(e) => sf.setData('room', e.target.value)} /></FormField>
                            <FormField label="Seats" htmlFor="sc_cap" error={sf.errors.capacity}><Input id="sc_cap" type="number" min={1} value={sf.data.capacity} onChange={(e) => sf.setData('capacity', e.target.value)} /></FormField>
                        </div>
                        <FormField label="Class teacher" htmlFor="sc_teacher" error={sf.errors.class_teacher_id} hint={teachers.length === 0 ? 'Add staff first (People → Staff) to choose a class teacher.' : undefined}>
                            <NativeSelect id="sc_teacher" value={sf.data.class_teacher_id} onChange={(e) => sf.setData('class_teacher_id', e.target.value)}>
                                <option value="">Not assigned</option>
                                {teachers.map((tch) => <option key={tch.id} value={tch.id}>{tch.name}{tch.designation ? ` (${tch.designation})` : ''}</option>)}
                            </NativeSelect>
                        </FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setSectionDialog(null)}>Cancel</Button><Button type="submit" loading={sf.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
