import { localToday } from '@/lib/dates';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Building, CalendarClock, Copy, FileUp, Lock, ShieldAlert, Smartphone } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { DataTable } from '@/components/data/data-table';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { UsageMeter } from '@/components/usage-meter';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Sub = { status: string; expiring: boolean; ends_at: string | null; grace_ends_at: string | null; days_left: number | null; grace_days_left: number | null; plan: string | null; can_write: boolean; suspended_reason: string | null };
type Usage = Record<'students' | 'staff' | 'branches' | 'storage_mb', { used: number; limit: number | null }>;
type Props = {
    subscription: Sub;
    plan: { id: number; name: string; description: string | null; duration_days: number } | null;
    usage: Usage;
    plans: { id: number; name: string; duration_days: number }[];
    accounts: Partial<Record<'jazzcash_number' | 'jazzcash_title' | 'easypaisa_number' | 'easypaisa_title' | 'bank_name' | 'bank_title' | 'bank_account' | 'bank_iban' | 'instructions', string>>;
    methods: Record<string, string>;
    canPay: boolean;
    feature: { name: string; description: string; plans: string[] } | null;
    payments: { uuid: string; amount: number; method: string; transaction_ref: string; duration_days: number; paid_on: string; status: string; verification_notes: string | null; created_at: string }[];
};

const today = localToday;

function CopyValue({ value }: { value: string }) {
    return (
        <button type="button" onClick={() => navigator.clipboard.writeText(value).then(() => toast.success('Copied'))} className="inline-flex items-center gap-1.5 font-mono font-medium hover:text-primary">
            {value} <Copy className="size-3.5 text-muted-foreground" />
        </button>
    );
}

