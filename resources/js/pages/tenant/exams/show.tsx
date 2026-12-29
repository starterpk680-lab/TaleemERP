import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { BarChart3, CalendarDays, Lock, LockOpen, MessageSquareText, NotebookPen, Pencil, Plus, Printer, RotateCcw, Send, Trash2 } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import { dateRange, ExamForm, type ExamRow } from './index';

type Paper = { id: number; class_id: number; class: string | null; subject_id: number; subject: string | null; optional: boolean; date: string | null; start_time: string | null; end_time: string | null; total_marks: number; pass_marks: number | null; room: string | null; entered: number; students: number; can_enter: boolean };
type Reexam = {
    max: number;
    // on a final exam
    made?: { id: number; name: string; published: boolean } | null; calculated?: boolean; students?: number; can?: boolean; settings?: boolean;
    // on the re-exam itself
    of?: { id: number; name: string } | null;
};
type Sitting = { id: number; name: string; admission_no: string | null; roll_no: number | null; class_id: number; section: string | null; subjects: string[] };
type ResultSms = { enabled: boolean; sms_on: boolean; due_at: string | null; queued: number; changed?: number; no_phone: number; last_at: string | null; delivered: number; failed: number; students: number; delay: number; slow: string | null };
type Props = {
    resultSms: ResultSms | null;
    exam: ExamRow & { session: string | null };
    classes: { id: number; name: string }[];
    subjects: { id: number; name: string; code: string | null }[];
    papers: Paper[];
    reexam: (Omit<Reexam, 'students'> & { students?: number | Sitting[] }) | null;
    passPercentage: number;
    types: Record<string, string>;
    can: { create: boolean; edit: boolean; delete: boolean; calculate: boolean; publish: boolean; correct?: boolean; print: boolean; enter: boolean; enter_all: boolean };
};

