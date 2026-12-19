import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Check, Clock, Lock, TriangleAlert, UserCheck } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { DateNav, STATUS_STYLE } from '@/components/attendance/date-nav';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Row = { id: number; name: string; employee_no: string; designation: string | null; is_teacher: boolean; status: string | null; check_in: string | null; check_out: string | null; remark: string | null; locked?: boolean };
type LockRule = { mode: 'open' | 'same_day' | 'on_save'; grace: number; can_override: boolean };
type Props = { date: string; today: string; workingDay: boolean; staff: Row[]; statuses: Record<string, string>; marked: boolean; canMark: boolean; lockRule?: LockRule };

export default function StaffAttendance({ date, today, workingDay, staff, statuses, marked, canMark, lockRule }: Props) {
    useBreadcrumbs([{ title: 'Attendance' }, { title: 'Staff' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'attendance/staff');
    const [times, setTimes] = useState(staff.some((s) => s.check_in || s.check_out));
    const form = useForm({ date, rows: Object.fromEntries(staff.map((s) => [s.id, { status: s.status, check_in: s.check_in ?? '', check_out: s.check_out ?? '', remark: s.remark ?? '' }])) as Record<number, { status: string | null; check_in: string; check_out: string; remark: string }> });
    const rows = form.data.rows;
    const set = (id: number, patch: Partial<(typeof rows)[number]>) => form.setData('rows', { ...rows, [id]: { ...rows[id], ...patch } });
    const counts = useMemo(() => { const c: Record<string, number> = { none: 0 }; staff.forEach((s) => { const k = rows[s.id]?.status ?? 'none'; c[k] = (c[k] ?? 0) + 1; }); return c; }, [rows, staff]);
    const err = form.errors as Record<string, string>;
    const [reason, setReason] = useState('');
    const canOverride = lockRule?.can_override ?? false;
    const editable = (s: Row) => canMark && (!s.locked || canOverride);
    const lockedChanged = staff.filter((s) => { const r = rows[s.id]; return s.locked && r && (r.status !== s.status || (r.check_in || '') !== (s.check_in || '') || (r.check_out || '') !== (s.check_out || '') || (r.remark || '') !== (s.remark || '')); }).length;
    const anyLocked = staff.some((s) => s.locked);

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ date: d.date, rows: Object.fromEntries(Object.entries(d.rows).map(([id, r]) => [id, { status: r.status, check_in: times && r.check_in ? r.check_in : null, check_out: times && r.check_out ? r.check_out : null, remark: r.remark || null }])), ...(lockedChanged ? { reason } : {}) }));
        form.post(url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Staff attendance" />
            <form onSubmit={save} className="register-wide mx-auto max-w-4xl space-y-4" noValidate>
                <PageHeader title="Staff attendance" description={marked ? `Marked for ${formatDate(date)} — you can still correct it.` : `Not marked yet for ${formatDate(date)}.`} actions={<DateNav date={date} today={today} onChange={(d) => router.get(url, { date: d }, { preserveScroll: true })} />} />
                {!workingDay && <Alert><TriangleAlert className="size-4" /><AlertDescription>Not a working day in Settings → School day.</AlertDescription></Alert>}
                {(err.rows || err.date || err.locked || err.reason) && <Alert variant="destructive"><AlertDescription>{err.rows ?? err.date ?? err.locked ?? err.reason}</AlertDescription></Alert>}
                {anyLocked && <Alert><Lock className="size-4" /><AlertDescription>{canOverride ? 'Some entries are locked (Settings → Record locking). You can correct them; give a reason, it is kept in the audit log.' : 'Some entries are locked (Settings → Record locking). Ask the principal or the school admin to correct them.'}</AlertDescription></Alert>}

                {staff.length === 0 ? (
                    <EmptyState icon={UserCheck} title="No active staff" description="Add staff under People → Staff first." />
                ) : (
                    <>
                        {canMark && (
                            <div className="flex flex-wrap items-center gap-3">
                                <Button type="button" variant="outline" size="sm" onClick={() => form.setData('rows', Object.fromEntries(staff.map((s) => [s.id, editable(s) ? { ...rows[s.id], status: 'present' } : rows[s.id]])))}><Check /> Mark all present</Button>
                                <label className="ml-auto flex items-center gap-2 text-small"><Switch checked={times} onCheckedChange={setTimes} /> <Clock className="size-4 text-muted-foreground" /> Record check-in / check-out</label>
                            </div>
                        )}
                        <ul className="register-list divide-y overflow-hidden rounded-xl border bg-card">
                            {staff.map((s) => {
                                const r = rows[s.id];
                                return (
                                    <li key={s.id} className={cn('grid gap-2 p-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:px-4', r?.status === 'absent' && 'bg-destructive/5')}>
                                        <div className="min-w-0">
                                            <p className="flex items-center gap-1.5 truncate font-medium">{s.name}{s.locked && <Lock className="size-3.5 shrink-0 text-muted-foreground" aria-label="Locked" />}</p>
                                            <p className="text-small text-muted-foreground">{s.employee_no}{s.designation ? ` · ${s.designation}` : ''}{s.is_teacher ? ' · Teacher' : ''}</p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <div className="flex gap-1" role="radiogroup" aria-label={`Attendance for ${s.name}`}>
                                                {Object.keys(statuses).map((st) => (
                                                    <button key={st} type="button" role="radio" aria-checked={r?.status === st} aria-label={statuses[st]} title={statuses[st]} disabled={!editable(s)} onClick={() => set(s.id, { status: st })}
                                                        className={cn('h-10 min-w-10 rounded-lg border px-2 text-sm font-semibold transition-colors disabled:cursor-not-allowed', r?.status === st ? STATUS_STYLE[st].on : 'bg-background text-muted-foreground hover:bg-muted disabled:opacity-60')}>
                                                        {STATUS_STYLE[st].short}
                                                    </button>
                                                ))}
                                            </div>
                                            {times && (
                                                <div className="flex items-center gap-1">
                                                    <Input type="time" aria-label={`Check-in for ${s.name}`} disabled={!editable(s)} value={r?.check_in ?? ''} onChange={(e) => set(s.id, { check_in: e.target.value })} className="h-10 w-28" />
                                                    <Input type="time" aria-label={`Check-out for ${s.name}`} disabled={!editable(s)} value={r?.check_out ?? ''} onChange={(e) => set(s.id, { check_out: e.target.value })} className={cn('h-10 w-28', err[`rows.${s.id}.check_out`] && 'border-destructive')} />
                                                </div>
                                            )}
                                        </div>
                                        {err[`rows.${s.id}.check_out`] && <p className="text-small text-destructive sm:col-span-2">{err[`rows.${s.id}.check_out`]}</p>}
                                    </li>
                                );
                            })}
                        </ul>
                        {canMark && (
                            <div className="sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-2 rounded-t-xl border bg-background/95 p-3 shadow-lg backdrop-blur">
                                <p className="text-small tabular-nums">{Object.entries(statuses).map(([k, l]) => (counts[k] ? `${counts[k]} ${l.toLowerCase()}` : null)).filter(Boolean).join(' · ') || 'Nobody marked yet'}{counts.none > 0 && <span className="text-muted-foreground"> · {counts.none} left</span>}</p>
                                {lockedChanged > 0 && <Input value={reason} onChange={(e) => setReason(e.target.value)} placeholder={`Reason for changing ${lockedChanged} locked ${lockedChanged === 1 ? 'entry' : 'entries'} (required)`} className="w-full sm:order-first" aria-invalid={!!err.reason} />}
                                <Button type="submit" loading={form.processing} disabled={counts.none > 0 || (lockedChanged > 0 && reason.trim().length < 5)}><Check /> Save staff attendance</Button>
                            </div>
                        )}
                    </>
                )}
            </form>
        </>
    );
}
