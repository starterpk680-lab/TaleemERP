import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Banknote, Calculator, Download, Lock, LockOpen, Pencil, Printer, Undo2 } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import { monthName } from './index';

type Line = { name: string; amount: number };
type Slip = {
    id: number; employee: { id: number; name: string; employee_no: string; designation: string | null; salary_method: string } | null; bank: string | null;
    basic: number; prorate: number; earnings: Line[]; deductions: Line[]; attendance: { present: number; absent: number; late: number; half_day: number; leave: number; unpaid_leave: number; unmarked: number; deduct_days: number; working_days: number };
    gross: number; absent_deduction: number; advance_deduction: number; bonus: number; bonus_note: string | null; other_deduction: number; other_deduction_note: string | null; total_deductions: number; net: number; paid: number; balance: number; status: string;
    outstanding_advance: number | null; payments: { id: number; amount: number; paid_on: string; method: string; reference: string | null; status: string; reverse_reason: string | null }[];
};
type Props = {
    run: { id: number; period: string; status: 'draft' | 'finalized'; working_days: number; rules: { absent_deduction: boolean; deduct_on: string; day_basis: string; late_as_absent: number }; finalized_at: string | null; finalized_by: string | null };
    slips: Slip[]; totals: { gross: number; deductions: number; net: number; paid: number }; methods: Record<string, string>; today: string; can: { generate: boolean; finalize: boolean; pay: boolean };
    without_salary: { id: number; name: string }[];
};

