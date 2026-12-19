import { useForm, usePage } from '@inertiajs/react';
import { NotebookText, Paperclip, Upload, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { FilePicker } from '@/components/form/file-picker';
import { SubmissionChip, SubmissionFiles, type SubFile, type SubmissionStatus } from '@/components/homework/submission-status';
import { PortalPage, type PortalProps } from '@/components/portal/portal-page';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { compressImage, formatBytes } from '@/lib/compress-image';
import { formatDate } from '@/lib/format';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type SubType = 'none' | 'text' | 'photo' | 'document' | 'any';
type Submission = { id: number; status: SubmissionStatus; body: string | null; attachments: (SubFile & { size: number })[]; version: number; submitted_at: string | null; feedback: string | null; reviewed_at: string | null };
type Hw = { id: number; title: string; description: string | null; subject: string | null; assigned_on: string; due_on: string; check: 'done' | 'late' | 'not_done' | null; attachments: { name: string; url: string }[]; submission_type: SubType; allow_resubmit: boolean; submission: Submission | null };
const check: Record<string, [string, string]> = { done: ['Done', 'text-success'], late: ['Done late', 'text-amber-700'], not_done: ['Not done', 'text-destructive'] };
const MAX_FILES = 5;

const hint: Record<SubType, string> = { none: '', text: 'Write the answer below.', photo: 'Take or choose clear photos of the notebook pages.', document: 'Attach the PDF (or photos of the pages).', any: 'Write an answer, or attach photos or a PDF.' };
const accept: Record<SubType, string> = { none: '', text: '', photo: 'image/*', document: '.pdf,image/*', any: '.pdf,image/*' };

/** Whether the family can (still) hand in this homework. */
function canSubmit(h: Hw): boolean {
    if (h.submission_type === 'none') return false;
    const s = h.submission;
    if (!s) return true;
    if (s.status === 'returned') return true;
    if (s.status === 'completed') return false;
    return h.allow_resubmit;
}

function SubmitDialog({ hw, onClose }: { hw: Hw; onClose: () => void }) {
    const { portal, tenant } = usePage<PortalProps & { tenant?: { slug: string } }>().props;
    const form = useForm<{ child: number; body: string; files: File[] }>({ child: portal.child?.id ?? 0, body: '', files: [] });
    const [shrinking, setShrinking] = useState(false);
    const err = form.errors as Record<string, string>;
    const type = hw.submission_type;

    const add = async (list: File[]) => {
        if (!list.length) return;
        setShrinking(true);
        const shrunk = await Promise.all(list.map((f) => compressImage(f)));
        setShrinking(false);
        form.setData('files', [...form.data.files, ...shrunk].slice(0, MAX_FILES));
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(tenantUrl(tenant?.slug ?? '', `portal/homework/${hw.id}/submission`), { preserveScroll: true, forceFormData: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(v) => !v && !form.processing && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{hw.submission?.status === 'returned' ? 'Send corrected work' : 'Hand in homework'}</DialogTitle>
                        <DialogDescription>{hw.title} · {hint[type]}</DialogDescription>
                    </DialogHeader>
                    {hw.submission?.status === 'returned' && hw.submission.feedback && <p dir="auto" className="rounded-lg border border-warning/40 bg-warning/10 p-3 text-small"><b>Teacher’s note:</b> {hw.submission.feedback}</p>}
                    {type !== 'photo' && type !== 'document' && (
                        <FormField label="Answer" htmlFor="sub_b" error={err.body} required={type === 'text'}>
                            <Textarea id="sub_b" dir="auto" className="min-h-28" value={form.data.body} maxLength={5000} onChange={(e) => form.setData('body', e.target.value)} />
                        </FormField>
                    )}
                    {type !== 'text' && (
                        <FormField label={type === 'photo' ? 'Photos' : 'Files'} htmlFor="sub_f" error={err.files ?? Object.entries(err).find(([k]) => k.startsWith('files.'))?.[1]} hint={`Up to ${MAX_FILES}. Photos are made smaller before sending.`}>
                            <FilePicker id="sub_f" multiple max={MAX_FILES} accept={accept[type]} files={form.data.files} hideList onPick={(picked) => void add(picked)} />
                        </FormField>
                    )}
                    {form.data.files.length > 0 && (
                        <ul className="space-y-1">
                            {form.data.files.map((f, i) => (
                                <li key={`${f.name}-${i}`} className="flex items-center justify-between gap-2 rounded-md border px-2 py-1 text-small">
                                    <span className="truncate">{f.name} <span className="text-muted-foreground">· {formatBytes(f.size)}</span></span>
                                    <Button type="button" size="icon" variant="ghost" aria-label={`Remove ${f.name}`} onClick={() => form.setData('files', form.data.files.filter((_, j) => j !== i))}><X /></Button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {form.progress && <div className="h-1.5 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={form.progress.percentage}><div className="h-full bg-primary transition-all" style={{ width: `${form.progress.percentage}%` }} /></div>}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>Cancel</Button>
                        <Button type="submit" loading={form.processing || shrinking}><Upload /> Send to teacher</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function SubmissionBlock({ hw, onSubmit }: { hw: Hw; onSubmit: () => void }) {
    const s = hw.submission;
    if (hw.submission_type === 'none') return null;
    return (
        <div className="mt-3 space-y-2 border-t pt-3">
            {s && (
                <>
                    <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"><SubmissionChip status={s.status} />{s.submitted_at && <span>sent {formatDate(s.submitted_at.slice(0, 10))}</span>}{s.version > 1 && <span>· version {s.version}</span>}</div>
                    {s.body && <p dir="auto" className="text-small whitespace-pre-line">{s.body}</p>}
                    <SubmissionFiles files={s.attachments} />
                    {s.feedback && <p dir="auto" className={cn('rounded-lg border p-2 text-small', s.status === 'returned' ? 'border-warning/40 bg-warning/10' : 'bg-muted/40')}><b>Teacher:</b> {s.feedback}</p>}
                </>
            )}
            {canSubmit(hw) && <Button size="sm" variant={s?.status === 'returned' || !s ? 'default' : 'outline'} onClick={onSubmit}><Upload /> {s?.status === 'returned' ? 'Send corrected work' : s ? 'Send again' : 'Hand in'}</Button>}
        </div>
    );
}

function List({ items, today, onSubmit }: { items: Hw[]; today: string; onSubmit: (h: Hw) => void }) {
    return (
        <ul className="space-y-2">
            {items.map((h) => (
                <li key={h.id} className="rounded-xl border bg-card p-3">
                    <div className="flex items-start justify-between gap-2">
                        <div><p className="font-medium">{h.title}</p><p className="text-xs text-muted-foreground">{h.subject ?? 'General'} · given {formatDate(h.assigned_on)}</p></div>
                        <div className="text-right text-xs"><span className={cn('block font-medium', h.due_on === today ? 'text-primary' : h.due_on < today ? 'text-muted-foreground' : '')}>Due {h.due_on === today ? 'today' : formatDate(h.due_on)}</span>{h.check && !h.submission && <span className={check[h.check][1]}>{check[h.check][0]}</span>}</div>
                    </div>
                    {h.description && <p dir="auto" className="mt-2 text-small whitespace-pre-line">{h.description}</p>}
                    {h.attachments.length > 0 && <div className="mt-2 flex flex-wrap gap-3">{h.attachments.map((f) => <a key={f.url} href={f.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-small text-primary"><Paperclip className="size-3.5" />{f.name}</a>)}</div>}
                    <SubmissionBlock hw={h} onSubmit={() => onSubmit(h)} />
                </li>
            ))}
        </ul>
    );
}

export default function PortalHomework({ upcoming, past, today }: PortalProps & { upcoming: Hw[]; past: Hw[]; today: string }) {
    const [submitting, setSubmitting] = useState<Hw | null>(null);
    return (
        <PortalPage title="Homework">
            {upcoming.length === 0 && past.length === 0 ? <EmptyState icon={NotebookText} title="No homework" description="Homework set by teachers appears here." /> : <>
                <section><h2 className="mb-2 text-small font-semibold">Due</h2>{upcoming.length ? <List items={upcoming} today={today} onSubmit={setSubmitting} /> : <p className="text-small text-muted-foreground">Nothing due.</p>}</section>
                {past.length > 0 && <section><h2 className="mb-2 text-small font-semibold text-muted-foreground">Last 30 days</h2><List items={past} today={today} onSubmit={setSubmitting} /></section>}
            </>}
            {submitting && <SubmitDialog key={submitting.id} hw={submitting} onClose={() => setSubmitting(null)} />}
        </PortalPage>
    );
}
