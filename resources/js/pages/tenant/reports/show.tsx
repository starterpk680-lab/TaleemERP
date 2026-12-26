import { Head, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, BarChart3, FileSpreadsheet, FileText, Printer, Search, Table2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ResponsiveBarChart } from '@/components/charts/responsive-bar-chart';
import { EmptyState } from '@/components/empty-state';
import { NativeSelect } from '@/components/form/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Col = { key: string; label: string; type: 'text' | 'number' | 'money' | 'percent' | 'date' };
type Row = Record<string, string | number | null>;
type Props = {
    report: { key: string; title: string; description: string; group: string; filters: string[] };
    filters: { from: string; to: string; class: number | null; status: string; exam: number | null; threshold: number; min_due: number };
    result: { columns: Col[]; rows: Row[]; totals?: Row; chart?: { type: string; x: string; series: { key: string; label: string }[] }; note?: string };
    options: { classes: { id: number; name: string }[]; exams: { id: number; name: string }[] };
    canExport: boolean;
};

const PAGE = 25;
const numeric = (t: Col['type']) => t === 'number' || t === 'money' || t === 'percent';
export const fmt = (v: unknown, t: Col['type']) => {
    if (v === null || v === undefined || v === '') return '—';
    if (t === 'money') return formatMoney(Number(v));
    if (t === 'percent') return `${Number(v)}%`;
    if (t === 'number') return Number(v).toLocaleString('en-PK');
    if (t === 'date') return formatDate(String(v));
    return String(v);
};

