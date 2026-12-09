import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { STATUS_STYLE } from '@/components/attendance/date-nav';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Tab = 'daily' | 'register' | 'students' | 'sections' | 'staff';
type Filters = { date: string; month: string; from: string; to: string; section: number | null; class: number | null; below: number | null };
type Totals = { present: number; absent: number; late: number; leave: number; total: number; percent: number | null };
type Grid = { label: string; month: string; session?: string | null; daysTaken: number; days: { date: string; day: number; dow: string; taken: boolean; working: boolean }[]; rows: (Totals & { id: number; name: string; admission_no: string; roll_no?: number | null; designation?: string | null; half_day?: number; left?: boolean; marks: Record<string, string> })[] };
type Props = {
    tab: Tab; filters: Filters; classes: { id: number; name: string; sections: { id: number; name: string }[] }[]; can: { students: boolean; staff: boolean };
    data: any; // eslint-disable-line @typescript-eslint/no-explicit-any -- shape depends on the tab
};

const TABS: { key: Tab; label: string; staff?: boolean }[] = [
    { key: 'daily', label: 'Daily summary' }, { key: 'register', label: 'Monthly register' }, { key: 'students', label: 'Student-wise %' }, { key: 'sections', label: 'Section-wise %' }, { key: 'staff', label: 'Staff monthly', staff: true },
];
const pct = (v: number | null | undefined) => (v === null || v === undefined ? '—' : `${v}%`);
const low = (v: number | null | undefined) => v !== null && v !== undefined && v < 75;

