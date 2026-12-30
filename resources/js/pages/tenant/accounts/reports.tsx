/* eslint-disable @typescript-eslint/no-explicit-any -- report payloads differ per tab */
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Tab = 'collection' | 'pending' | 'defaulters' | 'expenses' | 'income' | 'summary';
type Filters = { from: string; to: string; group: string; class: number | null; days: number; min: number };
type Props = { tab: Tab; filters: Filters; data: any; classes: { id: number; name: string }[]; can: { fees: boolean; accounts: boolean } };

const TABS: { key: Tab; label: string; perm: 'fees' | 'accounts' }[] = [
    { key: 'collection', label: 'Collection', perm: 'fees' }, { key: 'pending', label: 'Pending fees', perm: 'fees' }, { key: 'defaulters', label: 'Defaulters', perm: 'fees' },
    { key: 'expenses', label: 'Expenses', perm: 'accounts' }, { key: 'income', label: 'Income', perm: 'accounts' }, { key: 'summary', label: 'Financial summary', perm: 'accounts' },
];
const label = (k: string) => (/^\d{4}-\d{2}$/.test(k) ? new Date(`${k}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' }) : /^\d{4}-\d{2}-\d{2}$/.test(k) ? formatDate(k) : k);

export default function FinanceReports({ tab, filters, data, classes, can }: Props) {
    useBreadcrumbs([{ title: 'Accounts' }, { title: 'Finance reports' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'accounts/reports');
    const [f, setF] = useState<Filters>(filters);
    const params = (extra: Record<string, unknown> = {}) => new URLSearchParams(Object.entries({ tab, ...f, ...extra }).filter(([, v]) => v !== null && v !== '' && v !== undefined).map(([k, v]) => [k, String(v)])).toString();
    const show = () => router.get(`${url}?${params()}`, {}, { preserveScroll: true });
    const exportBtns = <div className="flex gap-2"><Button variant="outline" size="sm" asChild><a href={`${url}?${params({ export: 'xlsx' })}`}><Download /> Excel</a></Button><Button variant="ghost" size="sm" asChild><a href={`${url}?${params({ export: 'csv' })}`}>CSV</a></Button></div>;
    const range = <><FormField label="From" htmlFor="fr_from"><Input id="fr_from" type="date" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} /></FormField><FormField label="To" htmlFor="fr_to"><Input id="fr_to" type="date" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} /></FormField></>;
    const classPick = <FormField label="Class" htmlFor="fr_class"><NativeSelect id="fr_class" value={f.class ?? ''} onChange={(e) => setF({ ...f, class: e.target.value ? Number(e.target.value) : null })}><option value="">All classes</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>;
    const stu = (s: any) => s ? <Link href={tenantUrl(slug, `students/${s.id}#fees`)} className="font-medium hover:underline">{s.name}<span className="block text-small font-normal text-muted-foreground">{s.admission_no}{s.father_name ? ` · ${s.father_name}` : ''}</span></Link> : '—';

    return (
        <>
            <Head title="Finance reports" />
            <div className="space-y-6">
                <PageHeader title="Finance reports" description="Reversed receipts and cancelled invoices are left out of totals." />
                <nav className="-mx-1 flex gap-1 overflow-x-auto px-1" aria-label="Report">
                    {TABS.filter((t) => can[t.perm]).map((t) => <Link key={t.key} href={`${url}?tab=${t.key}`} preserveScroll className={cn('rounded-lg px-3 py-1.5 text-small whitespace-nowrap', tab === t.key ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted')}>{t.label}</Link>)}
                </nav>

                <div className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-5">
                    {tab === 'collection' && <>{range}<FormField label="Group by" htmlFor="fr_g"><NativeSelect id="fr_g" value={f.group} onChange={(e) => setF({ ...f, group: e.target.value })}><option value="day">Day</option><option value="month">Month</option><option value="year">Year</option></NativeSelect></FormField></>}
                    {tab === 'pending' && classPick}
                    {tab === 'defaulters' && <>{classPick}<FormField label="Overdue for at least" htmlFor="fr_d"><NativeSelect id="fr_d" value={f.days} onChange={(e) => setF({ ...f, days: Number(e.target.value) })}>{[0, 15, 30, 60, 90].map((d) => <option key={d} value={d}>{d === 0 ? 'Any overdue' : `${d} days`}</option>)}</NativeSelect></FormField><FormField label="Minimum balance (Rs)" htmlFor="fr_min"><Input id="fr_min" type="number" min={0} value={f.min} onChange={(e) => setF({ ...f, min: Number(e.target.value) })} /></FormField></>}
                    {['expenses', 'income', 'summary'].includes(tab) && range}
                    <div className="flex items-end"><Button onClick={show}>Show</Button></div>
                </div>

                {tab === 'collection' && (
                    <>
                        <Tiles items={[['Collected', formatMoney(data.total)], ['Receipts', String(data.count)], ['Discounts given', formatMoney(data.discount)], ['Reversed (not counted)', formatMoney(data.reversed)]]} />
                        <div className="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-2">
                            <SectionCard title="By method"><Simple rows={data.methods.map((m: any) => [m.method, formatMoney(m.amount)])} /></SectionCard>
                            <SectionCard title="By class"><Simple rows={data.byClass.map((m: any) => [m.name, formatMoney(m.amount)])} /></SectionCard>
                        </div>
                        <SectionCard title="Collection" actions={exportBtns}><Table head={['Period', 'Receipts', 'Discount', 'Collected']} rows={data.rows.map((r: any) => [label(r.key), r.count, formatMoney(r.discount), <b key="a">{formatMoney(r.amount)}</b>])} /></SectionCard>
                    </>
                )}

                {tab === 'pending' && (
                    <>
                        <Tiles items={[['Total pending', formatMoney(data.total)], ['Of which overdue', formatMoney(data.overdue)]]} />
                        <SectionCard title="By class"><Table head={['Class', 'Students', 'Pending']} rows={data.byClass.map((r: any) => [r.name, r.students, formatMoney(r.amount)])} /></SectionCard>
                        <SectionCard title={`Open invoices (${data.rows.length})`} actions={exportBtns}><Table head={['Student', 'Class', 'For', 'Due', 'Balance']} rows={data.rows.map((r: any) => [stu(r.student), r.class, <Link key="t" href={tenantUrl(slug, `fees/invoices/${r.id}`)} className="hover:underline">{r.title}</Link>, <span key="d" className={r.overdue ? 'text-destructive' : ''}>{formatDate(r.due_date)}</span>, <b key="b">{formatMoney(r.balance)}</b>])} /></SectionCard>
                    </>
                )}

                {tab === 'defaulters' && (
                    <SectionCard title={`Defaulters (${data.rows.length}) · ${formatMoney(data.total)}`} description="Students with fees overdue. Use the message button on the Collect fee screen to remind parents." actions={exportBtns}>
                        <Table head={['Student', 'Class', 'Parent mobile', 'Unpaid', 'Oldest due', 'Balance']} rows={data.rows.map((r: any) => [stu(r.student), r.class, r.phone ? <a key="p" href={`tel:${r.phone.replace(/[^\d+]/g, '')}`} className="hover:underline">{r.phone}</a> : '—', r.invoices, formatDate(r.oldest), <b key="b" className="text-destructive">{formatMoney(r.balance)}</b>])} />
                    </SectionCard>
                )}

                {tab === 'expenses' && (
                    <>
                        <Tiles items={[['Approved expenses', formatMoney(data.total)], ['Waiting for approval', formatMoney(data.pending)]]} />
                        <SectionCard title="By category" actions={exportBtns}><Table head={['Category', 'Entries', 'Amount']} rows={data.byCategory.map((r: any) => [r.name, r.count, formatMoney(r.amount)])} /></SectionCard>
                        <SectionCard title="By month"><Simple rows={data.byMonth.map((r: any) => [label(r.key), formatMoney(r.amount)])} /></SectionCard>
                    </>
                )}

                {tab === 'income' && (
                    <>
                        <Tiles items={[['Student fees', formatMoney(data.fees)], ['Other income', formatMoney(data.total)], ['Total', formatMoney(data.fees + data.total)]]} />
                        <SectionCard title="Other income by category" actions={exportBtns}><Table head={['Category', 'Entries', 'Amount']} rows={data.byCategory.map((r: any) => [r.name, r.count, formatMoney(r.amount)])} /></SectionCard>
                    </>
                )}

                {tab === 'summary' && (
                    <>
                        <Tiles items={[['Fees collected', formatMoney(data.fees)], ['Other income', formatMoney(data.other)], ['Expenses + salaries', formatMoney(data.expenses + data.salaries)], ['Net', formatMoney(data.net)]]} />
                        <p className="text-small text-muted-foreground">Fees billed in this period: {formatMoney(data.billed)} · all fees still outstanding today: {formatMoney(data.outstanding)}.</p>
                        <SectionCard title="Month by month" actions={exportBtns}><Table head={['Month', 'Fees', 'Other income', 'Expenses', 'Salaries', 'Net']} rows={data.rows.map((r: any) => [label(r.key), formatMoney(r.fees), formatMoney(r.other), formatMoney(r.expenses), formatMoney(r.salaries), <b key="n" className={r.net < 0 ? 'text-destructive' : ''}>{formatMoney(r.net)}</b>])} /></SectionCard>
                    </>
                )}
            </div>
        </>
    );
}

function Tiles({ items }: { items: [string, string][] }) {
    return <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">{items.map(([l, v]) => <div key={l} className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">{l}</p><p className="text-h3 font-semibold tabular-nums">{v}</p></div>)}</div>;
}

function Simple({ rows }: { rows: [string, string][] }) {
    if (rows.length === 0) return <p className="text-small text-muted-foreground">Nothing in this period.</p>;
    return <ul className="divide-y text-small">{rows.map(([a, b]) => <li key={a} className="flex justify-between py-2"><span>{a}</span><span className="font-medium tabular-nums">{b}</span></li>)}</ul>;
}

function Table({ head, rows }: { head: string[]; rows: ReactNode[][] }) {
    if (rows.length === 0) return <p className="text-small text-muted-foreground">Nothing to show.</p>;
    return (
        <div className="-mx-2 overflow-x-auto px-2">
            <table className="w-full text-small">
                <thead><tr className="text-left text-muted-foreground">{head.map((h, i) => <th key={h} className={cn('py-2 pr-3 font-medium whitespace-nowrap', i === head.length - 1 && 'text-right')}>{h}</th>)}</tr></thead>
                <tbody className="divide-y">{rows.map((r, i) => <tr key={i}>{r.map((c, j) => <td key={j} className={cn('py-2 pr-3 align-top', j === r.length - 1 && 'text-right tabular-nums')}>{c}</td>)}</tr>)}</tbody>
            </table>
        </div>
    );
}