export default function PayrollRun({ run, slips, totals, methods, today, can, without_salary: noSalary = [] }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'payroll');
    const runUrl = `${base}/runs/${run.id}`;
    useBreadcrumbs([{ title: 'Payroll', href: base }, { title: monthName(run.period) }]);
    const confirm = useConfirm();
    const draft = run.status === 'draft';
    const [editing, setEditing] = useState<Slip | null>(null);
    const [picked, setPicked] = useState<number[]>([]);
    const [paying, setPaying] = useState(false);
    const [reversing, setReversing] = useState<{ id: number; name: string } | null>(null);
    const unpaid = slips.filter((s) => s.balance > 0);
    const unmarked = slips.reduce((n, s) => n + (s.attendance?.unmarked ?? 0), 0);
    const rulesText = `${run.rules.absent_deduction ? `Absence deducted at ${run.rules.deduct_on === 'gross' ? 'gross' : 'basic'} ÷ ${run.rules.day_basis === 'thirty' ? '30' : run.rules.day_basis === 'working_days' ? `${run.working_days} working days` : 'days in month'} per day` : 'No absence deduction'}${run.rules.late_as_absent ? ` · every ${run.rules.late_as_absent} late marks = 1 day` : ''}.`;

    const act = async (what: 'finalize' | 'reopen' | 'regenerate') => {
        const text = { finalize: { title: `Finalize ${monthName(run.period)} payroll?`, description: 'Amounts are locked, advance recoveries are recorded, and payslips become final. You can reopen it while no salary has been paid.', confirmText: 'Finalize' }, reopen: { title: 'Reopen as draft?', description: 'Advance recoveries from this month are undone until you finalize again.', confirmText: 'Reopen' }, regenerate: { title: 'Recalculate from current salaries and attendance?', description: 'Attendance and salary changes are picked up. Bonus, other deductions and advance amounts you entered are kept; absence deductions you changed by hand are recalculated.', confirmText: 'Recalculate' } }[what];
        if (await confirm(text)) router.post(what === 'regenerate' ? `${runUrl}/regenerate` : `${runUrl}/${what}`, what === 'regenerate' ? { period: run.period } : {}, { preserveScroll: true });
    };

    return (
        <>
            <Head title={`Payroll · ${monthName(run.period)}`} />
            <div className="space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-h2 font-semibold">{monthName(run.period)} <StatusBadge status={draft ? 'pending' : 'active'} label={draft ? 'Draft' : 'Finalized'} /></h1>
                        <p className="text-small text-muted-foreground">{run.working_days} working days · {slips.length} staff · {rulesText}{run.finalized_at ? ` Finalized ${formatDate(run.finalized_at)}${run.finalized_by ? ` by ${run.finalized_by}` : ''}.` : ''}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {draft && can.generate && <Button variant="outline" onClick={() => act('regenerate')}><Calculator /> Recalculate</Button>}
                        {draft && can.finalize && slips.length > 0 && <Button onClick={() => act('finalize')}><Lock /> Finalize</Button>}
                        {!draft && can.finalize && totals.paid === 0 && <Button variant="outline" onClick={() => act('reopen')}><LockOpen /> Reopen</Button>}
                        {!draft && can.pay && unpaid.length > 0 && <Button onClick={() => { setPicked(picked.length ? picked : unpaid.map((s) => s.id)); setPaying(true); }}><Banknote /> Pay salaries</Button>}
                        {slips.length > 0 && <>
                            <Button variant="outline" asChild><a href={`${runUrl}/payslips`} target="_blank" rel="noopener"><Printer /> Payslips</a></Button>
                            <Button variant="ghost" asChild><a href={`${runUrl}/export`}><Download /> Excel</a></Button>
                            <Button variant="ghost" asChild><a href={`${runUrl}/export?sheet=bank`}>Bank sheet</a></Button>
                        </>}
                    </div>
                </div>

                {draft && noSalary.length > 0 && (
                    <Alert variant={slips.length === 0 ? 'destructive' : 'default'}>
                        <AlertDescription>
                            <p className="font-medium">{noSalary.length === 1 ? '1 staff member has' : `${noSalary.length} staff members have`} no salary set, so they are not in this payroll{slips.length === 0 ? ' and there are no payslips to print yet' : ''}.</p>
                            <p className="mt-1">Open each one, go to <strong>Salary</strong>, press <strong>Set salary</strong>, then come back and press <strong>Recalculate</strong>.</p>
                            <div className="mt-2 flex flex-wrap gap-1.5">
                                {noSalary.slice(0, 30).map((e) => <a key={e.id} href={`${tenantUrl(slug, `staff/${e.id}`)}#salary`} className="rounded-md border bg-background px-2 py-0.5 text-small font-medium hover:bg-muted">{e.name}</a>)}
                                {noSalary.length > 30 && <span className="px-1 text-small text-muted-foreground">and {noSalary.length - 30} more</span>}
                            </div>
                        </AlertDescription>
                    </Alert>
                )}

                {draft && unmarked > 0 && <Alert><AlertDescription>{unmarked} working days have no staff attendance marked this month. Unmarked days are not deducted — mark staff attendance first if some people were absent.</AlertDescription></Alert>}

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[['Gross', totals.gross], ['Deductions', totals.deductions], ['Net payable', totals.net], ['Paid', totals.paid]].map(([l, v]) => <div key={l} className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">{l}</p><p className="text-h3 font-semibold tabular-nums">{formatMoney(Number(v))}</p></div>)}
                </div>

                <SectionCard title="Payslips" description={draft ? 'Click Edit to add a bonus or a one-off deduction, or change the advance recovered this month.' : undefined}>
                    <div className="-mx-2 overflow-x-auto px-2">
                        <table className="w-full min-w-[56rem] text-small">
                            <thead><tr className="text-left text-muted-foreground">
                                {!draft && can.pay && <th className="w-8 py-2" />}
                                <th className="py-2 pr-2 font-medium">Staff</th><th className="py-2 pr-2 text-right font-medium">Gross</th><th className="py-2 pr-2 text-right font-medium">Attendance</th><th className="py-2 pr-2 text-right font-medium">Absence</th>
                                <th className="py-2 pr-2 text-right font-medium">Advance</th><th className="py-2 pr-2 text-right font-medium">Other ded.</th><th className="py-2 pr-2 text-right font-medium">Net</th><th className="py-2 pr-2 font-medium">Paid</th><th />
                            </tr></thead>
                            <tbody className="divide-y">
                                {slips.map((s) => {
                                    const fixedDed = s.deductions.reduce((n, d) => n + d.amount, 0);
                                    return (
                                        <tr key={s.id} className="align-top">
                                            {!draft && can.pay && <td className="py-2.5">{s.balance > 0 && <Checkbox checked={picked.includes(s.id)} onCheckedChange={(v) => setPicked((p) => (v ? [...p, s.id] : p.filter((x) => x !== s.id)))} aria-label={`Select ${s.employee?.name}`} />}</td>}
                                            <td className="py-2.5 pr-2"><a href={tenantUrl(slug, `staff/${s.employee?.id}#salary`)} className="font-medium hover:underline">{s.employee?.name}</a><span className="block text-muted-foreground">{s.employee?.employee_no}{s.employee?.designation ? ` · ${s.employee.designation}` : ''}{s.prorate < 1 ? ` · ${Math.round(s.prorate * 100)}% of month` : ''}</span></td>
                                            <td className="py-2.5 pr-2 text-right tabular-nums">{formatMoney(s.gross)}{s.bonus > 0 && <span className="block text-success">+{formatMoney(s.bonus)} bonus</span>}</td>
                                            <td className="py-2.5 pr-2 text-right tabular-nums" title={`Present ${s.attendance.present}, absent ${s.attendance.absent}, late ${s.attendance.late}, half day ${s.attendance.half_day}, leave ${s.attendance.leave}${s.attendance.unpaid_leave ? ` (unpaid ${s.attendance.unpaid_leave})` : ''}, unmarked ${s.attendance.unmarked}`}>
                                                {s.attendance.present + s.attendance.late}/{s.attendance.working_days}{s.attendance.deduct_days > 0 && <span className="block text-destructive">{s.attendance.deduct_days} day{s.attendance.deduct_days === 1 ? '' : 's'} off</span>}{s.attendance.unmarked > 0 && <span className="block text-muted-foreground">{s.attendance.unmarked} unmarked</span>}
                                            </td>
                                            <td className="py-2.5 pr-2 text-right tabular-nums">{s.absent_deduction ? formatMoney(s.absent_deduction) : '—'}</td>
                                            <td className="py-2.5 pr-2 text-right tabular-nums">{s.advance_deduction ? formatMoney(s.advance_deduction) : '—'}</td>
                                            <td className="py-2.5 pr-2 text-right tabular-nums">{fixedDed + s.other_deduction ? formatMoney(fixedDed + s.other_deduction) : '—'}</td>
                                            <td className="py-2.5 pr-2 text-right font-semibold tabular-nums">{formatMoney(s.net)}</td>
                                            <td className="py-2.5 pr-2">
                                                {draft ? <span className="text-muted-foreground">—</span> : <StatusBadge status={s.status === 'paid' ? 'paid' : s.status === 'partial' ? 'partial' : 'unpaid'} />}
                                                {s.payments.map((p) => <span key={p.id} className={cn('mt-1 flex items-center gap-1 text-muted-foreground', p.status === 'reversed' && 'line-through')}>{formatDate(p.paid_on)} · {formatMoney(p.amount)}{can.pay && p.status === 'valid' && <button type="button" className="text-primary hover:underline" onClick={() => setReversing({ id: p.id, name: s.employee?.name ?? '' })} aria-label="Reverse payment"><Undo2 className="size-3" /></button>}</span>)}
                                            </td>
                                            <td className="py-2.5 text-right whitespace-nowrap">
                                                {draft && can.generate && <Button size="icon-sm" variant="ghost" onClick={() => setEditing(s)} aria-label={`Edit ${s.employee?.name}`}><Pencil /></Button>}
                                                <Button size="icon-sm" variant="ghost" asChild><a href={`${runUrl}/payslips?ids[]=${s.id}`} target="_blank" rel="noopener" aria-label="Payslip"><Printer /></a></Button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    {slips.length === 0 && <p className="text-small text-muted-foreground">{noSalary.length ? 'No payslips yet: set salaries for the staff listed above, then press Recalculate.' : 'No staff are working in this month yet. Add staff first, then press Recalculate.'}</p>}
                </SectionCard>
            </div>
            {editing && <AdjustDialog slip={editing} url={`${base}/payslips/${editing.id}`} onClose={() => setEditing(null)} />}
            {paying && <PayDialog runUrl={runUrl} slips={slips.filter((s) => picked.includes(s.id) && s.balance > 0)} methods={methods} today={today} onClose={() => setPaying(false)} />}
            <ReverseDialog payment={reversing} url={base} onClose={() => setReversing(null)} />
        </>
    );
}

function AdjustDialog({ slip, url, onClose }: { slip: Slip; url: string; onClose: () => void }) {
    const form = useForm({ bonus: String(slip.bonus || ''), bonus_note: slip.bonus_note ?? '', other_deduction: String(slip.other_deduction || ''), other_deduction_note: slip.other_deduction_note ?? '', advance_deduction: String(slip.advance_deduction || ''), absent_deduction: String(slip.absent_deduction || '') });
    const err = form.errors as Record<string, string>;
    const submit = (e: FormEvent) => { e.preventDefault(); form.transform((d) => ({ ...d, bonus: d.bonus || 0, other_deduction: d.other_deduction || 0, advance_deduction: d.advance_deduction || 0, absent_deduction: d.absent_deduction || 0 })); form.put(url, { preserveScroll: true, onSuccess: onClose }); };
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader><DialogTitle>{slip.employee?.name} · this month</DialogTitle><DialogDescription>Changes apply to this month only. The salary itself is changed on the staff profile.</DialogDescription></DialogHeader>
                <form onSubmit={submit} className="grid grid-cols-2 gap-3" noValidate>
                    <FormField label="Bonus (Rs)" htmlFor="a_b" error={err.bonus}><Input id="a_b" type="number" min={0} value={form.data.bonus} onChange={(e) => form.setData('bonus', e.target.value)} /></FormField>
                    <FormField label="Bonus for" htmlFor="a_bn" error={err.bonus_note}><Input id="a_bn" placeholder="e.g. Eid bonus" value={form.data.bonus_note} onChange={(e) => form.setData('bonus_note', e.target.value)} /></FormField>
                    <FormField label="Other deduction (Rs)" htmlFor="a_o" error={err.other_deduction}><Input id="a_o" type="number" min={0} value={form.data.other_deduction} onChange={(e) => form.setData('other_deduction', e.target.value)} /></FormField>
                    <FormField label="Deduction for" htmlFor="a_on" error={err.other_deduction_note}><Input id="a_on" placeholder="e.g. Damaged equipment" value={form.data.other_deduction_note} onChange={(e) => form.setData('other_deduction_note', e.target.value)} /></FormField>
                    <FormField label="Absence deduction (Rs)" htmlFor="a_abs" error={err.absent_deduction} hint={`${slip.attendance.deduct_days} day(s) from attendance`}><Input id="a_abs" type="number" min={0} value={form.data.absent_deduction} onChange={(e) => form.setData('absent_deduction', e.target.value)} /></FormField>
                    <FormField label="Advance recovery (Rs)" htmlFor="a_adv" error={err.advance_deduction} hint={slip.outstanding_advance ? `${formatMoney(slip.outstanding_advance)} outstanding` : 'No advance outstanding'}><Input id="a_adv" type="number" min={0} max={slip.outstanding_advance ?? 0} value={form.data.advance_deduction} onChange={(e) => form.setData('advance_deduction', e.target.value)} /></FormField>
                    <DialogFooter className="col-span-2"><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function PayDialog({ runUrl, slips, methods, today, onClose }: { runUrl: string; slips: Slip[]; methods: Record<string, string>; today: string; onClose: () => void }) {
    const form = useForm({ amounts: Object.fromEntries(slips.map((s) => [s.id, String(s.balance)])) as Record<string, string>, paid_on: today, method: slips.every((s) => s.employee?.salary_method === 'bank') ? 'bank' : 'cash', reference: '' });
    const total = useMemo(() => Object.values(form.data.amounts).reduce((n, v) => n + (Number(v) || 0), 0), [form.data.amounts]);
    const err = form.errors as Record<string, string>;
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader><DialogTitle>Pay salaries</DialogTitle><DialogDescription>Recorded as money out in the cashbook. A mistake is reversed, never edited.</DialogDescription></DialogHeader>
                <form onSubmit={(e) => { e.preventDefault(); form.post(`${runUrl}/pay`, { preserveScroll: true, onSuccess: onClose }); }} className="grid gap-3" noValidate>
                    <ul className="max-h-64 divide-y overflow-y-auto rounded-lg border text-small">
                        {slips.map((s) => <li key={s.id} className="flex items-center justify-between gap-3 px-3 py-2"><span>{s.employee?.name}{s.bank && <span className="block text-muted-foreground">{s.bank}</span>}</span><Input aria-label={`Amount for ${s.employee?.name}`} type="number" min={0} max={s.balance} className={cn('h-9 w-28', err[`amounts.${s.id}`] && 'border-destructive')} value={form.data.amounts[s.id]} onChange={(e) => form.setData('amounts', { ...form.data.amounts, [s.id]: e.target.value })} /></li>)}
                    </ul>
                    {Object.keys(err).filter((k) => k.startsWith('amounts')).map((k) => <p key={k} className="text-small text-destructive">{err[k]}</p>)}
                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="Date" htmlFor="pay_d" error={err.paid_on}><Input id="pay_d" type="date" max={today} value={form.data.paid_on} onChange={(e) => form.setData('paid_on', e.target.value)} /></FormField>
                        <FormField label="Method" htmlFor="pay_m" error={err.method}><NativeSelect id="pay_m" value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}>{Object.entries(methods).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                    </div>
                    {form.data.method !== 'cash' && <FormField label="Reference / cheque no." htmlFor="pay_r" error={err.reference}><Input id="pay_r" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} /></FormField>}
                    <DialogFooter className="items-center sm:justify-between"><span className="text-small">Total <b className="tabular-nums">{formatMoney(total)}</b></span><span className="flex gap-2"><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing} disabled={total <= 0}>Record payment</Button></span></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ReverseDialog({ payment, url, onClose }: { payment: { id: number; name: string } | null; url: string; onClose: () => void }) {
    const form = useForm({ reason: '' });
    return (
        <Dialog open={payment !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader><DialogTitle>Reverse salary payment to {payment?.name}?</DialogTitle><DialogDescription>The payment stays on record as reversed and the salary becomes due again.</DialogDescription></DialogHeader>
                <form onSubmit={(e) => { e.preventDefault(); form.post(`${url}/payments/${payment?.id}/reverse`, { preserveScroll: true, onSuccess: () => { form.reset(); onClose(); } }); }} className="grid gap-3" noValidate>
                    <FormField label="Reason" htmlFor="rv" error={form.errors.reason} required><Input id="rv" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="e.g. Paid to the wrong person" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" variant="destructive" loading={form.processing}>Reverse</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
