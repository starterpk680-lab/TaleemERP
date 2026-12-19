import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Info } from 'lucide-react';
import { useMemo, type FormEvent } from 'react';
import { STATUS_STYLE } from '@/components/attendance/date-nav';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type St = 'present' | 'absent' | 'late' | 'leave';
type Props = {
    date: string; today: string;
    section: { id: number; label: string };
    period: { id: number; name: string | null; time: string; subject: string | null };
    students: { id: number; name: string; roll_no: number | null; status: St | null; daily: St | null }[];
    sheet: { by: string | null; at: string | null } | null;
    canMark: boolean; allowLate: boolean; mode: 'daily' | 'period' | 'both';
};

export default function PeriodTake(p: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'attendance/periods');
    useBreadcrumbs([{ title: 'Period attendance', href: `${base}?date=${p.date}` }, { title: `${p.section.label} · ${p.period.name ?? ''}` }]);
    const statuses: St[] = p.allowLate ? ['present', 'absent', 'late', 'leave'] : ['present', 'absent', 'leave'];
    // Start from the saved marks, else from the class teacher's daily register (absent/leave stay), else present.
    const form = useForm({ date: p.date, marks: Object.fromEntries(p.students.map((s) => [s.id, s.status ?? (s.daily === 'absent' || s.daily === 'leave' ? s.daily : 'present')])) as Record<number, St> });
    const counts = useMemo(() => { const c: Record<string, number> = { present: 0, absent: 0, late: 0, leave: 0 }; Object.values(form.data.marks).forEach((v) => c[v]++); return c; }, [form.data.marks]);
    const save = (e: FormEvent) => { e.preventDefault(); form.post(`${base}/${p.section.id}/${p.period.id}`); };
    const err = form.errors as Record<string, string>;

    return (
        <>
            <Head title={`${p.section.label} · ${p.period.name}`} />
            <form onSubmit={save} className="register-wide mx-auto max-w-3xl space-y-4 pb-24" noValidate>
                <div className="flex items-center gap-2">
                    <Button variant="ghost" size="icon" asChild><Link href={`${base}?date=${p.date}`} aria-label="Back"><ArrowLeft /></Link></Button>
                    <div>
                        <h1 className="text-h3 font-semibold">{p.section.label} · {p.period.subject ?? p.period.name}</h1>
                        <p className="text-small text-muted-foreground">{p.period.name} ({p.period.time}) · {formatDate(p.date)} · {p.students.length} students</p>
                    </div>
                </div>
                {p.sheet && <p className="text-small text-muted-foreground">Saved by {p.sheet.by} · {formatDate(p.sheet.at, true)}. You can update it today.</p>}
                {p.students.some((s) => s.daily) && !p.sheet && <Alert><Info /><AlertDescription>Students marked absent or on leave in today’s register are already set. Everyone else starts as present — tap anyone who is not in class.</AlertDescription></Alert>}
                {!p.canMark && <Alert><AlertDescription>Only the teacher of this period can mark it{p.date !== p.today ? ', and only on the same day' : ''}.</AlertDescription></Alert>}
                {(err.marks || err.date) && <Alert variant="destructive"><AlertDescription>{err.marks ?? err.date}</AlertDescription></Alert>}
                <ul className="register-list divide-y overflow-hidden rounded-xl border bg-card">
                    {p.students.map((s) => (
                        <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                            <span className="min-w-0 text-small"><span className="mr-2 text-muted-foreground tabular-nums">{s.roll_no ?? '—'}</span><span className="font-medium">{s.name}</span>{s.daily && s.daily !== 'present' && <span className="ml-2 text-xs text-muted-foreground">(register: {STATUS_STYLE[s.daily]?.label.toLowerCase()})</span>}</span>
                            <span className="flex gap-1" role="radiogroup" aria-label={`${s.name} status`}>
                                {statuses.map((st) => (
                                    <button key={st} type="button" role="radio" aria-checked={form.data.marks[s.id] === st} aria-label={STATUS_STYLE[st].label} disabled={!p.canMark}
                                        onClick={() => form.setData('marks', { ...form.data.marks, [s.id]: st })}
                                        className={cn('h-10 min-w-10 rounded-lg border px-2 text-sm font-semibold disabled:opacity-60', form.data.marks[s.id] === st ? STATUS_STYLE[st].on : 'bg-background text-muted-foreground hover:bg-muted')}>
                                        {STATUS_STYLE[st].short}
                                    </button>
                                ))}
                            </span>
                        </li>
                    ))}
                </ul>
                {p.canMark && (
                    <div className="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 px-4 py-3 backdrop-blur">
                        <div className="mx-auto flex max-w-3xl items-center justify-between gap-3">
                            <span className="flex gap-3 text-small tabular-nums">{statuses.map((st) => <span key={st}><b>{counts[st]}</b> {STATUS_STYLE[st].label.toLowerCase()}</span>)}</span>
                            <Button type="submit" loading={form.processing}>{p.sheet ? 'Update' : 'Save attendance'}</Button>
                        </div>
                    </div>
                )}
            </form>
        </>
    );
}
