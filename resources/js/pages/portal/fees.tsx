import { usePage } from '@inertiajs/react';
import { Download, ReceiptText, Wallet } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PortalPage, type PortalProps } from '@/components/portal/portal-page';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDate, formatMoney } from '@/lib/format';
import { tenantUrl } from '@/lib/urls';

type Inv = { id: number; invoice_no: string; title: string; period: string | null; due_date: string | null; total: number; paid: number; balance: number; status: string; items: { name: string; amount: number }[] };
type Rc = { group: string; receipt_no: string; paid_on: string | null; amount: number; method: string };
type Props = PortalProps & { totals: { balance: number; overdue: number; next_due: string | null; last_paid: { paid_on: string; amount: number } | null }; invoices: Inv[]; receipts: Rc[] };

export default function PortalFees({ totals, invoices, receipts }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    return (
        <PortalPage title="Fees" description="Fee statement and payment receipts. Pay at the school office or through the school’s bank account.">
            <div className="grid grid-cols-2 gap-3">
                <div className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">Balance due</p><p className={`text-2xl font-semibold tabular-nums ${totals.overdue > 0 ? 'text-destructive' : ''}`}>{formatMoney(totals.balance)}</p><p className="text-xs text-muted-foreground">{totals.overdue > 0 ? `${formatMoney(totals.overdue)} overdue` : totals.next_due ? `Next due ${formatDate(totals.next_due)}` : 'Nothing due'}</p></div>
                <div className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">Last payment</p><p className="text-2xl font-semibold tabular-nums">{totals.last_paid ? formatMoney(Number(totals.last_paid.amount)) : '—'}</p><p className="text-xs text-muted-foreground">{totals.last_paid ? formatDate(totals.last_paid.paid_on) : 'No payments yet'}</p></div>
            </div>
            <Tabs defaultValue="invoices">
                <TabsList><TabsTrigger value="invoices">Statement</TabsTrigger><TabsTrigger value="receipts">Receipts ({receipts.length})</TabsTrigger></TabsList>
                <TabsContent value="invoices" className="mt-3">
                    {invoices.length === 0 ? <EmptyState icon={Wallet} title="No fee records" /> : (
                        <ul className="space-y-2">{invoices.map((i) => (
                            <li key={i.id} className="rounded-xl border bg-card p-3">
                                <div className="flex items-start justify-between gap-2">
                                    <div><p className="font-medium">{i.title}</p><p className="text-xs text-muted-foreground">{i.invoice_no}{i.due_date ? ` · due ${formatDate(i.due_date)}` : ''}</p></div>
                                    <div className="text-right"><p className="font-semibold tabular-nums">{formatMoney(i.total)}</p><StatusBadge status={i.status} /></div>
                                </div>
                                <details className="mt-1 text-xs text-muted-foreground"><summary className="cursor-pointer">Details</summary>
                                    <ul className="mt-1 space-y-0.5">{i.items.map((x, k) => <li key={k} className="flex justify-between"><span>{x.name}</span><span className="tabular-nums">{formatMoney(x.amount)}</span></li>)}</ul>
                                    <p className="mt-1 flex justify-between border-t pt-1"><span>Paid</span><span className="tabular-nums">{formatMoney(i.paid)}</span></p>
                                    {i.balance > 0 && <p className="flex justify-between font-medium text-foreground"><span>Balance</span><span className="tabular-nums">{formatMoney(i.balance)}</span></p>}
                                </details>
                            </li>
                        ))}</ul>
                    )}
                </TabsContent>
                <TabsContent value="receipts" className="mt-3">
                    {receipts.length === 0 ? <EmptyState icon={ReceiptText} title="No receipts yet" /> : (
                        <ul className="divide-y rounded-xl border bg-card">{receipts.map((r) => (
                            <li key={r.group} className="flex items-center justify-between gap-2 px-4 py-2.5">
                                <span className="text-small"><b>{r.receipt_no}</b><span className="block text-xs text-muted-foreground">{formatDate(r.paid_on)} · {r.method}</span></span>
                                <span className="flex items-center gap-2"><span className="font-semibold tabular-nums">{formatMoney(r.amount)}</span><Button size="icon" variant="ghost" asChild aria-label={`Download receipt ${r.receipt_no}`}><a href={tenantUrl(slug, `portal/receipts/${r.group}?pdf=1`)} target="_blank" rel="noopener"><Download /></a></Button></span>
                            </li>
                        ))}</ul>
                    )}
                </TabsContent>
            </Tabs>
        </PortalPage>
    );
}
