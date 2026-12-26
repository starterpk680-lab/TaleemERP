import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ClipboardCheck, Lock, NotebookText, Paperclip, Pencil, Plus, Trash2 } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useAskReason, useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { FilePicker } from '@/components/form/file-picker';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { addDays } from '@/lib/dates';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/pagination';

type Hw = { id: number; title: string; description: string | null; class_id: number; section_id: number | null; subject_id: number | null; class: string | null; section: string | null; subject: string | null; assigned_on: string; due_on: string; author: string | null; done: number; waiting: number; submission_type: string; allow_resubmit: boolean; attachments: { name: string; url: string }[]; can_manage: boolean; locked?: boolean };
type Cls = { id: number; name: string; sections: { id: number; name: string }[] };
type Opt = { value: string; label: string };
type Props = { homework: Paginated<Hw>; classes: Cls[]; subjects: { id: number; name: string }[]; submissionTypes: Opt[]; filters: { class: number | null; from: string }; today: string; can: { create: boolean; delete: boolean; override?: boolean }; hasSession: boolean; lockMode?: string };

function HwForm({ hw, url, classes, subjects, submissionTypes, today, onClose }: { hw: Hw | null; url: string; classes: Cls[]; subjects: Props['subjects']; submissionTypes: Opt[]; today: string; onClose: () => void }) {
    const form = useForm<{ class_id: number | ''; section_id: number | ''; subject_id: number | ''; title: string; description: string; assigned_on: string; due_on: string; files: File[]; submission_type: string; allow_resubmit: boolean; reason: string }>({
        class_id: hw?.class_id ?? classes[0]?.id ?? '', section_id: hw?.section_id ?? '', subject_id: hw?.subject_id ?? '', title: hw?.title ?? '', description: hw?.description ?? '',
        assigned_on: hw?.assigned_on ?? today, due_on: hw?.due_on ?? addDays(today, 1), files: [],
        submission_type: hw?.submission_type ?? 'none', allow_resubmit: hw?.allow_resubmit ?? true, reason: '',
    });
    const cls = classes.find((c) => c.id === form.data.class_id);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (hw) { form.transform(({ files: _f, ...d }) => d); form.put(`${url}/${hw.id}`, { preserveScroll: true, onSuccess: onClose }); }
        else form.post(url, { preserveScroll: true, forceFormData: true, onSuccess: onClose });
    };
    const err = form.errors as Record<string, string>;
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-xl">
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{hw ? 'Edit homework' : 'Set homework'}</DialogTitle><DialogDescription>Students and parents with a portal login are notified in the app.</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <FormField label="Class" htmlFor="hw_c" error={err.class_id} required><NativeSelect id="hw_c" value={form.data.class_id} onChange={(e) => form.setData((d) => ({ ...d, class_id: Number(e.target.value), section_id: '' }))}>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                        <FormField label="Section" htmlFor="hw_s" error={err.section_id}><NativeSelect id="hw_s" value={form.data.section_id} onChange={(e) => form.setData('section_id', e.target.value ? Number(e.target.value) : '')}><option value="">All sections</option>{cls?.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                        <FormField label="Subject" htmlFor="hw_sub" error={err.subject_id}><NativeSelect id="hw_sub" value={form.data.subject_id} onChange={(e) => form.setData('subject_id', e.target.value ? Number(e.target.value) : '')}><option value="">—</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                    </div>
                    <FormField label="Title" htmlFor="hw_t" error={err.title} required><Input id="hw_t" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} placeholder="e.g. Exercise 4.2, questions 1–10" /></FormField>
                    <FormField label="Details" htmlFor="hw_d" error={err.description}><Textarea id="hw_d" dir="auto" className="min-h-24" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></FormField>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Given on" htmlFor="hw_a" error={err.assigned_on}><Input id="hw_a" type="date" value={form.data.assigned_on} onChange={(e) => form.setData('assigned_on', e.target.value)} /></FormField>
                        <FormField label="Due on" htmlFor="hw_due" error={err.due_on}><Input id="hw_due" type="date" min={form.data.assigned_on} value={form.data.due_on} onChange={(e) => form.setData('due_on', e.target.value)} /></FormField>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 sm:items-start">
                        <FormField label="Hand-in from parents" htmlFor="hw_st" error={err.submission_type} hint="Parents can send the work from the app or website."><NativeSelect id="hw_st" value={form.data.submission_type} onChange={(e) => form.setData('submission_type', e.target.value)}>{submissionTypes.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</NativeSelect></FormField>
                        {form.data.submission_type !== 'none' && <label className="flex items-center gap-2 text-small sm:pt-9"><Checkbox checked={form.data.allow_resubmit} onCheckedChange={(v) => form.setData('allow_resubmit', v === true)} /> Allow sending again before you check</label>}
                    </div>
                    {hw?.locked && <FormField label="Reason for changing locked homework" htmlFor="hw_r" error={err.reason ?? err.locked} required hint="This homework is locked (Settings → Record locking). The reason is kept in the audit log."><Input id="hw_r" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></FormField>}
                    {!hw && <FormField label="Attachments" htmlFor="hw_f" error={err.files ?? err['files.0']} hint="Up to 3 PDFs or photos, 5 MB each"><FilePicker id="hw_f" multiple max={3} accept=".pdf,.jpg,.jpeg,.png" files={form.data.files} onFilesChange={(fs) => form.setData('files', fs)} /></FormField>}
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>{hw ? 'Save' : 'Set homework'}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function HomeworkIndex({ homework, classes, subjects, submissionTypes, filters, today, can, hasSession }: Props) {
    const askReason = useAskReason();
    const manage = (h: Hw) => h.can_manage && (!h.locked || !!can.override);
    useBreadcrumbs([{ title: 'Homework' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'homework');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Hw | 'new' | null>(null);
    const groups = useMemo(() => {
        const m = new Map<string, Hw[]>();
        homework.data.forEach((h) => m.set(h.due_on, [...(m.get(h.due_on) ?? []), h]));
        return [...m.entries()];
    }, [homework.data]);

    return (
        <>
            <Head title="Homework" />
            <div className="space-y-6">
                <PageHeader title="Homework" description="Daily diary for each class. Tick who did it from the homework’s check list."
                    actions={<>
                        <NativeSelect aria-label="Class" className="w-40" value={filters.class ?? ''} onChange={(e) => router.get(url, { class: e.target.value || undefined, from: filters.from }, { preserveState: true })}><option value="">All my classes</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect>
                        <Input type="date" aria-label="Due from" className="w-40" value={filters.from} onChange={(e) => router.get(url, { class: filters.class ?? undefined, from: e.target.value }, { preserveState: true })} />
                        {can.create && hasSession && classes.length > 0 && <Button onClick={() => setEditing('new')}><Plus /> Set homework</Button>}
                    </>} />
                {can.create && classes.length === 0 && <p className="text-small text-muted-foreground">You are not assigned to any class. Ask the admin to set you as class teacher or subject teacher (Academics → Class subjects).</p>}
                {homework.data.length === 0 ? <EmptyState icon={NotebookText} title="No homework due" description={`Nothing due from ${formatDate(filters.from)}.`} /> : groups.map(([due, items]) => (
                    <section key={due}>
                        <h2 className={cn('mb-2 text-small font-semibold', due < today ? 'text-muted-foreground' : due === today ? 'text-primary' : '')}>Due {due === today ? 'today' : formatDate(due)}{due === addDays(today, 1) ? ' (tomorrow)' : ''}</h2>
                        <div className="space-y-2">
                            {items.map((h) => (
                                <div key={h.id} className="rounded-lg border bg-card p-3">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="font-medium">{h.title}</p>
                                            <p className="text-xs text-muted-foreground">{h.class}{h.section ? ` – ${h.section}` : ''}{h.subject ? ` · ${h.subject}` : ''} · given {formatDate(h.assigned_on)}{h.author ? ` · ${h.author}` : ''}</p>
                                        </div>
                                        <span className="flex items-center gap-1">
                                            <Button size="sm" variant="outline" asChild><Link href={`${url}/${h.id}/check`}><ClipboardCheck /> Check{h.done ? ` (${h.done})` : ''}</Link></Button>
                                            {h.waiting > 0 && <Link href={`${url}/${h.id}/check`} className="rounded-full bg-primary px-2 py-0.5 text-xs font-medium text-primary-foreground">{h.waiting} to check</Link>}
                                            {h.locked && <span title="Locked (Settings → Record locking)" className="px-1 text-muted-foreground"><Lock className="size-4" aria-label="Locked" /></span>}
                                            {manage(h) && <Button size="icon" variant="ghost" aria-label="Edit" onClick={() => setEditing(h)}><Pencil /></Button>}
                                            {manage(h) && <Button size="icon" variant="ghost" aria-label="Delete" onClick={async () => {
                                                if (h.locked) { const reason = await askReason({ title: `Delete locked homework “${h.title}”?`, tone: 'danger', confirmText: 'Delete', askReason: 'Why is it being deleted?' }); if (reason) router.delete(`${url}/${h.id}`, { data: { reason }, preserveScroll: true }); }
                                                else if (await confirm({ title: `Delete “${h.title}”?`, tone: 'danger', confirmText: 'Delete' })) router.delete(`${url}/${h.id}`, { preserveScroll: true });
                                            }}><Trash2 /></Button>}
                                        </span>
                                    </div>
                                    {h.description && <p dir="auto" className="mt-2 text-small whitespace-pre-line">{h.description}</p>}
                                    {h.attachments.length > 0 && <div className="mt-2 flex flex-wrap gap-3">{h.attachments.map((f) => <a key={f.url} href={f.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-small text-primary hover:underline"><Paperclip className="size-3.5" />{f.name}</a>)}</div>}
                                </div>
                            ))}
                        </div>
                    </section>
                ))}
                <Pagination page={homework} />
            </div>
            {editing && <HwForm hw={editing === 'new' ? null : editing} url={url} classes={classes} subjects={subjects} submissionTypes={submissionTypes} today={today} onClose={() => setEditing(null)} />}
        </>
    );
}
