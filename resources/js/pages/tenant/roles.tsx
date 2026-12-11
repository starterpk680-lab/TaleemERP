import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Lock, Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { PermissionGrid, type Matrix, type MatrixPerm } from '@/components/users/permission-grid';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Role = { id: number; key: string; name: string; description: string | null; is_system: boolean; users_count: number; permissions: string[] };

export default function Roles({ roles, matrix, grantable, actorIsOwner, can }: { roles: Role[]; matrix: Matrix; grantable: string[]; actorIsOwner: boolean; can: { create: boolean; edit: boolean; delete: boolean } }) {
    useBreadcrumbs([{ title: 'People' }, { title: 'Roles' }]);
    const { tenant } = usePage().props;
    const base = tenantUrl(tenant?.slug ?? '', 'roles');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Role | 'new' | null>(null);
    const form = useForm({ name: '', description: '', permissions: [] as string[] });
    const canGive = useMemo(() => new Set(grantable), [grantable]);
    const visible = useMemo(() => new Set(matrix.flatMap((m) => m.groups.flatMap((g) => g.permissions.map((p) => p.name)))), [matrix]);
    const readOnly = editing !== 'new' && !can.edit;

    const open = (r: Role | 'new', copyFrom?: Role) => {
        form.clearErrors();
        form.setData(r === 'new' ? { name: copyFrom ? `${copyFrom.name} (copy)` : '', description: copyFrom?.description ?? '', permissions: copyFrom?.permissions ?? [] } : { name: r.name, description: r.description ?? '', permissions: r.permissions });
        setEditing(r);
    };
    const toggle = (perm: MatrixPerm) => form.setData('permissions', form.data.permissions.includes(perm.name) ? form.data.permissions.filter((p) => p !== perm.name) : [...form.data.permissions, perm.name]);
    const save = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        editing === 'new' ? form.post(base, opts) : form.put(`${base}/${(editing as Role).id}`, opts);
    };
    const remove = async (r: Role) => {
        if (await confirm({ title: `Delete role “${r.name}”?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`${base}/${r.id}`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Roles" />
            <div className="space-y-6">
                <PageHeader title="Roles" description="A role is a set of permissions you give to many people at once. Changes apply immediately to everyone with that role." actions={can.create && <Button onClick={() => open('new')}><Plus /> New role</Button>} />
                <div className="grid grid-cols-[minmax(0,1fr)] gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {roles.map((r) => (
                        <article key={r.id} className="surface-card flex flex-col p-5">
                            <div className="flex items-start gap-3">
                                <span className="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary"><ShieldCheck className="size-5" /></span>
                                <div className="min-w-0 flex-1">
                                    <h2 className="flex items-center gap-1.5 font-heading text-h4">{r.name}{r.is_system && <Lock className="size-3.5 text-muted-foreground" aria-label="Default role" />}</h2>
                                    <p className="text-small text-muted-foreground">{r.users_count} user{r.users_count === 1 ? '' : 's'} · {r.permissions.filter((p) => visible.has(p)).length} permissions</p>
                                </div>
                            </div>
                            {r.description && <p className="mt-3 text-small text-muted-foreground">{r.description}</p>}
                            <div className="mt-auto flex gap-2 pt-4">
                                <Button size="sm" variant="outline" onClick={() => open(r)}><Pencil /> {can.edit ? 'Edit' : 'View'}</Button>
                                {can.create && <Button size="sm" variant="ghost" onClick={() => open('new', r)}>Duplicate</Button>}
                                {can.delete && !r.is_system && <Button size="sm" variant="ghost" onClick={() => remove(r)} aria-label={`Delete ${r.name}`}><Trash2 /></Button>}
                            </div>
                        </article>
                    ))}
                </div>
            </div>
            <Sheet open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-3xl">
                    <SheetHeader className="border-b p-5">
                        <SheetTitle>{editing === 'new' ? 'New role' : (editing as Role | null)?.name}</SheetTitle>
                        <SheetDescription>{form.data.permissions.filter((p) => visible.has(p)).length} permissions selected.{!actorIsOwner && ' You can only add permissions that you have yourself.'}</SheetDescription>
                    </SheetHeader>
                    <form id="role-form" onSubmit={save} className="flex-1 space-y-4 overflow-y-auto p-5" noValidate>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Role name" htmlFor="r_name" error={form.errors.name} required><Input id="r_name" disabled={readOnly} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                            <FormField label="Description" htmlFor="r_desc" error={form.errors.description}><Input id="r_desc" disabled={readOnly} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></FormField>
                        </div>
                        {form.errors.permissions && <p className="rounded-lg bg-destructive/10 p-3 text-small text-destructive">{form.errors.permissions}</p>}
                        <PermissionGrid matrix={matrix} readOnly={readOnly} cell={(perm) => ({ perm, on: form.data.permissions.includes(perm.name), locked: !actorIsOwner && !form.data.permissions.includes(perm.name) && !canGive.has(perm.name) })} onToggle={toggle} />
                    </form>
                    {!readOnly && (
                        <SheetFooter className="flex-row justify-end gap-2 border-t p-4">
                            <Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button>
                            <Button type="submit" form="role-form" loading={form.processing}>Save role</Button>
                        </SheetFooter>
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}
