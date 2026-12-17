import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, Banknote, Download, FileText, GraduationCap, Pencil, Printer, Trash2, TrendingDown, TrendingUp, Upload } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DescriptionList } from '@/components/data/description-list';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { FilePicker } from '@/components/form/file-picker';
import { NativeSelect } from '@/components/form/native-select';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { PhotoPicker } from '@/components/students/photo-cropper';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { localToday } from '@/lib/dates';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import { fmtCnic } from '@/types/students';

type Emp = {
    id: number; employee_no: string; name: string; father_name: string | null; gender: string | null; cnic: string | null; email: string | null; designation: string | null; department: string | null; employment_type: string;
    qualification: string | null; address: string | null; is_teacher: boolean; status: string; emergency_contact_name: string | null; salary_method: string; bank_name: string | null; bank_account_title: string | null; bank_account_no: string | null;
    phone: string | null; alt_phone: string | null; emergency_contact_phone: string | null; raw: { phone: string; alt_phone: string; emergency_contact_phone: string };
    date_of_birth: string | null; joining_date: string | null; leaving_date: string | null; photo: string | null; user: { login: string; status: string } | null;
};
type Line = { name: string; amount: number };
type Salary = {
    basic: number; earnings: Line[]; deductions: Line[]; gross: number; net: number;
    components: { id: number; name: string; type: 'earning' | 'deduction'; calc: 'fixed' | 'percent'; default_value: number; is_active: boolean }[]; values: Record<string, number>;
    history: { id: number; change: string; old: number | null; new: number | null; effective_from: string; reason: string; by: string | null }[];
    advances: { id: number; amount: number; given_on: string; installment: number; start_period: string; status: string; remaining: number; reason: string | null }[]; outstanding: number;
    payslips: { id: number; period: string | null; run_id: number; run_status: string | null; gross: number; net: number; paid: number; status: string }[];
    payments: { id: number; amount: number; paid_on: string; method: string; status: string }[];
};
type Props = {
    employee: Emp; documents: { id: number; title: string; type: string; url: string | null; size: number | null; created_at: string | null }[]; documentTypes: Record<string, string>;
    attendance: { months: ({ month: string; total: number } & Record<string, number | string>)[] }; salary: Salary | null;
    leave: { year: number; balance: { type: string; allowed: number; used: number; pending: number; remaining: number; paid: boolean }[] } | null;
    can: { edit: boolean; documents: boolean; salaryEdit: boolean; leave: boolean }; types: Record<string, string>; statuses: Record<string, string>; genders: Record<string, string>;
};
const month = (p: string | null) => (p ? new Date(`${p}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' }) : '—');

export default function StaffShow(props: Props) {
    const { employee: e, salary, can } = props;
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, `staff/${e.id}`);
    useBreadcrumbs([{ title: 'Staff', href: tenantUrl(slug, 'staff') }, { title: e.name }]);
    const [editing, setEditing] = useState(false);
    const [tab, setTab] = useState(typeof window !== 'undefined' && window.location.hash ? window.location.hash.slice(1) : 'overview');
    const [salaryOpen, setSalaryOpen] = useState(false);
    const openSalary = () => { setTab('salary'); history.replaceState(history.state, '', '#salary'); setSalaryOpen(true); };

    return (
        <>
            <Head title={e.name} />
            <div className="space-y-6">
                <div className="flex flex-col gap-4 rounded-xl border bg-card p-4 sm:flex-row sm:items-start sm:p-5">
                    {can.edit ? <PhotoPicker compact value={e.photo} onChange={(file) => router.post(`${url}/photo`, { photo: file }, { preserveScroll: true, forceFormData: true })} /> : e.photo && <img src={e.photo} alt="" className="h-25 w-20 rounded-lg border object-cover" />}
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-h2 font-semibold">{e.name}</h1><StatusBadge status={e.status} label={props.statuses[e.status]} />{e.is_teacher && <span className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-small text-primary"><GraduationCap className="size-3.5" /> Teacher</span>}</div>
                        <p className="mt-1 text-muted-foreground">{[e.employee_no, e.designation, e.department, props.types[e.employment_type]].filter(Boolean).join(' · ')}</p>
                        {salary && <p className="mt-2 text-small">Monthly: <b className="tabular-nums">{formatMoney(salary.net)}</b> net <span className="text-muted-foreground">({formatMoney(salary.gross)} gross)</span>{salary.outstanding > 0 && <span className="text-amber-700 dark:text-warning"> · advance outstanding {formatMoney(salary.outstanding)}</span>}</p>}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {salary && can.salaryEdit && salary.basic > 0 && <Button variant="outline" onClick={openSalary}><Banknote /> Change salary</Button>}
                        {can.edit && <Button variant="outline" onClick={() => setEditing(true)}><Pencil /> Edit details</Button>}
                    </div>
                </div>

                {salary && can.salaryEdit && salary.basic <= 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-small text-amber-900 dark:border-warning/40 dark:bg-warning/10 dark:text-warning">
                        <span className="flex items-center gap-2"><AlertTriangle className="size-4 shrink-0" /> No salary set yet. {e.name} is left out of payroll until you set one.</span>
                        <Button size="sm" onClick={openSalary}><Banknote /> Set salary</Button>
                    </div>
                )}

                <Tabs value={tab} onValueChange={(v) => { setTab(v); history.replaceState(history.state, '', `#${v}`); }}>
                    <div className="-mx-1 overflow-x-auto px-1"><TabsList>
                        <TabsTrigger value="overview">Overview</TabsTrigger>
                        {salary && <TabsTrigger value="salary">Salary</TabsTrigger>}
                        {salary && <TabsTrigger value="payslips">Payslips & advances</TabsTrigger>}
                        <TabsTrigger value="attendance">Attendance</TabsTrigger>
                        {props.leave && <TabsTrigger value="leave">Leave</TabsTrigger>}
                        <TabsTrigger value="documents">Documents{props.documents.length ? ` (${props.documents.length})` : ''}</TabsTrigger>
                    </TabsList></div>

                    <TabsContent value="overview" className="mt-4 space-y-4">
                        <SectionCard title="Personal & job details">
                            <DescriptionList columns={3} items={[
                                ['Father / husband', e.father_name ?? '—'], ['Gender', e.gender ? props.genders[e.gender] : '—'], ['Date of birth', formatDate(e.date_of_birth) || '—'],
                                ['CNIC', fmtCnic(e.cnic) || '—'], ['Mobile', e.phone ?? '—'], ['Other mobile', e.alt_phone ?? '—'],
                                ['Email', e.email ?? '—'], ['Qualification', e.qualification ?? '—'], ['Joined', formatDate(e.joining_date) || '—'],
                                ...(e.leaving_date ? [['Left', formatDate(e.leaving_date)] as [string, string]] : []),
                                ['Emergency contact', e.emergency_contact_name ? `${e.emergency_contact_name}${e.emergency_contact_phone ? ` · ${e.emergency_contact_phone}` : ''}` : '—'],
                                ['Address', e.address ?? '—'], ['Login', e.user ? e.user.login : 'None'],
                            ]} />
                        </SectionCard>
                        <SectionCard title="Salary payment">
                            <DescriptionList columns={3} items={[['Paid by', e.salary_method === 'bank' ? 'Bank transfer' : 'Cash'], ['Bank', e.bank_name ?? '—'], ['Account', e.bank_account_no ? `${e.bank_account_title ? `${e.bank_account_title} · ` : ''}${e.bank_account_no}` : '—']]} />
                        </SectionCard>
                    </TabsContent>

                    {salary && <TabsContent value="salary" className="mt-4"><SalaryTab url={url} salary={salary} canEdit={can.salaryEdit} open={salaryOpen} setOpen={setSalaryOpen} /></TabsContent>}

                    {salary && (
                        <TabsContent value="payslips" className="mt-4 space-y-4">
                            <SectionCard title="Payslips">
                                {salary.payslips.length === 0 ? <p className="text-small text-muted-foreground">No payroll yet.</p> : (
                                    <ul className="divide-y text-small">{salary.payslips.map((p) => (
                                        <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                            <Link href={tenantUrl(slug, `payroll/runs/${p.run_id}`)} className="font-medium hover:underline">{month(p.period)}{p.run_status === 'draft' && <span className="ml-1 font-normal text-muted-foreground">(draft)</span>}</Link>
                                            <span className="flex items-center gap-2"><span className="tabular-nums">{formatMoney(p.net)}</span><StatusBadge status={p.status === 'paid' ? 'paid' : p.status === 'partial' ? 'partial' : 'unpaid'} />
                                                <Button size="icon-sm" variant="ghost" asChild><a href={tenantUrl(slug, `payroll/runs/${p.run_id}/payslips?ids[]=${p.id}`)} target="_blank" rel="noopener" aria-label="Print payslip"><Printer /></a></Button></span>
                                        </li>
                                    ))}</ul>
                                )}
                            </SectionCard>
                            <SectionCard title="Salary advances" actions={can.salaryEdit && <Button size="sm" variant="outline" asChild><Link href={tenantUrl(slug, `payroll/advances?employee=${e.id}`)}>Give advance</Link></Button>}>
                                {salary.advances.length === 0 ? <p className="text-small text-muted-foreground">None.</p> : (
                                    <ul className="divide-y text-small">{salary.advances.map((a) => (
                                        <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                            <span>{formatDate(a.given_on)} · {formatMoney(a.amount)}<span className="text-muted-foreground"> · {formatMoney(a.installment)}/month from {month(a.start_period)}{a.reason ? ` · ${a.reason}` : ''}</span></span>
                                            <span className="flex items-center gap-2">{a.status === 'active' && <span className="tabular-nums">{formatMoney(a.remaining)} left</span>}<StatusBadge status={a.status === 'active' ? 'pending' : a.status === 'closed' ? 'paid' : 'cancelled'} label={a.status === 'active' ? 'Recovering' : a.status === 'closed' ? 'Recovered' : 'Cancelled'} /></span>
                                        </li>
                                    ))}</ul>
                                )}
                            </SectionCard>
                        </TabsContent>
                    )}

                    <TabsContent value="attendance" className="mt-4">
                        <SectionCard title="Attendance — last 6 months" description="From staff attendance.">
                            {props.attendance.months.length === 0 ? <p className="text-small text-muted-foreground">No attendance recorded.</p> : (
                                <table className="w-full text-small"><thead><tr className="text-left text-muted-foreground"><th className="py-2 font-medium">Month</th>{['P', 'A', 'L', 'H', 'Lv'].map((h) => <th key={h} className="py-2 text-right font-medium">{h}</th>)}</tr></thead>
                                    <tbody className="divide-y">{props.attendance.months.map((m) => <tr key={m.month}><td className="py-2">{month(m.month)}</td>{['present', 'absent', 'late', 'half_day', 'leave'].map((k) => <td key={k} className="py-2 text-right tabular-nums">{Number(m[k] ?? 0)}</td>)}</tr>)}</tbody></table>
                            )}
                        </SectionCard>
                    </TabsContent>

                    {props.leave && (
                        <TabsContent value="leave" className="mt-4">
                            <SectionCard title={`Leave balance ${props.leave.year}`} actions={can.leave && <Button size="sm" variant="outline" asChild><Link href={tenantUrl(slug, `leave?status=all`)}>All leave</Link></Button>}>
                                <ul className="divide-y text-small">{props.leave.balance.map((b) => <li key={b.type} className="flex justify-between py-2"><span>{b.type}{!b.paid && <span className="text-muted-foreground"> (unpaid)</span>}</span><span className="tabular-nums">{b.allowed > 0 ? `${b.used} used · ${b.remaining} left of ${b.allowed}` : `${b.used} used`}{b.pending > 0 ? ` · ${b.pending} pending` : ''}</span></li>)}</ul>
                            </SectionCard>
                        </TabsContent>
                    )}

                    <TabsContent value="documents" className="mt-4"><DocumentsCard url={url} documents={props.documents} types={props.documentTypes} canEdit={can.documents} /></TabsContent>
                </Tabs>
            </div>
            {editing && <EditDialog e={e} url={url} onClose={() => setEditing(false)} types={props.types} statuses={props.statuses} genders={props.genders} />}
        </>
    );
}

