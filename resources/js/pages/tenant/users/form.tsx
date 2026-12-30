import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Eye, EyeOff, Wand2 } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Props = {
    user: { id: number; name: string; email: string | null; username: string | null; phone: string | null; user_type: string; status: string; is_owner: boolean; roles: number[]; branches: number[]; employee_id: number | null } | null;
    roles: { id: number; name: string; description: string | null; key: string; permissions_count: number }[];
    campuses: { id: number; name: string; is_main: boolean }[];
    employees: { id: number; name: string; designation: string | null; phone: string | null; email: string | null; is_teacher: boolean }[];
    slug: string;
    prefill: { id: number; name: string; email: string | null; phone: string | null; is_teacher: boolean } | null;
};

const randomPassword = () => {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    return Array.from(crypto.getRandomValues(new Uint32Array(10)), (n) => chars[n % chars.length]).join('');
};

export default function UserForm({ user, roles, campuses: branches, employees, slug, prefill }: Props) {
    const editing = user !== null;
    useBreadcrumbs([{ title: 'People' }, { title: 'User accounts', href: tenantUrl(slug, 'users') }, { title: editing ? user.name : 'New user' }]);
    const [showPw, setShowPw] = useState(false);
    const teacherRole = roles.find((r) => r.key === 'teacher');
    const form = useForm({
        name: user?.name ?? prefill?.name ?? '',
        user_type: user?.user_type ?? (prefill?.is_teacher ? 'teacher' : 'staff'),
        email: user?.email ?? prefill?.email ?? '',
        username: user?.username ?? '',
        phone: user?.phone ?? prefill?.phone ?? '',
        password: '',
        roles: user?.roles ?? (prefill?.is_teacher && teacherRole ? [teacherRole.id] : []),
        branches: user?.branches ?? (branches.length === 1 ? [branches[0].id] : branches.filter((b) => b.is_main).map((b) => b.id)),
        employee_id: (user?.employee_id ?? prefill?.id ?? '') as number | '',
    });
    const err = form.errors as Record<string, string>;
    const toggleIn = (key: 'roles' | 'branches', id: number) => form.setData(key, form.data[key].includes(id) ? form.data[key].filter((x) => x !== id) : [...form.data[key], id]);
    const pickEmployee = (id: string) => {
        const e = employees.find((x) => x.id === Number(id));
        form.setData({ ...form.data, employee_id: id ? Number(id) : '', name: form.data.name || e?.name || '', email: form.data.email || e?.email || '', phone: form.data.phone || e?.phone || '', user_type: e?.is_teacher ? 'teacher' : form.data.user_type });
    };
    // New accounts: the username follows the name (a free one from the server) until someone types their own.
    const ownUsername = useRef(editing);
    const setUsername = form.setData;
    const suggestUsername = async (name: string, signal?: AbortSignal) => {
        try {
            const res = await fetch(`${tenantUrl(slug, 'users/username')}?name=${encodeURIComponent(name)}`, { signal, credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const { username } = (res.ok ? await res.json() : {}) as { username?: string };
            // Not when a newer name came in, or someone typed their own meanwhile.
            if (username && !(signal && (signal.aborted || ownUsername.current))) setUsername('username', username);
        } catch {
            /* offline or a newer name: the field stays as it is */
        }
    };
    const personName = form.data.name.trim();
    useEffect(() => {
        if (ownUsername.current || personName.length < 2) return;
        const abort = new AbortController();
        const wait = setTimeout(() => {
            if (!ownUsername.current) void suggestUsername(personName, abort.signal);
        }, 400);
        return () => {
            clearTimeout(wait);
            abort.abort();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [personName]);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, employee_id: d.employee_id || null, password: editing ? undefined : d.password || null }));
        editing ? form.put(tenantUrl(slug, `users/${user.id}`)) : form.post(tenantUrl(slug, 'users'));
    };

    return (
        <>
            <Head title={editing ? `Edit ${user.name}` : 'New user'} />
            <form onSubmit={submit} className="form-columns mx-auto max-w-3xl space-y-6" noValidate>
                <Link href={tenantUrl(slug, 'users')} className="inline-flex items-center gap-1.5 text-small text-muted-foreground hover:text-foreground"><ArrowLeft className="size-4" /> All users</Link>
                <PageHeader title={editing ? `Edit ${user.name}` : 'New user account'} description={editing ? undefined : 'They sign in on the website or in the app with their mobile number, email or username.'} />
                {err.staff && <p className="rounded-lg bg-destructive/10 p-3 text-small text-destructive">{err.staff}</p>}

                <SectionCard title="Person">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {employees.length > 0 && (
                            <FormField label="Staff record" htmlFor="u_emp" error={err.employee_id} hint="Link the account to a staff member (needed for “My lessons today”)." className="sm:col-span-2">
                                <NativeSelect id="u_emp" value={form.data.employee_id} onChange={(e) => pickEmployee(e.target.value)}>
                                    <option value="">Not linked</option>
                                    {employees.map((e) => <option key={e.id} value={e.id}>{e.name}{e.designation ? ` · ${e.designation}` : ''}</option>)}
                                </NativeSelect>
                            </FormField>
                        )}
                        <FormField label="Full name" htmlFor="u_name" error={err.name} required><Input id="u_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                        <FormField label="Account type" htmlFor="u_type" error={err.user_type}>
                            <NativeSelect id="u_type" value={form.data.user_type} onChange={(e) => form.setData('user_type', e.target.value)} disabled={user?.is_owner}><option value="staff">Staff</option><option value="teacher">Teacher</option></NativeSelect>
                        </FormField>
                    </div>
                </SectionCard>

                <SectionCard title="Sign-in" description="Give at least one: mobile number, email or username.">
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        <FormField label="Mobile" htmlFor="u_phone" error={err.phone} hint="Easiest for most people."><Input id="u_phone" type="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} placeholder="03XX XXXXXXX" /></FormField>
                        <FormField label="Email" htmlFor="u_email" error={err.email}><Input id="u_email" type="email" autoComplete="off" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></FormField>
                        <FormField
                            label="Username"
                            htmlFor="u_username"
                            error={err.username}
                            className="sm:col-span-2"
                            hint={<>Looks like an email, but it is only for signing in. {editing && !form.data.username && personName && <button type="button" onClick={() => void suggestUsername(personName)} className="font-medium text-primary hover:underline">Make one from the name</button>}</>}
                        >
                            <div className="flex min-w-0 items-center rounded-lg border bg-card focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/25">
                                <Input id="u_username" autoComplete="off" autoCapitalize="none" autoCorrect="off" spellCheck={false} value={form.data.username} onChange={(e) => { ownUsername.current = true; form.setData('username', e.target.value.toLowerCase().replace(/\s/g, '').replace(new RegExp(`@${slug}$`), '')); }} placeholder="ahmed.khan" className="min-w-0 flex-1 border-0 bg-transparent shadow-none focus-visible:ring-0" />
                                <span className="max-w-[55%] shrink-0 truncate pr-3 text-small text-muted-foreground" title={`@${slug}`}>@{slug}</span>
                            </div>
                        </FormField>
                    </div>
                    {!editing && (
                        <FormField label="Temporary password" htmlFor="u_pw" error={err.password} className="mt-4" hint="Leave empty to create one automatically. It is shown once after saving, and must be changed at first sign-in.">
                            <div className="flex gap-2">
                                <div className="relative flex-1">
                                    <Input id="u_pw" type={showPw ? 'text' : 'password'} autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} className="pr-10" />
                                    <button type="button" onClick={() => setShowPw(!showPw)} className="absolute top-1/2 right-2 -translate-y-1/2 text-muted-foreground" aria-label={showPw ? 'Hide password' : 'Show password'}>{showPw ? <EyeOff className="size-4" /> : <Eye className="size-4" />}</button>
                                </div>
                                <Button type="button" variant="outline" onClick={() => { form.setData('password', randomPassword()); setShowPw(true); }}><Wand2 /> Generate</Button>
                            </div>
                        </FormField>
                    )}
                </SectionCard>

                {user?.is_owner ? (
                    <p className="rounded-lg border p-4 text-small text-muted-foreground">This is the institution owner. Owners always have full access to every branch and module in your plan.</p>
                ) : (
                    <>
                        <SectionCard title="Roles" description="Roles decide what this person can see and do. Fine-tune individual permissions after saving.">
                            <div className="grid gap-2 sm:grid-cols-2">
                                {roles.map((r) => (
                                    <label key={r.id} className={cn('flex cursor-pointer gap-3 rounded-lg border p-3 text-small transition-colors', form.data.roles.includes(r.id) && 'border-primary/50 bg-primary/5')}>
                                        <Checkbox checked={form.data.roles.includes(r.id)} onCheckedChange={() => toggleIn('roles', r.id)} className="mt-0.5" />
                                        <span><span className="font-medium">{r.name}</span><span className="block text-muted-foreground">{r.description ?? `${r.permissions_count} permissions`}</span></span>
                                    </label>
                                ))}
                            </div>
                            {(err.roles ?? err['roles.0']) && <p className="mt-2 text-small text-destructive">{err.roles ?? err['roles.0']}</p>}
                        </SectionCard>
                        <SectionCard title="Branch access" description="Which campuses this person can work in.">
                            <div className="flex flex-wrap gap-2">
                                {branches.map((b) => (
                                    <label key={b.id} className={cn('flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-small', form.data.branches.includes(b.id) && 'border-primary/50 bg-primary/5')}>
                                        <Checkbox checked={form.data.branches.includes(b.id)} onCheckedChange={() => toggleIn('branches', b.id)} /> {b.name}{b.is_main ? ' (main)' : ''}
                                    </label>
                                ))}
                            </div>
                            {err.branches && <p className="mt-2 text-small text-destructive">{err.branches}</p>}
                        </SectionCard>
                    </>
                )}

                <div className="flex justify-end gap-2">
                    <Button variant="outline" asChild><Link href={tenantUrl(slug, 'users')}>Cancel</Link></Button>
                    <Button type="submit" loading={form.processing}>{editing ? 'Save changes' : 'Create account'}</Button>
                </div>
            </form>
        </>
    );
}
