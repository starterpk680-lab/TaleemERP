import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Inbox, Paperclip } from 'lucide-react';
import { useState } from 'react';
import { FormField } from '@/components/form/form-field';
import { SubmissionChip, SubmissionFiles, type SubFile, type SubmissionStatus } from '@/components/homework/submission-status';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type St = 'done' | 'late' | 'not_done';
type Event = { action: 'submitted' | 'resubmitted' | 'returned' | 'completed'; by: string | null; note: string | null; at: string | null; attachments: SubFile[] };
type Sub = { id: number; status: SubmissionStatus; body: string | null; version: number; by: string | null; submitted_at: string | null; late: boolean; feedback: string | null; attachments: SubFile[]; history: Event[] };
type Student = { id: number; name: string; roll_no: number | null; section: string | null; status: St | null; remark: string | null; submission: Sub | null };
type Props = { homework: { id: number; title: string; description: string | null; class: string | null; section: string | null; subject: string | null; due_on: string; attachments: { name: string; url: string }[]; submission_type: string }; students: Student[]; canCheck: boolean; submissionCounts: { waiting: number; returned: number; completed: number; total: number } };
const action: Record<Event['action'], string> = { submitted: 'Handed in', resubmitted: 'Handed in again', returned: 'Returned', completed: 'Marked complete' };
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('en-PK', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '');

