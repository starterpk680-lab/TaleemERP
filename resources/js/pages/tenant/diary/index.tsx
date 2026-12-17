import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Clock, FilePen, Lock, NotebookPen, Paperclip, Pencil, Plus, Trash2 } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useAskReason, useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { FilePicker } from '@/components/form/file-picker';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/pagination';

type Entry = {
    id: number; class_id: number; section_id: number | null; subject_id: number | null; class: string | null; section: string | null; subject: string | null;
    date: string; title: string | null; body: string; status: 'draft' | 'scheduled' | 'published'; publish_at: string | null; author: string | null;
    attachments: { name: string; url: string }[]; can_manage: boolean; locked?: boolean;
};
type Cls = { id: number; name: string; sections: { id: number; name: string }[] };
type Props = { entries: Paginated<Entry>; classes: Cls[]; subjects: { id: number; name: string }[]; filters: { class: number | null; date: string | null }; today: string; can: { create: boolean; delete: boolean; override?: boolean }; hasSession: boolean; lockMode?: string };

/** "2026-12-10T15:00:00Z" → "2026-12-10T20:00" in Pakistan time, for <input type="datetime-local">. */
function toLocalInput(iso: string | null): string {
    if (!iso) return '';
    const d = new Date(new Date(iso).getTime() + 5 * 3600 * 1000);
    return d.toISOString().slice(0, 16);
}

function EntryForm({ entry, url, classes, subjects, today, onClose }: { entry: Entry | null; url: string; classes: Cls[]; subjects: Props['subjects']; today: string; onClose: () => void }) {
    const form = useForm<{ class_id: number | ''; section_id: number | ''; subject_id: number | ''; entry_date: string; title: string; body: string; status: Entry['status']; publish_at: string; files: File[]; reason: string }>({
        class_id: entry?.class_id ?? classes[0]?.id ?? '', section_id: entry?.section_id ?? '', subject_id: entry?.subject_id ?? '', entry_date: entry?.date ?? today,
        title: entry?.title ?? '', body: entry?.body ?? '', status: entry?.status ?? 'published', publish_at: toLocalInput(entry?.publish_at ?? null), files: [], reason: '',
    });
    const cls = classes.find((c) => c.id === form.data.class_id);
    const submit = (status: Entry['status']) => (e?: FormEvent) => {
        e?.preventDefault();
        form.transform(({ files, ...d }) => ({ ...d, status, ...(entry ? {} : { files }) }));
        const opts = { preserveScroll: true, onSuccess: onClose };
        if (entry) form.put(`${url}/${entry.id}`, opts);
        else form.post(url, { ...opts, forceFormData: true });
    };
    const err = form.errors as Record<string, string>;
    const alreadyPublished = entry?.status === 'published';

    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-xl">
                <form onSubmit={submit('published')} noValidate className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{entry ? 'Edit diary entry' : 'Write today’s diary'}</DialogTitle>
                        <DialogDescription>Parents and students of the class see it on the portal and in the app, and get a notification when it is published.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <FormField label="Class" htmlFor="d_c" error={err.class_id} required><NativeSelect id="d_c" value={form.data.class_id} onChange={(e) => form.setData((d) => ({ ...d, class_id: Number(e.target.value), section_id: '' }))}>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                        <FormField label="Section" htmlFor="d_s" error={err.section_id}><NativeSelect id="d_s" value={form.data.section_id} onChange={(e) => form.setData('section_id', e.target.value ? Number(e.target.value) : '')}><option value="">All sections</option>{cls?.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                        <FormField label="Subject" htmlFor="d_sub" error={err.subject_id}><NativeSelect id="d_sub" value={form.data.subject_id} onChange={(e) => form.setData('subject_id', e.target.value ? Number(e.target.value) : '')}><option value="">General</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-[10rem_1fr]">
                        <FormField label="Date" htmlFor="d_date" error={err.entry_date} required><Input id="d_date" type="date" value={form.data.entry_date} onChange={(e) => form.setData('entry_date', e.target.value)} /></FormField>
                        <FormField label="Heading" htmlFor="d_t" error={err.title} hint="Optional"><Input id="d_t" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} placeholder="e.g. Chapter 3 — Fractions" /></FormField>
                    </div>
                    <FormField label="What was done / work for today" htmlFor="d_b" error={err.body} required>
                        <Textarea id="d_b" dir="auto" className="min-h-32" value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} placeholder="Classwork done, pages read, things to revise at home…" />
                    </FormField>
                    {entry?.locked && <FormField label="Reason for changing a locked diary entry" htmlFor="d_r" error={err.reason ?? err.locked} required hint="Parents have already seen it (Settings → Record locking). The reason is kept in the audit log."><Input id="d_r" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></FormField>}
                    {!entry && <FormField label="Attachments" htmlFor="d_f" error={err.files ?? err['files.0']} hint="Up to 3 PDFs or photos, 5 MB each"><FilePicker id="d_f" multiple max={3} accept=".pdf,.jpg,.jpeg,.png" files={form.data.files} onFilesChange={(fs) => form.setData('files', fs)} /></FormField>}
                    {!alreadyPublished && (
                        <FormField label="Schedule for later (optional)" htmlFor="d_at" error={err.publish_at} hint="Pakistan time. Leave empty and choose Publish now, or Save draft.">
                            <Input id="d_at" type="datetime-local" value={form.data.publish_at} onChange={(e) => form.setData('publish_at', e.target.value)} />
                        </FormField>
                    )}
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
                        {!alreadyPublished && <Button type="button" variant="outline" loading={form.processing} onClick={() => submit('draft')()}><FilePen /> Save draft</Button>}
                        {!alreadyPublished && form.data.publish_at && <Button type="button" variant="soft" loading={form.processing} onClick={() => submit('scheduled')()}><Clock /> Schedule</Button>}
                        <Button type="submit" loading={form.processing}>{alreadyPublished ? 'Save' : 'Publish now'}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

