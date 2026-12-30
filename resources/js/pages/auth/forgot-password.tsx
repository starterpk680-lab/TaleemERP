import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, MailCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export default function ForgotPassword({ status }: { status?: string }) {
    const form = useForm({ login: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/forgot-password');
    };

    return (
        <>
            <Head title="Forgot password" />
            <div className="mb-7 space-y-2">
                <h1 className="text-h2 font-heading">Reset your password</h1>
                <p className="text-muted-foreground">Type the login you use. If your account has an email, we send a link there. If not, your school gets your request and gives you a new password.</p>
            </div>

            {status && (
                <div className="mb-5 flex gap-3 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-small text-success">
                    <MailCheck className="mt-0.5 size-4 shrink-0" /> {status}
                </div>
            )}

            <form onSubmit={submit} className="grid gap-5" noValidate>
                <FormField
                    label="Mobile, CNIC, email or username"
                    htmlFor="login"
                    error={form.errors.login}
                    required
                    hint={<span dir="rtl" lang="ur" className="mb-1.5 block font-urdu text-sm">موبائل نمبر، شناختی کارڈ نمبر، ای میل یا یوزر نیم لکھیں</span>}
                >
                    <Input id="login" autoComplete="username" autoCapitalize="none" autoCorrect="off" spellCheck={false} autoFocus placeholder="0300-1234567" value={form.data.login} onChange={(e) => form.setData('login', e.target.value)} aria-invalid={!!form.errors.login} />
                </FormField>
                <Button type="submit" size="lg" loading={form.processing}>
                    Ask for a new password
                </Button>
            </form>

            <Link href="/login" className="mt-6 inline-flex items-center gap-1.5 text-small font-medium text-muted-foreground hover:text-foreground">
                <ArrowLeft className="size-4" /> Back to sign in
            </Link>
        </>
    );
}
