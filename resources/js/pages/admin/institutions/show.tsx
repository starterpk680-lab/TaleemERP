import { SchoolDangerZone, type Closure } from '@/components/admin/school-danger-zone';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus, Copy, Eye, KeyRound, Layers, MoreHorizontal, Pause, Pencil, Play, Plus } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { ActivityFeed } from '@/components/activity-feed';
import { DataTable } from '@/components/data/data-table';
import { DescriptionList } from '@/components/data/description-list';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { UsageMeter } from '@/components/usage-meter';
import { formatDate, formatMoney, timeAgo } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import type { ActivityItem } from '@/types';

type Usage = Record<'students' | 'staff' | 'branches' | 'storage_mb', { used: number; limit: number | null }>;
type Props = {
    institution: {
        id: number; name: string; slug: string; type: string; type_label: string; email: string | null; phone: string | null; city: string | null; address: string | null;
        status: string; suspended_reason: string | null; plan: { id: number; name: string } | null; owner: { id: number; name: string; email: string | null; last_login_at: string | null } | null;
        application_uuid: string | null; created_at: string; login_url: string;
        closed_at?: string | null; purge_after?: string | null; close_reason?: string | null;
    };
    closure: Closure | null;
    subscription: { status: string; expiring: boolean; ends_at: string | null; grace_ends_at: string | null; days_left: number | null; plan: string | null };
    usage: Usage;
    timeline: { id: number; type: string; plan: string | null; note: string | null; by: string | null; starts_at: string; ends_at: string }[];
    payments: { uuid: string; amount: number; method: string; transaction_ref: string; status: string; paid_on: string; duration_days: number }[];
    users: { id: number; name: string; email: string | null; username: string | null; user_type: string; is_owner: boolean; status: string; roles: string[]; last_login_at: string | null }[];
    branches: { id: number; name: string; code: string; is_main: boolean; status: string; phone: string | null; address: string | null }[];
    activity: ActivityItem[];
    plans: { id: number; name: string }[];
    types: Record<string, string>;
    setPasswordUrl: string | null;
};

type DialogKey = null | 'edit' | 'suspend' | 'extend' | 'plan' | 'branch';

