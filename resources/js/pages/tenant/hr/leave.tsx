import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CalendarOff, Check, Plus, Printer, Settings2, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Item = { id: number; employee: { id: number; name: string; employee_no: string; designation: string | null } | null; type: string | null; paid: boolean | null; from: string; to: string; days: number; half_day: boolean; reason: string; status: string; decided_by: string | null; decision_note: string | null; applied_by: string | null; mine: boolean };
type LType = { id: number; name: string; days_per_year: number; is_paid: boolean; is_active: boolean };
type Bal = { type: string; allowed: number; used: number; pending: number; remaining: number; paid: boolean };
type Props = {
    items: Item[]; filters: { status: string; year: number }; pendingCount: number; types: LType[]; employees: { id: number; name: string; employee_no: string }[];
    me: { id: number; name: string; balance: Bal[]; payslips: { id: number; run_id: number; period: string; net: number; status: string }[] } | null;
    can: { approve: boolean; apply: boolean; types: boolean }; today: string;
};
const TONE: Record<string, string> = { pending: 'pending', approved: 'active', rejected: 'cancelled', cancelled: 'cancelled' };
const month = (p: string) => new Date(`${p}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });

export default function Leave({ items, filters, pendingCount, types, employees, me, can, today }: Props) {
    useBreadcrumbs([{ title: 'Leave' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'leave');
    const confirm = useConfirm();
    const [applying, setApplying] = useState(false);
    const [rejecting, setRejecting] = useState<Item | null>(null);
    const [typesOpen, setTypesOpen] = useState(false);
    const reject = useForm({ decision: 'reject', note: '' });

    const cancel = async (l: Item) => { if (await confirm({ title: 'Cancel this leave?', description: l.status === 'approved' ? 'The leave marks in staff attendance are removed.' : undefined, confirmText: 'Cancel leave', tone: 'danger' })) router.post(`${base}/${l.id}/cancel`, {}, { preserveScroll: true }); };

    return (
        <>
            <Head title="Leave" />
            <div className="space-y-6">
                <PageHeader title={can.approve ? 'Leave' : 'My leave & pay'} description={can.approve ? `${pendingCount} waiting for approval. Approved leave is marked in staff attendance automatically.` : 'Apply for leave and see your balance and payslips.'}
                    actions={<div className="flex gap-2">{can.types && <Button variant="outline" onClick={() => setTypesOpen(true)}><Settings2 /> Leave types</Button>}{(can.apply || can.approve) && <Button onClick={() => setApplying(true)}><Plus /> {can.approve ? 'Add leave' : 'Apply for leave'}</Button>}</div>} />

                {me && (
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-2">
                        <SectionCard title={`My balance · ${filters.year}`}>
                            <ul className="divide-y text-small">{me.balance.map((b) => <li key={b.type} className="flex justify-between py-2"><span>{b.type}{!b.paid && <span className="text-muted-foreground"> (unpaid)</span>}</span><span className="tabular-nums">{b.allowed > 0 ? <><b>{b.remaining}</b> of {b.allowed} left</> : `${b.used} used`}{b.pending > 0 ? <span className="text-muted-foreground"> · {b.pending} pending</span> : null}</span></li>)}</ul>
                        </SectionCard>
                        <SectionCard title="My payslips">
                            {me.payslips.length === 0 ? <p className="text-small text-muted-foreground">No finalized payslips yet.</p> : (
                                <ul className="divide-y text-small">{me.payslips.map((p) => <li key={p.id} className="flex items-center justify-between py-2"><span>{month(p.period)}</span><span className="flex items-center gap-2"><span className="tabular-nums">{formatMoney(p.net)}</span><StatusBadge status={p.status === 'paid' ? 'paid' : p.status === 'partial' ? 'partial' : 'unpaid'} /><Button size="icon-sm" variant="ghost" asChild><a href={`${base}/payslips/${p.id}`} target="_blank" rel="noopener" aria-label="Open payslip"><Printer /></a></Button></span></li>)}</ul>
                            )}
                        </SectionCard>
                    </div>
                )}

                <div className="flex flex-wrap items-center gap-2">
                    {[['pending', 'Pending'], ['approved', 'Approved'], ['rejected', 'Rejected'], ['all', 'All']].map(([v, l]) => <Link key={v} href={`${base}?status=${v}&year=${filters.year}`} preserveScroll className={cn('rounded-lg px-3 py-1.5 text-small', filters.status === v ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted')}>{l}</Link>)}
                    <NativeSelect aria-label="Year" value={filters.year} onChange={(e) => router.get(base, { status: filters.status, year: e.target.value }, { preserveScroll: true })} className="ml-auto w-28">{[0, 1, 2].map((d) => { const y = Number(today.slice(0, 4)) - d; return <option key={y} value={y}>{y}</option>; })}</NativeSelect>
                </div>

                {items.length === 0 ? <EmptyState icon={CalendarOff} title="No leave applications" description={filters.status === 'pending' ? 'Nothing is waiting for approval.' : 'Nothing for this filter.'} /> : (
                    <ul className="space-y-3">
                        {items.map((l) => (
                            <li key={l.id} className="rounded-xl border bg-card p-4">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="font-medium">{l.employee ? <Link href={tenantUrl(slug, `staff/${l.employee.id}#leave`)} className="hover:underline">{l.employee.name}</Link> : '—'} <span className="font-normal text-muted-foreground">· {l.type}{l.paid === false ? ' (unpaid)' : ''}</span></p>
                                        <p className="text-small">{formatDate(l.from)}{l.to !== l.from ? ` – ${formatDate(l.to)}` : ''} · <b>{l.days} {l.days === 1 ? 'day' : 'days'}</b>{l.half_day ? ' (half day)' : ''}</p>
                                        <p className="mt-1 text-small text-muted-foreground">{l.reason}</p>
                                        {l.decided_by && l.status !== 'pending' && <p className="mt-1 text-small text-muted-foreground">{l.status === 'approved' ? 'Approved' : l.status === 'rejected' ? 'Rejected' : 'Cancelled'} by {l.decided_by}{l.decision_note ? ` — ${l.decision_note}` : ''}</p>}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <StatusBadge status={TONE[l.status]} label={l.status.charAt(0).toUpperCase() + l.status.slice(1)} />
                                        {can.approve && l.status === 'pending' && <><Button size="sm" onClick={() => router.post(`${base}/${l.id}/decide`, { decision: 'approve' }, { preserveScroll: true })}><Check /> Approve</Button><Button size="sm" variant="outline" onClick={() => setRejecting(l)}><X /> Reject</Button></>}
                                        {((can.approve && ['pending', 'approved'].includes(l.status)) || (l.mine && l.status === 'pending')) && <Button size="sm" variant="ghost" onClick={() => cancel(l)}>Cancel</Button>}
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {applying && <ApplyDialog base={base} types={types.filter((t) => t.is_active)} employees={can.approve ? employees : []} hasMe={!!me} approver={can.approve} today={today} balance={me?.balance ?? []} onClose={() => setApplying(false)} />}
            <Dialog open={rejecting !== null} onOpenChange={(o) => !o && setRejecting(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>Reject {rejecting?.employee?.name}’s leave?</DialogTitle></DialogHeader>
                    <form onSubmit={(e) => { e.preventDefault(); reject.post(`${base}/${rejecting?.id}/decide`, { preserveScroll: true, onSuccess: () => { reject.reset(); setRejecting(null); } }); }} className="grid gap-3" noValidate>
                        <FormField label="Reason" htmlFor="rj" error={reject.errors.note} required><Input id="rj" value={reject.data.note} onChange={(e) => reject.setData('note', e.target.value)} placeholder="e.g. Exams that week" /></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setRejecting(null)}>Cancel</Button><Button type="submit" variant="destructive" loading={reject.processing}>Reject</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            {typesOpen && <TypesDialog base={base} types={types} onClose={() => setTypesOpen(false)} />}
        </>
    );
}

