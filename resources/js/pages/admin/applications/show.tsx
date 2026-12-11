import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Check, Copy, ExternalLink, Mail, MessageCircle, Phone, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { DescriptionList } from '@/components/data/description-list';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatNumber } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';

type App = {
    uuid: string; reference: string; institution_name: string; institution_type: string; desired_slug: string; contact_person: string; designation: string | null;
    email: string; city: string; address: string | null; student_count_estimate: number | null; staff_count_estimate: number | null; branch_count: number;
    message: string | null; status: string; review_notes: string | null; rejection_reason: string | null; ip_address: string | null;
    phone: string; phone_e164: string; phone_raw: string; whatsapp: string; whatsapp_display: string | null;
    requested_plan: { id: number; name: string } | null; reviewer: string | null; reviewed_at: string | null; created_at: string;
    institution: { id: number; name: string; slug: string } | null; slug_available: boolean | null;
};
type Props = { application: App; duplicates: { uuid: string; institution_name: string; status: string; created_at: string }[]; plans: { id: number; name: string; trial_days: number }[] };

export default function ApplicationShow({ application: a, duplicates, plans }: Props) {
    useBreadcrumbs([{ title: 'Applications', href: '/admin/applications' }, { title: a.institution_name }]);
    const [approveOpen, setApproveOpen] = useState(false);
    const [rejectOpen, setRejectOpen] = useState(false);
    const defaultPlan = plans.find((p) => p.id === a.requested_plan?.id) ?? plans[0];

    const approve = useForm({ slug: a.desired_slug, plan_id: String(defaultPlan?.id ?? ''), trial_days: String(defaultPlan?.trial_days ?? 7), owner_name: a.contact_person, owner_email: a.email, notes: '' });
    const reject = useForm({ reason: '', notify: true });

    const submitApprove = (e: FormEvent) => {
        e.preventDefault();
        approve.post(`/admin/applications/${a.uuid}/approve`, { preserveScroll: true });
    };
    const submitReject = (e: FormEvent) => {
        e.preventDefault();
        reject.post(`/admin/applications/${a.uuid}/reject`, { onSuccess: () => setRejectOpen(false) });
    };
    const copy = (text: string) => navigator.clipboard.writeText(text).then(() => toast.success('Copied'));
    const pending = a.status === 'pending';

    return (
        <>
            <Head title={a.institution_name} />
            <div className="space-y-6">
                <Link href="/admin/applications" className="inline-flex items-center gap-1.5 text-small text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" /> All applications
                </Link>
                <PageHeader
                    title={a.institution_name}
                    eyebrow={<StatusBadge status={a.status} />}
                    description={`${a.reference} · ${a.institution_type} · ${a.city} · received ${formatDate(a.created_at, true)}`}
                    actions={
                        pending ? (
                            <>
                                <Button variant="outline" onClick={() => setRejectOpen(true)}>
                                    <X /> Reject
                                </Button>
                                <Button onClick={() => setApproveOpen(true)}>
                                    <Check /> Approve & start trial
                                </Button>
                            </>
                        ) : a.institution ? (
                            <Button asChild variant="outline">
                                <Link href={`/admin/institutions/${a.institution.id}`}>
                                    Open institution <ExternalLink />
                                </Link>
                            </Button>
                        ) : null
                    }
                />

                {duplicates.length > 0 && (
                    <div className="flex gap-3 rounded-xl border border-warning/40 bg-warning/10 p-4 text-small">
                        <AlertTriangle className="size-5 shrink-0 text-amber-600" />
                        <div>
                            <p className="font-medium">Other applications use the same phone or email</p>
                            <ul className="mt-1 space-y-0.5">
                                {duplicates.map((d) => (
                                    <li key={d.uuid}>
                                        <Link href={`/admin/applications/${d.uuid}`} className="underline-offset-2 hover:underline">
                                            {d.institution_name}
                                        </Link>{' '}
                                        · {d.status} · {formatDate(d.created_at)}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                )}

                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <SectionCard title="Institution">
                            <DescriptionList
                                items={[
                                    ['Name', a.institution_name],
                                    ['Type', a.institution_type],
                                    ['Requested address', <code key="s" className="text-small">/app/{a.desired_slug}</code>],
                                    ['Address available', a.slug_available === null ? '—' : a.slug_available ? <span className="text-success">Yes</span> : <span className="text-destructive">No — choose another on approval</span>],
                                    ['City', a.city],
                                    ['Address', a.address],
                                    ['Students (approx.)', a.student_count_estimate ? formatNumber(a.student_count_estimate) : null],
                                    ['Staff (approx.)', a.staff_count_estimate ? formatNumber(a.staff_count_estimate) : null],
                                    ['Campuses', a.branch_count],
                                    ['Plan of interest', a.requested_plan?.name],
                                ]}
                            />
                            {a.message && (
                                <div className="mt-5 rounded-xl bg-muted/60 p-4">
                                    <p className="text-small text-muted-foreground">Message from applicant</p>
                                    <p className="mt-1 whitespace-pre-line">{a.message}</p>
                                </div>
                            )}
                        </SectionCard>
                        {!pending && (
                            <SectionCard title="Review">
                                <DescriptionList
                                    items={[
                                        ['Reviewed by', a.reviewer],
                                        ['Reviewed at', formatDate(a.reviewed_at, true)],
                                        ['Notes', a.review_notes],
                                        ['Rejection reason', a.rejection_reason],
                                    ]}
                                />
                            </SectionCard>
                        )}
                    </div>

                    <SectionCard title="Contact" description="Call the applicant before approving.">
                        <p className="font-semibold">{a.contact_person}</p>
                        <p className="text-small text-muted-foreground">{a.designation ?? 'Contact person'}</p>
                        <div className="mt-4 grid gap-2">
                            <Button asChild variant="soft" className="justify-start">
                                <a href={`tel:${a.phone_e164}`}>
                                    <Phone /> Call {a.phone}
                                </a>
                            </Button>
                            <Button asChild variant="outline" className="justify-start">
                                <a href={`https://wa.me/${a.whatsapp}`} target="_blank" rel="noopener noreferrer">
                                    <MessageCircle /> WhatsApp {a.whatsapp_display ?? a.phone}
                                </a>
                            </Button>
                            <Button asChild variant="outline" className="justify-start">
                                <a href={`mailto:${a.email}`}>
                                    <Mail /> <span className="truncate">{a.email}</span>
                                </a>
                            </Button>
                            <Button variant="ghost" size="sm" className="justify-start" onClick={() => copy(`${a.contact_person}\n${a.phone}\n${a.email}`)}>
                                <Copy /> Copy contact details
                            </Button>
                        </div>
                        <p className="mt-4 text-xs text-muted-foreground">
                            Number as typed: <span className="font-mono">{a.phone_raw}</span>
                            {a.ip_address && <> · IP {a.ip_address}</>}
                        </p>
                    </SectionCard>
                </div>
            </div>

            <Dialog open={approveOpen} onOpenChange={setApproveOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Approve {a.institution_name}</DialogTitle>
                        <DialogDescription>Creates the institution and its owner account. The owner receives a link to set their password; the free trial starts the first time they sign in.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitApprove} className="grid gap-4" noValidate>
                        <FormField label="Institution address" htmlFor="ap_slug" error={approve.errors.slug} required>
                            <div className="flex items-center rounded-lg border bg-card focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/25">
                                <span className="border-r py-2 pr-2 pl-3 text-small text-muted-foreground">/app/</span>
                                <input id="ap_slug" value={approve.data.slug} onChange={(e) => approve.setData('slug', e.target.value.toLowerCase())} className="h-10 min-w-0 flex-1 bg-transparent px-2 outline-none" />
                            </div>
                        </FormField>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Plan" htmlFor="ap_plan" error={approve.errors.plan_id} required>
                                <NativeSelect
                                    id="ap_plan"
                                    value={approve.data.plan_id}
                                    onChange={(e) => {
                                        const p = plans.find((x) => String(x.id) === e.target.value);
                                        approve.setData((d) => ({ ...d, plan_id: e.target.value, trial_days: String(p?.trial_days ?? d.trial_days) }));
                                    }}
                                >
                                    {plans.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                            <FormField label="Trial days" htmlFor="ap_trial" error={approve.errors.trial_days} required>
                                <Input id="ap_trial" type="number" min={1} max={90} value={approve.data.trial_days} onChange={(e) => approve.setData('trial_days', e.target.value)} />
                            </FormField>
                            <FormField label="Owner name" htmlFor="ap_owner" error={approve.errors.owner_name} required>
                                <Input id="ap_owner" value={approve.data.owner_name} onChange={(e) => approve.setData('owner_name', e.target.value)} />
                            </FormField>
                            <FormField label="Owner email (login)" htmlFor="ap_email" error={approve.errors.owner_email} required>
                                <Input id="ap_email" type="email" value={approve.data.owner_email} onChange={(e) => approve.setData('owner_email', e.target.value)} />
                            </FormField>
                        </div>
                        <FormField label="Internal notes" htmlFor="ap_notes" error={approve.errors.notes}>
                            <Textarea id="ap_notes" value={approve.data.notes} onChange={(e) => approve.setData('notes', e.target.value)} className="min-h-16" placeholder="e.g. Spoke on the phone, wants Urdu report cards" />
                        </FormField>
                        {(approve.errors as Record<string, string>).application && <p className="text-small text-destructive">{(approve.errors as Record<string, string>).application}</p>}
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setApproveOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" loading={approve.processing}>
                                <Check /> Approve & start trial
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={rejectOpen} onOpenChange={setRejectOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Reject application</DialogTitle>
                        <DialogDescription>The reason is included in the email to the applicant.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitReject} className="grid gap-4" noValidate>
                        <FormField label="Reason" htmlFor="rj_reason" error={reject.errors.reason} required>
                            <Textarea id="rj_reason" value={reject.data.reason} onChange={(e) => reject.setData('reason', e.target.value)} />
                        </FormField>
                        <div className="flex items-center gap-2.5">
                            <Checkbox id="rj_notify" checked={reject.data.notify} onCheckedChange={(v) => reject.setData('notify', v === true)} />
                            <Label htmlFor="rj_notify" className="font-normal">
                                Email the applicant
                            </Label>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setRejectOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" variant="destructive" loading={reject.processing}>
                                Reject application
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
