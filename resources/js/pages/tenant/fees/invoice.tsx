import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Ban, HandCoins, Plus, Printer, SplitSquareHorizontal, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { addDays } from '@/lib/dates';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { InvoiceStatus, type InvoiceRow } from './invoices';

type Detail = InvoiceRow & { issue_date: string; subtotal: number; discount: number; late_fee: number; kind: string; cancel_reason: string | null; cancelled_at: string | null; items: { description: string; amount: number; discount: number; discount_reason: string | null; net: number }[]; parent: { id: number; invoice_no: string } | null; children: InvoiceRow[] };
type Props = { invoice: Detail; payments: { receipt_no: string; receipt_group: string; paid_on: string; amount: number; discount: number; method: string; status: string; by: string | null }[]; can: { collect: boolean; cancel: boolean } };

export default function InvoiceShow({ invoice: inv, payments, can }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'fees');
    useBreadcrumbs([{ title: 'Invoices', href: `${base}/invoices` }, { title: inv.invoice_no }]);
    const [cancelling, setCancelling] = useState(false);
    const [splitting, setSplitting] = useState(false);
    const open = inv.status === 'unpaid' || inv.status === 'partial';

    return (
        <>
            <Head title={`Invoice ${inv.invoice_no}`} />
            <div className="mx-auto max-w-3xl space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3 rounded-xl border bg-card p-5">
                    <div>
                        <p className="text-small text-muted-foreground">{inv.invoice_no}</p>
                        <h1 className="text-h3 font-semibold">{inv.title}</h1>
                        {inv.student && <p className="mt-1"><Link href={tenantUrl(slug, `students/${inv.student.id}#fees`)} className="font-medium hover:underline">{inv.student.name}</Link> <span className="text-muted-foreground">· {inv.student.admission_no}{inv.class ? ` · ${inv.class}` : ''}</span></p>}
                        <div className="mt-2 flex items-center gap-2"><InvoiceStatus row={inv} /><span className="text-small text-muted-foreground">Issued {formatDate(inv.issue_date)} · due {formatDate(inv.due_date)}</span></div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {can.collect && open && inv.student && <Button asChild><Link href={`${base}/collect?student=${inv.student.id}`}><HandCoins /> Collect</Link></Button>}
                        {inv.status !== 'cancelled' && <Button variant="outline" asChild><a href={`${base}/vouchers?ids[]=${inv.id}`} target="_blank" rel="noopener"><Printer /> Voucher</a></Button>}
                        {can.cancel && inv.status === 'unpaid' && <Button variant="outline" onClick={() => setSplitting(true)}><SplitSquareHorizontal /> Installments</Button>}
                        {can.cancel && inv.status === 'unpaid' && <Button variant="outline" onClick={() => setCancelling(true)}><Ban /> Cancel</Button>}
                    </div>
                </div>

                {inv.status === 'cancelled' && <Alert><AlertDescription>Cancelled {formatDate(inv.cancelled_at)}: {inv.cancel_reason}</AlertDescription></Alert>}
                {inv.parent && <Alert><AlertDescription>This is an installment of <Link className="font-medium text-primary hover:underline" href={`${base}/invoices/${inv.parent.id}`}>{inv.parent.invoice_no}</Link>.</AlertDescription></Alert>}

                <SectionCard title="Details">
                    <table className="w-full text-small">
                        <tbody className="divide-y">
                            {inv.items.map((it, i) => <tr key={i}><td className="py-2">{it.description}{it.discount > 0 && <span className="block text-muted-foreground">Discount {formatMoney(it.discount)}{it.discount_reason ? ` · ${it.discount_reason}` : ''}</span>}</td><td className="py-2 text-right tabular-nums">{formatMoney(it.net)}</td></tr>)}
                            {inv.late_fee > 0 && <tr><td className="py-2">Late fee</td><td className="py-2 text-right tabular-nums">{formatMoney(inv.late_fee)}</td></tr>}
                            <tr className="font-semibold"><td className="py-2">Total</td><td className="py-2 text-right tabular-nums">{formatMoney(inv.total)}</td></tr>
                            <tr><td className="py-2">Received</td><td className="py-2 text-right tabular-nums">{formatMoney(inv.paid)}</td></tr>
                            <tr className="text-base font-semibold"><td className="py-2">Balance</td><td className="py-2 text-right tabular-nums">{formatMoney(inv.balance)}</td></tr>
                        </tbody>
                    </table>
                </SectionCard>

                {inv.children.length > 0 && (
                    <SectionCard title="Installments">
                        <ul className="divide-y text-small">{inv.children.map((c) => <li key={c.id} className="flex items-center justify-between gap-2 py-2"><Link href={`${base}/invoices/${c.id}`} className="hover:underline">{c.invoice_no} · due {formatDate(c.due_date)}</Link><span className="flex items-center gap-2"><span className="tabular-nums">{formatMoney(c.total)}</span><InvoiceStatus row={c} /></span></li>)}</ul>
                    </SectionCard>
                )}

                <SectionCard title="Payments">
                    {payments.length === 0 ? <p className="text-small text-muted-foreground">No payments yet.</p> : (
                        <ul className="divide-y text-small">
                            {payments.map((p) => (
                                <li key={p.receipt_no} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span><b>{p.receipt_no}</b> · {formatDate(p.paid_on)} · {p.method}{p.by ? ` · ${p.by}` : ''}</span>
                                    <span className="flex items-center gap-2"><span className="tabular-nums">{formatMoney(p.amount)}{p.discount > 0 ? ` + ${formatMoney(p.discount)} discount` : ''}</span>{p.status === 'reversed' && <StatusBadge status="reversed" />}<Button size="sm" variant="ghost" asChild><a href={`${base}/receipts/${p.receipt_group}`} target="_blank" rel="noopener"><Printer /></a></Button></span>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
            <CancelDialog open={cancelling} onClose={() => setCancelling(false)} url={`${base}/invoices/${inv.id}/cancel`} no={inv.invoice_no} />
            {splitting && <SplitDialog onClose={() => setSplitting(false)} url={`${base}/invoices/${inv.id}/split`} total={inv.total} due={inv.due_date} />}
        </>
    );
}

function CancelDialog({ open, onClose, url, no }: { open: boolean; onClose: () => void; url: string; no: string }) {
    const form = useForm({ reason: '' });
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader><DialogTitle>Cancel invoice {no}?</DialogTitle><DialogDescription>The invoice stays on record as cancelled. If it was a monthly fee, that month can be generated again for this student.</DialogDescription></DialogHeader>
                <form onSubmit={(e) => { e.preventDefault(); form.post(url, { preserveScroll: true, onSuccess: onClose }); }} className="grid gap-3" noValidate>
                    <FormField label="Reason" htmlFor="cx_reason" error={form.errors.reason} required><Input id="cx_reason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="e.g. Student left before the month started" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Keep</Button><Button type="submit" variant="destructive" loading={form.processing}>Cancel invoice</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function SplitDialog({ onClose, url, total, due }: { onClose: () => void; url: string; total: number; due: string }) {
    const half = Math.floor(total / 2);
    const form = useForm({ installments: [{ due_date: due, amount: String(half) }, { due_date: addDays(due, 30), amount: String(total - half) }] });
    const rows = form.data.installments;
    const sum = rows.reduce((s, r) => s + (Number(r.amount) || 0), 0);
    const set = (i: number, p: Partial<(typeof rows)[number]>) => form.setData('installments', rows.map((r, j) => (j === i ? { ...r, ...p } : r)));
    const err = form.errors as Record<string, string>;
    const submit = (e: FormEvent) => { e.preventDefault(); form.post(url, { preserveScroll: true }); };
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader><DialogTitle>Split into installments</DialogTitle><DialogDescription>The invoice is replaced by smaller invoices with their own due dates. Total must stay {formatMoney(total)}.</DialogDescription></DialogHeader>
                <form onSubmit={submit} className="grid gap-3" noValidate>
                    {rows.map((r, i) => (
                        <div key={i} className="flex items-end gap-2">
                            <FormField label={`Installment ${i + 1} due`} htmlFor={`in_d${i}`} className="flex-1"><Input id={`in_d${i}`} type="date" value={r.due_date} onChange={(e) => set(i, { due_date: e.target.value })} /></FormField>
                            <FormField label="Rs" htmlFor={`in_a${i}`} className="w-28"><Input id={`in_a${i}`} type="number" min={1} value={r.amount} onChange={(e) => set(i, { amount: e.target.value })} /></FormField>
                            {rows.length > 2 && <Button type="button" variant="ghost" size="icon" onClick={() => form.setData('installments', rows.filter((_, j) => j !== i))} aria-label="Remove"><Trash2 /></Button>}
                        </div>
                    ))}
                    {rows.length < 12 && <Button type="button" variant="outline" size="sm" onClick={() => form.setData('installments', [...rows, { due_date: addDays(rows[rows.length - 1].due_date, 30), amount: '' }])}><Plus /> Add installment</Button>}
                    <p className={sum === total ? 'text-small text-muted-foreground' : 'text-small text-destructive'}>Total {formatMoney(sum)} of {formatMoney(total)}</p>
                    {err.installments && <p className="text-small text-destructive">{err.installments}</p>}
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing} disabled={sum !== total}>Split</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
