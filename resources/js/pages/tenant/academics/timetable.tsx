import { Head, router, usePage } from '@inertiajs/react';
import { CalendarDays, Eraser, Printer, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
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

type Entry = { id: number; day: number; period_id: number; subject_id: number | null; teacher_id: number | null; room: string | null; subject: string | null; code: string | null; teacher: string | null; section: string | null };
type Period = { id: number; name: string; starts_at: string; ends_at: string; is_break: boolean };
type Props = {
    sessions: { id: number; name: string; is_current: boolean }[];
    sections: { id: number; label: string; class_id: number }[];
    teachers: { id: number; name: string; designation: string | null; is_teacher: boolean }[];
    filters: { session: number | null; section: number | null; teacher: number | null; mode: 'section' | 'teacher' };
    periods: Period[];
    days: Record<string, string>;
    entries: Entry[];
    classSubjects: { subject_id: number; name: string; code: string; teacher_id: number | null; periods_per_week: number | null }[];
    busy: { teacher_id: number; day: number; period_id: number; where: string | null }[];
    canEdit: boolean;
};

const PALETTE = ['bg-primary/10 text-primary', 'bg-secondary/10 text-secondary', 'bg-amber-500/12 text-amber-700 dark:text-amber-300', 'bg-info/10 text-info', 'bg-rose-500/10 text-rose-700 dark:text-rose-300', 'bg-success/10 text-success', 'bg-violet-500/10 text-violet-700 dark:text-violet-300', 'bg-cyan-500/10 text-cyan-700 dark:text-cyan-300'];

export default function Timetable(p: Props) {
    useBreadcrumbs([{ title: 'Academics' }, { title: 'Timetable' }]);
    const { tenant, errors } = usePage().props;
    const base = tenantUrl(tenant?.slug ?? '', 'academics/timetable');
    const confirm = useConfirm();
    const [cell, setCell] = useState<{ day: number; period: Period } | null>(null);
    const [draft, setDraft] = useState({ subject_id: '', teacher_id: '', room: '' });
    const [saving, setSaving] = useState(false);
    const days = Object.entries(p.days).map(([d, name]) => ({ d: Number(d), name }));
    const todayIso = ((new Date().getDay() + 6) % 7) + 1;
    const [mobileDay, setMobileDay] = useState<number>(days.some((x) => x.d === todayIso) ? todayIso : days[0]?.d ?? 1);
    const at = useMemo(() => new Map(p.entries.map((e) => [`${e.day}-${e.period_id}`, e])), [p.entries]);
    const colour = useMemo(() => new Map(p.classSubjects.map((s, i) => [s.subject_id, PALETTE[i % PALETTE.length]])), [p.classSubjects]);
    const placed = useMemo(() => p.entries.reduce<Record<number, number>>((acc, e) => (e.subject_id ? { ...acc, [e.subject_id]: (acc[e.subject_id] ?? 0) + 1 } : acc), {}), [p.entries]);
    const go = (q: Record<string, string | number | null | undefined>) => router.get(base, q as never, { preserveState: true, preserveScroll: true });

    const busyAt = (day: number, periodId: number) => new Map(p.busy.filter((b) => b.day === day && b.period_id === periodId).map((b) => [b.teacher_id, b.where]));
    const openCell = (day: number, period: Period) => {
        if (!p.canEdit || period.is_break) return;
        const e = at.get(`${day}-${period.id}`);
        setDraft({ subject_id: e?.subject_id?.toString() ?? '', teacher_id: e?.teacher_id?.toString() ?? '', room: e?.room ?? '' });
        setCell({ day, period });
    };
    const submit = (clear = false) => {
        router.put(base, { session_id: p.filters.session, section_id: p.filters.section, day_of_week: cell!.day, period_id: cell!.period.id, subject_id: clear ? null : draft.subject_id || null, teacher_id: clear ? null : draft.teacher_id || null, room: clear ? null : draft.room || null }, {
            preserveScroll: true, only: ['entries', 'busy', 'errors'], onStart: () => setSaving(true), onFinish: () => setSaving(false), onSuccess: () => setCell(null),
        });
    };
    const clearAll = async () => {
        if (await confirm({ title: 'Clear the whole timetable for this section?', description: 'Every lesson for this section in this session is removed.', confirmText: 'Clear timetable', tone: 'danger' }))
            router.post(`${base}/clear`, { session_id: p.filters.session, section_id: p.filters.section }, { preserveScroll: true });
    };
    const printUrl = `${base}/print?session=${p.filters.session ?? ''}&${p.filters.mode === 'teacher' ? `teacher=${p.filters.teacher}` : `section=${p.filters.section}`}`;
    const cellBusy = cell ? busyAt(cell.day, cell.period.id) : new Map();
    const selectedTeacherBusy = draft.teacher_id ? cellBusy.get(Number(draft.teacher_id)) : undefined;

    if (p.sessions.length === 0 || p.periods.length === 0 || p.sections.length === 0) {
        const missing = p.sessions.length === 0 ? ['a session', 'academics/sessions'] : p.sections.length === 0 ? ['classes and sections', 'academics/classes'] : ['the periods of the school day', 'academics/periods'];
        return (
            <>
                <Head title="Timetable" />
                <PageHeader title="Timetable" />
                <EmptyState icon={CalendarDays} className="mt-6" title={`Set up ${missing[0]} first`} description="The timetable is built from sessions, sections, periods and class subjects." action={<Button asChild><a href={tenantUrl(tenant?.slug ?? '', missing[1])}>Go there</a></Button>} />
            </>
        );
    }

    const Cell = ({ day, period }: { day: number; period: Period }) => {
        if (period.is_break) return <div className="flex h-full min-h-16 items-center justify-center rounded-lg bg-muted/60 text-[12px] text-muted-foreground italic">{period.name}</div>;
        const e = at.get(`${day}-${period.id}`);
        const body = e ? (
            <div className={cn('h-full rounded-lg p-2 text-left', e.subject_id ? colour.get(e.subject_id) ?? PALETTE[0] : 'bg-muted')}>
                <p className="truncate text-small font-semibold">{e.subject ?? '—'}</p>
                <p className="truncate text-[11.5px] opacity-80">{p.filters.mode === 'teacher' ? e.section : e.teacher ?? 'No teacher'}</p>
                {e.room && <p className="truncate text-[11px] opacity-70">Room {e.room}</p>}
            </div>
        ) : (
            <div className={cn('flex h-full items-center justify-center rounded-lg border border-dashed text-[12px] text-muted-foreground', p.canEdit && 'group-hover:border-primary group-hover:text-primary')}>{p.canEdit ? '+ Add' : ''}</div>
        );
        return p.canEdit ? <button type="button" onClick={() => openCell(day, period)} className="group block h-full min-h-16 w-full" aria-label={`${p.days[day]} ${period.name}`}>{body}</button> : <div className="h-full min-h-16">{body}</div>;
    };

    return (
        <>
            <Head title="Timetable" />
            <div className="space-y-5">
                <PageHeader
                    title="Timetable"
                    description={p.filters.mode === 'teacher' ? 'A teacher’s week across all classes.' : 'Click a slot to place a lesson. A teacher can never be in two classes at the same time.'}
                    actions={<>
                        <Button variant="outline" asChild><a href={printUrl} target="_blank" rel="noreferrer"><Printer /> Print</a></Button>
                        {p.canEdit && p.entries.length > 0 && <Button variant="ghost" onClick={clearAll}><Eraser /> Clear</Button>}
                    </>}
                />
                <div className="surface-card flex flex-col gap-3 p-3 sm:flex-row sm:flex-wrap sm:items-center">
                    <div className="flex rounded-lg bg-muted p-0.5">
                        <button type="button" onClick={() => go({ session: p.filters.session, section: p.sections[0]?.id })} className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-small font-medium', p.filters.mode === 'section' ? 'bg-card shadow-sm' : 'text-muted-foreground')}><CalendarDays className="size-4" /> Class</button>
                        <button type="button" onClick={() => p.teachers[0] && go({ session: p.filters.session, teacher: p.teachers[0].id })} disabled={p.teachers.length === 0} className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-small font-medium', p.filters.mode === 'teacher' ? 'bg-card shadow-sm' : 'text-muted-foreground')}><Users className="size-4" /> Teacher</button>
                    </div>
                    <NativeSelect aria-label="Session" value={p.filters.session ?? ''} onChange={(e) => go({ session: e.target.value, section: p.filters.section, teacher: p.filters.teacher })} className="sm:w-48">
                        {p.sessions.map((s) => <option key={s.id} value={s.id}>{s.name}{s.is_current ? ' (current)' : ''}</option>)}
                    </NativeSelect>
                    {p.filters.mode === 'section' ? (
                        <NativeSelect aria-label="Section" value={p.filters.section ?? ''} onChange={(e) => go({ session: p.filters.session, section: e.target.value })} className="sm:w-56">
                            {p.sections.map((s) => <option key={s.id} value={s.id}>{s.label}</option>)}
                        </NativeSelect>
                    ) : (
                        <NativeSelect aria-label="Teacher" value={p.filters.teacher ?? ''} onChange={(e) => go({ session: p.filters.session, teacher: e.target.value })} className="sm:w-56">
                            {p.teachers.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
                        </NativeSelect>
                    )}
                </div>

                {p.filters.mode === 'section' && p.classSubjects.length > 0 && (
                    <div className="flex flex-wrap gap-2">
                        {p.classSubjects.map((s) => {
                            const n = placed[s.subject_id] ?? 0;
                            const target = s.periods_per_week;
                            return (
                                <span key={s.subject_id} className={cn('rounded-full px-2.5 py-1 text-[12px] font-medium', colour.get(s.subject_id))}>
                                    {s.name} · {n}{target ? `/${target}` : ''}{target && n < target ? '' : ''}
                                </span>
                            );
                        })}
                    </div>
                )}
                {p.filters.mode === 'section' && p.classSubjects.length === 0 && (
                    <p className="rounded-lg border border-warning/30 bg-warning/10 p-3 text-small">No subjects are assigned to this class for this session yet. Add them on <a className="font-medium text-primary underline" href={tenantUrl(tenant?.slug ?? '', 'academics/class-subjects')}>Class subjects</a> to place lessons.</p>
                )}

                {/* Desktop grid: days × periods */}
                <div className="surface-card hidden overflow-x-auto p-3 md:block">
                    <div className="grid min-w-[760px] gap-1.5" style={{ gridTemplateColumns: `96px repeat(${p.periods.length}, minmax(96px, 1fr))` }}>
                        <div />
                        {p.periods.map((per) => (
                            <div key={per.id} className="px-1 pb-1 text-center">
                                <p className="text-[12px] font-semibold">{per.name}</p>
                                <p className="text-[11px] text-muted-foreground">{per.starts_at}–{per.ends_at}</p>
                            </div>
                        ))}
                        {days.map(({ d, name }) => (
                            <div key={d} className="contents">
                                <div className="flex items-center text-small font-semibold">{name}</div>
                                {p.periods.map((per) => <Cell key={per.id} day={d} period={per} />)}
                            </div>
                        ))}
                    </div>
                </div>

                {/* Mobile: one day at a time */}
                <div className="space-y-3 md:hidden">
                    <div className="flex gap-1 overflow-x-auto rounded-xl bg-muted p-1" role="tablist" aria-label="Day">
                        {days.map(({ d, name }) => (
                            <button key={d} type="button" role="tab" aria-selected={mobileDay === d} onClick={() => setMobileDay(d)} className={cn('flex-1 rounded-lg px-2.5 py-1.5 text-small font-medium whitespace-nowrap', mobileDay === d ? 'bg-card shadow-sm' : 'text-muted-foreground')}>
                                {name.slice(0, 3)}
                            </button>
                        ))}
                    </div>
                    {days.filter(({ d }) => d === mobileDay).map(({ d, name }) => (
                        <section key={d} className="surface-card p-3">
                            <h3 className="mb-2 font-heading font-semibold">{name}</h3>
                            <div className="space-y-1.5">
                                {p.periods.map((per) => (
                                    <div key={per.id} className="grid grid-cols-[72px_1fr] items-stretch gap-2">
                                        <div className="py-1 text-[12px] text-muted-foreground"><span className="block font-medium text-foreground">{per.is_break ? '' : per.name}</span>{per.starts_at}</div>
                                        <Cell day={d} period={per} />
                                    </div>
                                ))}
                            </div>
                        </section>
                    ))}
                </div>
            </div>

            <Dialog open={cell !== null} onOpenChange={(o) => !o && setCell(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{cell && `${p.days[cell.day]} · ${cell.period.name}`}</DialogTitle>
                        <DialogDescription>{cell && `${cell.period.starts_at}–${cell.period.ends_at} · ${p.sections.find((s) => s.id === p.filters.section)?.label}`}</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4">
                        <FormField label="Subject" htmlFor="tt_subject">
                            <NativeSelect id="tt_subject" value={draft.subject_id} onChange={(e) => {
                                const cs = p.classSubjects.find((s) => s.subject_id === Number(e.target.value));
                                setDraft({ ...draft, subject_id: e.target.value, teacher_id: cs?.teacher_id ? String(cs.teacher_id) : draft.teacher_id });
                            }}>
                                <option value="">Choose subject…</option>
                                {p.classSubjects.map((s) => <option key={s.subject_id} value={s.subject_id}>{s.name}</option>)}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Teacher" htmlFor="tt_teacher" error={errors.teacher_id ?? (selectedTeacherBusy ? `Busy: teaching ${selectedTeacherBusy} at this time.` : undefined)}>
                            <NativeSelect id="tt_teacher" value={draft.teacher_id} onChange={(e) => setDraft({ ...draft, teacher_id: e.target.value })}>
                                <option value="">No teacher</option>
                                {p.teachers.map((t) => {
                                    const where = cellBusy.get(t.id);
                                    return <option key={t.id} value={t.id} disabled={Boolean(where)}>{t.name}{where ? ` — busy (${where})` : ''}</option>;
                                })}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Room (optional)" htmlFor="tt_room"><Input id="tt_room" value={draft.room} maxLength={40} onChange={(e) => setDraft({ ...draft, room: e.target.value })} /></FormField>
                    </div>
                    <DialogFooter className="sm:justify-between">
                        {at.get(cell ? `${cell.day}-${cell.period.id}` : '') ? <Button variant="ghost" className="text-destructive" onClick={() => submit(true)} disabled={saving}><Eraser /> Clear slot</Button> : <span />}
                        <div className="flex gap-2"><Button variant="outline" onClick={() => setCell(null)}>Cancel</Button><Button onClick={() => submit()} loading={saving} disabled={!draft.subject_id && !draft.teacher_id || Boolean(selectedTeacherBusy)}>Save</Button></div>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
