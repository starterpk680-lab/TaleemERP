import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, HandCoins, MessageCircle, Printer, Search, Users } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FeeMessageDialog } from '@/components/fees/fee-message-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Invoice = { id: number; invoice_no: string; title: string; due_date: string; total: number; paid: number; late_fee: number; balance: number; overdue: boolean };
type Child = { id: number; name: string; admission_no: string; class: string | null; status: string; invoices: Invoice[] };
type Props = {
    student: { id: number; name: string } | null; family: Child[]; guardian: { name: string; relation: string } | null; methods: Record<string, string>; today: string;
    recent: { receipt_no: string; receipt_group: string; student: string | null; amount: number; status: string; at: string | null }[];
    can: { discount: boolean; message: boolean };
};
type Line = { on: boolean; amount: string; discount: string };
type Found = { id: number; name: string; admission_no: string; father_name: string | null; class: string | null; balance: number };

export default function Collect({ student, family, guardian, methods, today, recent, can }: Props) {
    useBreadcrumbs([{ title: 'Fees' }, { title: 'Collect fee' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'fees');
    const receipt = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('receipt') : null;
    const [msgFor, setMsgFor] = useState<Child | null>(null);

    const allInvoices = family.flatMap((c) => c.invoices);
    const form = useForm({
        lines: Object.fromEntries(allInvoices.map((i) => [i.id, { on: false, amount: '', discount: '' }])) as Record<number, Line>,
        paid_on: today, method: 'cash', reference: '', note: '', discount_reason: '',
    });
    const lines = form.data.lines;
    const setLine = (id: number, patch: Partial<Line>) => form.setData('lines', { ...lines, [id]: { ...lines[id], ...patch } });
    const toggle = (inv: Invoice, on: boolean) => setLine(inv.id, { on, amount: on ? String(inv.balance) : '', discount: '' });
    const selectAll = (invs: Invoice[], on = true) => form.setData('lines', { ...lines, ...Object.fromEntries(invs.map((i) => [i.id, { on, amount: on ? String(i.balance) : '', discount: '' }])) });
    const totals = useMemo(() => {
        let cash = 0, disc = 0;
        Object.values(lines).forEach((l) => { if (l.on) { cash += Number(l.amount) || 0; disc += Number(l.discount) || 0; } });
        return { cash, disc };
    }, [lines]);
    const due = allInvoices.reduce((s, i) => s + i.balance, 0);
    const err = form.errors as Record<string, string>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, lines: Object.fromEntries(Object.entries(d.lines).filter(([, l]) => l.on).map(([id, l]) => [id, { amount: l.amount || 0, discount: l.discount || 0 }])) }));
        form.post(`${base}/collect`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Collect fee" />
            <div className="space-y-6">
                <PageHeader title="Collect fee" description="Find a student — brothers and sisters appear together so the family can pay at once, with one receipt." />
                <StudentSearch base={base} />

                {receipt && (
                    <Alert className="border-success/40 bg-success/5">
                        <CheckCircle2 className="size-4 text-success" />
                        <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                            <span>Payment saved · receipt <b>{receipt}</b></span>
                            <span className="flex gap-2">
                                <Button size="sm" asChild><a href={`${base}/receipts/${receipt}`} target="_blank" rel="noopener"><Printer /> Print receipt</a></Button>
                                <Button size="sm" variant="outline" asChild><a href={`${base}/receipts/${receipt}/pdf`} target="_blank" rel="noopener">PDF</a></Button>
                            </span>
                        </AlertDescription>
                    </Alert>
                )}

                {!student ? (
                    <EmptyState icon={HandCoins} title="Search for a student" description="Type a name, admission number, father’s name or a parent’s mobile number." />
                ) : (
                    <form onSubmit={submit} className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]" noValidate>
                        <div className="space-y-4">
                            {family.length > 1 && <p className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-3 py-1 text-small text-primary"><Users className="size-4" /> Family of {family.length} children{guardian ? ` · ${guardian.name}` : ''}</p>}
                            {err.lines && <Alert variant="destructive"><AlertDescription>{err.lines}</AlertDescription></Alert>}
                            {family.map((c) => {
                                const childDue = c.invoices.reduce((s, i) => s + i.balance, 0);
                                return (
                                    <SectionCard key={c.id} title={c.name} description={`${c.admission_no}${c.class ? ` · ${c.class}` : ''}${c.status !== 'active' ? ' · inactive' : ''}`}
                                        actions={<div className="flex gap-1">{can.message && childDue > 0 && <Button type="button" variant="ghost" size="sm" onClick={() => setMsgFor(c)}><MessageCircle /> Message</Button>}<Button type="button" variant="ghost" size="sm" asChild><Link href={tenantUrl(slug, `students/${c.id}#fees`)}>Profile</Link></Button></div>}>
                                        {c.invoices.length === 0 ? <p className="text-small text-success">Nothing due.</p> : (
                                            <>
                                                <ul className="divide-y">
                                                    {c.invoices.map((i) => {
                                                        const l = lines[i.id];
                                                        return (
                                                            <li key={i.id} className="grid gap-2 py-2.5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                                                                <label className="flex min-w-0 items-start gap-3">
                                                                    <Checkbox className="mt-0.5" checked={l?.on} onCheckedChange={(v) => toggle(i, v === true)} />
                                                                    <span className="min-w-0">
                                                                        <span className="block font-medium">{i.title}</span>
                                                                        <span className={cn('block text-small', i.overdue ? 'text-destructive' : 'text-muted-foreground')}>{i.invoice_no} · due {formatDate(i.due_date)}{i.paid > 0 ? ` · ${formatMoney(i.paid)} paid` : ''}{i.late_fee > 0 ? ` · incl. ${formatMoney(i.late_fee)} late fee` : ''}</span>
                                                                    </span>
                                                                </label>
                                                                <div className="flex items-center gap-2 pl-7 sm:pl-0">
                                                                    <span className="w-24 text-right text-small font-medium tabular-nums">{formatMoney(i.balance)}</span>
                                                                    {l?.on && (
                                                                        <>
                                                                            <Input aria-label={`Amount for ${i.invoice_no}`} type="number" min={0} max={i.balance} inputMode="numeric" value={l.amount} onChange={(e) => setLine(i.id, { amount: e.target.value })} className={cn('h-9 w-28', err[`lines.${i.id}`] && 'border-destructive')} />
                                                                            {can.discount && <Input aria-label={`Discount for ${i.invoice_no}`} type="number" min={0} placeholder="Disc." value={l.discount} onChange={(e) => setLine(i.id, { discount: e.target.value })} className="h-9 w-20" />}
                                                                        </>
                                                                    )}
                                                                </div>
                                                                {err[`lines.${i.id}`] && <p className="text-small text-destructive sm:col-span-2">{err[`lines.${i.id}`]}</p>}
                                                            </li>
                                                        );
                                                    })}
                                                </ul>
                                                <div className="mt-2 flex items-center justify-between text-small">
                                                    <Button type="button" variant="link" size="sm" className="px-0" onClick={() => selectAll(c.invoices)}>Select all</Button>
                                                    <span>Due: <b className="tabular-nums">{formatMoney(childDue)}</b></span>
                                                </div>
                                            </>
                                        )}
                                    </SectionCard>
                                );
                            })}
                        </div>

                        <div className="space-y-4 lg:sticky lg:top-20 lg:self-start">
                            <SectionCard title="Payment">
                                <div className="grid gap-3">
                                    {family.length > 1 && due > 0 && <Button type="button" variant="outline" size="sm" onClick={() => selectAll(allInvoices)}>Pay everything due · {formatMoney(due)}</Button>}
                                    <FormField label="Date" htmlFor="c_date" error={err.paid_on}><Input id="c_date" type="date" max={today} value={form.data.paid_on} onChange={(e) => form.setData('paid_on', e.target.value)} /></FormField>
                                    <FormField label="Method" htmlFor="c_method" error={err.method}><NativeSelect id="c_method" value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}>{Object.entries(methods).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                                    {form.data.method !== 'cash' && <FormField label="Transaction ID / cheque no." htmlFor="c_ref" error={err.reference} required><Input id="c_ref" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} /></FormField>}
                                    {totals.disc > 0 && <FormField label="Discount reason" htmlFor="c_dr" error={err.discount_reason} required><Input id="c_dr" placeholder="e.g. Late fee waived by principal" value={form.data.discount_reason} onChange={(e) => form.setData('discount_reason', e.target.value)} /></FormField>}
                                    <FormField label="Note" htmlFor="c_note" error={err.note}><Input id="c_note" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder="Optional" /></FormField>
                                    <div className="rounded-lg bg-muted/60 p-3 text-small">
                                        <div className="flex justify-between"><span>Received</span><b className="text-h4 tabular-nums">{formatMoney(totals.cash)}</b></div>
                                        {totals.disc > 0 && <div className="flex justify-between text-muted-foreground"><span>Discount</span><span className="tabular-nums">{formatMoney(totals.disc)}</span></div>}
                                    </div>
                                    <Button type="submit" loading={form.processing} disabled={totals.cash + totals.disc <= 0}><HandCoins /> Receive payment</Button>
                                    <p className="text-small text-muted-foreground">Payments can’t be edited. A mistake is reversed from Receipts, with a reason.</p>
                                </div>
                            </SectionCard>
                        </div>
                    </form>
                )}

                {recent.length > 0 && (
                    <SectionCard title="Your receipts in the last 24 hours">
                        <ul className="divide-y text-small">
                            {recent.map((r) => (
                                <li key={r.receipt_no} className="flex items-center justify-between gap-2 py-2">
                                    <span><b>{r.receipt_no}</b> · {r.student}</span>
                                    <span className="flex items-center gap-2"><span className="tabular-nums">{formatMoney(r.amount)}</span>{r.status === 'reversed' && <StatusBadge status="cancelled" label="Reversed" />}<Button size="sm" variant="ghost" asChild><a href={`${base}/receipts/${r.receipt_group}`} target="_blank" rel="noopener"><Printer /></a></Button></span>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
            </div>
            {msgFor && <FeeMessageDialog open url={`${base}/students/${msgFor.id}/message`} name={msgFor.name} onClose={() => setMsgFor(null)} />}
        </>
    );
}

function StudentSearch({ base }: { base: string }) {
    const [q, setQ] = useState('');
    const [found, setFound] = useState<Found[] | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    useEffect(() => {
        clearTimeout(timer.current);
        if (q.trim().length < 2) return setFound(null);
        timer.current = setTimeout(() => fetch(`${base}/collect/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).then((j) => setFound(j.students)).catch(() => setFound([])), 250);
        return () => clearTimeout(timer.current);
    }, [q, base]);
    return (
        <div className="relative">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Name, admission no., father’s name or parent mobile…" className="h-11 pl-9" aria-label="Find student" />
            {found && (
                <ul className="absolute z-20 mt-1 max-h-80 w-full overflow-y-auto rounded-xl border bg-popover shadow-lg">
                    {found.length === 0 ? <li className="p-3 text-small text-muted-foreground">No student found.</li> : found.map((s) => (
                        <li key={s.id}>
                            <button type="button" className="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left hover:bg-muted" onClick={() => { setFound(null); setQ(''); router.get(`${base}/collect`, { student: s.id }); }}>
                                <span className="min-w-0"><span className="block font-medium">{s.name}</span><span className="block text-small text-muted-foreground">{s.admission_no}{s.class ? ` · ${s.class}` : ''}{s.father_name ? ` · ${s.father_name}` : ''}</span></span>
                                <span className={cn('text-small font-medium tabular-nums', s.balance > 0 ? 'text-destructive' : 'text-success')}>{s.balance > 0 ? formatMoney(s.balance) : 'Paid up'}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
