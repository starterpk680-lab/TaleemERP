import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Check, Flame, History, Lock, MessageSquare, TriangleAlert } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { DateNav, STATUS_STYLE } from '@/components/attendance/date-nav';
import { NativeSelect } from '@/components/form/native-select';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Status = 'present' | 'absent' | 'late' | 'leave';
type Student = { id: number; name: string; roll_no: number | null; admission_no: string; father_name: string | null; photo: string | null; status: Status | null; remark: string | null; recent: Record<string, Status>; month_absent: number; streak: number };
type Props = {
    date: string; today: string; workingDay: boolean; inSession: boolean; section: { id: number; name: string; class: string | null }; students: Student[]; recentDays: string[];
    sheet: { locked: boolean; by: string | null; at: string | null; updated_at: string | null } | null;
    edits: { id: number; student: string | null; from: string | null; to: string; reason: string; by: string | null; at: string | null }[];
    can: { mark: boolean; editLocked: boolean }; mode: 'daily' | 'period' | 'both'; allowLate: boolean; lockAfterSubmit: boolean; lockRule?: { mode: 'open' | 'same_day' | 'on_save'; grace: number; can_override: boolean }; otherSections: { id: number; label: string }[];
};

export default function TakeAttendance(p: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'attendance');
    const title = `${p.section.class ?? ''} ${p.section.name}`.trim();
    useBreadcrumbs([{ title: 'Attendance', href: `${base}?date=${p.date}` }, { title }]);
    const statuses: Status[] = p.allowLate ? ['present', 'absent', 'late', 'leave'] : ['present', 'absent', 'leave'];
    const locked = p.sheet?.locked ?? false;
    const editable = p.can.mark && p.inSession && p.mode !== 'period';
    const [remarkFor, setRemarkFor] = useState<number | null>(null);

    const form = useForm({
        date: p.date,
        marks: Object.fromEntries(p.students.map((s) => [s.id, { status: s.status, remark: s.remark ?? '' }])) as Record<number, { status: Status | null; remark: string }>,
        reason: '',
    });
    const marks = form.data.marks;
    const set = (id: number, patch: Partial<{ status: Status; remark: string }>) => form.setData('marks', { ...marks, [id]: { ...marks[id], ...patch } });
    const markAll = (st: Status) => form.setData('marks', Object.fromEntries(p.students.map((s) => [s.id, { ...marks[s.id], status: st }])));
    const counts = useMemo(() => {
        const c: Record<string, number> = { present: 0, absent: 0, late: 0, leave: 0, none: 0 };
        p.students.forEach((s) => c[marks[s.id]?.status ?? 'none']++);
        return c;
    }, [marks, p.students]);
    const changed = p.sheet ? p.students.filter((s) => s.status !== marks[s.id]?.status).length : 0;

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, marks: Object.fromEntries(Object.entries(d.marks).map(([id, m]) => [id, { status: m.status, remark: m.remark || null }])) }));
        form.post(`${base}/sections/${p.section.id}`, { preserveScroll: true, onError: (errs) => { if (errs.reason) document.getElementById('reason')?.focus(); } });
    };
    const goDate = (d: string) => router.get(`${base}/sections/${p.section.id}`, { date: d }, { preserveScroll: true });

    return (
        <>
            <Head title={`Attendance · ${title}`} />
            <form onSubmit={save} className="register-wide mx-auto max-w-3xl space-y-4" noValidate>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-2">
                        <Button variant="ghost" size="icon" asChild><Link href={`${base}?date=${p.date}`} aria-label="Back to all sections"><ArrowLeft /></Link></Button>
                        <div>
                            <h1 className="text-h3 font-semibold">{title}</h1>
                            <p className="text-small text-muted-foreground">{formatDate(p.date)} · {p.students.length} students</p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {p.otherSections.length > 1 && (
                            <NativeSelect aria-label="Switch section" value={p.section.id} onChange={(e) => router.get(`${base}/sections/${e.target.value}`, { date: p.date })} className="w-40">
                                {p.otherSections.map((s) => <option key={s.id} value={s.id}>{s.label}</option>)}
                            </NativeSelect>
                        )}
                        <DateNav date={p.date} today={p.today} onChange={goDate} />
                    </div>
                </div>

                {p.mode === 'period' && <Alert><AlertDescription><span>This school takes attendance in every period. This day’s register is filled in automatically from the periods (present if the student was in any period). <Link href={`${base}/periods?date=${p.date}`} className="font-medium underline">Period attendance</Link></span></AlertDescription></Alert>}
                {!p.inSession && <Alert variant="destructive"><AlertDescription>This date is outside the current academic session.</AlertDescription></Alert>}
                {!p.workingDay && <Alert><TriangleAlert className="size-4" /><AlertDescription>Not a working day in Settings → School day. Mark only if school was open.</AlertDescription></Alert>}
                {p.sheet && (
                    <Alert>
                        {locked ? <Lock className="size-4" /> : <Check className="size-4" />}
                        <AlertDescription>
                            Marked{p.sheet.by ? ` by ${p.sheet.by}` : ''}{p.sheet.at ? ` at ${formatDate(p.sheet.at, true)}` : ''}.{' '}
                            {locked ? (p.can.editLocked ? 'It is locked — your changes need a reason and are recorded.' : 'It is locked. Ask the principal or the school admin to correct it.') : 'You can still change it.'}
                        </AlertDescription>
                    </Alert>
                )}
                {(form.errors as Record<string, string>).marks && <Alert variant="destructive"><AlertDescription>{(form.errors as Record<string, string>).marks}</AlertDescription></Alert>}
                {(form.errors as Record<string, string>).date && <Alert variant="destructive"><AlertDescription>{(form.errors as Record<string, string>).date}</AlertDescription></Alert>}

                {editable && p.students.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => markAll('present')}><Check /> Mark all present</Button>
                        {counts.none > 0 && counts.none < p.students.length && <Button type="button" variant="ghost" size="sm" onClick={() => form.setData('marks', Object.fromEntries(p.students.map((s) => [s.id, { ...marks[s.id], status: marks[s.id]?.status ?? 'present' }])))}>Rest present</Button>}
                        <span className="ml-auto text-small text-muted-foreground">Tap P / A{p.allowLate ? ' / L' : ''} / Lv for each student</span>
                    </div>
                )}

                {p.students.length === 0 ? (
                    <SectionCard title="No students"><p className="text-small text-muted-foreground">There are no active students in this section on this date.</p></SectionCard>
                ) : (
                    <ul className="register-list divide-y overflow-hidden rounded-xl border bg-card">
                        {p.students.map((s) => {
                            const m = marks[s.id];
                            return (
                                <li key={s.id} className={cn('p-3 sm:px-4', m?.status === 'absent' && 'bg-destructive/5')}>
                                    <div className="flex items-center gap-3">
                                        <span className="w-7 shrink-0 text-center text-small font-medium tabular-nums text-muted-foreground">{s.roll_no ?? '–'}</span>
                                        {s.photo ? <img src={s.photo} alt="" className="size-10 shrink-0 rounded-full object-cover" /> : <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 font-semibold text-primary">{s.name.charAt(0)}</span>}
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium">{s.name}</p>
                                            <div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-small text-muted-foreground">
                                                {p.recentDays.length > 0 && (
                                                    <span className="inline-flex items-center gap-0.5" title="Previous days (oldest → newest)">
                                                        {p.recentDays.map((d) => {
                                                            const st = s.recent[d];
                                                            return <span key={d} title={`${formatDate(d)}: ${st ? STATUS_STYLE[st].label : 'not marked'}`} className={cn('flex size-4 items-center justify-center rounded-[3px] text-[9px] font-bold text-white', st ? STATUS_STYLE[st].dot : 'bg-muted')}>{st ? STATUS_STYLE[st].short.charAt(0) : ''}</span>;
                                                        })}
                                                    </span>
                                                )}
                                                {s.streak >= 2 && <span className="inline-flex items-center gap-0.5 rounded-full bg-destructive/10 px-1.5 font-medium text-destructive"><Flame className="size-3" /> absent {s.streak} days in a row</span>}
                                                {s.month_absent > 0 && s.streak < 2 && <span>{s.month_absent} absent this month</span>}
                                            </div>
                                        </div>
                                    </div>
                                    <div className="mt-2 flex items-center gap-1.5 pl-10 sm:pl-[5.25rem]" role="radiogroup" aria-label={`Attendance for ${s.name}`}>
                                        {statuses.map((st) => (
                                            <button key={st} type="button" role="radio" aria-checked={m?.status === st} aria-label={STATUS_STYLE[st].label} disabled={!editable}
                                                onClick={() => set(s.id, { status: st })}
                                                className={cn('h-11 min-w-11 flex-1 rounded-lg border text-sm font-semibold transition-colors sm:max-w-20 disabled:cursor-not-allowed', m?.status === st ? STATUS_STYLE[st].on : 'bg-background text-muted-foreground hover:bg-muted disabled:opacity-60')}>
                                                {STATUS_STYLE[st].short}
                                            </button>
                                        ))}
                                        {editable && <Button type="button" variant="ghost" size="icon" className={cn('size-11', m?.remark && 'text-primary')} onClick={() => setRemarkFor(remarkFor === s.id ? null : s.id)} aria-label={`Note for ${s.name}`}><MessageSquare /></Button>}
                                    </div>
                                    {(remarkFor === s.id || (m?.remark && !editable)) && (
                                        <div className="mt-2 pl-10 sm:pl-[5.25rem]">
                                            {editable ? <Input autoFocus value={m?.remark ?? ''} maxLength={150} placeholder="Note, e.g. sick, informed by father" onChange={(e) => set(s.id, { remark: e.target.value })} /> : <p className="text-small text-muted-foreground">Note: {m?.remark}</p>}
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}

                {p.edits.length > 0 && (
                    <SectionCard title="Changes after submission" description="Recorded automatically and cannot be edited.">
                        <ul className="divide-y text-small">
                            {p.edits.map((e) => <li key={e.id} className="py-2"><p><History className="mr-1 inline size-3.5 text-muted-foreground" /><b>{e.student}</b>: {e.from ? STATUS_STYLE[e.from]?.label : '—'} → {STATUS_STYLE[e.to]?.label} · {e.reason}</p><p className="text-muted-foreground">{e.by} · {e.at ? formatDate(e.at, true) : ''}</p></li>)}
                        </ul>
                    </SectionCard>
                )}

                {editable && p.students.length > 0 && (
                    <div className="sticky bottom-0 z-10 space-y-2 rounded-t-xl border bg-background/95 p-3 shadow-lg backdrop-blur">
                        {locked && changed > 0 && <Input id="reason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder={`Reason for changing ${changed} submitted ${changed === 1 ? 'entry' : 'entries'} (required)`} aria-invalid={!!form.errors.reason} className={cn(form.errors.reason && 'border-destructive')} />}
                        {form.errors.reason && <p className="text-small text-destructive">{form.errors.reason}</p>}
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-small tabular-nums"><span className="text-success">{counts.present} P</span> · <span className="text-destructive">{counts.absent} A</span>{p.allowLate && <> · <span className="text-amber-700 dark:text-warning">{counts.late} L</span></>} · <span className="text-info">{counts.leave} Lv</span>{counts.none > 0 && <span className="text-muted-foreground"> · {counts.none} left</span>}</p>
                            <Button type="submit" loading={form.processing} disabled={counts.none > 0 || (!!p.sheet && changed === 0 && !form.isDirty)}>
                                <Check /> {p.sheet ? 'Save changes' : p.lockAfterSubmit ? 'Submit attendance' : 'Save attendance'}
                            </Button>
                        </div>
                        {!p.sheet && p.lockAfterSubmit && !p.can.editLocked && <p className="text-small text-muted-foreground">{p.lockRule?.mode === 'same_day' ? 'You can change it until midnight today. After that, only the principal or the school admin can.' : `You can fix mistakes for ${p.lockRule?.grace ?? 10} minutes after submitting. After that, only the principal or the school admin can change it.`}</p>}
                    </div>
                )}
            </form>
        </>
    );
}
