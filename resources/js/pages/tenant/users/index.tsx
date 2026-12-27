import { Head, Link, router, usePage } from '@inertiajs/react';
import { KeyRound, MoreHorizontal, Pencil, Power, ShieldCheck, UserPlus } from 'lucide-react';
import { DataTable } from '@/components/data/data-table';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { UsageMeter } from '@/components/usage-meter';
import { CredentialsCard } from '@/components/users/credentials-card';
import { DefaultPasswordCard } from '@/components/users/default-password-card';
import { timeAgo } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import type { Paginated } from '@/types/pagination';

type Row = { id: number; name: string; email: string | null; username: string | null; phone: string | null; user_type: string; status: string; is_owner: boolean; must_change_password: boolean; roles: string[]; branches: string[]; last_login_at: string | null; locked?: boolean };
type Props = { items: Paginated<Row>; filters: { search: string; status: string; role: string | null }; roles: { id: number; name: string }[]; usage: { used: number; limit: number | null }; can: { create: boolean; edit: boolean; permissions: boolean; reset: boolean }; defaultPassword: { value: string | null } | null };

export default function Users({ items, filters, roles, usage, can, defaultPassword }: Props) {
    useBreadcrumbs([{ title: 'People' }, { title: 'User accounts' }]);
    const { tenant, auth } = usePage().props;
    const t = (p: string) => tenantUrl(tenant?.slug ?? '', p);
    const confirm = useConfirm();
    const atLimit = usage.limit !== null && usage.used >= usage.limit;

    const toggle = async (u: Row) => {
        const off = u.status === 'active';
        if (await confirm({ title: off ? `Deactivate ${u.name}?` : `Activate ${u.name}?`, description: off ? 'They will be signed out and cannot sign in. Their records and history are kept.' : 'They will be able to sign in again.', confirmText: off ? 'Deactivate' : 'Activate', tone: off ? 'danger' : 'default' }))
            router.post(t(`users/${u.id}/status`), {}, { preserveScroll: true });
    };
    const reset = async (u: Row) => {
        if (await confirm({ title: `Reset password for ${u.name}?`, description: defaultPassword?.value ? 'Their password becomes the school’s default password. They must choose a new one when they sign in.' : 'A temporary password is created and shown once. They must choose a new one when they sign in.', confirmText: 'Reset password' }))
            router.post(t(`users/${u.id}/password`), {}, { preserveScroll: true });
    };

    return (
        <>
            <Head title="User accounts" />
            <div className="space-y-6">
                <PageHeader
                    title="User accounts"
                    description="Give each staff member their own sign-in. What they can do comes from their roles, plus any individual changes."
                    actions={can.create && <Button asChild={!atLimit} disabled={atLimit}>{atLimit ? <span><UserPlus /> New user</span> : <Link href={t('users/create')}><UserPlus /> New user</Link>}</Button>}
                />
                <CredentialsCard />
                {defaultPassword && <DefaultPasswordCard value={defaultPassword.value} />}
                <div className="surface-card p-4"><UsageMeter label="Staff accounts on your plan" used={usage.used} limit={usage.limit} />{atLimit && <p className="mt-2 text-small text-warning">You've reached your plan's limit. Deactivate an account or contact TaleemERP to upgrade.</p>}</div>
                <FilterBar url={t('users')} filters={filters} searchPlaceholder="Name, email, username or mobile…" tabs={{ key: 'status', items: [{ value: 'all', label: 'All' }, { value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }] }}>
                    <NativeSelect aria-label="Role" value={filters.role ?? ''} onChange={(e) => router.get(t('users'), { ...filters, role: e.target.value || undefined }, { preserveState: true, replace: true, only: ['items', 'filters'] })} className="sm:w-44">
                        <option value="">All roles</option>{roles.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
                    </NativeSelect>
                </FilterBar>
                <DataTable
                    rows={items.data}
                    rowKey={(r) => r.id}
                    emptyTitle="No users found"
                    columns={[
                        { key: 'name', header: 'Name', cell: (r) => <span><span className="font-medium">{r.name}</span>{r.id === auth.user?.id && <span className="ml-1.5 text-[11px] text-muted-foreground">(you)</span>}<span className="block text-small text-muted-foreground">{[r.username, r.phone ?? r.email].filter(Boolean).join(' · ') || '—'}</span></span> },
                        { key: 'roles', header: 'Role', cell: (r) => <span className="text-small">{r.roles.join(', ') || <span className="text-warning">No role</span>}</span> },
                        { key: 'branches', header: 'Branches', cell: (r) => <span className="text-small text-muted-foreground">{r.branches.join(', ')}</span> },
                        { key: 'last', header: 'Last sign-in', cell: (r) => <span className="text-small">{r.last_login_at ? timeAgo(r.last_login_at) : r.must_change_password ? 'Not yet' : 'Never'}</span> },
                        { key: 'status', header: 'Status', cell: (r) => (r.locked ? <StatusBadge status="locked" label="Locked — reset password" /> : <StatusBadge status={r.status === 'active' ? 'active' : 'inactive'} label={r.status === 'active' ? 'Active' : 'Inactive'} />) },
                    ]}
                    actions={(r) => r.is_owner && r.id !== auth.user?.id ? <span className="text-[12px] text-muted-foreground">Owner</span> : (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild><Button variant="ghost" size="icon-sm" aria-label={`Actions for ${r.name}`}><MoreHorizontal /></Button></DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-52">
                                {can.edit && <DropdownMenuItem asChild><Link href={t(`users/${r.id}/edit`)}><Pencil /> Edit</Link></DropdownMenuItem>}
                                {can.permissions && !r.is_owner && <DropdownMenuItem asChild><Link href={t(`users/${r.id}/permissions`)}><ShieldCheck /> Permissions</Link></DropdownMenuItem>}
                                {can.reset && (!r.is_owner || r.id === auth.user?.id) && <DropdownMenuItem onSelect={() => reset(r)}><KeyRound /> Reset password</DropdownMenuItem>}
                                {can.edit && r.id !== auth.user?.id && !r.is_owner && <><DropdownMenuSeparator /><DropdownMenuItem variant={r.status === 'active' ? 'destructive' : 'default'} onSelect={() => toggle(r)}><Power /> {r.status === 'active' ? 'Deactivate' : 'Activate'}</DropdownMenuItem></>}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                />
                <Pagination page={items} />
            </div>
        </>
    );
}