type SalaryMode = 'increase' | 'decrease' | 'set';

function SalaryTab({ url, salary, canEdit, open, setOpen }: { url: string; salary: Salary; canEdit: boolean; open: boolean; setOpen: (v: boolean) => void }) {
    const active = salary.components.filter((c) => c.is_active || salary.values[c.id]);
    const old = salary.basic || 0;
    const form = useForm({ basic_salary: String(salary.basic || ''), components: Object.fromEntries(active.map((c) => [c.id, salary.values[c.id] !== undefined ? String(salary.values[c.id]) : ''])) as Record<string, string>, effective_from: localToday(), reason: '' });
    const err = form.errors as Record<string, string>;
    // Increase / decrease work on the basic salary, by rupees or by percent.
    const [mode, setMode] = useState<SalaryMode>(old > 0 ? 'increase' : 'set');
    const [by, setBy] = useState({ value: '', unit: 'percent' as 'percent' | 'rs' });
    const [reasonTyped, setReasonTyped] = useState(false);
    const newBasic = (m: SalaryMode, v: string, unit: 'percent' | 'rs') => {
        const n = Number(v) || 0;
        const change = unit === 'percent' ? Math.round((old * n) / 100) : Math.round(n);
        return m === 'increase' ? old + change : Math.max(0, old - change);
    };
    const suggest = (m: SalaryMode, v: string, unit: 'percent' | 'rs') => {
        if (!Number(v) || m === 'set') return '';
        const amt = unit === 'percent' ? `${Number(v)}%` : `Rs ${Number(v).toLocaleString('en-PK')}`;
        return m === 'increase' ? `Increment ${amt}` : `Salary decrease ${amt}`;
    };
    const applyChange = (m: SalaryMode, v: string, unit: 'percent' | 'rs') => {
        setBy({ value: v, unit });
        form.setData((d) => ({ ...d, basic_salary: m === 'set' ? d.basic_salary : String(newBasic(m, v, unit)), reason: reasonTyped ? d.reason : suggest(m, v, unit) }));
    };
    const pickMode = (m: SalaryMode) => {
        setMode(m);
        if (m === 'set') form.setData((d) => ({ ...d, basic_salary: String(old || ''), reason: reasonTyped ? d.reason : '' }));
        else applyChange(m, by.value, by.unit);
    };
    const target = Number(form.data.basic_salary) || 0;
    const diff = target - old;
    const save = (ev: FormEvent) => { ev.preventDefault(); form.put(`${url}/salary`, { preserveScroll: true, onSuccess: () => { setOpen(false); form.setData('reason', ''); setBy({ value: '', unit: by.unit }); setReasonTyped(false); } }); };
    return (
        <div className="space-y-4">
            <SectionCard title="Salary structure" actions={canEdit && <Button size="sm" onClick={() => setOpen(true)}><Pencil /> {salary.basic > 0 ? 'Change salary' : 'Set salary'}</Button>}>
                {salary.basic <= 0 ? <p className="text-small text-muted-foreground">No salary set — this person is left out of payroll until a basic salary is entered.</p> : (
                    <div className="grid gap-6 sm:grid-cols-2">
                        <table className="text-small"><tbody className="divide-y">
                            <tr><td className="py-1.5">Basic salary</td><td className="py-1.5 text-right tabular-nums">{formatMoney(salary.basic)}</td></tr>
                            {salary.earnings.map((x) => <tr key={x.name}><td className="py-1.5">{x.name}</td><td className="py-1.5 text-right tabular-nums">{formatMoney(x.amount)}</td></tr>)}
                            <tr className="font-semibold"><td className="py-1.5">Gross</td><td className="py-1.5 text-right tabular-nums">{formatMoney(salary.gross)}</td></tr>
                        </tbody></table>
                        <table className="text-small"><tbody className="divide-y">
                            {salary.deductions.length === 0 && <tr><td className="py-1.5 text-muted-foreground">No fixed deductions</td><td /></tr>}
                            {salary.deductions.map((x) => <tr key={x.name}><td className="py-1.5">{x.name}</td><td className="py-1.5 text-right tabular-nums">{formatMoney(x.amount)}</td></tr>)}
                            <tr className="font-semibold"><td className="py-1.5">Net (before absence & advances)</td><td className="py-1.5 text-right tabular-nums">{formatMoney(salary.net)}</td></tr>
                        </tbody></table>
                    </div>
                )}
            </SectionCard>
            <SectionCard title="Salary history" description="Every change, with the reason. This list cannot be edited.">
                {salary.history.length === 0 ? <p className="text-small text-muted-foreground">No changes yet.</p> : (
                    <ul className="divide-y text-small">{salary.history.map((h) => <li key={h.id} className="py-2"><p><b>{h.change}</b>: {h.old !== null ? `${formatMoney(h.old)} → ` : ''}{h.new !== null ? formatMoney(h.new) : 'removed'}</p><p className="text-muted-foreground">{h.reason} · from {formatDate(h.effective_from)}{h.by ? ` · ${h.by}` : ''}</p></li>)}</ul>
                )}
            </SectionCard>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader><DialogTitle>{salary.basic > 0 ? 'Change salary' : 'Set salary'}</DialogTitle><DialogDescription>Used from the next payroll you prepare. The old amounts and your reason are kept in salary history.</DialogDescription></DialogHeader>
                    <form onSubmit={save} className="grid gap-3" noValidate>
                        {old > 0 && (
                            <div className="grid grid-cols-3 gap-1 rounded-lg bg-muted p-1" role="radiogroup" aria-label="Kind of change">
                                {([['increase', 'Increase', TrendingUp], ['decrease', 'Decrease', TrendingDown], ['set', 'New amount', Pencil]] as const).map(([k, label, Icon]) => (
                                    <button key={k} type="button" role="radio" aria-checked={mode === k} onClick={() => pickMode(k)}
                                        className={cn('flex items-center justify-center gap-1.5 rounded-md px-2 py-1.5 text-small font-medium', mode === k ? 'bg-background shadow-sm' : 'text-muted-foreground hover:text-foreground')}><Icon className="size-4" /> {label}</button>
                                ))}
                            </div>
                        )}
                        {old > 0 && mode !== 'set' ? (
                            <FormField label={`${mode === 'increase' ? 'Increase' : 'Decrease'} basic salary by`} htmlFor="s_by" error={err.basic_salary} required>
                                <div className="flex gap-2">
                                    <Input id="s_by" type="number" min={0} inputMode="decimal" autoFocus value={by.value} placeholder={by.unit === 'percent' ? 'e.g. 10' : 'e.g. 2000'} onChange={(ev) => applyChange(mode, ev.target.value, by.unit)} />
                                    <NativeSelect aria-label="Percent or rupees" className="w-28" value={by.unit} onChange={(ev) => applyChange(mode, by.value, ev.target.value as 'percent' | 'rs')}><option value="percent">%</option><option value="rs">Rupees</option></NativeSelect>
                                </div>
                            </FormField>
                        ) : (
                            <FormField label="Basic salary (Rs / month)" htmlFor="s_basic" error={err.basic_salary} required><Input id="s_basic" type="number" min={0} inputMode="numeric" value={form.data.basic_salary} onChange={(ev) => form.setData('basic_salary', ev.target.value)} /></FormField>
                        )}
                        {old > 0 && diff !== 0 && target > 0 && (
                            <p className={cn('rounded-md px-3 py-2 text-small', diff > 0 ? 'bg-emerald-50 text-emerald-800 dark:bg-success/10 dark:text-success' : 'bg-amber-50 text-amber-900 dark:bg-warning/10 dark:text-warning')}>
                                Basic salary: <b className="tabular-nums">{formatMoney(old)}</b> → <b className="tabular-nums">{formatMoney(target)}</b> ({diff > 0 ? '+' : '−'}{formatMoney(Math.abs(diff))}, {diff > 0 ? '+' : '−'}{Math.round((Math.abs(diff) * 1000) / old) / 10}%). Allowances in % change with it.
                            </p>
                        )}
                        {active.length > 0 && (
                            <div className="grid gap-2 rounded-lg border p-3">
                                <p className="text-small font-medium">Allowances & deductions <span className="font-normal text-muted-foreground">(leave empty if not given)</span></p>
                                {active.map((c) => (
                                    <div key={c.id} className="flex items-center gap-3">
                                        <label htmlFor={`sc_${c.id}`} className="flex-1 text-small">{c.name} <span className="text-muted-foreground">· {c.type === 'earning' ? 'allowance' : 'deduction'}</span></label>
                                        <Input id={`sc_${c.id}`} type="number" min={0} className="h-9 w-28" placeholder={c.calc === 'percent' ? '%' : 'Rs'} value={form.data.components[c.id] ?? ''} onChange={(ev) => form.setData('components', { ...form.data.components, [c.id]: ev.target.value })} />
                                        <span className="w-6 text-small text-muted-foreground">{c.calc === 'percent' ? '%' : 'Rs'}</span>
                                    </div>
                                ))}
                                {Object.keys(err).filter((k) => k.startsWith('components.')).map((k) => <p key={k} className="text-small text-destructive">{err[k]}</p>)}
                            </div>
                        )}
                        <FormField label="Effective from" htmlFor="s_eff" error={err.effective_from} required><Input id="s_eff" type="date" value={form.data.effective_from} onChange={(ev) => form.setData('effective_from', ev.target.value)} /></FormField>
                        <FormField label="Reason" htmlFor="s_reason" error={err.reason} required><Input id="s_reason" placeholder="e.g. Joining salary, Annual increment 10%" value={form.data.reason} onChange={(ev) => { setReasonTyped(true); form.setData('reason', ev.target.value); }} /></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setOpen(false)}>Cancel</Button><Button type="submit" loading={form.processing} disabled={old > 0 && mode !== 'set' && diff === 0}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function DocumentsCard({ url, documents, types, canEdit }: { url: string; documents: Props['documents']; types: Record<string, string>; canEdit: boolean }) {
    const confirm = useConfirm();
    const [open, setOpen] = useState(false);
    const form = useForm({ title: '', type: 'cnic', file: null as File | null });
    return (
        <SectionCard title="Documents" description="CNIC copy, CV, degrees, experience letters, contract (PDF, image or Word, up to 5 MB)." actions={canEdit && <Button size="sm" onClick={() => setOpen(true)}><Upload /> Upload</Button>}>
            {documents.length === 0 ? <p className="text-small text-muted-foreground">No documents uploaded.</p> : (
                <ul className="divide-y">{documents.map((d) => (
                    <li key={d.id} className="flex items-center justify-between gap-3 py-2.5">
                        <span className="flex min-w-0 items-center gap-3"><FileText className="size-5 shrink-0 text-muted-foreground" /><span className="min-w-0"><span className="block truncate font-medium">{d.title}</span><span className="text-small text-muted-foreground">{types[d.type] ?? d.type} · {formatDate(d.created_at)}</span></span></span>
                        <span className="flex gap-1">{d.url && <Button variant="ghost" size="icon-sm" asChild><a href={d.url} target="_blank" rel="noopener" aria-label={`Open ${d.title}`}><Download /></a></Button>}{canEdit && <Button variant="ghost" size="icon-sm" aria-label={`Delete ${d.title}`} onClick={async () => { if (await confirm({ title: `Delete “${d.title}”?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`${url}/documents/${d.id}`, { preserveScroll: true }); }}><Trash2 /></Button>}</span>
                    </li>
                ))}</ul>
            )}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>Upload document</DialogTitle></DialogHeader>
                    <form onSubmit={(ev) => { ev.preventDefault(); form.post(`${url}/documents`, { preserveScroll: true, forceFormData: true, onSuccess: () => { form.reset(); setOpen(false); } }); }} className="grid gap-3" noValidate>
                        <FormField label="Type" htmlFor="ed_type" error={form.errors.type}><NativeSelect id="ed_type" value={form.data.type} onChange={(ev) => form.setData((d) => ({ ...d, type: ev.target.value, title: d.title || types[ev.target.value] }))}>{Object.entries(types).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                        <FormField label="Title" htmlFor="ed_title" error={form.errors.title} required><Input id="ed_title" value={form.data.title} placeholder={types[form.data.type]} onChange={(ev) => form.setData('title', ev.target.value)} /></FormField>
                        <FormField label="File" htmlFor="ed_file" error={form.errors.file} required><FilePicker id="ed_file" accept=".pdf,.doc,.docx,image/*" files={form.data.file ? [form.data.file] : []} onFilesChange={(fs) => { const f = fs[0] ?? null; form.setData((d) => ({ ...d, file: f, title: d.title || (f ? types[d.type] : d.title) })); }} /></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setOpen(false)}>Cancel</Button><Button type="submit" loading={form.processing} disabled={!form.data.file}>Upload</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </SectionCard>
    );
}

function EditDialog({ e, url, onClose, types, statuses, genders }: { e: Emp; url: string; onClose: () => void; types: Record<string, string>; statuses: Record<string, string>; genders: Record<string, string> }) {
    const form = useForm({
        employee_no: e.employee_no, name: e.name, father_name: e.father_name ?? '', gender: e.gender ?? '', date_of_birth: e.date_of_birth ?? '', cnic: fmtCnic(e.cnic), phone: e.raw.phone, alt_phone: e.raw.alt_phone, email: e.email ?? '',
        designation: e.designation ?? '', department: e.department ?? '', employment_type: e.employment_type, joining_date: e.joining_date ?? '', qualification: e.qualification ?? '', address: e.address ?? '', is_teacher: e.is_teacher,
        status: e.status, leaving_date: e.leaving_date ?? '', emergency_contact_name: e.emergency_contact_name ?? '', emergency_contact_phone: e.raw.emergency_contact_phone,
        salary_method: e.salary_method, bank_name: e.bank_name ?? '', bank_account_title: e.bank_account_title ?? '', bank_account_no: e.bank_account_no?.startsWith('••') ? '' : (e.bank_account_no ?? ''),
    });
    const err = form.errors as Record<string, string>;
    const f = (k: keyof typeof form.data, label: string, extra: Record<string, unknown> = {}) => <FormField label={label} htmlFor={`ee_${k}`} error={err[k]}><Input id={`ee_${k}`} value={String(form.data[k] ?? '')} onChange={(ev) => form.setData(k, ev.target.value as never)} {...extra} /></FormField>;
    const submit = (ev: FormEvent) => {
        ev.preventDefault();
        form.transform((d) => { const out: Record<string, unknown> = { ...d }; if (e.bank_account_no?.startsWith('••') && !d.bank_account_no) delete out.bank_account_no; return out; });
        form.put(url, { preserveScroll: true, onSuccess: onClose });
    };
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader><DialogTitle>Edit {e.name}</DialogTitle></DialogHeader>
                <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2" noValidate>
                    {f('name', 'Full name')}{f('father_name', 'Father / husband name')}
                    <FormField label="Gender" htmlFor="ee_gender" error={err.gender}><NativeSelect id="ee_gender" value={form.data.gender} onChange={(ev) => form.setData('gender', ev.target.value)}><option value="">—</option>{Object.entries(genders).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                    {f('date_of_birth', 'Date of birth', { type: 'date' })}{f('cnic', 'CNIC', { inputMode: 'numeric' })}{f('employee_no', 'Employee no.')}
                    {f('phone', 'Mobile', { type: 'tel' })}{f('alt_phone', 'Other mobile', { type: 'tel' })}{f('email', 'Email', { type: 'email' })}{f('qualification', 'Qualification')}
                    {f('designation', 'Designation')}{f('department', 'Department')}
                    <FormField label="Employment type" htmlFor="ee_type" error={err.employment_type}><NativeSelect id="ee_type" value={form.data.employment_type} onChange={(ev) => form.setData('employment_type', ev.target.value)}>{Object.entries(types).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                    {f('joining_date', 'Joining date', { type: 'date' })}
                    <FormField label="Status" htmlFor="ee_status" error={err.status}><NativeSelect id="ee_status" value={form.data.status} onChange={(ev) => form.setData('status', ev.target.value)}>{Object.entries(statuses).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                    {form.data.status !== 'active' && f('leaving_date', 'Leaving date', { type: 'date' })}
                    <label className="flex items-center justify-between gap-3 rounded-lg border p-3 text-small sm:col-span-2"><span>Teaches classes</span><Switch checked={form.data.is_teacher} onCheckedChange={(c) => form.setData('is_teacher', c)} /></label>
                    {f('emergency_contact_name', 'Emergency contact')}{f('emergency_contact_phone', 'Emergency mobile', { type: 'tel' })}
                    <FormField label="Address" htmlFor="ee_address" error={err.address} className="sm:col-span-2"><Textarea id="ee_address" className="min-h-14" value={form.data.address} onChange={(ev) => form.setData('address', ev.target.value)} /></FormField>
                    <p className="text-small text-muted-foreground sm:col-span-2">The salary amount is set with <b>Set salary</b> / <b>Change salary</b> on the profile, so every change is kept in salary history.</p>
                    <FormField label="Salary paid by" htmlFor="ee_sm" error={err.salary_method}><NativeSelect id="ee_sm" value={form.data.salary_method} onChange={(ev) => form.setData('salary_method', ev.target.value)}><option value="cash">Cash</option><option value="bank">Bank transfer</option></NativeSelect></FormField>
                    {form.data.salary_method === 'bank' && <>{f('bank_name', 'Bank')}{f('bank_account_title', 'Account title')}{f('bank_account_no', 'Account no. / IBAN', { placeholder: e.bank_account_no?.startsWith('••') ? `${e.bank_account_no} (unchanged)` : 'PK36SCBL0000001123456702' })}</>}
                    <DialogFooter className="sm:col-span-2"><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
