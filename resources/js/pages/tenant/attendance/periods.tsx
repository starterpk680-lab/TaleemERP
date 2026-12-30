import { Head, Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2, Clock, Settings2, Timer } from 'lucide-react';
import { DateNav, STATUS_STYLE } from '@/components/attendance/date-nav';
import { EmptyState } from '@/components/empty-state';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Slot = { section_id: number; period_id: number; section: string | null; period: string | null; time: string; subject: string | null; teacher: string | null; mine: boolean; marked: { present: number; absent: number; late: number; leave: number } | null };
type Register = { section: string; periods: { sheet_id: number; name: string | null; subject: string | null; teacher: string | null }[]; students: { id: number; name: string; roll_no: number | null; daily: string | null; periods: Record<number, string | null> }[] };
type Missed = { date: string; student_id: number; student: string; section: string | null; period: string | null; subject: string | null; teacher: string | null };
type Props = { mode: 'daily' | 'period' | 'both'; tab: 'mark' | 'register' | 'missed'; date: string; today: string; workingDay: boolean; sections: { id: number; label: string }[]; sectionId: number | null; canReports: boolean; marksAll: boolean; slots: Slot[]; register: Register | null; missed: Missed[]; from: string | null; to: string | null };

const Dot = ({ s }: { s: string | null }) => s ? <span className={cn('inline-flex size-7 items-center justify-center rounded-md text-xs font-semibold', STATUS_STYLE[s]?.on)}>{STATUS_STYLE[s]?.short}</span> : <span className="text-muted-foreground">—</span>;

