import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { PasswordInput } from '@/components/form/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function TenantLogin({ status }: { status?: string }) {
    const { tenant } = usePage().props;
    const form = useForm({ login: '', password: '', remember: false });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/app/${tenant?.slug}/login`, { onFinish: () => form.reset('password') });
    };

    return (
        <>
            <Head title={`Sign in · ${tenant?.name ?? ''}`} />
            <div className="mb-7 space-y-2">
                <h1 className="text-h2 font-heading">Sign in</h1>
                <p className="text-muted-foreground">Use your mobile number, CNIC, username or email.</p>
            </div>

            {status && <div className="mb-5 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-small text-success">{status}</div>}

            <form onSubmit={submit} className="grid gap-5" noValidate>
                <FormField label="Mobile, CNIC, username or email" htmlFor="login" error={form.errors.login} required hint={<>Mobile as 0300-1234567 or +92 300 1234567 · CNIC as 35202-1234567-1 (dashes optional).<span dir="rtl" lang="ur" className="mt-1 block font-urdu text-sm">موبائل نمبر، شناختی کارڈ نمبر یا یوزر نیم لکھیں</span></>}>
                    <Input
                        id="login"
                        autoComplete="username"
                        autoCapitalize="none"
                        autoFocus
                        value={form.data.login}
                        onChange={(e) => form.setData('login', e.target.value)}
                        aria-invalid={!!form.errors.login}
                    />
                </FormField>

                <FormField label="Password" htmlFor="password" error={form.errors.password} required>
                    <PasswordInput id="password" autoComplete="current-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} aria-invalid={!!form.errors.password} />
                </FormField>

                <div className="flex items-center gap-2.5">
                    <Checkbox id="remember" checked={form.data.remember} onCheckedChange={(v) => form.setData('remember', v === true)} />
                    <Label htmlFor="remember" className="text-small font-normal text-muted-foreground">
                        Keep me signed in on this device
                    </Label>
                </div>

                <Button type="submit" size="lg" loading={form.processing} className="w-full">
                    Sign in <ArrowRight className="size-4" />
                </Button>
            </form>

            <p className="mt-6 text-center text-small text-muted-foreground">
                Forgot your password? Staff with an email can{' '}
                <Link href="/forgot-password" className="font-medium text-primary hover:underline">
                    reset it here
                </Link>
                ; others can ask the school administrator.
            </p>
        </>
    );
}
