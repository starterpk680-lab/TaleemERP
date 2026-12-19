import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, ExternalLink, FileText, X } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { DescriptionList } from '@/components/data/description-list';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';

type Props = {
    payment: {
        uuid: string; institution: { id: number; name: string; slug: string } | null; plan: string | null; amount: number; method: string; transaction_ref: string;
        duration_days: number; paid_on: string; status: string; created_at: string; payer_name: string | null; payer_phone: string | null; notes: string | null;
        verification_notes: string | null; submitter: string | null; verifier: string | null; verified_at: string | null;
        receipt: { url: string; mime: string; name: string } | null;
    };
    subscription: { status: string; ends_at: string | null; days_left: number | null; plan: string | null };
};

export default function PaymentShow({ payment: p, subscription: s }: Props) {
    useBreadcrumbs([{ title: 'Payments', href: '/admin/payments' }, { title: p.institution?.name ?? 'Payment' }]);
    const [dialog, setDialog] = useState<null | 'approve' | 'reject'>(null);
    const approve = useForm({ days: String(p.duration_days), notes: '' });
    const reject = useForm({ notes: '' });
    const pending = p.status === 'submitted';
    const isImage = p.receipt?.mime.startsWith('image/');
    const startsFrom = s.ends_at && (s.status === 'trial' || s.status === 'active') ? formatDate(s.ends_at) : 'today';

    const send = (form: typeof approve | typeof reject, url: string) => (e: FormEvent) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true, onSuccess: () => setDialog(null) });
    };

    return (
        <>
            <Head title="Review payment" />
            <div className="space-y-6">
                <Link href="/admin/payments" className="inline-flex items-center gap-1.5 text-small text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" /> All payments
                </Link>
                <PageHeader
                    eyebrow={<StatusBadge status={p.status} />}
                    title={`${formatMoney(p.amount)} via ${p.method}`}
                    description={p.institution ? <Link href={`/admin/institutions/${p.institution.id}`} className="hover:text-primary">{p.institution.name}</Link> : undefined}
                    actions={
                        pending && (
                            <>
                                <Button variant="outline" onClick={() => setDialog('reject')}>
                                    <X /> Reject
                                </Button>
                                <Button onClick={() => setDialog('approve')}>
                                    <Check /> Approve & extend
                                </Button>
                            </>
                        )
                    }
                />

                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-5">
                    <SectionCard title="Receipt" className="lg:col-span-3">
                        {!p.receipt ? (
                            <p className="text-muted-foreground">No receipt attached.</p>
                        ) : isImage ? (
                            <a href={p.receipt.url} target="_blank" rel="noreferrer" className="block overflow-hidden rounded-lg border bg-muted">
                                <img src={p.receipt.url} alt={`Receipt ${p.transaction_ref}`} className="mx-auto max-h-[70vh] object-contain" />
                            </a>
                        ) : (
                            <a href={p.receipt.url} target="_blank" rel="noreferrer" className="flex items-center gap-3 rounded-lg border p-4 hover:bg-muted">
                                <FileText className="size-8 text-primary" />
                                <span className="flex-1 truncate">{p.receipt.name}</span>
                                <ExternalLink className="size-4 text-muted-foreground" />
                            </a>
                        )}
                    </SectionCard>
                    <div className="space-y-6 lg:col-span-2">
                        <SectionCard title="Payment details">
                            <DescriptionList
                                columns={1}
                                items={[
                                    ['Transaction ID', <code key="r" className="font-mono">{p.transaction_ref}</code>],
                                    ['Amount', formatMoney(p.amount)],
                                    ['Paid on', formatDate(p.paid_on)],
                                    ['For', `${p.plan ?? '—'} · ${p.duration_days} days`],
                                    ['Payer', [p.payer_name, p.payer_phone].filter(Boolean).join(' · ') || null],
                                    ['Submitted by', p.submitter ? `${p.submitter}, ${formatDate(p.created_at, true)}` : null],
                                    ['Note from school', p.notes],
                                    ['Reviewed by', p.verifier ? `${p.verifier}, ${formatDate(p.verified_at, true)}` : null],
                                    ['Review note', p.verification_notes],
                                ].filter(([, v]) => v !== null && v !== undefined) as [string, ReactNode][]}
                            />
                        </SectionCard>
                        <SectionCard title="Current subscription">
                            <DescriptionList
                                columns={1}
                                items={[
                                    ['Status', <StatusBadge key="s" status={s.status} />],
                                    ['Plan', s.plan],
                                    ['Access until', formatDate(s.ends_at)],
                                ]}
                            />
                        </SectionCard>
                    </div>
                </div>
            </div>

            <Dialog open={dialog === 'approve'} onOpenChange={(o) => !o && setDialog(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Approve payment</DialogTitle>
                        <DialogDescription>Confirm you've seen {formatMoney(p.amount)} (ref {p.transaction_ref}) in your account. The new period starts from {startsFrom}.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={send(approve, `/admin/payments/${p.uuid}/approve`)} className="grid gap-4" noValidate>
                        <FormField label="Days to add" htmlFor="ap_days" error={approve.errors.days} required>
                            <Input id="ap_days" type="number" min={1} max={1830} value={approve.data.days} onChange={(e) => approve.setData('days', e.target.value)} />
                        </FormField>
                        <FormField label="Note (optional)" htmlFor="ap_notes" error={approve.errors.notes}>
                            <Textarea id="ap_notes" value={approve.data.notes} onChange={(e) => approve.setData('notes', e.target.value)} className="min-h-16" />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setDialog(null)}>Cancel</Button>
                            <Button type="submit" loading={approve.processing}>Approve</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            <Dialog open={dialog === 'reject'} onOpenChange={(o) => !o && setDialog(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Reject payment</DialogTitle>
                        <DialogDescription>The institution sees your reason and can submit again.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={send(reject, `/admin/payments/${p.uuid}/reject`)} className="grid gap-4" noValidate>
                        <FormField label="Reason" htmlFor="rj_notes" error={reject.errors.notes} required>
                            <Textarea id="rj_notes" value={reject.data.notes} onChange={(e) => reject.setData('notes', e.target.value)} placeholder="e.g. No matching transaction found for this ID" />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setDialog(null)}>Cancel</Button>
                            <Button type="submit" variant="destructive" loading={reject.processing}>Reject</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
