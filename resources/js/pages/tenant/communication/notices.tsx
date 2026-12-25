import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Megaphone, Paperclip, Pencil, Pin, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { FilePicker } from '@/components/form/file-picker';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import { sendJson } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import type { Paginated } from '@/types/pagination';

type Notice = { id: number; title: string; body: string; audience: string; audience_label: string; class_ids: number[]; classes: string[]; is_pinned: boolean; is_urgent?: boolean; publish_on: string; expires_on: string | null; all_branches: boolean; state: 'live' | 'scheduled' | 'expired'; attachment: { name: string; url: string } | null; author: string | null; notified: number };
type Props = { notices: Paginated<Notice>; classes: { id: number; name: string }[]; audiences: Record<string, string>; today: string; smsReady: boolean; smsStart: string; multiBranch: boolean; can: { create: boolean; edit: boolean; delete: boolean } };

function NoticeForm({ notice, url, classes, audiences, today, smsReady, smsStart, multiBranch, onClose }: { notice: Notice | null; url: string; onClose: () => void } & Pick<Props, 'classes' | 'audiences' | 'today' | 'smsReady' | 'smsStart' | 'multiBranch'>) {
    const form = useForm<{ title: string; body: string; audience: string; class_ids: number[]; is_pinned: boolean; is_urgent: boolean; all_branches: boolean; publish_on: string; expires_on: string; attachment: File | null; send_sms: boolean; _method?: string }>({
        title: notice?.title ?? '', body: notice?.body ?? '', audience: notice?.audience ?? 'everyone', class_ids: notice?.class_ids ?? [], is_pinned: notice?.is_pinned ?? false, is_urgent: notice?.is_urgent ?? false,
        all_branches: notice?.all_branches ?? false, publish_on: notice?.publish_on ?? today, expires_on: notice?.expires_on ?? '', attachment: null, send_sms: false,
    });
    // Before posting: say so when the school's phone needs more than an hour for these SMS.
    const preview = `${tenantUrl(usePage().props.tenant?.slug ?? '', 'communication')}/preview`;
    const [slow, setSlow] = useState<string | null>(null);
    const { send_sms: withSms, title, audience } = form.data;
    const classIds = form.data.class_ids.join(',');
    const texts = withSms && !!title.trim() && ['everyone', 'parents', 'classes'].includes(audience);
    useEffect(() => {
        setSlow(null);
        if (!texts) return;
        let live = true;
        const t = window.setTimeout(() => {
            sendJson<{ slow: string | null }>(preview, 'POST', { audience: { type: 'parents', class_ids: audience === 'classes' ? classIds.split(',').filter(Boolean).map(Number) : [], one_per_phone: true }, body: (smsStart + title).slice(0, 1000), channel: 'sms' })
                .then((r) => live && setSlow(r.slow))
                .catch(() => undefined); // only a hint: posting works without it
        }, 600);
        return () => { live = false; window.clearTimeout(t); };
    }, [texts, title, audience, classIds, smsStart, preview]);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (notice) form.transform(({ attachment: _a, send_sms: _s, ...d }) => d);
        if (notice) form.put(`${url}/${notice.id}`, { preserveScroll: true, onSuccess: onClose });
        else form.post(url, { preserveScroll: true, forceFormData: true, onSuccess: onClose });
    };
    const err = form.errors as Record<string, string>;
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-xl">
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{notice ? 'Edit notice' : 'New notice'}</DialogTitle><DialogDescription>People in the audience see it on their notice board and get an in-app notification on the publish date.</DialogDescription></DialogHeader>
                    <FormField label="Title" htmlFor="nt_t" error={err.title} required><Input id="nt_t" autoFocus value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} placeholder="e.g. School closed on Friday" /></FormField>
                    <FormField label="Message" htmlFor="nt_b" error={err.body} required><Textarea id="nt_b" className="min-h-32" value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} /></FormField>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Who should see it" htmlFor="nt_a" error={err.audience}><NativeSelect id="nt_a" value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>{Object.entries(audiences).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect></FormField>
                        <div />
                        {form.data.audience === 'classes' && (
                            <div className="sm:col-span-2">
                                <span className="mb-1.5 block text-small font-medium">Classes</span>
                                <div className="grid max-h-40 grid-cols-2 gap-1.5 overflow-y-auto sm:grid-cols-3">
                                    {classes.map((c) => <label key={c.id} className="flex items-center gap-2 rounded border px-2 py-1.5 text-small"><Checkbox checked={form.data.class_ids.includes(c.id)} onCheckedChange={(v) => form.setData('class_ids', v ? [...form.data.class_ids, c.id] : form.data.class_ids.filter((x) => x !== c.id))} />{c.name}</label>)}
                                </div>
                                {err.class_ids && <p className="mt-1 text-small text-destructive">{err.class_ids}</p>}
                            </div>
                        )}
                        <FormField label="Publish on" htmlFor="nt_p" error={err.publish_on}><Input id="nt_p" type="date" value={form.data.publish_on} onChange={(e) => form.setData('publish_on', e.target.value)} /></FormField>
                        <FormField label="Remove after" htmlFor="nt_x" error={err.expires_on} hint="Optional"><Input id="nt_x" type="date" min={form.data.publish_on} value={form.data.expires_on} onChange={(e) => form.setData('expires_on', e.target.value)} /></FormField>
                        {!notice && <FormField label="Attachment" htmlFor="nt_f" error={err.attachment} hint="PDF or image, up to 5 MB" className="sm:col-span-2"><FilePicker id="nt_f" accept=".pdf,.jpg,.jpeg,.png" files={form.data.attachment ? [form.data.attachment] : []} onFilesChange={(fs) => form.setData('attachment', fs[0] ?? null)} /></FormField>}
                    </div>
                    <div className="space-y-2 text-small">
                        <label className="flex items-center gap-2"><Switch checked={form.data.is_pinned} onCheckedChange={(v) => form.setData('is_pinned', v)} /> Pin to the top</label>
                        <label className="flex items-start gap-2"><Switch className="mt-0.5" checked={form.data.is_urgent} onCheckedChange={(v) => form.setData('is_urgent', v)} /> <span>Urgent <span className="block text-xs text-muted-foreground">Notify every phone at once (e.g. school closed today). Otherwise big schools are notified in waves over a few minutes.</span></span></label>
                        {multiBranch && <label className="flex items-center gap-2"><Switch checked={form.data.all_branches} onCheckedChange={(v) => form.setData('all_branches', v)} /> All branches</label>}
                        {!notice && smsReady && ['everyone', 'parents', 'classes'].includes(form.data.audience) && <label className="flex items-center gap-2"><Switch checked={form.data.send_sms} onCheckedChange={(v) => form.setData('send_sms', v)} /> Also SMS the title to parents (one per family, uses SMS credit)</label>}
                        {slow && <p role="status" className="rounded-md bg-amber-50 px-2.5 py-2 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">{slow}</p>}
                    </div>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>{notice ? 'Save' : 'Post notice'}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Notices(props: Props) {
    const { notices, can } = props;
    useBreadcrumbs([{ title: 'Notices' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'notices');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Notice | 'new' | null>(null);
    const remove = async (n: Notice) => { if (await confirm({ title: `Remove “${n.title}”?`, confirmText: 'Remove', tone: 'danger' })) router.delete(`${url}/${n.id}`, { preserveScroll: true }); };

    return (
        <>
            <Head title="Notices" />
            <div className="space-y-6">
                <PageHeader title="Notices" description="Announcements for staff, students and parents. Students and parents see them in their portal."
                    actions={can.create ? <Button onClick={() => setEditing('new')}><Plus /> New notice</Button> : undefined} />
                {notices.data.length === 0 ? <EmptyState icon={Megaphone} title="No notices yet" description={can.create ? 'Post the first announcement — a holiday, a meeting or an event.' : undefined} /> : (
                    <div className="space-y-3">
                        {notices.data.map((n) => (
                            <article key={n.id} className="rounded-lg border bg-card p-4">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <h2 className="flex items-center gap-2 font-semibold">{n.is_pinned && <Pin className="size-4 text-primary" aria-label="Pinned" />}{n.title}</h2>
                                        <p className="text-xs text-muted-foreground">{formatDate(n.publish_on)}{n.expires_on ? ` – ${formatDate(n.expires_on)}` : ''} · {n.audience === 'classes' ? n.classes.join(', ') : n.audience_label}{n.all_branches ? ' · all branches' : ''}{n.author ? ` · ${n.author}` : ''}{n.notified ? ` · ${n.notified} notified` : ''}</p>
                                    </div>
                                    <span className="flex items-center gap-1">
                                        {n.state !== 'live' && <StatusBadge status={n.state === 'scheduled' ? 'pending' : 'inactive'} label={n.state === 'scheduled' ? 'Scheduled' : 'Expired'} />}
                                        {can.edit && <Button size="icon" variant="ghost" aria-label="Edit" onClick={() => setEditing(n)}><Pencil /></Button>}
                                        {can.delete && <Button size="icon" variant="ghost" aria-label="Remove" onClick={() => remove(n)}><Trash2 /></Button>}
                                    </span>
                                </div>
                                <p className="mt-2 text-small whitespace-pre-line">{n.body}</p>
                                {n.attachment && <a href={n.attachment.url} target="_blank" rel="noopener" className="mt-2 inline-flex items-center gap-1.5 text-small text-primary hover:underline"><Paperclip className="size-3.5" />{n.attachment.name}</a>}
                            </article>
                        ))}
                    </div>
                )}
                <Pagination page={notices} />
            </div>
            {editing && <NoticeForm notice={editing === 'new' ? null : editing} url={url} {...props} onClose={() => setEditing(null)} />}
        </>
    );
}
