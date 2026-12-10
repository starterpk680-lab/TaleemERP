import { Head, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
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

type RowT = { date: string; type: string; ref: string; description: string; method: string; in: number; out: number; balance: number; link: [string, string] | null };
type Props = { data: { opening: number; closing: number; in: number; out: number; rows: RowT[]; byMethod: Record<string, number> }; filters: { from: string; to: string; method: string | null }; methods: Record<string, string> };

export default function Cashbook({ data, filters, methods }: Props) {
    useBreadcrumbs([{ title: 'Accounts' }, { title: 'Cashbook' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'accounts/cashbook');
    const [f, setF] = useState(filters);
    const q = (extra: Record<string, string> = {}) => new URLSearchParams(Object.entries({ ...f, ...extra }).filter(([, v]) => v) as [string, string][]).toString();

    return (
        <>
            <Head title="Cashbook" />
            <div className="space-y-6">
                <PageHeader title="Cashbook" description="Built from fee receipts, other income, approved expenses, salaries and salary advances. A reversed payment appears on the day it was reversed."
                    actions={<div className="flex gap-2"><Button variant="outline" size="sm" asChild><a href={`${url}?${q({ export: 'xlsx' })}`}><Download /> Excel</a></Button><Button variant="ghost" size="sm" asChild><a href={`${url}?${q({ export: 'csv' })}`}>CSV</a></Button></div>} />
                <div className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-4">
                    <FormField label="From" htmlFor="cb_from"><Input id="cb_from" type="date" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} /></FormField>
                    <FormField label="To" htmlFor="cb_to"><Input id="cb_to" type="date" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} /></FormField>
                    <FormField label="Method" htmlFor="cb_m"><NativeSelect id="cb_m" value={f.method ?? ''} onChange={(e) => setF({ ...f, method: e.target.value || null })}><option value="">All (cash + bank + wallets)</option>{Object.entries(methods).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                    <div className="flex items-end"><Button onClick={() => router.get(url, Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveScroll: true })}>Show</Button></div>
                </div>
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[['Opening balance', data.opening], ['Money in', data.in], ['Money out', data.out], ['Closing balance', data.closing]].map(([l, v], i) => (
                        <div key={l} className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">{l}</p><p className={cn('text-h3 font-semibold tabular-nums', i === 1 && 'text-success', i === 2 && 'text-destructive')}>{formatMoney(Number(v))}</p></div>
                    ))}
                </div>
                {!f.method && Object.keys(data.byMethod).length > 1 && <p className="text-small text-muted-foreground">Net by method in this period: {Object.entries(data.byMethod).map(([m, v]) => `${methods[m] ?? m} ${formatMoney(v)}`).join(' · ')}</p>}
                <SectionCard title={`Entries (${data.rows.length})`}>
                    {data.rows.length === 0 ? <p className="text-small text-muted-foreground">No money in or out in this period.</p> : (
                        <div className="-mx-2 overflow-x-auto px-2">
                            <table className="w-full text-small">
                                <thead><tr className="text-left text-muted-foreground"><th className="py-2 pr-3 font-medium">Date</th><th className="py-2 pr-3 font-medium">Details</th><th className="py-2 pr-3 font-medium">Method</th><th className="py-2 pr-3 text-right font-medium">In</th><th className="py-2 pr-3 text-right font-medium">Out</th><th className="py-2 text-right font-medium">Balance</th></tr></thead>
                                <tbody className="divide-y">
                                    <tr className="text-muted-foreground"><td className="py-2 pr-3">{formatDate(f.from)}</td><td className="py-2 pr-3" colSpan={4}>Opening balance</td><td className="py-2 text-right tabular-nums">{formatMoney(data.opening)}</td></tr>
                                    {data.rows.map((r, i) => (
                                        <tr key={i}>
                                            <td className="py-2 pr-3 whitespace-nowrap">{formatDate(r.date)}</td>
                                            <td className="py-2 pr-3">{r.link ? <a href={tenantUrl(slug, `fees/receipts/${r.link[1]}`)} target="_blank" rel="noopener" className="hover:underline">{r.description}</a> : r.description}<span className="block text-muted-foreground">{r.ref}</span></td>
                                            <td className="py-2 pr-3 whitespace-nowrap">{methods[r.method] ?? r.method}</td>
                                            <td className="py-2 pr-3 text-right text-success tabular-nums">{r.in ? formatMoney(r.in) : ''}</td>
                                            <td className="py-2 pr-3 text-right text-destructive tabular-nums">{r.out ? formatMoney(r.out) : ''}</td>
                                            <td className="py-2 text-right font-medium tabular-nums">{formatMoney(r.balance)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </SectionCard>
            </div>
        </>
    );
}
