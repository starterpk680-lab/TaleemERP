import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { PasswordInput } from '@/components/form/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export default function ResetPassword({ email, token }: { email: string; token: string }) {
    const form = useForm({ token, email, password: '', password_confirmation: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') });
    };

    return (
        <>
            <Head title="Choose a new password" />
            <div className="mb-7 space-y-2">
                <h1 className="text-h2 font-heading">Choose a new password</h1>
                <p className="text-muted-foreground">Use at least 8 characters with letters and numbers.</p>
            </div>
            <form onSubmit={submit} className="grid gap-5" noValidate>
                <FormField label="Email" htmlFor="email" error={form.errors.email}>
                    <Input id="email" type="email" value={form.data.email} readOnly className="bg-muted" />
                </FormField>
                <FormField label="New password" htmlFor="password" error={form.errors.password} required>
                    <PasswordInput id="password" autoComplete="new-password" autoFocus value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} aria-invalid={!!form.errors.password} />
                </FormField>
                <FormField label="Confirm password" htmlFor="password_confirmation" error={form.errors.password_confirmation} required>
                    <PasswordInput id="password_confirmation" autoComplete="new-password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                </FormField>
                <Button type="submit" size="lg" loading={form.processing}>
                    Save new password
                </Button>
            </form>
        </>
    );
}