export default function Periods(p: Props) {
    useBreadcrumbs([{ title: 'Period attendance' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'attendance/periods');
    const go = (q: Record<string, unknown>) => router.get(base, { tab: p.tab, date: p.date, section: p.sectionId ?? undefined, ...q }, { preserveState: true, preserveScroll: true });
    const tabs: [Props['tab'], string][] = [['mark', p.marksAll ? 'Periods today' : 'My periods'], ...(p.canReports ? [['register', 'Section register'], ['missed', 'Missed classes']] as [Props['tab'], string][] : [])];

    return (
        <>
            <Head title="Period attendance" />
            <div className="space-y-5">
                <PageHeader title="Period attendance" description={p.mode === 'period' ? 'Each period’s teacher marks the class. The day’s register is filled in from the periods.' : 'The class teacher marks the day’s register; subject teachers mark their periods. “Missed classes” shows students who came to school but were not in a class.'}
                    actions={<DateNav date={p.date} today={p.today} onChange={(d) => go({ date: d })} />} />
                {p.mode === 'daily' && <Alert><Settings2 /><AlertDescription><span>Period attendance is off — this school uses one register a day. Change it in <Link href={tenantUrl(slug, 'settings#attendance')} className="font-medium underline">Settings → Attendance</Link>.</span></AlertDescription></Alert>}
                <div className="flex flex-wrap gap-1.5">{tabs.map(([k, l]) => <button key={k} type="button" onClick={() => go({ tab: k })} className={cn('rounded-full border px-3 py-1.5 text-small', p.tab === k ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted')}>{l}</button>)}</div>

                {p.tab === 'mark' && (<>
                    {p.marksAll && <NativeSelect aria-label="Section" className="w-56" value={p.sectionId ?? ''} onChange={(e) => go({ section: e.target.value || undefined })}><option value="">All sections</option>{p.sections.map((s) => <option key={s.id} value={s.id}>{s.label}</option>)}</NativeSelect>}
                    {!p.workingDay && <p className="text-small text-muted-foreground">{formatDate(p.date)} is not a working day.</p>}
                    {p.slots.length === 0 ? <EmptyState icon={Timer} title="No periods on the timetable" description={p.marksAll ? 'Nothing is scheduled for this day. Build the timetable in Academics → Timetable.' : 'You have no periods on the timetable for this day.'} /> : (
                        <ul className="divide-y overflow-hidden rounded-xl border bg-card">
                            {p.slots.map((s) => (
                                <li key={`${s.section_id}-${s.period_id}`}>
                                    <Link href={`${base}/${s.section_id}/${s.period_id}?date=${p.date}`} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 hover:bg-muted/40">
                                        <span className="flex items-center gap-3">
                                            {s.marked ? <CheckCircle2 className="size-5 text-success" /> : <Clock className="size-5 text-muted-foreground" />}
                                            <span><span className="block font-medium">{s.section} · {s.subject ?? '—'}</span><span className="block text-xs text-muted-foreground">{s.period} · {s.time}{p.marksAll && s.teacher ? ` · ${s.teacher}` : ''}</span></span>
                                        </span>
                                        <span className="text-small">{s.marked ? <span className="tabular-nums"><span className="text-destructive">{s.marked.absent} absent</span>{s.marked.late ? ` · ${s.marked.late} late` : ''}</span> : <Button size="sm" asChild><span>Mark</span></Button>}</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </>)}

                {p.tab === 'register' && (<>
                    <NativeSelect aria-label="Section" className="w-56" value={p.sectionId ?? ''} onChange={(e) => go({ section: e.target.value || undefined })}><option value="">Choose a section</option>{p.sections.map((s) => <option key={s.id} value={s.id}>{s.label}</option>)}</NativeSelect>
                    {p.register && (p.register.periods.length === 0 ? <p className="text-small text-muted-foreground">No periods marked for {p.register.section} on {formatDate(p.date)}.</p> : (
                        <div className="overflow-x-auto rounded-xl border bg-card">
                            <table className="w-full text-small">
                                <thead className="border-b bg-muted/40 text-left text-muted-foreground"><tr><th className="px-3 py-2 font-medium">Student</th><th className="px-2 py-2 text-center font-medium">Day</th>{p.register.periods.map((x) => <th key={x.sheet_id} className="px-2 py-2 text-center font-medium whitespace-nowrap">{x.name}<span className="block text-[11px] font-normal">{x.subject}</span></th>)}</tr></thead>
                                <tbody className="divide-y">{p.register.students.map((s) => <tr key={s.id}><td className="px-3 py-1.5"><span className="mr-2 text-muted-foreground tabular-nums">{s.roll_no ?? ''}</span>{s.name}</td><td className="px-2 py-1.5 text-center"><Dot s={s.daily} /></td>{p.register!.periods.map((x) => <td key={x.sheet_id} className="px-2 py-1.5 text-center"><Dot s={s.periods[x.sheet_id] ?? null} /></td>)}</tr>)}</tbody>
                            </table>
                        </div>
                    ))}
                </>)}

                {p.tab === 'missed' && (<>
                    <div className="flex flex-wrap items-center gap-2">
                        <Input type="date" aria-label="From" className="w-40" value={p.from ?? ''} onChange={(e) => go({ from: e.target.value, to: p.to })} />
                        <span className="text-small text-muted-foreground">to</span>
                        <Input type="date" aria-label="To" className="w-40" value={p.to ?? ''} max={p.today} onChange={(e) => go({ from: p.from, to: e.target.value })} />
                        <NativeSelect aria-label="Section" className="w-48" value={p.sectionId ?? ''} onChange={(e) => go({ section: e.target.value || undefined, from: p.from, to: p.to })}><option value="">All sections</option>{p.sections.map((s) => <option key={s.id} value={s.id}>{s.label}</option>)}</NativeSelect>
                    </div>
                    <p className="text-small text-muted-foreground">Students present in the day’s register but marked absent in a period.</p>
                    {p.missed.length === 0 ? <EmptyState icon={CheckCircle2} title="No missed classes" description="Nobody skipped a class in this period of time." /> : (
                        <div className="overflow-x-auto rounded-xl border bg-card">
                            <table className="w-full text-small">
                                <thead className="border-b bg-muted/40 text-left text-muted-foreground"><tr><th className="px-3 py-2 font-medium">Date</th><th className="px-3 py-2 font-medium">Student</th><th className="px-3 py-2 font-medium">Class</th><th className="px-3 py-2 font-medium">Period</th><th className="px-3 py-2 font-medium">Teacher</th></tr></thead>
                                <tbody className="divide-y">{p.missed.map((m, i) => <tr key={i}><td className="px-3 py-1.5 whitespace-nowrap">{formatDate(m.date)}</td><td className="px-3 py-1.5"><Link href={tenantUrl(slug, `students/${m.student_id}`)} className="hover:underline">{m.student}</Link></td><td className="px-3 py-1.5">{m.section}</td><td className="px-3 py-1.5">{m.period}{m.subject ? ` · ${m.subject}` : ''}</td><td className="px-3 py-1.5">{m.teacher ?? '—'}</td></tr>)}</tbody>
                            </table>
                        </div>
                    )}
                </>)}
            </div>
        </>
    );
}
