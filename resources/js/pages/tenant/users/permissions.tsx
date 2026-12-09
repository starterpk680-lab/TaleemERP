import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Check, Plus, RotateCcw, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { PermissionGrid, type Matrix, type MatrixPerm } from '@/components/users/permission-grid';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Props = { user: { id: number; name: string; is_owner: boolean; roles: string[] }; matrix: Matrix; fromRoles: string[]; overrides: Record<string, 'grant' | 'deny'>; grantable: string[]; actorIsOwner: boolean };

export default function UserPermissions({ user, matrix, fromRoles, overrides: initial, grantable, actorIsOwner }: Props) {
    const { tenant, errors } = usePage().props;
    const slug = tenant?.slug ?? '';
    useBreadcrumbs([{ title: 'People' }, { title: 'User accounts', href: tenantUrl(slug, 'users') }, { title: user.name }, { title: 'Permissions' }]);
    const [overrides, setOverrides] = useState<Record<string, 'grant' | 'deny'>>(initial);
    const [saving, setSaving] = useState(false);
    const roleSet = useMemo(() => new Set(fromRoles), [fromRoles]);
    const canGive = useMemo(() => new Set(grantable), [grantable]);
    const dirty = JSON.stringify(overrides) !== JSON.stringify(initial);
    const count = Object.keys(overrides).length;

    const cell = (perm: MatrixPerm) => {
        const o = overrides[perm.name];
        const viaRole = roleSet.has(perm.name);
        const state = o === 'deny' ? 'deny' : o === 'grant' ? 'grant' : viaRole ? 'role' : 'none';
        return { perm, on: state === 'role' || state === 'grant', state, locked: !actorIsOwner && state === 'none' && !canGive.has(perm.name) } as const;
    };
    // Cycle: role → blocked → role;  none → added → blocked → none
    const toggle = (perm: MatrixPerm) => {
        const o = overrides[perm.name];
        const viaRole = roleSet.has(perm.name);
        const next = { ...overrides };
        if (viaRole) {
            if (o === 'deny') delete next[perm.name];
            else next[perm.name] = 'deny';
        } else if (!o) next[perm.name] = 'grant';
        else if (o === 'grant') next[perm.name] = 'deny';
        else delete next[perm.name];
        setOverrides(next);
    };
    const save = () => router.put(tenantUrl(slug, `users/${user.id}/permissions`), { overrides } as never, { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) });

    return (
        <>
            <Head title={`Permissions · ${user.name}`} />
            <div className="space-y-5">
                <Link href={tenantUrl(slug, 'users')} className="inline-flex items-center gap-1.5 text-small text-muted-foreground hover:text-foreground"><ArrowLeft className="size-4" /> All users</Link>
                <PageHeader
                    title={`Permissions for ${user.name}`}
                    description={`Roles: ${user.roles.join(', ') || 'none'}. Click any box to add a permission just for this person, or to block one their role gives.`}
                    actions={<>
                        {count > 0 && <Button variant="ghost" onClick={() => setOverrides({})}><RotateCcw /> Use roles only</Button>}
                        <Button onClick={save} loading={saving} disabled={!dirty}>Save permissions</Button>
                    </>}
                />
                <div className="flex flex-wrap gap-4 rounded-xl border bg-card p-3 text-small">
                    <span className="flex items-center gap-2"><span className="inline-flex size-6 items-center justify-center rounded-md border border-primary/30 bg-primary/15 text-primary"><Check className="size-3.5" /></span> From role</span>
                    <span className="flex items-center gap-2"><span className="inline-flex size-6 items-center justify-center rounded-md bg-primary text-primary-foreground"><Plus className="size-3.5" /></span> Added for this person</span>
                    <span className="flex items-center gap-2"><span className="inline-flex size-6 items-center justify-center rounded-md border border-destructive/40 bg-destructive/10 text-destructive"><X className="size-3.5" /></span> Blocked for this person</span>
                    <span className="ml-auto text-muted-foreground">{count} individual change{count === 1 ? '' : 's'}</span>
                </div>
                {errors.overrides && <p className="rounded-lg bg-destructive/10 p-3 text-small text-destructive">{errors.overrides}</p>}
                <PermissionGrid matrix={matrix} cell={cell} onToggle={toggle} />
            </div>
        </>
    );
}