const statusChip: Record<Entry['status'], [string, string]> = {
    published: ['Published', 'bg-success/10 text-success'],
    scheduled: ['Scheduled', 'bg-info/10 text-info'],
    draft: ['Draft', 'bg-muted text-muted-foreground'],
};

export default function DiaryIndex({ entries, classes, subjects, filters, today, can, hasSession }: Props) {
    useBreadcrumbs([{ title: 'Diary' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'diary');
    const confirm = useConfirm();
    const askReason = useAskReason();
    const [editing, setEditing] = useState<Entry | 'new' | null>(null);
    const groups = useMemo(() => {
        const m = new Map<string, Entry[]>();
        entries.data.forEach((e) => m.set(e.date, [...(m.get(e.date) ?? []), e]));
        return [...m.entries()];
    }, [entries.data]);

    return (
        <>
            <Head title="Diary" />
            <div className="space-y-6">
                <PageHeader
                    title="Diary"
                    description="Daily classwork for each class. Parents see it on the portal and in the TaleemERP app."
                    actions={<>
                        <NativeSelect aria-label="Class" className="w-40" value={filters.class ?? ''} onChange={(e) => router.get(url, { class: e.target.value || undefined, date: filters.date ?? undefined }, { preserveState: true })}><option value="">All my classes</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect>
                        <Input type="date" aria-label="Date" className="w-40" value={filters.date ?? ''} onChange={(e) => router.get(url, { class: filters.class ?? undefined, date: e.target.value || undefined }, { preserveState: true })} />
                        {can.create && hasSession && classes.length > 0 && <Button onClick={() => setEditing('new')}><Plus /> Write diary</Button>}
                    </>}
                />
                {can.create && classes.length === 0 && <p className="text-small text-muted-foreground">You are not assigned to any class. Ask the admin to set you as class teacher or subject teacher (Academics → Class subjects).</p>}
                {entries.data.length === 0 ? (
                    <EmptyState icon={NotebookPen} title="No diary entries" description="Write what was done in class today; parents are notified." />
                ) : groups.map(([date, items]) => (
                    <section key={date}>
                        <h2 className={cn('mb-2 text-small font-semibold', date === today ? 'text-primary' : 'text-muted-foreground')}>{date === today ? 'Today' : formatDate(date)}</h2>
                        <div className="space-y-2">
                            {items.map((d) => (
                                <div key={d.id} className="rounded-lg border bg-card p-3">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="font-medium">{d.title || d.subject || 'Diary'} <span className={cn('ml-1 rounded-full px-2 py-0.5 align-middle text-[11px] font-medium', statusChip[d.status][1])}>{statusChip[d.status][0]}{d.status === 'scheduled' && d.publish_at ? ` · ${new Date(d.publish_at).toLocaleString('en-PK', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Karachi' })}` : ''}</span></p>
                                            <p className="text-xs text-muted-foreground">{d.class}{d.section ? ` – ${d.section}` : ''}{d.subject ? ` · ${d.subject}` : ''}{d.author ? ` · ${d.author}` : ''}</p>
                                        </div>
                                        {d.can_manage && (
                                            <span className="flex items-center gap-1">
                                                {d.locked && <span title="Locked (Settings → Record locking)" className="px-1 text-muted-foreground"><Lock className="size-4" aria-label="Locked" /></span>}
                                                {(!d.locked || can.override) && <>
                                                    <Button size="icon" variant="ghost" aria-label="Edit" onClick={() => setEditing(d)}><Pencil /></Button>
                                                    <Button size="icon" variant="ghost" aria-label="Delete" onClick={async () => {
                                                        if (d.locked) { const reason = await askReason({ title: 'Delete this locked diary entry?', tone: 'danger', confirmText: 'Delete', askReason: 'Why is it being deleted?' }); if (reason) router.delete(`${url}/${d.id}`, { data: { reason }, preserveScroll: true }); }
                                                        else if (await confirm({ title: 'Delete this diary entry?', tone: 'danger', confirmText: 'Delete' })) router.delete(`${url}/${d.id}`, { preserveScroll: true });
                                                    }}><Trash2 /></Button>
                                                </>}
                                            </span>
                                        )}
                                    </div>
                                    <p dir="auto" className="mt-2 text-small whitespace-pre-line">{d.body}</p>
                                    {d.attachments.length > 0 && <div className="mt-2 flex flex-wrap gap-3">{d.attachments.map((f) => <a key={f.url} href={f.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-small text-primary hover:underline"><Paperclip className="size-3.5" />{f.name}</a>)}</div>}
                                </div>
                            ))}
                        </div>
                    </section>
                ))}
                <Pagination page={entries} />
            </div>
            {editing && <EntryForm entry={editing === 'new' ? null : editing} url={url} classes={classes} subjects={subjects} today={today} onClose={() => setEditing(null)} />}
        </>
    );
}
