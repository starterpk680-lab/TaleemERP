import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, MailCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export default function ForgotPassword({ status }: { status?: string }) {
    const form = useForm({ email: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/forgot-password');
    };

    return (
        <>
            <Head title="Forgot password" />
            <div className="mb-7 space-y-2">
                <h1 className="text-h2 font-heading">Reset your password</h1>
                <p className="text-muted-foreground">Enter your account email and we'll send you a secure reset link.</p>
            </div>

            {status && (
                <div className="mb-5 flex gap-3 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-small text-success">
                    <MailCheck className="mt-0.5 size-4 shrink-0" /> {status}
                </div>
            )}

            <form onSubmit={submit} className="grid gap-5" noValidate>
                <FormField label="Email address" htmlFor="email" error={form.errors.email} required>
                    <Input id="email" type="email" autoComplete="email" autoFocus value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} aria-invalid={!!form.errors.email} />
                </FormField>
                <Button type="submit" size="lg" loading={form.processing}>
                    Email me a reset link
                </Button>
            </form>

            <p className="mt-6 text-small text-muted-foreground">No email on your account? Ask your school's office to reset your password.</p>

            <Link href="/login" className="mt-4 inline-flex items-center gap-1.5 text-small font-medium text-muted-foreground hover:text-foreground">
                <ArrowLeft className="size-4" /> Back to sign in
            </Link>
        </>
    );
}