const num = (v: number | null) => (v === null ? '' : String(Number(v)));
const time = (t: string | null) => {
    if (!t) return '';
    const [h, m] = t.split(':').map(Number);
    return `${((h + 11) % 12) + 1}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
};

function PaperForm({ paper, exam, url, classes, subjects, passPercentage, onClose }: { paper: Paper | null; exam: ExamRow; url: string; classes: Props['classes']; subjects: Props['subjects']; passPercentage: number; onClose: () => void }) {
    const form = useForm({ class_id: paper?.class_id ?? classes[0]?.id ?? '', subject_id: paper?.subject_id ?? '', date: paper?.date ?? exam.start_date ?? '', start_time: paper?.start_time ?? '', end_time: paper?.end_time ?? '', total_marks: paper ? num(paper.total_marks) : '100', pass_marks: paper ? num(paper.pass_marks) : '', room: paper?.room ?? '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onClose };
        if (paper) {
            form.transform(({ class_id: _c, subject_id: _s, ...rest }) => rest);
            form.put(`${url}/${paper.id}`, opts);
        } else form.post(url, opts);
    };
    const autoPass = form.data.total_marks ? Math.round((Number(form.data.total_marks) * passPercentage) / 100 * 100) / 100 : null;
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent>
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{paper ? `${paper.class} · ${paper.subject}` : 'Add a paper'}</DialogTitle><DialogDescription>{paper ? 'Change the date, time or marks for this paper.' : 'Add one subject paper for a class.'}</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        {!paper && <>
                            <FormField label="Class" htmlFor="pp_c" error={form.errors.class_id} required><NativeSelect id="pp_c" value={form.data.class_id} onChange={(e) => form.setData('class_id', Number(e.target.value))}>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                            <FormField label="Subject" htmlFor="pp_s" error={form.errors.subject_id} required><NativeSelect id="pp_s" value={form.data.subject_id} onChange={(e) => form.setData('subject_id', Number(e.target.value))}><option value="">Choose…</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                        </>}
                        <FormField label="Date" htmlFor="pp_d" error={form.errors.date}><Input id="pp_d" type="date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} /></FormField>
                        <FormField label="Room" htmlFor="pp_r" error={form.errors.room}><Input id="pp_r" value={form.data.room} onChange={(e) => form.setData('room', e.target.value)} placeholder="Optional" /></FormField>
                        <FormField label="Starts" htmlFor="pp_st" error={form.errors.start_time}><Input id="pp_st" type="time" value={form.data.start_time} onChange={(e) => form.setData('start_time', e.target.value)} /></FormField>
                        <FormField label="Ends" htmlFor="pp_et" error={form.errors.end_time}><Input id="pp_et" type="time" value={form.data.end_time} onChange={(e) => form.setData('end_time', e.target.value)} /></FormField>
                        <FormField label="Total marks" htmlFor="pp_t" error={form.errors.total_marks} required><Input id="pp_t" type="number" inputMode="decimal" min={1} max={1000} value={form.data.total_marks} onChange={(e) => form.setData('total_marks', e.target.value)} /></FormField>
                        <FormField label="Pass marks" htmlFor="pp_p" error={form.errors.pass_marks} hint={autoPass !== null && !form.data.pass_marks ? `Leave empty to use ${passPercentage}% (${autoPass})` : undefined}><Input id="pp_p" type="number" inputMode="decimal" min={0} value={form.data.pass_marks} onChange={(e) => form.setData('pass_marks', e.target.value)} /></FormField>
                    </div>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>{paper ? 'Save' : 'Add paper'}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function ExamShow({ exam, classes, subjects, papers, passPercentage, types, can, resultSms, reexam }: Props) {
    const isReexam = exam.type === 'reexam';
    const sitting = Array.isArray(reexam?.students) ? reexam.students : [];
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, `exams/${exam.id}`);
    useBreadcrumbs([{ title: 'Exams', href: tenantUrl(slug, 'exams') }, { title: exam.name }]);
    const confirm = useConfirm();
    const [editingExam, setEditingExam] = useState(false);
    const [paperDialog, setPaperDialog] = useState<Paper | 'new' | null>(null);
    const [adding, setAdding] = useState(false);
    const [picked, setPicked] = useState<number[]>([]);
    const published = !!exam.published_at;
    const grouped = useMemo(() => {
        const m = new Map<number, Paper[]>();
        papers.forEach((p) => m.set(p.class_id, [...(m.get(p.class_id) ?? []), p]));
        return [...m.entries()];
    }, [papers]);
    const onSheet = new Set(papers.map((p) => p.class_id));
    const visible = can.enter_all || can.edit ? grouped : grouped.map(([c, ps]) => [c, ps.filter((p) => p.can_enter)] as [number, Paper[]]).filter(([, ps]) => ps.length > 0);
    const totalEntered = papers.reduce((n, p) => n + p.entered, 0);
    const totalExpected = papers.reduce((n, p) => n + p.students, 0);

    const addClasses = () => router.post(`${base}/classes`, { class_ids: picked }, { preserveScroll: true, onSuccess: () => { setAdding(false); setPicked([]); } });
    const removePaper = async (p: Paper) => {
        if (await confirm({ title: `Remove ${p.subject} for ${p.class}?`, description: p.entered ? `${p.entered} marks entered for this paper will be deleted too.` : 'It will be removed from the date sheet.', confirmText: 'Remove', tone: 'danger' })) router.delete(`${base}/papers/${p.id}`, { preserveScroll: true });
    };
    const deleteExam = async () => {
        if (await confirm({ title: `Delete ${exam.name}?`, description: 'The exam, its papers, marks and results are removed.', confirmText: 'Delete exam', tone: 'danger' })) router.delete(base);
    };
    const togglePublish = async () => {
        if (published) {
            if (await confirm({ title: 'Unpublish results?', description: 'Marks become editable again and report cards show as provisional.', confirmText: 'Unpublish' })) router.post(`${base}/unpublish`, {}, { preserveScroll: true });
        } else if (await confirm({ title: 'Publish results?', description: `Marks are locked and report cards become final. Calculate results first so they include the latest marks.${resultSms?.enabled ? ` Parents get each child's result by SMS ${resultSms.delay ? `${resultSms.delay} minutes later (unpublish before then to stop it)` : 'straight away'}.${resultSms.slow ? ` ${resultSms.slow}` : ''}` : ''}`, confirmText: 'Publish' })) router.post(`${base}/publish`, {}, { preserveScroll: true });
    };

    return (
        <>
            <Head title={exam.name} />
            <div className="space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="flex flex-wrap items-center gap-2 text-h2 font-semibold">{exam.name} {published ? <StatusBadge status="published" /> : <StatusBadge status="draft" label="Not published" />}</h1>
                        <p className="text-small text-muted-foreground">{exam.type_label} · {exam.session} · {dateRange(exam.start_date, exam.end_date)}{published ? ` · published ${formatDate(exam.published_at)}` : ''}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {papers.length > 0 && <Button variant="outline" asChild><a href={`${base}/date-sheet`} target="_blank" rel="noopener"><Printer /> Date sheet</a></Button>}
                        {(can.calculate || can.publish || can.print || can.enter) && papers.length > 0 && <Button variant="outline" asChild><Link href={`${base}/results`}><BarChart3 /> Results</Link></Button>}
                        {(published ? can.correct : can.publish) && <Button variant={published ? 'outline' : 'default'} onClick={togglePublish}>{published ? <><LockOpen /> Unpublish</> : <><Lock /> Publish results</>}</Button>}
                        {can.edit && <Button variant="outline" size="icon" aria-label="Edit exam" onClick={() => setEditingExam(true)}><Pencil /></Button>}
                        {can.delete && !published && <Button variant="outline" size="icon" aria-label="Delete exam" onClick={deleteExam}><Trash2 /></Button>}
                    </div>
                </div>
                {published && <Alert><Lock /><AlertDescription>{can.correct ? 'Results are published, so marks are locked for teachers. As principal you can still correct marks: open a subject, change the marks and give a reason. The result is recalculated at once and the change is kept in the audit log.' : 'Results are published, so marks are locked. Only the principal can correct them now.'}</AlertDescription></Alert>}
                {published && resultSms && can.publish && <ResultSmsCard sms={resultSms} url={`${base}/result-sms`} settingsUrl={tenantUrl(slug, 'settings#notifications')} messagesUrl={tenantUrl(slug, 'communication')} />}
                {papers.length > 0 && <p className="text-small text-muted-foreground">Marks entered: <b className="text-foreground tabular-nums">{totalEntered}</b> of {totalExpected} ({totalExpected ? Math.round((totalEntered * 100) / totalExpected) : 0}%).</p>}

                {isReexam && reexam?.of && <Alert><RotateCcw /><AlertDescription><p>Re-exam of <Link href={tenantUrl(slug, `exams/${reexam.of.id}`)} className="font-medium text-primary hover:underline">{reexam.of.name}</Link>, for students who failed {reexam.max === 1 ? '1 subject' : `up to ${reexam.max} subjects`}. Each student sits only the failed subjects. The better marks count, and the report card shows the whole final result with the new marks in it. Promotion uses this result.</p></AlertDescription></Alert>}
                {exam.type === 'final' && reexam && <ReexamCard reexam={reexam as Reexam} exam={exam} slug={slug} url={base} />}

                {can.edit && !isReexam && (
                    <div className="flex flex-wrap gap-2">
                        <Button onClick={() => setAdding(true)}><Plus /> Add classes</Button>
                        <Button variant="outline" onClick={() => setPaperDialog('new')}><Plus /> Add a single paper</Button>
                    </div>
                )}

                {papers.length === 0 ? (
                    <EmptyState icon={CalendarDays} title="No papers yet" description={can.edit ? 'Use “Add classes” to add every subject of the chosen classes (from Academics → Class subjects). Then set dates and times.' : 'The date sheet has not been prepared yet.'} />
                ) : visible.length === 0 ? (
                    <EmptyState icon={NotebookPen} title="No papers for your subjects" description="You can enter marks only for subjects you teach (Academics → Class subjects)." />
                ) : visible.map(([classId, ps]) => (
                    <SectionCard key={classId} title={ps[0].class} bodyClassName="p-0" actions={<Button variant="ghost" size="sm" asChild><a href={`${base}/date-sheet?class=${classId}`} target="_blank" rel="noopener"><Printer /> Date sheet</a></Button>}>
                        <div className="overflow-x-auto">
                            <table className="w-full text-small">
                                <thead className="border-b bg-muted/40 text-left text-muted-foreground"><tr><th className="px-4 py-2 font-medium">Subject</th><th className="px-3 py-2 font-medium">Date &amp; time</th><th className="px-3 py-2 text-right font-medium">Marks</th><th className="px-3 py-2 font-medium">Entered</th><th className="px-4 py-2" /></tr></thead>
                                <tbody className="divide-y">
                                    {ps.map((p) => {
                                        const done = p.students > 0 && p.entered >= p.students;
                                        return (
                                            <tr key={p.id}>
                                                <td className="px-4 py-2.5 font-medium">{p.subject}{p.optional && <span className="ml-1 text-muted-foreground">(optional)</span>}</td>
                                                <td className="px-3 py-2.5 whitespace-nowrap">{p.date ? formatDate(p.date) : <span className="text-muted-foreground">No date</span>}{p.start_time && <span className="block text-muted-foreground">{time(p.start_time)}{p.end_time ? ` – ${time(p.end_time)}` : ''}{p.room ? ` · ${p.room}` : ''}</span>}</td>
                                                <td className="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">{num(p.total_marks)}<span className="block text-muted-foreground">pass {p.pass_marks !== null ? num(p.pass_marks) : `${passPercentage}%`}</span></td>
                                                <td className="px-3 py-2.5"><span className={cn('tabular-nums', done ? 'text-success' : p.entered ? 'text-amber-700 dark:text-warning' : 'text-muted-foreground')}>{p.entered}/{p.students}</span></td>
                                                <td className="px-4 py-2.5 text-right whitespace-nowrap">
                                                    {p.can_enter && <Button size="sm" variant={done ? 'outline' : 'default'} asChild><Link href={`${base}/papers/${p.id}/marks`}><NotebookPen /> {published ? 'View marks' : 'Enter marks'}</Link></Button>}
                                                    {can.edit && <Button size="icon" variant="ghost" aria-label={`Edit ${p.subject}`} onClick={() => setPaperDialog(p)}><Pencil /></Button>}
                                                    {can.edit && !published && !isReexam && <Button size="icon" variant="ghost" aria-label={`Remove ${p.subject}`} onClick={() => removePaper(p)}><Trash2 /></Button>}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                        {isReexam && (
                            <div className="border-t px-4 py-3">
                                <p className="text-small font-medium">Who sits again</p>
                                <ul className="mt-1.5 grid gap-x-6 gap-y-1 text-small sm:grid-cols-2">
                                    {sitting.filter((s) => s.class_id === classId).map((s) => <li key={s.id}>{s.name}<span className="text-muted-foreground"> · {[s.section, s.roll_no ? `Roll ${s.roll_no}` : null].filter(Boolean).join(' · ')}: {s.subjects.join(', ')}</span></li>)}
                                </ul>
                            </div>
                        )}
                    </SectionCard>
                ))}
            </div>

            {editingExam && <ExamForm open={editingExam} onOpenChange={setEditingExam} exam={exam} types={types} sessionId={exam.session_id} url={base} />}
            {paperDialog && <PaperForm paper={paperDialog === 'new' ? null : paperDialog} exam={exam} url={`${base}/papers`} classes={classes} subjects={subjects} passPercentage={passPercentage} onClose={() => setPaperDialog(null)} />}
            <Dialog open={adding} onOpenChange={setAdding}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Add classes to the date sheet</DialogTitle><DialogDescription>Every subject set for the class in Academics → Class subjects is added, with its default total marks. Subjects already added are skipped.</DialogDescription></DialogHeader>
                    <div className="grid max-h-72 gap-2 overflow-y-auto sm:grid-cols-2">
                        {classes.map((c) => (
                            <label key={c.id} className="flex items-center gap-2 rounded-md border px-3 py-2 text-small">
                                <Checkbox checked={picked.includes(c.id)} onCheckedChange={(v) => setPicked((p) => (v ? [...p, c.id] : p.filter((x) => x !== c.id)))} />
                                {c.name}{onSheet.has(c.id) && <span className="ml-auto text-muted-foreground">added</span>}
                            </label>
                        ))}
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="ghost" onClick={() => setPicked(picked.length === classes.length ? [] : classes.map((c) => c.id))}>{picked.length === classes.length ? 'Clear' : 'Select all'}</Button>
                        <Button type="button" disabled={!picked.length} onClick={addClasses}>Add {picked.length || ''} {picked.length === 1 ? 'class' : 'classes'}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

/** On a final exam: hold a re-exam for the failed subjects, or open the one that was made. */
function ReexamCard({ reexam, exam, slug, url }: { reexam: Reexam; exam: ExamRow; slug: string; url: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ name: `Re-exam: ${exam.name}`.slice(0, 120), start_date: '', end_date: '' });
    const upTo = reexam.max === 1 ? '1 subject' : `up to ${reexam.max} subjects`;
    const n = reexam.students ?? 0;
    const submit = (e: FormEvent) => { e.preventDefault(); form.post(`${url}/re-exam`); };
    if (!reexam.made && !reexam.max && !(reexam.settings && reexam.calculated)) return null;
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card px-4 py-3">
            <p className="flex min-w-0 flex-1 basis-60 items-start gap-2 text-small"><RotateCcw className="mt-0.5 size-4 shrink-0 text-primary" /><span>
                {reexam.made ? <>There is a re-exam for the failed subjects: <b>{reexam.made.name}</b>{reexam.made.published ? ' (published)' : ''}.</>
                    : !reexam.max ? <>Does your school hold a re-exam for failed subjects? Switch it on in <Link href={tenantUrl(slug, 'settings#grading')} className="font-medium underline">Settings → Grading</Link>.</>
                        : !reexam.calculated ? <>Your school holds a re-exam for students who failed {upTo}. Calculate the results first, then create it here.</>
                            : n > 0 ? <><b>{n} {n === 1 ? 'student' : 'students'}</b> failed {upTo} and may sit a re-exam in the failed subjects.</>
                                : <>Nobody may sit a re-exam: no student failed only {upTo}.</>}
            </span></p>
            {reexam.made ? <Button size="sm" variant="outline" asChild><Link href={tenantUrl(slug, `exams/${reexam.made.id}`)}>Open re-exam</Link></Button>
                : n > 0 && reexam.can && <Button size="sm" onClick={() => setOpen(true)}><Plus /> Create re-exam</Button>}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <form onSubmit={submit} noValidate className="space-y-4">
                        <DialogHeader><DialogTitle>Create re-exam</DialogTitle><DialogDescription>{n} {n === 1 ? 'student sits' : 'students sit'} only the subjects they failed. The papers are added for you, with the same marks as before.</DialogDescription></DialogHeader>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <FormField label="Name" htmlFor="re_n" error={form.errors.name} required className="sm:col-span-2"><Input id="re_n" value={form.data.name} maxLength={120} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                            <FormField label="Starts on" htmlFor="re_s" error={form.errors.start_date}><Input id="re_s" type="date" value={form.data.start_date} onChange={(e) => form.setData('start_date', e.target.value)} /></FormField>
                            <FormField label="Ends on" htmlFor="re_e" error={form.errors.end_date}><Input id="re_e" type="date" value={form.data.end_date} min={form.data.start_date || undefined} onChange={(e) => form.setData('end_date', e.target.value)} /></FormField>
                        </div>
                        {(form.errors as Record<string, string>).reexam && <p className="text-small text-destructive">{(form.errors as Record<string, string>).reexam}</p>}
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setOpen(false)}>Cancel</Button><Button type="submit" loading={form.processing}>Create re-exam</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

/** Where the result SMS to parents stands, with send now / don't send / send again. */
function ResultSmsCard({ sms, url, settingsUrl, messagesUrl }: { sms: ResultSms; url: string; settingsUrl: string; messagesUrl: string }) {
    const confirm = useConfirm();
    const post = (action: 'now' | 'cancel' | 'again') => router.post(url, { action }, { preserveScroll: true });
    const time = (iso: string) => new Date(iso).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
    const left = sms.students - sms.queued - sms.no_phone;
    let text: React.ReactNode;
    let actions: React.ReactNode = null;
    if (!sms.enabled) {
        text = sms.sms_on ? <>Parents are not sent results by SMS. Turn on “Result SMS” in <Link href={settingsUrl} className="font-medium underline">Settings → Notifications</Link>.</> : <>SMS is off, so parents are not sent results. Switch on SMS in <Link href={settingsUrl} className="font-medium underline">Settings → Notifications</Link> and set up an SMS phone or gateway in Communication.</>;
    } else if (sms.due_at) {
        text = <>Each parent gets their child's result by SMS at <b>{time(sms.due_at)}</b>. It is sent by the server, so you can close the website. Unpublish before then to stop it.</>;
        actions = <><Button size="sm" onClick={() => post('now')}><Send /> Send now</Button><Button size="sm" variant="outline" onClick={() => post('cancel')}>Don't send</Button></>;
    } else if (sms.queued > 0) {
        text = <>Result SMS sent to <b>{sms.queued}</b> {sms.queued === 1 ? 'parent' : 'parents'}{sms.last_at ? ` (${formatDate(sms.last_at)})` : ''}: {sms.delivered} sent, {sms.failed > 0 ? <span className="text-destructive">{sms.failed} failed</span> : '0 failed'}{sms.no_phone > 0 ? `, ${sms.no_phone} without a mobile number` : ''}. <Link href={messagesUrl} className="font-medium underline">See messages</Link></>;
        if (sms.changed) text = <>{text} <b className="text-amber-700">The result of {sms.changed} {sms.changed === 1 ? 'student was' : 'students were'} corrected after the SMS.</b></>;
        actions = <>
            {!!sms.changed && <Button size="sm" onClick={() => post('now')}><Send /> Send corrected result to {sms.changed} {sms.changed === 1 ? 'parent' : 'parents'}</Button>}
            {left > 0 && <Button size="sm" onClick={() => post('now')}><Send /> Send to {left} more</Button>}
            <Button size="sm" variant="outline" onClick={async () => { if (await confirm({ title: 'Send the result to every parent again?', description: 'Use this after correcting marks. Every parent gets a new SMS with the corrected result.', confirmText: 'Send again' })) post('again'); }}>Send again to everyone</Button>
        </>;
    } else {
        text = <>Result SMS was not sent to parents.</>;
        actions = <Button size="sm" onClick={() => post('now')}><Send /> Send result SMS now</Button>;
    }
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card px-4 py-3">
            <p className="flex min-w-0 flex-1 items-start gap-2 text-small"><MessageSquareText className="mt-0.5 size-4 shrink-0 text-primary" /><span>{text}</span></p>
            {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
        </div>
    );
}
