import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertCircle, Check, CloudOff, Loader2, Lock, MessageSquareText, Pencil } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { NativeSelect } from '@/components/form/native-select';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { sendJson, type HttpError } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Student = { id: number; name: string; admission_no: string; roll_no: number | null; section: string | null; marks: number | null; is_absent: boolean; remark: string | null; locked?: boolean };
type Props = {
    exam: { id: number; name: string; published: boolean; can_correct?: boolean };
    paper: { id: number; class: string | null; subject: string | null; total_marks: number; pass_marks: number; date: string | null };
    students: Student[];
    papers: { id: number; label: string }[];
    lockRule?: { mode: 'open' | 'same_day' | 'on_save'; grace: number; can_override: boolean };
};
type Row = { marks: string; is_absent: boolean; remark: string };
type Status = 'idle' | 'dirty' | 'saving' | 'saved' | 'error';

const toRow = (s: Student): Row => ({ marks: s.marks === null ? '' : String(Number(s.marks)), is_absent: s.is_absent, remark: s.remark ?? '' });

export default function MarksEntry({ exam, paper, students, papers, lockRule }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const examUrl = tenantUrl(slug, `exams/${exam.id}`);
    const saveUrl = `${examUrl}/papers/${paper.id}/marks`;
    useBreadcrumbs([{ title: 'Exams', href: tenantUrl(slug, 'exams') }, { title: exam.name, href: examUrl }, { title: `${paper.class} · ${paper.subject}` }]);
    // Published: locked, except the principal can correct after giving a reason (kept in the audit log).
    const [reason, setReason] = useState('');
    const [correcting, setCorrecting] = useState(false);
    const locked = exam.published && !correcting;
    // Before publishing: marks already saved may be locked (Settings → Record locking).
    const someLocked = !exam.published && students.some((s) => s.locked);
    const rowLocked = (s: Student) => locked || (!exam.published && !!s.locked && !correcting);
    const reasonRef = useRef('');
    reasonRef.current = reason;

    const [rows, setRows] = useState<Record<number, Row>>(() => Object.fromEntries(students.map((s) => [s.id, toRow(s)])));
    const [status, setStatus] = useState<Status>('idle');
    const [error, setError] = useState<string | null>(null);
    const [savedAt, setSavedAt] = useState<string | null>(null);
    const [showRemarks, setShowRemarks] = useState(() => students.some((s) => s.remark));
    const dirty = useRef<Set<number>>(new Set());
    const inputs = useRef<(HTMLInputElement | null)[]>([]);
    const timer = useRef<number | null>(null);
    const saving = useRef(false);
    const rowsRef = useRef(rows);
    rowsRef.current = rows;

    const invalid = useCallback((r: Row) => {
        if (r.is_absent || r.marks.trim() === '') return null;
        const n = Number(r.marks);
        if (!Number.isFinite(n)) return 'Not a number';
        if (n < 0 || n > paper.total_marks) return `0–${Number(paper.total_marks)}`;
        return null;
    }, [paper.total_marks]);

    const flush = useCallback(async () => {
        if (saving.current || locked) return;
        const ids = [...dirty.current].filter((id) => !invalid(rowsRef.current[id]));
        if (!ids.length) {
            setStatus(dirty.current.size ? 'error' : 'saved');
            if (dirty.current.size) setError('Fix the highlighted marks — they are not saved yet.');
            return;
        }
        saving.current = true;
        setStatus('saving');
        ids.forEach((id) => dirty.current.delete(id));
        try {
            const r = await sendJson<{ at: string }>(saveUrl, 'POST', { ...(exam.published || correcting ? { reason: reasonRef.current.trim() } : {}), entries: ids.map((id) => ({ student_id: id, marks: rowsRef.current[id].is_absent ? null : rowsRef.current[id].marks.trim() === '' ? null : rowsRef.current[id].marks.trim(), is_absent: rowsRef.current[id].is_absent, remark: rowsRef.current[id].remark.trim() || null })) });
            setSavedAt(r.at);
            setError(null);
            setStatus(dirty.current.size ? 'dirty' : 'saved');
        } catch (e) {
            ids.forEach((id) => dirty.current.add(id));
            setError((e as HttpError).message);
            setStatus('error');
        } finally {
            saving.current = false;
            if (dirty.current.size && !timer.current) timer.current = window.setTimeout(() => { timer.current = null; void flush(); }, 1500);
        }
    }, [saveUrl, invalid, locked, correcting, exam.published]);

    const update = (id: number, patch: Partial<Row>) => {
        if (locked || rowLocked(students.find((x) => x.id === id)!)) return;
        setRows((r) => ({ ...r, [id]: { ...r[id], ...patch } }));
        dirty.current.add(id);
        setStatus('dirty');
        if (timer.current) window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => { timer.current = null; void flush(); }, 900);
    };

    // Warn before leaving with unsaved marks; save when the tab is hidden.
    useEffect(() => {
        const before = (e: BeforeUnloadEvent) => { if (dirty.current.size) { e.preventDefault(); } };
        const hide = () => { if (document.visibilityState === 'hidden' && dirty.current.size) void flush(); };
        window.addEventListener('beforeunload', before);
        document.addEventListener('visibilitychange', hide);
        const off = router.on('before', (ev) => {
            if (dirty.current.size && ev.detail.visit.method === 'get' && !window.confirm('Some marks are not saved yet. Leave anyway?')) return false;
        });
        return () => { window.removeEventListener('beforeunload', before); document.removeEventListener('visibilitychange', hide); off(); };
    }, [flush]);

    const focus = (i: number) => {
        const el = inputs.current[Math.max(0, Math.min(students.length - 1, i))];
        el?.focus();
        el?.select();
    };
    const onKey = (e: KeyboardEvent<HTMLInputElement>, i: number, s: Student) => {
        if (e.key === 'Enter' || e.key === 'ArrowDown') { e.preventDefault(); focus(i + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); focus(i - 1); }
        else if ((e.key === 'a' || e.key === 'A') && !rowLocked(s)) { e.preventDefault(); update(s.id, { is_absent: !rows[s.id].is_absent, marks: '' }); }
    };

    const stats = useMemo(() => {
        const vals = students.map((s) => rows[s.id]).filter((r) => !r.is_absent && r.marks.trim() !== '' && !invalid(r)).map((r) => Number(r.marks));
        const absent = students.filter((s) => rows[s.id].is_absent).length;
        return { entered: vals.length + absent, absent, avg: vals.length ? vals.reduce((a, b) => a + b, 0) / vals.length : null, max: vals.length ? Math.max(...vals) : null, passed: vals.filter((v) => v >= paper.pass_marks).length };
    }, [rows, students, invalid, paper.pass_marks]);

    const statusEl = {
        idle: null,
        dirty: <span className="text-muted-foreground">Unsaved changes…</span>,
        saving: <span className="flex items-center gap-1 text-muted-foreground"><Loader2 className="size-3.5 animate-spin" /> Saving…</span>,
        saved: <span className="flex items-center gap-1 text-success"><Check className="size-3.5" /> All changes saved{savedAt ? ` · ${new Date(savedAt).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}` : ''}</span>,
        error: <span className="flex items-center gap-1 text-destructive"><CloudOff className="size-3.5" /> Not saved</span>,
    }[status];

    return (
        <>
            <Head title={`Marks · ${paper.class} · ${paper.subject}`} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-h2 font-semibold">{paper.subject} <span className="text-muted-foreground">· {paper.class}</span></h1>
                        <p className="text-small text-muted-foreground">{exam.name}{paper.date ? ` · ${formatDate(paper.date)}` : ''} · out of <b className="text-foreground">{Number(paper.total_marks)}</b> · pass {Number(paper.pass_marks)}</p>
                    </div>
                    {papers.length > 1 && (
                        <NativeSelect aria-label="Switch paper" className="w-full sm:w-64" value={paper.id} onChange={(e) => router.get(`${examUrl}/papers/${e.target.value}/marks`)}>
                            {papers.map((p) => <option key={p.id} value={p.id}>{p.label}</option>)}
                        </NativeSelect>
                    )}
                </div>

                {locked && exam.can_correct ? (
                    <div className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-small text-amber-950 dark:border-warning/40 dark:bg-warning/10 dark:text-warning">
                        <p className="flex items-center gap-2 font-medium"><Lock className="size-4" /> Results are published. As principal you can correct these marks.</p>
                        <p className="mt-1">Write the reason first. It is saved in the audit log with every change. The result is recalculated at once; parents whose child's result changes can be sent the corrected result from the exam page.</p>
                        <div className="mt-2 flex flex-wrap gap-2">
                            <Input aria-label="Reason for correcting marks" className="min-w-60 flex-1 bg-background" value={reason} maxLength={300} placeholder="e.g. Totalling mistake in Ahmed's English paper" onChange={(e) => setReason(e.target.value)} />
                            <Button disabled={reason.trim().length < 5} onClick={() => setCorrecting(true)}><Pencil /> Correct marks</Button>
                        </div>
                    </div>
                ) : locked ? (
                    <Alert><Lock /><AlertDescription>Results are published, so these marks are locked. Only the principal can correct them.</AlertDescription></Alert>
                ) : someLocked && !correcting && lockRule?.can_override ? (
                    <div className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-small text-amber-950 dark:border-warning/40 dark:bg-warning/10 dark:text-warning">
                        <p className="flex items-center gap-2 font-medium"><Lock className="size-4" /> Some marks are locked (Settings → Record locking). You can correct them.</p>
                        <p className="mt-1">Write the reason first. It is saved in the audit log with every change. Marks not entered yet can be typed as usual.</p>
                        <div className="mt-2 flex flex-wrap gap-2">
                            <Input aria-label="Reason for correcting locked marks" className="min-w-60 flex-1 bg-background" value={reason} maxLength={300} placeholder="e.g. Re-checked paper, 2 marks missed" onChange={(e) => setReason(e.target.value)} />
                            <Button disabled={reason.trim().length < 5} onClick={() => setCorrecting(true)}><Pencil /> Correct locked marks</Button>
                        </div>
                    </div>
                ) : someLocked && !correcting ? (
                    <Alert><Lock /><AlertDescription>Marks with a lock are saved and read-only{lockRule?.mode === 'same_day' ? ' (they could be changed on the day they were entered)' : ''}. Ask the principal or the school admin to correct them. Empty marks can still be entered.</AlertDescription></Alert>
                ) : correcting && !exam.published ? (
                    <Alert><Pencil /><AlertDescription>Correcting locked marks. Reason: “{reason.trim()}”. Changes save automatically.</AlertDescription></Alert>
                ) : correcting ? (
                    <Alert><Pencil /><AlertDescription>Correcting published marks. Reason: “{reason.trim()}”. Changes save automatically and the result is recalculated.</AlertDescription></Alert>
                ) : (
                    <p className="hidden text-small text-muted-foreground sm:block">Type marks and press <kbd className="rounded border px-1">Enter</kbd> or <kbd className="rounded border px-1">↓</kbd> for the next student. Press <kbd className="rounded border px-1">A</kbd> to mark absent. Changes save automatically.</p>
                )}
                {error && <Alert variant="destructive"><AlertCircle /><AlertDescription>{error}</AlertDescription></Alert>}

                <div className="sticky top-14 z-10 flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-background/95 px-3 py-2 text-small backdrop-blur">
                    <span className="flex flex-wrap gap-x-4 gap-y-1 tabular-nums">
                        <span><b>{stats.entered}</b>/{students.length} entered</span>
                        {stats.absent > 0 && <span>{stats.absent} absent</span>}
                        {stats.avg !== null && <span>avg {stats.avg.toFixed(1)}</span>}
                        {stats.max !== null && <span>highest {stats.max}</span>}
                        {stats.entered > 0 && <span>{stats.passed} passed</span>}
                    </span>
                    <span className="flex items-center gap-3">
                        {statusEl}
                        {!locked && (status === 'dirty' || status === 'error') && <Button size="sm" variant="outline" onClick={() => void flush()}>Save now</Button>}
                        <Button size="sm" variant="ghost" onClick={() => setShowRemarks((v) => !v)}><MessageSquareText /> {showRemarks ? 'Hide' : 'Remarks'}</Button>
                    </span>
                </div>

                {students.length === 0 ? (
                    <p className="rounded-lg border p-6 text-center text-muted-foreground">No active students are enrolled in {paper.class} for this session.</p>
                ) : (
                    <div className="overflow-hidden rounded-lg border">
                        <table className="w-full text-small">
                            <thead className="border-b bg-muted/40 text-left text-muted-foreground">
                                <tr><th className="w-12 px-3 py-2 font-medium">Roll</th><th className="px-3 py-2 font-medium">Student</th><th className="w-28 px-3 py-2 font-medium">Marks</th><th className="w-20 px-2 py-2 text-center font-medium">Absent</th>{showRemarks && <th className="hidden px-3 py-2 font-medium md:table-cell">Remark</th>}</tr>
                            </thead>
                            <tbody className="divide-y">
                                {students.map((s, i) => {
                                    const r = rows[s.id];
                                    const bad = invalid(r);
                                    const fail = !bad && !r.is_absent && r.marks.trim() !== '' && Number(r.marks) < paper.pass_marks;
                                    return (
                                        <tr key={s.id} className={cn(r.is_absent && 'bg-muted/40')}>
                                            <td className="px-3 py-1.5 tabular-nums text-muted-foreground">{s.roll_no ?? '—'}</td>
                                            <td className="px-3 py-1.5"><span className="inline-flex items-center gap-1 font-medium">{s.name}{!exam.published && s.locked && <Lock className="size-3 text-muted-foreground" aria-label="Locked" />}</span><span className="block text-xs text-muted-foreground">{s.admission_no}{s.section ? ` · ${s.section}` : ''}</span>
                                                {showRemarks && <Input className="mt-1 h-8 md:hidden" placeholder="Remark" value={r.remark} maxLength={150} disabled={rowLocked(s)} onChange={(e) => update(s.id, { remark: e.target.value })} />}
                                            </td>
                                            <td className="px-3 py-1.5">
                                                <Input ref={(el) => { inputs.current[i] = el; }} aria-label={`Marks for ${s.name}`} aria-invalid={!!bad} inputMode="decimal" autoComplete="off"
                                                    className={cn('h-9 w-20 text-right tabular-nums', bad && 'border-destructive focus-visible:ring-destructive/30', fail && 'text-destructive')}
                                                    value={r.is_absent ? '' : r.marks} placeholder={r.is_absent ? 'Abs' : ''} disabled={rowLocked(s) || r.is_absent}
                                                    onChange={(e) => update(s.id, { marks: e.target.value.replace(/[^0-9.]/g, '') })} onKeyDown={(e) => onKey(e, i, s)} onFocus={(e) => e.target.select()} />
                                                {bad && <span className="mt-0.5 block text-xs text-destructive">{bad}</span>}
                                            </td>
                                            <td className="px-2 py-1.5 text-center">
                                                <button type="button" disabled={rowLocked(s)} aria-pressed={r.is_absent} aria-label={`${s.name} absent`}
                                                    className={cn('h-8 w-12 rounded-md border text-xs font-medium transition-colors disabled:opacity-60', r.is_absent ? 'border-destructive/40 bg-destructive/10 text-destructive' : 'text-muted-foreground hover:bg-muted')}
                                                    onClick={() => { update(s.id, { is_absent: !r.is_absent, marks: '' }); if (r.is_absent) setTimeout(() => focus(i), 0); }}>
                                                    {r.is_absent ? 'Abs' : 'A'}
                                                </button>
                                            </td>
                                            {showRemarks && <td className="hidden px-3 py-1.5 md:table-cell"><Input className="h-9" placeholder="Optional" value={r.remark} maxLength={150} disabled={rowLocked(s)} onChange={(e) => update(s.id, { remark: e.target.value })} /></td>}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
                <div className="flex justify-between">
                    <Button variant="outline" asChild><Link href={examUrl}>Back to exam</Link></Button>
                </div>
            </div>
        </>
    );
}