export default function Billing({ subscription: s, plan, usage, plans, accounts, methods, canPay, payments, feature }: Props) {
    useBreadcrumbs([{ title: 'Subscription' }]);
    const { tenant } = usePage().props;
    const slug = tenant?.slug ?? '';
    const [fileName, setFileName] = useState<string | null>(null);
    const form = useForm<{ plan_id: string; duration_days: string; amount: string; method: string; transaction_ref: string; paid_on: string; payer_name: string; payer_phone: string; notes: string; receipt: File | null }>({
        plan_id: String(plan?.id ?? plans[0]?.id ?? ''),
        duration_days: '30',
        amount: '',
        method: accounts.jazzcash_number ? 'jazzcash' : accounts.easypaisa_number ? 'easypaisa' : 'bank_transfer',
        transaction_ref: '',
        paid_on: today(),
        payer_name: '',
        payer_phone: '',
        notes: '',
        receipt: null,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(tenantUrl(slug, 'billing/payments'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset('amount', 'transaction_ref', 'notes', 'receipt', 'payer_name', 'payer_phone');
                setFileName(null);
            },
        });
    };

    const blocked = s.status === 'locked' || s.status === 'suspended';
    const pendingReview = payments.some((p) => p.status === 'submitted');
    const hasWallets = accounts.jazzcash_number || accounts.easypaisa_number;
    const hasBank = accounts.bank_account || accounts.bank_iban;

    const headline =
        s.status === 'suspended'
            ? 'Access is suspended'
            : s.status === 'locked'
              ? 'Access is locked — renew to continue'
              : s.status === 'grace'
                ? `Expired — read-only for ${s.grace_days_left} more day${s.grace_days_left === 1 ? '' : 's'}`
                : s.status === 'trial'
                  ? `Free trial · ${s.days_left} day${s.days_left === 1 ? '' : 's'} left`
                  : `Active · ${s.days_left} day${s.days_left === 1 ? '' : 's'} left`;

    return (
        <>
            <Head title="Subscription" />
            <div className="space-y-6">
                <PageHeader title="Subscription" description="Your plan, usage and payments. Your data is never deleted, even if a payment is late." />

                {feature && (
                    <div className="flex gap-3 rounded-xl border border-primary/30 bg-primary/5 p-4">
                        <Lock className="mt-0.5 size-5 shrink-0 text-primary" />
                        <div className="text-small">
                            <p className="font-semibold">{feature.name} is not in your current plan{plan ? ` (${plan.name})` : ''}.</p>
                            <p className="text-muted-foreground">{feature.description}</p>
                            {feature.plans.length > 0 && <p className="mt-1">Included in: <b>{feature.plans.join(', ')}</b>. Choose that plan below when you pay, or contact us to switch.</p>}
                        </div>
                    </div>
                )}

                <div className={`surface-card overflow-hidden ${blocked || s.status === 'grace' ? 'ring-2 ring-destructive/40' : s.expiring ? 'ring-2 ring-warning/50' : ''}`}>
                    <div className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-start gap-4">
                            <span className={`flex size-12 shrink-0 items-center justify-center rounded-2xl ${blocked || s.status === 'grace' ? 'bg-destructive/10 text-destructive' : 'bg-primary/10 text-primary'}`}>
                                {blocked || s.status === 'grace' ? <ShieldAlert className="size-6" /> : <CalendarClock className="size-6" />}
                            </span>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-h3 font-heading">{headline}</h2>
                                    <StatusBadge status={s.expiring && s.status === 'active' ? 'expiring' : s.status} />
                                </div>
                                <p className="mt-1 text-muted-foreground">
                                    {plan ? `${plan.name} plan` : 'No plan assigned'}
                                    {s.ends_at && ` · access ${s.status === 'grace' || s.status === 'locked' ? 'ended' : 'until'} ${formatDate(s.ends_at)}`}
                                </p>
                                {s.status === 'suspended' && s.suspended_reason && <p className="mt-2 text-small">Reason: {s.suspended_reason}</p>}
                                {s.status === 'grace' && <p className="mt-2 text-small text-destructive">You can view everything but can't add or change records until payment is verified.</p>}
                                {s.status === 'locked' && <p className="mt-2 text-small text-destructive">Only this page is available. Submit a payment below and access returns as soon as it is verified.</p>}
                            </div>
                        </div>
                        {blocked && (
                            <Button variant="outline" onClick={() => router.post('/logout')}>
                                Sign out
                            </Button>
                        )}
                    </div>
                </div>

                <SectionCard title="Usage">
                    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        <UsageMeter label="Students" used={usage.students.used} limit={usage.students.limit} />
                        <UsageMeter label="Staff accounts" used={usage.staff.used} limit={usage.staff.limit} />
                        <UsageMeter label="Branches" used={usage.branches.used} limit={usage.branches.limit} />
                        <UsageMeter label="Storage" used={usage.storage_mb.used} limit={usage.storage_mb.limit} unit=" MB" />
                    </div>
                    <p className="mt-4 text-small text-muted-foreground">Need more students, staff or a new branch? Contact TaleemERP — branches are added by our team.</p>
                </SectionCard>

                {s.status !== 'suspended' && (
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-5">
                        <SectionCard title="How to pay" className="lg:col-span-2">
                            {!hasWallets && !hasBank ? (
                                <p className="text-small text-muted-foreground">Payment accounts haven't been published yet. Please contact TaleemERP support for payment details and a quote.</p>
                            ) : (
                                <div className="space-y-4 text-small">
                                    {accounts.instructions && <p className="rounded-lg bg-muted/60 p-3 whitespace-pre-line">{accounts.instructions}</p>}
                                    {accounts.jazzcash_number && (
                                        <div className="flex gap-3">
                                            <Smartphone className="mt-0.5 size-4 shrink-0 text-primary" />
                                            <div><p className="text-muted-foreground">JazzCash {accounts.jazzcash_title && `· ${accounts.jazzcash_title}`}</p><CopyValue value={accounts.jazzcash_number} /></div>
                                        </div>
                                    )}
                                    {accounts.easypaisa_number && (
                                        <div className="flex gap-3">
                                            <Smartphone className="mt-0.5 size-4 shrink-0 text-primary" />
                                            <div><p className="text-muted-foreground">Easypaisa {accounts.easypaisa_title && `· ${accounts.easypaisa_title}`}</p><CopyValue value={accounts.easypaisa_number} /></div>
                                        </div>
                                    )}
                                    {hasBank && (
                                        <div className="flex gap-3">
                                            <Building className="mt-0.5 size-4 shrink-0 text-primary" />
                                            <div className="space-y-1">
                                                <p className="text-muted-foreground">{accounts.bank_name ?? 'Bank transfer'} {accounts.bank_title && `· ${accounts.bank_title}`}</p>
                                                {accounts.bank_account && <div>A/C <CopyValue value={accounts.bank_account} /></div>}
                                                {accounts.bank_iban && <div>IBAN <CopyValue value={accounts.bank_iban} /></div>}
                                            </div>
                                        </div>
                                    )}
                                    <p className="text-muted-foreground">Contact us for your quoted amount. After paying, submit the transaction ID and receipt here.</p>
                                </div>
                            )}
                        </SectionCard>

                        <SectionCard title="Submit a payment" className="lg:col-span-3">
                            {!canPay ? (
                                <p className="text-small text-muted-foreground">Ask your institution owner or an admin with billing permission to submit payments.</p>
                            ) : (
                                <form onSubmit={submit} className="grid gap-4" noValidate>
                                    {pendingReview && <p className="rounded-lg bg-info/10 p-3 text-small text-info">A payment is already awaiting verification. You only need to submit again if it was a different payment.</p>}
                                    <div className="grid items-start gap-4 sm:grid-cols-2">
                                        <FormField label="Plan" htmlFor="b_plan" error={form.errors.plan_id} required>
                                            <NativeSelect id="b_plan" value={form.data.plan_id} onChange={(e) => form.setData('plan_id', e.target.value)}>
                                                {plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                                            </NativeSelect>
                                        </FormField>
                                        <FormField label="Period" htmlFor="b_days" error={form.errors.duration_days} required>
                                            <NativeSelect id="b_days" value={form.data.duration_days} onChange={(e) => form.setData('duration_days', e.target.value)}>
                                                <option value="30">1 month</option>
                                                <option value="90">3 months</option>
                                                <option value="180">6 months</option>
                                                <option value="365">12 months</option>
                                            </NativeSelect>
                                        </FormField>
                                        <FormField label="Amount paid (PKR)" htmlFor="b_amount" error={form.errors.amount} required>
                                            <Input id="b_amount" type="number" inputMode="decimal" min={1} value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                                        </FormField>
                                        <FormField label="Method" htmlFor="b_method" error={form.errors.method} required>
                                            <NativeSelect id="b_method" value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}>
                                                {Object.entries(methods).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                                            </NativeSelect>
                                        </FormField>
                                        <FormField label="Transaction ID / reference" htmlFor="b_ref" error={form.errors.transaction_ref} required>
                                            <Input id="b_ref" value={form.data.transaction_ref} onChange={(e) => form.setData('transaction_ref', e.target.value)} className="font-mono" />
                                        </FormField>
                                        <FormField label="Paid on" htmlFor="b_date" error={form.errors.paid_on} required>
                                            <Input id="b_date" type="date" max={today()} value={form.data.paid_on} onChange={(e) => form.setData('paid_on', e.target.value)} />
                                        </FormField>
                                        <FormField label="Payer name" htmlFor="b_payer" error={form.errors.payer_name}>
                                            <Input id="b_payer" value={form.data.payer_name} onChange={(e) => form.setData('payer_name', e.target.value)} />
                                        </FormField>
                                        <FormField label="Payer mobile" htmlFor="b_phone" error={form.errors.payer_phone} hint="03XX XXXXXXX or +92 3XX XXXXXXX">
                                            <Input id="b_phone" type="tel" inputMode="tel" value={form.data.payer_phone} onChange={(e) => form.setData('payer_phone', e.target.value)} />
                                        </FormField>
                                    </div>
                                    <FormField label="Receipt (screenshot, photo or PDF)" htmlFor="b_receipt" error={form.errors.receipt} required>
                                        <label htmlFor="b_receipt" className="flex cursor-pointer items-center gap-3 rounded-lg border border-dashed p-4 text-small transition-colors hover:border-primary hover:bg-primary/5">
                                            <FileUp className="size-5 text-primary" />
                                            <span className="flex-1 truncate">{fileName ?? 'Choose a file (max 5 MB)'}</span>
                                        </label>
                                        <input
                                            id="b_receipt"
                                            type="file"
                                            accept="image/*,application/pdf"
                                            className="sr-only"
                                            onChange={(e) => {
                                                const f = e.target.files?.[0] ?? null;
                                                form.setData('receipt', f);
                                                setFileName(f?.name ?? null);
                                            }}
                                        />
                                    </FormField>
                                    <FormField label="Note (optional)" htmlFor="b_notes" error={form.errors.notes}>
                                        <Textarea id="b_notes" value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} className="min-h-16" />
                                    </FormField>
                                    {form.progress && <div className="h-1.5 overflow-hidden rounded-full bg-muted"><div className="h-full bg-primary transition-all" style={{ width: `${form.progress.percentage}%` }} /></div>}
                                    <div className="flex justify-end">
                                        <Button type="submit" loading={form.processing}>Submit for verification</Button>
                                    </div>
                                </form>
                            )}
                        </SectionCard>
                    </div>
                )}

                <SectionCard title="Payment history">
                    <DataTable
                        rows={payments}
                        rowKey={(r) => r.uuid}
                        emptyTitle="No payments yet"
                        columns={[
                            { key: 'date', header: 'Paid on', cell: (r) => formatDate(r.paid_on) },
                            { key: 'amount', header: 'Amount', align: 'right', cell: (r) => <span className="tabular-nums">{formatMoney(r.amount)}</span> },
                            { key: 'method', header: 'Method', cell: (r) => <span>{r.method}<span className="block font-mono text-small text-muted-foreground">{r.transaction_ref}</span></span> },
                            { key: 'days', header: 'Period', cell: (r) => `${r.duration_days} days` },
                            { key: 'status', header: 'Status', cell: (r) => <span><StatusBadge status={r.status} />{r.verification_notes && <span className="mt-1 block text-small text-destructive">{r.verification_notes}</span>}</span> },
                        ]}
                    />
                </SectionCard>
            </div>
        </>
    );
}