export default function ReportShow({ report, filters, result, options, canExport }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, `reports/${report.key}`);
    useBreadcrumbs([{ title: 'Reports', href: tenantUrl(slug, 'reports') }, { title: report.title }]);
    const [view, setView] = useState<'table' | 'chart'>('table');
    const [q, setQ] = useState('');
    const [sort, setSort] = useState<{ key: string; dir: 1 | -1 } | null>(null);
    const [page, setPage] = useState(1);
    const has = (f: string) => report.filters.includes(f);
    const query = Object.fromEntries(Object.entries({ from: has('range') ? filters.from : undefined, to: has('range') ? filters.to : undefined, class: filters.class ?? undefined, status: has('status') ? filters.status : undefined, exam: filters.exam ?? undefined, threshold: has('threshold') ? filters.threshold : undefined, min_due: has('min_due') ? filters.min_due : undefined }).filter(([, v]) => v !== undefined && v !== null));
    const apply = (patch: Record<string, unknown>) => { setPage(1); router.get(base, { ...query, ...patch } as Record<string, string>, { preserveState: true, preserveScroll: true }); };
    const qs = (extra: Record<string, string>) => new URLSearchParams({ ...Object.fromEntries(Object.entries(query).map(([k, v]) => [k, String(v)])), ...extra }).toString();

    const rows = useMemo(() => {
        let r = result.rows;
        if (q.trim()) { const n = q.toLowerCase(); r = r.filter((row) => result.columns.some((c) => String(row[c.key] ?? '').toLowerCase().includes(n))); }
        if (sort) { const c = result.columns.find((x) => x.key === sort.key); r = [...r].sort((a, b) => { const x = a[sort.key], y = b[sort.key]; if (x === y) return 0; if (x === null || x === undefined) return 1; if (y === null || y === undefined) return -1; return (c && numeric(c.type) ? Number(x) - Number(y) : String(x).localeCompare(String(y))) * sort.dir; }); }
        return r;
    }, [result, q, sort]);
    const pages = Math.max(1, Math.ceil(rows.length / PAGE));
    const shown = rows.slice((page - 1) * PAGE, page * PAGE);
    const chart = result.chart;

    return (
        <>
            <Head title={report.title} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div><p className="text-small text-muted-foreground">{report.group}</p><h1 className="text-h2 font-semibold">{report.title}</h1><p className="text-small text-muted-foreground">{report.description}{result.note ? ` · ${result.note}` : ''}</p></div>
                    {canExport && (
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" asChild><a href={`${base}/export?${qs({ format: 'print' })}`} target="_blank" rel="noopener"><Printer /> Print</a></Button>
                            <Button variant="outline" size="sm" asChild><a href={`${base}/export?${qs({ format: 'pdf' })}`} target="_blank" rel="noopener"><FileText /> PDF</a></Button>
                            <Button variant="outline" size="sm" asChild><a href={`${base}/export?${qs({ format: 'xlsx' })}`}><FileSpreadsheet /> Excel</a></Button>
                            <Button variant="outline" size="sm" asChild><a href={`${base}/export?${qs({ format: 'csv' })}`}>CSV</a></Button>
                        </div>
                    )}
                </div>

                <div className="flex flex-wrap items-end gap-2 rounded-xl border bg-card p-3">
                    {has('range') && <>
                        <label className="text-small">From <Input type="date" className="mt-1 w-40" value={filters.from} onChange={(e) => apply({ from: e.target.value })} /></label>
                        <label className="text-small">To <Input type="date" className="mt-1 w-40" value={filters.to} onChange={(e) => apply({ to: e.target.value })} /></label>
                    </>}
                    {has('class') && <label className="text-small">Class <NativeSelect className="mt-1 w-40" value={filters.class ?? ''} onChange={(e) => apply({ class: e.target.value || undefined })}><option value="">All classes</option>{options.classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></label>}
                    {has('status') && <label className="text-small">Status <NativeSelect className="mt-1 w-36" value={filters.status} onChange={(e) => apply({ status: e.target.value })}>{['active', 'withdrawn', 'transferred', 'graduated', 'all'].map((s) => <option key={s} value={s}>{s[0].toUpperCase() + s.slice(1)}</option>)}</NativeSelect></label>}
                    {has('exam') && <label className="text-small">Exam <NativeSelect className="mt-1 w-48" value={filters.exam ?? ''} onChange={(e) => apply({ exam: e.target.value || undefined })}><option value="">Latest exam</option>{options.exams.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</NativeSelect></label>}
                    {has('threshold') && <label className="text-small">Below % <Input type="number" min={1} max={100} className="mt-1 w-24" defaultValue={filters.threshold} onBlur={(e) => apply({ threshold: e.target.value })} /></label>}
                    {has('min_due') && <label className="text-small">Minimum due <Input type="number" min={0} className="mt-1 w-28" defaultValue={filters.min_due} onBlur={(e) => apply({ min_due: e.target.value })} /></label>}
                    <div className="ml-auto flex items-end gap-2">
                        <div className="relative"><Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" /><Input aria-label="Search in report" className="w-48 pl-8" placeholder="Search" value={q} onChange={(e) => { setQ(e.target.value); setPage(1); }} /></div>
                        {chart && <div className="flex rounded-lg border p-0.5">{(['table', 'chart'] as const).map((v) => <button key={v} type="button" aria-pressed={view === v} onClick={() => setView(v)} className={cn('flex items-center gap-1 rounded-md px-2.5 py-1.5 text-small', view === v ? 'bg-primary text-primary-foreground' : 'text-muted-foreground')}>{v === 'table' ? <Table2 className="size-4" /> : <BarChart3 className="size-4" />}{v === 'table' ? 'Table' : 'Chart'}</button>)}</div>}
                    </div>
                </div>

                {result.rows.length === 0 ? <EmptyState icon={BarChart3} title="No data" description="Nothing matches these filters." /> : view === 'chart' && chart ? (
                    <div className="rounded-xl border bg-card p-4"><ResponsiveBarChart data={rows as Record<string, unknown>[]} xKey={chart.x} series={chart.series} height={340} valueFormatter={(v) => new Intl.NumberFormat('en-PK', { notation: 'compact', maximumFractionDigits: 1 }).format(v)} /></div>
                ) : (
                    <>
                        <div className="overflow-x-auto rounded-xl border bg-card">
                            <table className="w-full text-small">
                                <thead className="border-b bg-muted/40 text-muted-foreground">
                                    <tr>{result.columns.map((c) => (
                                        <th key={c.key} className={cn('px-3 py-2 font-medium whitespace-nowrap', numeric(c.type) ? 'text-right' : 'text-left')}>
                                            <button type="button" className="inline-flex items-center gap-1 hover:text-foreground" onClick={() => setSort((s) => (s?.key === c.key ? (s.dir === 1 ? { key: c.key, dir: -1 } : null) : { key: c.key, dir: 1 }))}>
                                                {c.label}{sort?.key === c.key && (sort.dir === 1 ? <ArrowUp className="size-3" /> : <ArrowDown className="size-3" />)}
                                            </button>
                                        </th>
                                    ))}</tr>
                                </thead>
                                <tbody className="divide-y">
                                    {shown.map((row, i) => <tr key={i} className="hover:bg-muted/30">{result.columns.map((c) => <td key={c.key} className={cn('px-3 py-2', numeric(c.type) && 'text-right tabular-nums whitespace-nowrap')}>{fmt(row[c.key], c.type)}</td>)}</tr>)}
                                    {result.totals && page === pages && !q && <tr className="bg-muted/40 font-semibold">{result.columns.map((c, i) => <td key={c.key} className={cn('px-3 py-2', numeric(c.type) && 'text-right tabular-nums')}>{c.key in result.totals! ? (i === 0 ? result.totals![c.key] : fmt(result.totals![c.key], c.type)) : ''}</td>)}</tr>}
                                </tbody>
                            </table>
                        </div>
                        <div className="flex items-center justify-between text-small text-muted-foreground">
                            <span>{rows.length} {rows.length === 1 ? 'row' : 'rows'}{q ? ` matching “${q}”` : ''}</span>
                            {pages > 1 && <span className="flex items-center gap-2"><Button size="sm" variant="outline" disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</Button>Page {page} of {pages}<Button size="sm" variant="outline" disabled={page === pages} onClick={() => setPage(page + 1)}>Next</Button></span>}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}