/** Teacher looks at one student's hand-in and accepts it or sends it back. */
function ReviewDialog({ student, url, canCheck, onClose }: { student: Student; url: string; canCheck: boolean; onClose: () => void }) {
    const s = student.submission!;
    const form = useForm<{ action: 'complete' | 'return'; feedback: string }>({ action: 'complete', feedback: '' });
    const send = (a: 'complete' | 'return') => { form.transform((d) => ({ ...d, action: a })); form.post(`${url}/submissions/${s.id}/review`, { preserveScroll: true, onSuccess: onClose }); };
    const open = s.status === 'submitted' || s.status === 'resubmitted';
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle className="flex flex-wrap items-center gap-2">{student.name} <SubmissionChip status={s.status} /></DialogTitle>
                    <DialogDescription>Version {s.version}{s.by ? ` · sent by ${s.by}` : ''} · {when(s.submitted_at)}{s.late ? ' · after the due date' : ''}</DialogDescription>
                </DialogHeader>
                <div className="space-y-3">
                    {s.body && <p dir="auto" className="rounded-lg border bg-muted/30 p-3 text-small whitespace-pre-line">{s.body}</p>}
                    <SubmissionFiles files={s.attachments} />
                    {s.history.length > 1 && (
                        <details className="text-small"><summary className="cursor-pointer text-muted-foreground">History ({s.history.length})</summary>
                            <ol className="mt-2 space-y-2 border-l pl-3">{s.history.map((e, i) => <li key={i}><span className="font-medium">{action[e.action]}</span> <span className="text-muted-foreground">· {e.by ?? '—'} · {when(e.at)}</span>{e.note && <p dir="auto" className="whitespace-pre-line">{e.note}</p>}{e.attachments.length > 0 && <div className="mt-1"><SubmissionFiles files={e.attachments} /></div>}</li>)}</ol>
                        </details>
                    )}
                    {canCheck && <FormField label="Note for the family" htmlFor="rv_f" error={form.errors.feedback} hint="Needed when you return the work. Optional when you accept it."><Textarea id="rv_f" dir="auto" value={form.data.feedback} maxLength={1000} onChange={(e) => form.setData('feedback', e.target.value)} placeholder={s.feedback ?? 'e.g. Good work. / Please redo question 3.'} /></FormField>}
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>Close</Button>
                    {canCheck && s.status !== 'returned' && <Button type="button" variant="outline" disabled={form.processing} onClick={() => send('return')}>Return for correction</Button>}
                    {canCheck && (open || s.status === 'returned') && <Button type="button" loading={form.processing} onClick={() => send('complete')}>Mark complete</Button>}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
const opts: [St, string, string][] = [['done', 'Done', 'border-success bg-success/10 text-success'], ['late', 'Late', 'border-warning bg-warning/10 text-amber-700'], ['not_done', 'Not done', 'border-destructive bg-destructive/10 text-destructive']];

export default function HomeworkCheck({ homework, students, canCheck, submissionCounts }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'homework');
    useBreadcrumbs([{ title: 'Homework', href: url }, { title: homework.title }]);
    const [rows, setRows] = useState<Record<number, St | null>>(() => Object.fromEntries(students.map((s) => [s.id, s.status])));
    const [saving, setSaving] = useState(false);
    const [reviewing, setReviewing] = useState<Student | null>(null);
    const handIn = homework.submission_type !== 'none';
    const counts = opts.map(([k]) => Object.values(rows).filter((v) => v === k).length);
    const save = () => router.post(`${url}/${homework.id}/check`, { checks: Object.fromEntries(Object.entries(rows).map(([id, status]) => [id, { status }])) }, { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) });

    return (
        <>
            <Head title={`Check · ${homework.title}`} />
            <div className="space-y-4">
                <div>
                    <h1 className="text-h2 font-semibold">{homework.title}</h1>
                    <p className="text-small text-muted-foreground">{homework.class}{homework.section ? ` – ${homework.section}` : ''}{homework.subject ? ` · ${homework.subject}` : ''} · due {formatDate(homework.due_on)}</p>
                    {homework.description && <p dir="auto" className="mt-2 text-small whitespace-pre-line">{homework.description}</p>}
                    {homework.attachments.map((f) => <a key={f.url} href={f.url} target="_blank" rel="noopener" className="mr-3 inline-flex items-center gap-1 text-small text-primary hover:underline"><Paperclip className="size-3.5" />{f.name}</a>)}
                </div>
                {handIn && (
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border bg-card px-3 py-2 text-small">
                        <span className="flex items-center gap-1.5 font-medium"><Inbox className="size-4 text-primary" /> Handed in: {submissionCounts.total} of {students.length}</span>
                        <span>To check: <b className={submissionCounts.waiting ? 'text-primary' : ''}>{submissionCounts.waiting}</b></span>
                        <span>Returned: <b>{submissionCounts.returned}</b></span>
                        <span>Completed: <b>{submissionCounts.completed}</b></span>
                    </div>
                )}
                <div className="sticky top-14 z-10 flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-background/95 px-3 py-2 text-small backdrop-blur">
                    <span className="flex gap-4">{opts.map(([k, l], i) => <span key={k}>{l}: <b>{counts[i]}</b></span>)}<span className="text-muted-foreground">of {students.length}</span></span>
                    {canCheck && <span className="flex gap-2"><Button size="sm" variant="outline" onClick={() => setRows(Object.fromEntries(students.map((s) => [s.id, 'done' as St])))}>All done</Button><Button size="sm" onClick={save} loading={saving}>Save</Button></span>}
                </div>
                <div className="overflow-hidden rounded-lg border">
                    <ul className="divide-y">
                        {students.map((s) => (
                            <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                <span className="flex flex-wrap items-center gap-2 text-small"><span><span className="mr-2 text-muted-foreground tabular-nums">{s.roll_no ?? '—'}</span><span className="font-medium">{s.name}</span>{s.section && <span className="text-muted-foreground"> · {s.section}</span>}</span>
                                    {s.submission && <button type="button" onClick={() => setReviewing(s)} className="rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" aria-label={`View ${s.name}'s work`}><SubmissionChip status={s.submission.status} className="cursor-pointer hover:opacity-80" /></button>}
                                    {s.submission && <Button size="sm" variant="ghost" className="h-7 px-2 text-xs" onClick={() => setReviewing(s)}>View work</Button>}
                                </span>
                                <span className="flex gap-1">
                                    {opts.map(([k, l, cls]) => <button key={k} type="button" disabled={!canCheck} aria-pressed={rows[s.id] === k} onClick={() => setRows((r) => ({ ...r, [s.id]: r[s.id] === k ? null : k }))} className={cn('rounded-md border px-2.5 py-1 text-xs font-medium', rows[s.id] === k ? cls : 'text-muted-foreground hover:bg-muted')}>{l}</button>)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>
            {reviewing && <ReviewDialog key={reviewing.id} student={reviewing} url={url} canCheck={canCheck} onClose={() => setReviewing(null)} />}
        </>
    );
}