export default function InstitutionShow(p: Props) {
    const { institution: i, subscription: s } = p;
    useBreadcrumbs([{ title: 'Institutions', href: '/admin/institutions' }, { title: i.name }]);
    const confirm = useConfirm();
    const [open, setOpen] = useState<DialogKey>(null);
    const base = `/admin/institutions/${i.id}`;
    const close = () => setOpen(null);

    const edit = useForm({ name: i.name, type: i.type, email: i.email ?? '', phone: i.phone ?? '', city: i.city ?? '', address: i.address ?? '' });
    const suspend = useForm({ reason: '' });
    const extend = useForm({ mode: 'days', days: '30', until: '', note: '' });
    const plan = useForm({ plan_id: String(i.plan?.id ?? p.plans[0]?.id ?? '') });
    const branch = useForm({ name: '', code: '', phone: '', address: '' });

    const submit = (form: { post: (u: string, o: object) => void; put?: (u: string, o: object) => void }, url: string, method: 'post' | 'put' = 'post') => (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: close };
        method === 'put' ? form.put!(url, opts) : form.post(url, opts);
    };

    const reactivate = async () => {
        if (await confirm({ title: `Reactivate ${i.name}?`, description: 'Users regain access according to their subscription.', confirmText: 'Reactivate' })) router.post(`${base}/reactivate`, {}, { preserveScroll: true });
    };
    const impersonate = async () => {
        if (await confirm({ title: `View as ${i.owner?.name}?`, description: 'You will be signed in as the institution owner. A banner is shown and everything you do is recorded. Use "Stop viewing" to return.', confirmText: 'View as owner' }))
            router.post(`${base}/impersonate`);
    };
    const copy = (t: string) => navigator.clipboard.writeText(t).then(() => toast.success('Copied'));

    return (
        <>
            <Head title={i.name} />
            <div className="space-y-6">
                <Link href="/admin/institutions" className="inline-flex items-center gap-1.5 text-small text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" /> All institutions
                </Link>

                {p.setPasswordUrl && (
                    <div className="rounded-xl border border-success/30 bg-success/10 p-4">
                        <p className="font-medium text-success">Set-password link for {i.owner?.name} (valid 7 days)</p>
                        <p className="mt-1 text-small text-muted-foreground">It was emailed to the owner. If email isn't set up yet, send it by WhatsApp. It is shown only once.</p>
                        <div className="mt-3 flex flex-col gap-2 sm:flex-row">
                            <Input readOnly value={p.setPasswordUrl} className="font-mono text-xs" onFocus={(e) => e.currentTarget.select()} />
                            <Button variant="outline" onClick={() => copy(p.setPasswordUrl!)}>
                                <Copy /> Copy link
                            </Button>
                        </div>
                    </div>
                )}

                <PageHeader
                    title={i.name}
                    eyebrow={
                        <span className="flex flex-wrap items-center gap-2">
                            <StatusBadge status={i.status === 'active' ? (s.expiring && s.status === 'active' ? 'expiring' : s.status) : i.status} /> {i.plan && <span className="text-muted-foreground">{i.plan.name} plan</span>}
                        </span>
                    }
                    description={`${i.type_label} · ${i.city ?? ''} · /app/${i.slug}`}
                    actions={
                        <>
                            <Button variant="outline" onClick={() => setOpen('extend')}>
                                <CalendarPlus /> Extend
                            </Button>
                            {i.owner && i.status === 'active' && (
                                <Button variant="soft" onClick={impersonate}>
                                    <Eye /> View as owner
                                </Button>
                            )}
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" size="icon" aria-label="More actions">
                                        <MoreHorizontal />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-56">
                                    <DropdownMenuItem onSelect={() => setOpen('edit')}>
                                        <Pencil /> Edit details
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => setOpen('plan')}>
                                        <Layers /> Change plan
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => setOpen('branch')}>
                                        <Plus /> Add branch
                                    </DropdownMenuItem>
                                    {i.owner?.email && (
                                        <DropdownMenuItem onSelect={() => router.post(`${base}/owner-link`, {}, { preserveScroll: true })}>
                                            <KeyRound /> New owner password link
                                        </DropdownMenuItem>
                                    )}
                                    <DropdownMenuSeparator />
                                    {i.status === 'active' ? (
                                        <DropdownMenuItem variant="destructive" onSelect={() => setOpen('suspend')}>
                                            <Pause /> Suspend
                                        </DropdownMenuItem>
                                    ) : (
                                        <DropdownMenuItem onSelect={reactivate}>
                                            <Play /> Reactivate
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </>
                    }
                />

                {i.status === 'suspended' && (
                    <div className="rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-small">
                        <span className="font-medium text-destructive">Suspended.</span> {i.suspended_reason} — data is preserved.
                    </div>
                )}

                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-3">
                    <SectionCard title="Subscription" className="lg:col-span-1">
                        <DescriptionList
                            columns={1}
                            items={([
                                ['Status', <StatusBadge key="st" status={i.status === 'active' ? (s.expiring && s.status === 'active' ? 'expiring' : s.status) : i.status} />],
                                ['Plan', s.plan],
                                ['Access until', s.ends_at ? `${formatDate(s.ends_at)}${s.days_left !== null && s.status !== 'grace' && s.status !== 'locked' ? ` (${s.days_left} days)` : ''}` : null],
                                ['Grace ends', s.status === 'grace' ? formatDate(s.grace_ends_at) : null],
                            ] as [string, ReactNode][]).filter(([, v]) => v !== null)}
                        />
                    </SectionCard>
                    <SectionCard title="Usage vs plan limits" className="lg:col-span-2">
                        <div className="grid gap-5 sm:grid-cols-2">
                            <UsageMeter label="Students" used={p.usage.students.used} limit={p.usage.students.limit} />
                            <UsageMeter label="Staff accounts" used={p.usage.staff.used} limit={p.usage.staff.limit} />
                            <UsageMeter label="Branches" used={p.usage.branches.used} limit={p.usage.branches.limit} />
                            <UsageMeter label="Storage" used={p.usage.storage_mb.used} limit={p.usage.storage_mb.limit} unit=" MB" />
                        </div>
                    </SectionCard>
                </div>

                <Tabs defaultValue="overview">
                    <TabsList>
                        <TabsTrigger value="overview">Overview</TabsTrigger>
                        <TabsTrigger value="timeline">Subscription history</TabsTrigger>
                        <TabsTrigger value="payments">Payments ({p.payments.length})</TabsTrigger>
                        <TabsTrigger value="users">Users ({p.users.length})</TabsTrigger>
                        <TabsTrigger value="branches">Branches ({p.branches.length})</TabsTrigger>
                        <TabsTrigger value="activity">Activity</TabsTrigger>
                    </TabsList>

                    <TabsContent value="overview">
                        <SectionCard title="Details">
                            <DescriptionList
                                columns={3}
                                items={[
                                    ['Owner', i.owner ? `${i.owner.name}` : null],
                                    ['Owner email', i.owner?.email],
                                    ['Owner last sign-in', i.owner?.last_login_at ? timeAgo(i.owner.last_login_at) : 'Never'],
                                    ['Institution email', i.email],
                                    ['Phone', i.phone],
                                    ['City', i.city],
                                    ['Address', i.address],
                                    ['Created', formatDate(i.created_at)],
                                    [
                                        'School sign-in page',
                                        <button key="l" type="button" onClick={() => copy(i.login_url)} className="inline-flex items-center gap-1.5 text-primary hover:underline">
                                            /app/{i.slug}/login <Copy className="size-3.5" />
                                        </button>,
                                    ],
                                    ['Application', i.application_uuid ? <Link key="a" href={`/admin/applications/${i.application_uuid}`} className="text-primary hover:underline">View application</Link> : null],
                                ]}
                            />
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="timeline">
                        <DataTable
                            rows={p.timeline}
                            rowKey={(r) => r.id}
                            emptyTitle="No subscription periods"
                            columns={[
                                { key: 'type', header: 'Type', cell: (r) => <StatusBadge status={r.type} /> },
                                { key: 'plan', header: 'Plan', cell: (r) => r.plan ?? '—' },
                                { key: 'from', header: 'From', cell: (r) => formatDate(r.starts_at) },
                                { key: 'to', header: 'Until', cell: (r) => formatDate(r.ends_at) },
                                { key: 'note', header: 'Note', cell: (r) => <span className="text-muted-foreground">{r.note ?? '—'}{r.by ? ` · ${r.by}` : ''}</span> },
                            ]}
                        />
                    </TabsContent>

                    <TabsContent value="payments">
                        <DataTable
                            rows={p.payments}
                            rowKey={(r) => r.uuid}
                            emptyTitle="No payments yet"
                            columns={[
                                { key: 'date', header: 'Paid on', cell: (r) => <Link href={`/admin/payments/${r.uuid}`} className="font-medium hover:text-primary">{formatDate(r.paid_on)}</Link> },
                                { key: 'amount', header: 'Amount', cell: (r) => formatMoney(r.amount), align: 'right' },
                                { key: 'method', header: 'Method', cell: (r) => `${r.method} · ${r.transaction_ref}` },
                                { key: 'days', header: 'Period', cell: (r) => `${r.duration_days} days` },
                                { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
                            ]}
                        />
                    </TabsContent>

                    <TabsContent value="users">
                        <DataTable
                            rows={p.users}
                            rowKey={(r) => r.id}
                            emptyTitle="No users"
                            columns={[
                                { key: 'name', header: 'Name', cell: (r) => <span className="font-medium">{r.name}{r.is_owner && <span className="ml-2 rounded bg-primary/10 px-1.5 py-0.5 text-[11px] text-primary">Owner</span>}</span> },
                                { key: 'login', header: 'Login', cell: (r) => r.email ?? r.username ?? '—' },
                                { key: 'role', header: 'Role', cell: (r) => (r.is_owner ? 'Owner / Admin' : r.roles.join(', ') || r.user_type) },
                                { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status === 'active' ? 'active' : 'inactive'} label={r.status} /> },
                                { key: 'last', header: 'Last sign-in', cell: (r) => (r.last_login_at ? timeAgo(r.last_login_at) : 'Never') },
                            ]}
                        />
                    </TabsContent>

                    <TabsContent value="branches">
                        <div className="mb-3 flex justify-end">
                            <Button size="sm" onClick={() => setOpen('branch')}>
                                <Plus /> Add branch
                            </Button>
                        </div>
                        <DataTable
                            rows={p.branches}
                            rowKey={(r) => r.id}
                            columns={[
                                { key: 'name', header: 'Branch', cell: (r) => <span className="font-medium">{r.name}{r.is_main && <span className="ml-2 rounded bg-muted px-1.5 py-0.5 text-[11px]">Main</span>}</span> },
                                { key: 'code', header: 'Code', cell: (r) => <code className="text-small">{r.code}</code> },
                                { key: 'phone', header: 'Phone', cell: (r) => r.phone ?? '—' },
                                { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
                            ]}
                        />
                    </TabsContent>

                    <TabsContent value="activity">
                        <SectionCard>
                            <ActivityFeed items={p.activity} />
                        </SectionCard>
                    </TabsContent>
                </Tabs>

                {p.closure && <SchoolDangerZone school={i} closure={p.closure} />}
            </div>

            <Dialog open={open === 'extend'} onOpenChange={(o) => !o && close()}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Extend subscription</DialogTitle>
                        <DialogDescription>Adds a manual period that starts when the current access ends{s.status === 'grace' || s.status === 'locked' ? ' — or today, since it has already ended' : ''}.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit(extend, `${base}/extend`)} className="grid gap-4" noValidate>
                        <div className="flex gap-1 rounded-lg bg-muted p-1 text-small">
                            {(['days', 'until'] as const).map((m) => (
                                <button key={m} type="button" onClick={() => extend.setData('mode', m)} className={`flex-1 rounded-md py-1.5 font-medium ${extend.data.mode === m ? 'bg-card shadow-sm' : 'text-muted-foreground'}`}>
                                    {m === 'days' ? 'By number of days' : 'Until a date'}
                                </button>
                            ))}
                        </div>
                        {extend.data.mode === 'days' ? (
                            <FormField label="Days" htmlFor="ex_days" error={extend.errors.days} required>
                                <div className="flex flex-wrap gap-2">
                                    {[7, 30, 90, 365].map((d) => (
                                        <Button key={d} type="button" size="sm" variant={extend.data.days === String(d) ? 'default' : 'outline'} onClick={() => extend.setData('days', String(d))}>
                                            {d}
                                        </Button>
                                    ))}
                                    <Input id="ex_days" type="number" min={1} max={1830} value={extend.data.days} onChange={(e) => extend.setData('days', e.target.value)} className="w-28" />
                                </div>
                            </FormField>
                        ) : (
                            <FormField label="New end date" htmlFor="ex_until" error={extend.errors.until} required>
                                <Input id="ex_until" type="date" value={extend.data.until} onChange={(e) => extend.setData('until', e.target.value)} />
                            </FormField>
                        )}
                        <FormField label="Note" htmlFor="ex_note" error={extend.errors.note}>
                            <Input id="ex_note" value={extend.data.note} onChange={(e) => extend.setData('note', e.target.value)} placeholder="e.g. Goodwill extension, payment by cash" />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={close}>Cancel</Button>
                            <Button type="submit" loading={extend.processing}>Extend</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={open === 'suspend'} onOpenChange={(o) => !o && close()}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Suspend {i.name}</DialogTitle>
                        <DialogDescription>Users can only open the billing page while suspended. No data is deleted.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit(suspend, `${base}/suspend`)} className="grid gap-4" noValidate>
                        <FormField label="Reason (shown to the institution)" htmlFor="su_reason" error={suspend.errors.reason} required>
                            <Textarea id="su_reason" value={suspend.data.reason} onChange={(e) => suspend.setData('reason', e.target.value)} />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={close}>Cancel</Button>
                            <Button type="submit" variant="destructive" loading={suspend.processing}>Suspend</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={open === 'plan'} onOpenChange={(o) => !o && close()}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Change plan</DialogTitle>
                        <DialogDescription>Limits and available modules change immediately. Access dates are not changed.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit(plan, `${base}/plan`)} className="grid gap-4" noValidate>
                        <FormField label="Plan" htmlFor="pl_plan" error={plan.errors.plan_id} required>
                            <NativeSelect id="pl_plan" value={plan.data.plan_id} onChange={(e) => plan.setData('plan_id', e.target.value)}>
                                {p.plans.map((x) => (
                                    <option key={x.id} value={x.id}>{x.name}</option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={close}>Cancel</Button>
                            <Button type="submit" loading={plan.processing}>Change plan</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={open === 'branch'} onOpenChange={(o) => !o && close()}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Add branch</DialogTitle>
                        <DialogDescription>
                            Only Super Admin can create branches. Plan limit: {p.usage.branches.limit ?? 'unlimited'} ({p.usage.branches.used} used).
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit(branch, `${base}/branches`)} className="grid gap-4" noValidate>
                        <div className="grid gap-4 sm:grid-cols-[1.5fr_1fr]">
                            <FormField label="Branch name" htmlFor="br_name" error={branch.errors.name} required>
                                <Input id="br_name" value={branch.data.name} onChange={(e) => branch.setData('name', e.target.value)} placeholder="e.g. Johar Town Campus" />
                            </FormField>
                            <FormField label="Code" htmlFor="br_code" error={branch.errors.code} required>
                                <Input id="br_code" value={branch.data.code} onChange={(e) => branch.setData('code', e.target.value.toUpperCase())} placeholder="JT" />
                            </FormField>
                        </div>
                        <FormField label="Phone" htmlFor="br_phone" error={branch.errors.phone}>
                            <Input id="br_phone" type="tel" value={branch.data.phone} onChange={(e) => branch.setData('phone', e.target.value)} />
                        </FormField>
                        <FormField label="Address" htmlFor="br_address" error={branch.errors.address}>
                            <Input id="br_address" value={branch.data.address} onChange={(e) => branch.setData('address', e.target.value)} />
                        </FormField>
                        {(branch.errors as Record<string, string>).branches && <p className="text-small text-destructive">{(branch.errors as Record<string, string>).branches}</p>}
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={close}>Cancel</Button>
                            <Button type="submit" loading={branch.processing}>Create branch</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={open === 'edit'} onOpenChange={(o) => !o && close()}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Edit institution</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={submit(edit, base, 'put')} className="grid gap-4" noValidate>
                        <div className="grid gap-4 sm:grid-cols-[1.5fr_1fr]">
                            <FormField label="Name" htmlFor="ed_name" error={edit.errors.name} required>
                                <Input id="ed_name" value={edit.data.name} onChange={(e) => edit.setData('name', e.target.value)} />
                            </FormField>
                            <FormField label="Type" htmlFor="ed_type" error={edit.errors.type}>
                                <NativeSelect id="ed_type" value={edit.data.type} onChange={(e) => edit.setData('type', e.target.value)}>
                                    {Object.entries(p.types).map(([v, l]) => (
                                        <option key={v} value={v}>{l}</option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                            <FormField label="Email" htmlFor="ed_email" error={edit.errors.email}>
                                <Input id="ed_email" type="email" value={edit.data.email} onChange={(e) => edit.setData('email', e.target.value)} />
                            </FormField>
                            <FormField label="Phone" htmlFor="ed_phone" error={edit.errors.phone}>
                                <Input id="ed_phone" type="tel" value={edit.data.phone} onChange={(e) => edit.setData('phone', e.target.value)} />
                            </FormField>
                            <FormField label="City" htmlFor="ed_city" error={edit.errors.city}>
                                <Input id="ed_city" value={edit.data.city} onChange={(e) => edit.setData('city', e.target.value)} />
                            </FormField>
                        </div>
                        <FormField label="Address" htmlFor="ed_address" error={edit.errors.address}>
                            <Textarea id="ed_address" value={edit.data.address} onChange={(e) => edit.setData('address', e.target.value)} className="min-h-16" />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={close}>Cancel</Button>
                            <Button type="submit" loading={edit.processing}>Save</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
