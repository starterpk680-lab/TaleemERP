import { Head, router, usePage } from '@inertiajs/react';
import { AlertCircle, BookCopy, Copy, Plus, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Row = { subject_id: number | ''; teacher_id: number | '' | null; total_marks_default: number; periods_per_week: number | '' | null };
type Props = {
    sessions: { id: number; name: string; is_current: boolean }[];
    classes: { id: number; name: string; subjects: number; unassigned: number }[];
    filters: { session: number | null; class: number | null };
    rows: Row[];
    subjects: { id: number; name: string; code: string }[];
    teachers: { id: number; name: string; designation: string | null; is_teacher: boolean }[];
    canEdit: boolean;
};

export default function ClassSubjects({ sessions, classes, filters, rows: initial, subjects, teachers, canEdit }: Props) {
    useBreadcrumbs([{ title: 'Academics' }, { title: 'Class subjects' }]);
    const { tenant, errors } = usePage().props;
    const base = tenantUrl(tenant?.slug ?? '', 'academics/class-subjects');
    const confirm = useConfirm();
    const [rows, setRows] = useState<Row[]>(initial);
    const [saving, setSaving] = useState(false);
    const [copyOpen, setCopyOpen] = useState(false);
    const [copyFrom, setCopyFrom] = useState<string>('');
    useEffect(() => setRows(initial), [initial]);
    const dirty = useMemo(() => JSON.stringify(rows) !== JSON.stringify(initial), [rows, initial]);
    const used = new Set(rows.map((r) => r.subject_id));
    const go = (q: Record<string, unknown>) => router.get(base, { ...filters, ...q }, { preserveState: true, preserveScroll: true, only: ['rows', 'filters', 'classes'] });
    const set = (i: number, patch: Partial<Row>) => setRows(rows.map((r, j) => (j === i ? { ...r, ...patch } : r)));
    const save = () =>
        router.put(base, { session_id: filters.session, class_id: filters.class, rows: rows.filter((r) => r.subject_id !== '').map((r) => ({ ...r, teacher_id: r.teacher_id || null, periods_per_week: r.periods_per_week || null })) }, { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) });
    const current = classes.find((c) => c.id === filters.class);

    if (sessions.length === 0 || classes.length === 0) {
        return (
            <>
                <Head title="Class subjects" />
                <PageHeader title="Class subjects" />
                <EmptyState icon={BookCopy} title={sessions.length === 0 ? 'Create a session first' : 'Add classes first'} description="Subjects are assigned to each class for a session." className="mt-6" />
            </>
        );
    }

    return (
        <>
            <Head title="Class subjects" />
            <div className="space-y-6">
                <PageHeader
                    title="Class subjects"
                    description="Choose the subjects each class studies this session and the teacher for each. These drive the timetable and, later, exams."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <NativeSelect aria-label="Session" value={filters.session ?? ''} onChange={(e) => go({ session: e.target.value })} className="w-48">
                                {sessions.map((s) => <option key={s.id} value={s.id}>{s.name}{s.is_current ? ' (current)' : ''}</option>)}
                            </NativeSelect>
                            {canEdit && sessions.length > 1 && <Button variant="outline" onClick={() => setCopyOpen(true)}><Copy /> Copy from session</Button>}
                        </div>
                    }
                />
                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[240px_1fr]">
                    <nav className="surface-card h-fit overflow-hidden p-1.5" aria-label="Classes">
                        {classes.map((c) => (
                            <button key={c.id} type="button" onClick={async () => (!dirty || (await confirm({ title: 'Discard unsaved changes?', description: `Changes to ${current?.name} are not saved yet.`, confirmText: 'Discard', tone: 'danger' }))) && go({ class: c.id })} className={cn('flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-small', c.id === filters.class ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')}>
                                <span className="font-medium">{c.name}</span>
                                <span className={cn('flex items-center gap-1 text-[12px]', c.id === filters.class ? 'text-primary-foreground/80' : 'text-muted-foreground')}>
                                    {c.unassigned > 0 && <AlertCircle className="size-3.5 text-warning" aria-label={`${c.unassigned} without teacher`} />}
                                    {c.subjects}
                                </span>
                            </button>
                        ))}
                    </nav>
                    <section className="surface-card p-4 sm:p-5">
                        <div className="mb-4 flex items-center justify-between gap-3">
                            <h2 className="font-heading text-h4">{current?.name}</h2>
                            {subjects.length === 0 && <span className="text-small text-muted-foreground">Add subjects first (Academics → Subjects).</span>}
                        </div>
                        <div className="hidden grid-cols-[1.4fr_1.4fr_100px_100px_40px] gap-2 px-1 pb-2 text-[12px] font-medium text-muted-foreground md:grid">
                            <span>Subject</span><span>Subject teacher</span><span>Total marks</span><span>Periods/week</span><span />
                        </div>
                        <div className="space-y-2">
                            {rows.map((r, i) => (
                                <div key={i} className="grid gap-2 rounded-lg border p-2 md:grid-cols-[1.4fr_1.4fr_100px_100px_40px] md:border-0 md:p-0">
                                    <NativeSelect aria-label="Subject" disabled={!canEdit} value={r.subject_id} onChange={(e) => set(i, { subject_id: e.target.value ? Number(e.target.value) : '' })}>
                                        <option value="">Choose subject…</option>
                                        {subjects.map((s) => <option key={s.id} value={s.id} disabled={used.has(s.id) && s.id !== r.subject_id}>{s.name} ({s.code})</option>)}
                                    </NativeSelect>
                                    <NativeSelect aria-label="Teacher" disabled={!canEdit} value={r.teacher_id ?? ''} onChange={(e) => set(i, { teacher_id: e.target.value ? Number(e.target.value) : '' })} className={cn(!r.teacher_id && 'text-muted-foreground')}>
                                        <option value="">No teacher yet</option>
                                        {teachers.map((t) => <option key={t.id} value={t.id}>{t.name}{t.designation ? ` · ${t.designation}` : ''}</option>)}
                                    </NativeSelect>
                                    <Input aria-label="Total marks" type="number" min={1} disabled={!canEdit} value={r.total_marks_default} onChange={(e) => set(i, { total_marks_default: Number(e.target.value) })} />
                                    <Input aria-label="Periods per week" type="number" min={0} disabled={!canEdit} value={r.periods_per_week ?? ''} onChange={(e) => set(i, { periods_per_week: e.target.value ? Number(e.target.value) : '' })} />
                                    {canEdit && <Button variant="ghost" size="icon" onClick={() => setRows(rows.filter((_, j) => j !== i))} aria-label="Remove subject"><Trash2 /></Button>}
                                </div>
                            ))}
                            {rows.length === 0 && <p className="rounded-lg border border-dashed p-6 text-center text-small text-muted-foreground">No subjects assigned to this class yet.</p>}
                        </div>
                        {Object.entries(errors).filter(([k]) => k.startsWith('rows')).slice(0, 1).map(([k, v]) => <p key={k} className="mt-2 text-small text-destructive">{v}</p>)}
                        {canEdit && (
                            <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                                <div className="flex gap-2">
                                    <Button variant="outline" size="sm" disabled={rows.length >= subjects.length} onClick={() => setRows([...rows, { subject_id: '', teacher_id: '', total_marks_default: 100, periods_per_week: '' }])}><Plus /> Add subject</Button>
                                    {rows.length === 0 && subjects.length > 0 && <Button variant="ghost" size="sm" onClick={() => setRows(subjects.map((s) => ({ subject_id: s.id, teacher_id: '', total_marks_default: 100, periods_per_week: '' })))}>Add all subjects</Button>}
                                </div>
                                <Button onClick={save} loading={saving} disabled={!dirty}>Save {current?.name}</Button>
                            </div>
                        )}
                    </section>
                </div>
            </div>
            <Dialog open={copyOpen} onOpenChange={setCopyOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Copy subjects from another session</DialogTitle>
                        <DialogDescription>Every class's subjects and teachers are copied into {sessions.find((s) => s.id === filters.session)?.name}. Existing assignments are kept.</DialogDescription>
                    </DialogHeader>
                    <FormField label="Copy from" htmlFor="cp_from">
                        <NativeSelect id="cp_from" value={copyFrom} onChange={(e) => setCopyFrom(e.target.value)}>
                            <option value="">Choose session…</option>
                            {sessions.filter((s) => s.id !== filters.session).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </NativeSelect>
                    </FormField>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCopyOpen(false)}>Cancel</Button>
                        <Button disabled={!copyFrom} onClick={() => router.post(`${base}/copy`, { from_session_id: copyFrom, to_session_id: filters.session }, { preserveScroll: true, onSuccess: () => setCopyOpen(false) })}>Copy</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