function ApplyDialog({ base, types, employees, hasMe, approver, today, balance, onClose }: { base: string; types: LType[]; employees: { id: number; name: string; employee_no: string }[]; hasMe: boolean; approver: boolean; today: string; balance: Bal[]; onClose: () => void }) {
    const form = useForm({ employee_id: (hasMe ? '' : employees[0]?.id ?? '') as number | '', leave_type_id: types[0]?.id ?? 0, from_date: today, to_date: today, half_day: false, reason: '', approve_now: approver });
    const err = form.errors as Record<string, string>;
    const forSomeone = approver && form.data.employee_id !== '';
    const submit = (e: FormEvent) => { e.preventDefault(); form.transform((d) => ({ ...d, employee_id: d.employee_id || null })); form.post(base, { preserveScroll: true, onSuccess: onClose }); };
    const bal = balance.find((b) => b.type === types.find((t) => t.id === form.data.leave_type_id)?.name);
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader><DialogTitle>{approver ? 'Add leave' : 'Apply for leave'}</DialogTitle><DialogDescription>Only working days are counted.</DialogDescription></DialogHeader>
                <form onSubmit={submit} className="grid grid-cols-2 gap-3" noValidate>
                    {approver && (
                        <FormField label="For" htmlFor="lv_e" error={err.employee_id} className="col-span-2">
                            <NativeSelect id="lv_e" value={form.data.employee_id} onChange={(e) => form.setData('employee_id', e.target.value ? Number(e.target.value) : '')}>
                                {hasMe && <option value="">Myself</option>}
                                {employees.map((x) => <option key={x.id} value={x.id}>{x.name} ({x.employee_no})</option>)}
                            </NativeSelect>
                        </FormField>
                    )}
                    <FormField label="Type" htmlFor="lv_t" error={err.leave_type_id} className="col-span-2" hint={!forSomeone && bal && bal.allowed > 0 ? `${bal.remaining} days left this year` : undefined}><NativeSelect id="lv_t" value={form.data.leave_type_id} onChange={(e) => form.setData('leave_type_id', Number(e.target.value))}>{types.map((t) => <option key={t.id} value={t.id}>{t.name}{t.is_paid ? '' : ' (unpaid)'}</option>)}</NativeSelect></FormField>
                    <FormField label="From" htmlFor="lv_f" error={err.from_date}><Input id="lv_f" type="date" value={form.data.from_date} onChange={(e) => form.setData((d) => ({ ...d, from_date: e.target.value, to_date: d.to_date < e.target.value ? e.target.value : d.to_date }))} /></FormField>
                    <FormField label="To" htmlFor="lv_to" error={err.to_date}><Input id="lv_to" type="date" min={form.data.from_date} value={form.data.to_date} onChange={(e) => form.setData('to_date', e.target.value)} /></FormField>
                    {form.data.from_date === form.data.to_date && <label className="col-span-2 flex items-center gap-2 text-small"><Checkbox checked={form.data.half_day} onCheckedChange={(c) => form.setData('half_day', c === true)} /> Half day</label>}
                    <FormField label="Reason" htmlFor="lv_r" error={err.reason} className="col-span-2" required><Textarea id="lv_r" className="min-h-16" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></FormField>
                    {approver && <label className="col-span-2 flex items-center gap-2 text-small"><Checkbox checked={form.data.approve_now} onCheckedChange={(c) => form.setData('approve_now', c === true)} /> Approve now</label>}
                    <DialogFooter className="col-span-2"><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>{approver && form.data.approve_now ? 'Save' : 'Apply'}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function TypesDialog({ base, types, onClose }: { base: string; types: LType[]; onClose: () => void }) {
    const [edit, setEdit] = useState<LType | null>(null);
    const form = useForm({ name: '', days_per_year: '0', is_paid: true, is_active: true });
    const pick = (t: LType | null) => { setEdit(t); form.clearErrors(); form.setData(t ? { name: t.name, days_per_year: String(t.days_per_year), is_paid: t.is_paid, is_active: t.is_active } : { name: '', days_per_year: '0', is_paid: true, is_active: true }); };
    const save = (e: FormEvent) => { e.preventDefault(); const o = { preserveScroll: true, onSuccess: () => pick(null) }; edit ? form.put(`${base}/types/${edit.id}`, o) : form.post(`${base}/types`, o); };
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader><DialogTitle>Leave types</DialogTitle><DialogDescription>Days per year is the yearly allowance (0 = no limit). Unpaid leave is deducted in payroll.</DialogDescription></DialogHeader>
                <ul className="divide-y rounded-lg border text-small">{types.map((t) => <li key={t.id}><button type="button" onClick={() => pick(t)} className={cn('flex w-full justify-between px-3 py-2 text-left hover:bg-muted', edit?.id === t.id && 'bg-muted')}><span>{t.name}{!t.is_active && ' (off)'}</span><span className="text-muted-foreground">{t.days_per_year || '∞'} days · {t.is_paid ? 'paid' : 'unpaid'}</span></button></li>)}</ul>
                <form onSubmit={save} className="grid grid-cols-2 gap-3" noValidate>
                    <FormField label={edit ? `Edit ${edit.name}` : 'New type'} htmlFor="lt_n" error={form.errors.name} className="col-span-2"><Input id="lt_n" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="e.g. Maternity leave" /></FormField>
                    <FormField label="Days per year" htmlFor="lt_d" error={form.errors.days_per_year}><Input id="lt_d" type="number" min={0} value={form.data.days_per_year} onChange={(e) => form.setData('days_per_year', e.target.value)} /></FormField>
                    <div className="flex flex-col justify-end gap-2 text-small"><label className="flex items-center gap-2"><Switch checked={form.data.is_paid} onCheckedChange={(c) => form.setData('is_paid', c)} /> Paid</label><label className="flex items-center gap-2"><Switch checked={form.data.is_active} onCheckedChange={(c) => form.setData('is_active', c)} /> In use</label></div>
                    <DialogFooter className="col-span-2">{edit && <Button type="button" variant="ghost" onClick={() => pick(null)}>New</Button>}<Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