export default function AttendanceReports({ tab, filters, classes, data, can }: Props) {
    useBreadcrumbs([{ title: 'Attendance' }, { title: 'Reports' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'attendance/reports');
    const [f, setF] = useState<Filters>(filters);
    const params = (extra: Record<string, unknown> = {}) => {
        const q = new URLSearchParams();
        Object.entries({ tab, ...f, ...extra }).forEach(([k, v]) => { if (v !== null && v !== undefined && v !== '') q.set(k, String(v)); });
        return q.toString();
    };
    const go = (next: Partial<Filters> & { tab?: Tab } = {}) => router.get(url, Object.fromEntries(Object.entries({ tab, ...f, ...next }).filter(([, v]) => v !== null && v !== '')), { preserveScroll: true });
    const cls = classes.find((c) => c.id === f.class) ?? classes.find((c) => c.sections.some((s) => s.id === f.section));
    const exportBtns = (print?: boolean) => (
        <div className="flex flex-wrap gap-2">
            {print && <Button variant="outline" size="sm" asChild><a href={`${url}/print?${params()}`} target="_blank" rel="noopener"><Printer /> Print (A4)</a></Button>}
            <Button variant="outline" size="sm" asChild><a href={`${url}?${params({ export: 'xlsx' })}`}><Download /> Excel</a></Button>
            <Button variant="ghost" size="sm" asChild><a href={`${url}?${params({ export: 'csv' })}`}>CSV</a></Button>
        </div>
    );
    const sectionPicker = (allowAll: boolean) => (
        <>
            <FormField label="Class" htmlFor="r_class"><NativeSelect id="r_class" value={cls?.id ?? ''} onChange={(e) => { const c = classes.find((x) => x.id === Number(e.target.value)); setF({ ...f, class: c?.id ?? null, section: c && c.sections.length === 1 && !allowAll ? c.sections[0].id : null }); }}><option value="">{allowAll ? 'All classes' : 'Choose class'}</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
            <FormField label="Section" htmlFor="r_section"><NativeSelect id="r_section" value={f.section ?? ''} disabled={!cls} onChange={(e) => setF({ ...f, section: e.target.value ? Number(e.target.value) : null })}><option value="">{allowAll ? 'All sections' : '—'}</option>{cls?.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
        </>
    );
    const range = (
        <>
            <FormField label="From" htmlFor="r_from"><Input id="r_from" type="date" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} /></FormField>
            <FormField label="To" htmlFor="r_to"><Input id="r_to" type="date" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} /></FormField>
        </>
    );
    const month = <FormField label="Month" htmlFor="r_month"><Input id="r_month" type="month" value={f.month} onChange={(e) => setF({ ...f, month: e.target.value })} /></FormField>;
    const show = <div className="flex items-end"><Button type="button" onClick={() => go()}>Show</Button></div>;

    return (
        <>
            <Head title="Attendance reports" />
            <div className="space-y-6">
                <PageHeader title="Attendance reports" description="Present and late count as attended; leave and absent do not. Below 75% is shown in red." />
                <nav className="-mx-1 flex gap-1 overflow-x-auto px-1" aria-label="Report">
                    {TABS.filter((t) => (t.staff ? can.staff : can.students)).map((t) => (
                        <Link key={t.key} href={`${url}?tab=${t.key}`} preserveScroll className={cn('rounded-lg px-3 py-1.5 text-small whitespace-nowrap', tab === t.key ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted')}>{t.label}</Link>
                    ))}
                </nav>

                {tab === 'daily' && (
                    <>
                        <Filters>
                            <FormField label="Date" htmlFor="r_date"><Input id="r_date" type="date" value={f.date} onChange={(e) => setF({ ...f, date: e.target.value })} /></FormField>
                            {show}
                        </Filters>
                        <SectionCard title={`Sections · ${formatDate(data.date)}`} actions={exportBtns()}>
                            <Table head={['Class', 'Status', 'Present', 'Absent', 'Late', 'Leave', '%', 'By']} rows={data.sections.map((r: any) => [r.label, r.taken ? 'Marked' : <span className="text-destructive">Not marked</span>, r.present, r.absent, r.late, r.leave, <Pct v={r.percent} />, r.by ?? '—'])} />
                        </SectionCard>
                        <SectionCard title={`Absent & on leave (${data.absentees.length})`} description="Parent mobile is the main contact on the student’s profile.">
                            {data.absentees.length === 0 ? <p className="text-small text-muted-foreground">Nobody absent on marked sections.</p> : (
                                <Table head={['Student', 'Class', 'Status', 'Days', 'Parent mobile', 'Note']} rows={data.absentees.map((r: any) => [
                                    <Link key="n" href={tenantUrl(slug, `students/${r.student_id}`)} className="font-medium hover:underline">{r.name}</Link>, r.class, STATUS_STYLE[r.status]?.label,
                                    r.status === 'absent' && r.days ? <span className={cn(r.days >= 3 && 'font-semibold text-destructive')}>{r.days}{r.days > 1 ? ' in a row' : ''}</span> : '—',
                                    r.phone ? <a key="p" className="hover:underline" href={`tel:${r.phone.replace(/[^\d+]/g, '')}`}>{r.phone}</a> : '—', r.remark ?? '',
                                ])} />
                            )}
                        </SectionCard>
                    </>
                )}

                {tab === 'register' && (
                    <>
                        <Filters>{sectionPicker(false)}{month}{show}</Filters>
                        {!data ? <p className="text-small text-muted-foreground">Choose a class and section, then Show.</p> : <GridCard data={data as Grid} actions={exportBtns(true)} short={(s) => STATUS_STYLE[s]?.short} />}
                    </>
                )}

                {tab === 'students' && (
                    <>
                        <Filters>
                            {sectionPicker(true)}{range}
                            <FormField label="Only below" htmlFor="r_below"><NativeSelect id="r_below" value={f.below ?? ''} onChange={(e) => setF({ ...f, below: e.target.value ? Number(e.target.value) : null })}><option value="">Everyone</option>{[90, 80, 75, 60, 50].map((v) => <option key={v} value={v}>{v}%</option>)}</NativeSelect></FormField>
                            {show}
                        </Filters>
                        <SectionCard title={`Students (${data.rows.length}) · ${formatDate(data.from)} – ${formatDate(data.to)}`} actions={exportBtns()}>
                            <Table head={['Student', 'Class', 'Roll', 'P', 'A', 'L', 'Lv', 'Days', '%']} rows={data.rows.map((r: any) => [<Link key="n" href={tenantUrl(slug, `students/${r.id}`)} className="font-medium hover:underline">{r.name}</Link>, r.class, r.roll_no ?? '—', r.present, r.absent, r.late, r.leave, r.total, <Pct v={r.percent} />])} />
                        </SectionCard>
                    </>
                )}

                {tab === 'sections' && (
                    <>
                        <Filters>{range}{show}</Filters>
                        <SectionCard title={`Sections · ${formatDate(data.from)} – ${formatDate(data.to)}`} description={`${data.working} working days in this period (up to today).`} actions={exportBtns()}>
                            <Table head={['Class', 'Days marked', 'Present', 'Absent', 'Late', 'Leave', '%']} rows={data.rows.map((r: any) => [r.label, <span key="d" className={cn(r.days < r.working && 'text-amber-700 dark:text-warning')}>{r.days} / {r.working}</span>, r.present, r.absent, r.late, r.leave, <Pct v={r.percent} />])} />
                        </SectionCard>
                    </>
                )}

                {tab === 'staff' && (
                    <>
                        <Filters>{month}{show}</Filters>
                        <GridCard data={data as Grid} actions={exportBtns(true)} staff short={(s) => STATUS_STYLE[s]?.short} />
                    </>
                )}
            </div>
        </>
    );
}

function Filters({ children }: { children: ReactNode }) {
    return <div className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-5">{children}</div>;
}

function Pct({ v }: { v: number | null }) {
    return <b className={cn('tabular-nums', low(v) && 'text-destructive')}>{pct(v)}</b>;
}

function Table({ head, rows }: { head: string[]; rows: ReactNode[][] }) {
    if (rows.length === 0) return <p className="text-small text-muted-foreground">No records.</p>;
    return (
        <div className="-mx-2 overflow-x-auto px-2">
            <table className="w-full text-small">
                <thead><tr className="text-left text-muted-foreground">{head.map((h, i) => <th key={h} className={cn('py-2 pr-3 font-medium whitespace-nowrap', i > 0 && 'text-right first:text-left')}>{h}</th>)}</tr></thead>
                <tbody className="divide-y">{rows.map((r, i) => <tr key={i}>{r.map((c, j) => <td key={j} className={cn('py-2 pr-3', j > 0 && typeof c !== 'string' ? 'text-right tabular-nums' : j > 0 ? 'text-right' : '')}>{c}</td>)}</tr>)}</tbody>
            </table>
        </div>
    );
}

function GridCard({ data, actions, staff = false, short }: { data: Grid; actions: ReactNode; staff?: boolean; short: (s: string) => string | undefined }) {
    const tone: Record<string, string> = { absent: 'text-destructive font-bold', late: 'text-amber-700 dark:text-warning font-semibold', leave: 'text-info', half_day: 'text-primary' };
    return (
        <SectionCard title={`${data.label} · ${new Date(`${data.month}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' })}`} description={`${data.daysTaken} days marked${data.session ? ` · Session ${data.session}` : ''}.`} actions={actions}>
            {data.rows.length === 0 ? <p className="text-small text-muted-foreground">No records.</p> : (
                <div className="-mx-2 overflow-x-auto px-2">
                    <table className="text-[11px]">
                        <thead>
                            <tr className="text-muted-foreground">
                                <th className="sticky left-0 z-10 min-w-40 bg-card py-1 pr-2 text-left font-medium">Name</th>
                                {data.days.map((d) => <th key={d.date} className={cn('w-6 px-0.5 py-1 text-center font-medium', !d.working && 'bg-muted/60')}>{d.day}<span className="block text-[9px] font-normal">{d.dow.charAt(0)}</span></th>)}
                                <th className="px-1.5">P</th><th className="px-1.5">A</th><th className="px-1.5">L</th>{staff && <th className="px-1.5">H</th>}<th className="px-1.5">Lv</th><th className="px-1.5">%</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {data.rows.map((r) => (
                                <tr key={r.id}>
                                    <td className={cn('sticky left-0 z-10 bg-card py-1 pr-2 whitespace-nowrap', r.left && 'text-muted-foreground line-through')}>{!staff && r.roll_no ? <span className="mr-1 text-muted-foreground">{r.roll_no}.</span> : null}{r.name}</td>
                                    {data.days.map((d) => { const m = r.marks[d.date]; return <td key={d.date} className={cn('px-0.5 py-1 text-center', !d.working && 'bg-muted/60', m && tone[m])}>{m ? short(m) : ''}</td>; })}
                                    <td className="px-1.5 text-center tabular-nums">{r.present}</td><td className="px-1.5 text-center tabular-nums">{r.absent}</td><td className="px-1.5 text-center tabular-nums">{r.late}</td>{staff && <td className="px-1.5 text-center tabular-nums">{r.half_day}</td>}<td className="px-1.5 text-center tabular-nums">{r.leave}</td>
                                    <td className="px-1.5 text-center"><Pct v={r.percent} /></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </SectionCard>
    );
}
