import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { PasswordInput } from '@/components/form/password-input';
import { Button } from '@/components/ui/button';

export default function ChangePassword() {
    const form = useForm({ password: '', password_confirmation: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/password/change', { onFinish: () => form.reset() });
    };

    return (
        <>
            <Head title="Set your password" />
            <div className="mb-6 flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                <KeyRound className="size-6" />
            </div>
            <div className="mb-7 space-y-2">
                <h1 className="text-h2 font-heading">Set your own password</h1>
                <p className="text-muted-foreground">You signed in with a temporary password. Choose a private one to continue.</p>
            </div>
            <form onSubmit={submit} className="grid gap-5" noValidate>
                <FormField label="New password" htmlFor="password" error={form.errors.password} required>
                    <PasswordInput id="password" autoComplete="new-password" autoFocus value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} aria-invalid={!!form.errors.password} />
                </FormField>
                <FormField label="Confirm password" htmlFor="password_confirmation" error={form.errors.password_confirmation} required>
                    <PasswordInput id="password_confirmation" autoComplete="new-password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                </FormField>
                <Button type="submit" size="lg" loading={form.processing}>
                    Save and continue
                </Button>
                <Button type="button" variant="ghost" onClick={() => router.post('/logout')}>
                    Sign out
                </Button>
            </form>
        </>
    );
}
