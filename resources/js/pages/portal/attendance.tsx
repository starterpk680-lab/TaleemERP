import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { PortalPage, type PortalProps } from '@/components/portal/portal-page';
import { Button } from '@/components/ui/button';
import { addDays } from '@/lib/dates';
import { cn } from '@/lib/utils';

type Totals = { present: number; absent: number; late: number; leave: number; total: number; percent: number | null };
type Props = PortalProps & { missedPeriods: { date: string; period: string | null; subject: string | null }[] | null; month: string; days: Record<string, { status: string; remark: string | null }>; monthTotals: Totals; sessionTotals: Totals | null; session: string | null; today: string };
const colors: Record<string, string> = { present: 'bg-success/15 text-success', absent: 'bg-destructive/15 text-destructive', late: 'bg-warning/20 text-amber-700', leave: 'bg-info/15 text-info' };
const shift = (m: string, d: number) => { const [y, mo] = m.split('-').map(Number); const dt = new Date(y, mo - 1 + d, 1); return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}`; };

export default function PortalAttendance({ month, days, monthTotals, sessionTotals, session, today, missedPeriods }: Props) {
    const first = `${month}-01`;
    const offset = (new Date(`${first}T00:00:00`).getDay() + 6) % 7;
    const count = new Date(Number(month.slice(0, 4)), Number(month.slice(5)), 0).getDate();
    const cells = [...Array(offset).fill(null), ...Array.from({ length: count }, (_, i) => addDays(first, i))];
    const label = new Date(`${first}T00:00:00`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
    const go = (m: string) => router.get(window.location.pathname, { month: m }, { preserveState: true, preserveScroll: true });
    const stat = (t: Totals) => [['Present', t.present + t.late, 'text-success'], ['Absent', t.absent, 'text-destructive'], ['Late', t.late, 'text-amber-700'], ['Leave', t.leave, 'text-info']] as const;

    return (
        <PortalPage title="Attendance">
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">{label}</p><p className="text-3xl font-semibold tabular-nums">{monthTotals.percent !== null ? `${monthTotals.percent}%` : '—'}</p><p className="mt-1 flex flex-wrap gap-3 text-xs">{stat(monthTotals).map(([l, v, c]) => <span key={l} className={c}>{l} {v}</span>)}</p></div>
                {sessionTotals && <div className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">Session {session} so far</p><p className="text-3xl font-semibold tabular-nums">{sessionTotals.percent !== null ? `${sessionTotals.percent}%` : '—'}</p><p className="mt-1 text-xs text-muted-foreground">{sessionTotals.present + sessionTotals.late} of {sessionTotals.total} school days present</p></div>}
            </div>
            <div className="rounded-xl border bg-card">
                <div className="flex items-center justify-between border-b px-2 py-1.5">
                    <Button size="icon" variant="ghost" aria-label="Previous month" onClick={() => go(shift(month, -1))}><ChevronLeft /></Button>
                    <span className="font-semibold">{label}</span>
                    <Button size="icon" variant="ghost" aria-label="Next month" disabled={shift(month, 1) > today.slice(0, 7)} onClick={() => go(shift(month, 1))}><ChevronRight /></Button>
                </div>
                <div className="grid grid-cols-7 gap-1 p-2 text-center text-xs">
                    {['M', 'T', 'W', 'T', 'F', 'S', 'S'].map((d, i) => <div key={i} className="py-1 font-medium text-muted-foreground">{d}</div>)}
                    {cells.map((d, i) => {
                        if (!d) return <div key={`e${i}`} />;
                        const r = days[d];
                        return (
                            <div key={d} title={r ? `${r.status}${r.remark ? ` — ${r.remark}` : ''}` : undefined} className={cn('flex aspect-square flex-col items-center justify-center rounded-lg text-small', r ? colors[r.status] : d > today ? 'text-muted-foreground/50' : 'text-muted-foreground', d === today && 'ring-2 ring-primary')}>
                                <span className="font-medium">{Number(d.slice(8))}</span>
                                {r && <span className="text-[9px] leading-none uppercase">{r.status === 'present' ? 'P' : r.status === 'absent' ? 'A' : r.status === 'late' ? 'L' : 'Lv'}</span>}
                            </div>
                        );
                    })}
                </div>
                <p className="border-t px-3 py-2 text-xs text-muted-foreground">P present · A absent · L late · Lv leave. Days without a colour were holidays or not marked.</p>
            </div>
            {missedPeriods && (
                <section className="rounded-xl border bg-card p-4">
                    <h2 className="mb-2 font-semibold">Classes missed in {label}</h2>
                    {missedPeriods.length === 0 ? <p className="text-small text-muted-foreground">No periods missed.</p> : <ul className="divide-y">{missedPeriods.map((m, i) => <li key={i} className="flex justify-between gap-2 py-2 text-small"><span>{m.subject ?? m.period}<span className="text-muted-foreground"> · {m.period}</span></span><span className="text-muted-foreground">{new Date(`${m.date}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}</span></li>)}</ul>}
                </section>
            )}
        </PortalPage>
    );
}
