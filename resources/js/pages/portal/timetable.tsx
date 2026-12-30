import { EmptyState } from '@/components/empty-state';
import { PortalPage, type PortalProps } from '@/components/portal/portal-page';
import { cn } from '@/lib/utils';
import { CalendarDays } from 'lucide-react';
import { useState } from 'react';

type Entry = { day: number; period_id: number; period: string | null; time: string; subject: string | null; teacher: string | null; room: string | null };
type Props = PortalProps & { entries: Entry[]; periods: { id: number; name: string; time: string; is_break: boolean }[]; days: number[]; today: number };
const dayNames = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

export default function PortalTimetable({ entries, periods, days, today }: Props) {
    const [day, setDay] = useState(days.includes(today) ? today : days[0] ?? 1);
    const at = (d: number, p: number) => entries.find((e) => e.day === d && e.period_id === p);
    return (
        <PortalPage title="Timetable" description="Weekly class schedule.">
            {entries.length === 0 ? <EmptyState icon={CalendarDays} title="No timetable yet" description="The school has not published the timetable for this class." /> : (
                <>
                    <div className="flex gap-1 overflow-x-auto md:hidden">{days.map((d) => <button key={d} type="button" onClick={() => setDay(d)} className={cn('shrink-0 rounded-full border px-3 py-1.5 text-small', day === d ? 'border-primary bg-primary text-primary-foreground' : '')}>{dayNames[d].slice(0, 3)}</button>)}</div>
                    <ul className="divide-y rounded-xl border bg-card md:hidden">
                        {periods.map((p) => { const e = at(day, p.id); return (
                            <li key={p.id} className={cn('flex justify-between gap-3 px-4 py-2.5 text-small', p.is_break && 'bg-muted/40 text-muted-foreground')}>
                                <span>{p.is_break ? p.name : <><b>{e?.subject ?? '—'}</b>{e?.teacher && <span className="block text-xs text-muted-foreground">{e.teacher}{e.room ? ` · ${e.room}` : ''}</span>}</>}</span>
                                <span className="shrink-0 text-muted-foreground tabular-nums">{p.time}</span>
                            </li>
                        ); })}
                    </ul>
                    <div className="hidden overflow-x-auto rounded-xl border bg-card md:block">
                        <table className="w-full text-small">
                            <thead className="border-b bg-muted/40 text-muted-foreground"><tr><th className="px-3 py-2 text-left font-medium">Period</th>{days.map((d) => <th key={d} className={cn('px-3 py-2 text-left font-medium', d === today && 'text-primary')}>{dayNames[d]}</th>)}</tr></thead>
                            <tbody className="divide-y">
                                {periods.map((p) => (
                                    <tr key={p.id} className={cn(p.is_break && 'bg-muted/40')}>
                                        <td className="px-3 py-2 whitespace-nowrap"><b>{p.name}</b><span className="block text-xs text-muted-foreground">{p.time}</span></td>
                                        {days.map((d) => { const e = at(d, p.id); return <td key={d} className={cn('px-3 py-2', d === today && 'bg-primary/5')}>{p.is_break ? <span className="text-muted-foreground">Break</span> : e ? <><span className="font-medium">{e.subject}</span>{e.teacher && <span className="block text-xs text-muted-foreground">{e.teacher}</span>}</> : <span className="text-muted-foreground">—</span>}</td>; })}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}
        </PortalPage>
    );
}
