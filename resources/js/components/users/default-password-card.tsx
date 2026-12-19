import { router, usePage } from '@inertiajs/react';
import { Eye, EyeOff, KeyRound } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { tenantUrl } from '@/lib/urls';

/** Users → Default password: given to new logins and password resets; changed at first sign-in. */
export function DefaultPasswordCard({ value }: { value: string | null }) {
    const { tenant, errors } = usePage().props as { tenant?: { slug: string }; errors: Record<string, string> };
    const url = tenantUrl(tenant?.slug ?? '', 'users/default-password');
    const confirm = useConfirm();
    const [editing, setEditing] = useState(false);
    const [show, setShow] = useState(false);
    const [password, setPassword] = useState('');
    const [busy, setBusy] = useState(false);

    const save = (e: FormEvent) => {
        e.preventDefault();
        router.put(url, { password }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => { setEditing(false); setPassword(''); } });
    };
    const remove = async () => {
        if (await confirm({ title: 'Remove the default password?', description: 'New logins and resets will get a random password instead.', confirmText: 'Remove' }))
            router.put(url, { password: '' }, { preserveScroll: true });
    };

    return (
        <div id="default-password" className="surface-card scroll-mt-24 p-4">
            <div className="flex flex-wrap items-start gap-3">
                <KeyRound className="mt-0.5 size-5 shrink-0 text-primary" />
                <div className="min-w-0 flex-1">
                    <p className="font-medium">Default password</p>
                    <p className="text-small text-muted-foreground">
                        Given to every new login and every password reset (staff, parents and students). Everyone must choose their own password when they first sign in.
                        {!value && ' Not set: a random password is made each time.'}
                    </p>
                    {value && !editing && (
                        <p className="mt-2 flex items-center gap-2 font-mono text-sm">
                            {show ? value : '•'.repeat(Math.max(8, value.length))}
                            <Button type="button" size="icon" variant="ghost" className="size-7" aria-label={show ? 'Hide' : 'Show'} onClick={() => setShow(!show)}>{show ? <EyeOff /> : <Eye />}</Button>
                        </p>
                    )}
                    {editing && (
                        <form onSubmit={save} className="mt-3 flex flex-wrap items-start gap-2" noValidate>
                            <div className="min-w-56 flex-1">
                                <Input autoFocus value={password} onChange={(e) => setPassword(e.target.value)} placeholder="At least 8 characters" aria-invalid={!!errors?.password} autoComplete="off" />
                                {errors?.password && <p className="mt-1 text-small text-destructive">{errors.password}</p>}
                            </div>
                            <Button type="submit" loading={busy} disabled={password.length < 8}>Save</Button>
                            <Button type="button" variant="ghost" onClick={() => { setEditing(false); setPassword(''); }}>Cancel</Button>
                        </form>
                    )}
                </div>
                {!editing && (
                    <div className="flex gap-2">
                        <Button size="sm" variant="outline" onClick={() => setEditing(true)}>{value ? 'Change' : 'Set default password'}</Button>
                        {value && <Button size="sm" variant="ghost" onClick={remove}>Remove</Button>}
                    </div>
                )}
            </div>
        </div>
    );
}
