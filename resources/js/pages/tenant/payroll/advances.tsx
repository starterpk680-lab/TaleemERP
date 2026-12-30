import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Banknote, Plus } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type A = { id: number; employee: { id: number; name: string; employee_no: string } | null; amount: number; given_on: string; method: string; reference: string | null; reason: string | null; installment: number; start_period: string; status: string; remaining: number; recovered: number };
type Props = { items: A[]; filters: { status: string }; employees: { id: number; name: string; employee_no: string; basic: number }[]; methods: Record<string, string>; today: string; outstanding: number };
const month = (p: string) => new Date(`${p}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' });

export default function Advances({ items, filters, employees, methods, today, outstanding }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'payroll/advances');
    useBreadcrumbs([{ title: 'Payroll', href: tenantUrl(slug, 'payroll') }, { title: 'Salary advances' }]);
    const confirm = useConfirm();
    const pre = typeof window !== 'undefined' ? Number(new URLSearchParams(window.location.search).get('employee')) || null : null;
    const [open, setOpen] = useState(pre !== null);
    const form = useForm({ employee_id: pre ?? employees[0]?.id ?? 0, amount: '', given_on: today, method: 'cash', reference: '', reason: '', installment: '', start_period: today.slice(0, 7) });
    const err = form.errors as Record<string, string>;
    const months = Number(form.data.amount) && Number(form.data.installment) ? Math.ceil(Number(form.data.amount) / Number(form.data.installment)) : null;

    return (
        <>
            <Head title="Salary advances" />
            <div className="space-y-6">
                <PageHeader title="Salary advances" description={`Money given ahead of salary, recovered from payroll in monthly installments. Outstanding: ${formatMoney(outstanding)}.`} actions={<Button onClick={() => setOpen(true)} disabled={employees.length === 0}><Plus /> Give advance</Button>} />
                <nav className="flex gap-1" aria-label="Status">{[['active', 'Recovering'], ['closed', 'Recovered'], ['cancelled', 'Cancelled'], ['all', 'All']].map(([v, l]) => <Link key={v} href={`${base}?status=${v}`} preserveScroll className={cn('rounded-lg px-3 py-1.5 text-small', filters.status === v ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted')}>{l}</Link>)}</nav>
                {items.length === 0 ? <EmptyState icon={Banknote} title="No advances" description="Advances you give appear here and are deducted automatically when you prepare payroll." /> : (
                    <SectionCard title={`${items.length} advances`}>
                        <ul className="divide-y text-small">{items.map((a) => (
                            <li key={a.id} className="flex flex-wrap items-center justify-between gap-3 py-2.5">
                                <span className="min-w-0"><Link href={tenantUrl(slug, `staff/${a.employee?.id}#payslips`)} className="font-medium hover:underline">{a.employee?.name}</Link><span className="block text-muted-foreground">{formatDate(a.given_on)} · {formatMoney(a.amount)} · {formatMoney(a.installment)}/month from {month(a.start_period)}{a.reason ? ` · ${a.reason}` : ''}</span></span>
                                <span className="flex items-center gap-2">{a.status === 'active' && <span className="tabular-nums">{formatMoney(a.remaining)} left</span>}<StatusBadge status={a.status === 'active' ? 'pending' : a.status === 'closed' ? 'paid' : 'cancelled'} label={a.status === 'active' ? 'Recovering' : a.status === 'closed' ? 'Recovered' : 'Cancelled'} />
                                    {a.status === 'active' && a.recovered === 0 && <Button size="sm" variant="ghost" onClick={async () => { if (await confirm({ title: 'Cancel this advance?', description: 'Only for an advance entered by mistake. It is removed from the cashbook.', confirmText: 'Cancel advance', tone: 'danger' })) router.post(`${base}/${a.id}/cancel`, {}, { preserveScroll: true }); }}>Cancel</Button>}</span>
                            </li>
                        ))}</ul>
                    </SectionCard>
                )}
            </div>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>Give salary advance</DialogTitle><DialogDescription>Recorded as money out in the cashbook today; recovered through payroll.</DialogDescription></DialogHeader>
                    <form onSubmit={(e) => { e.preventDefault(); form.post(base, { preserveScroll: true, onSuccess: () => { form.reset(); setOpen(false); } }); }} className="grid grid-cols-2 gap-3" noValidate>
                        <FormField label="Staff member" htmlFor="ad_e" error={err.employee_id} className="col-span-2"><NativeSelect id="ad_e" value={form.data.employee_id} onChange={(e) => form.setData('employee_id', Number(e.target.value))}>{employees.map((x) => <option key={x.id} value={x.id}>{x.name} ({x.employee_no}) · basic {formatMoney(x.basic)}</option>)}</NativeSelect></FormField>
                        <FormField label="Amount (Rs)" htmlFor="ad_a" error={err.amount} required><Input id="ad_a" type="number" min={1} value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></FormField>
                        <FormField label="Monthly installment" htmlFor="ad_i" error={err.installment} required hint={months ? `About ${months} month${months === 1 ? '' : 's'}` : undefined}><Input id="ad_i" type="number" min={1} value={form.data.installment} onChange={(e) => form.setData('installment', e.target.value)} /></FormField>
                        <FormField label="Given on" htmlFor="ad_d" error={err.given_on}><Input id="ad_d" type="date" max={today} value={form.data.given_on} onChange={(e) => form.setData('given_on', e.target.value)} /></FormField>
                        <FormField label="Recover from" htmlFor="ad_s" error={err.start_period}><Input id="ad_s" type="month" value={form.data.start_period} onChange={(e) => form.setData('start_period', e.target.value)} /></FormField>
                        <FormField label="Method" htmlFor="ad_m" error={err.method}><NativeSelect id="ad_m" value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}>{Object.entries(methods).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                        <FormField label="Reference" htmlFor="ad_r" error={err.reference}><Input id="ad_r" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} /></FormField>
                        <FormField label="Reason" htmlFor="ad_re" error={err.reason} className="col-span-2"><Input id="ad_re" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="Optional" /></FormField>
                        <DialogFooter className="col-span-2"><Button type="button" variant="outline" onClick={() => setOpen(false)}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
