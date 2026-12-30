import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, School } from 'lucide-react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { PasswordInput } from '@/components/form/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function Login({ status }: { status?: string }) {
    const form = useForm({ login: '', password: '', remember: false });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/login', { onFinish: () => form.reset('password') });
    };

    return (
        <>
            <Head title="Sign in" />
            <div className="mb-8 space-y-2">
                <h1 className="text-h2 font-heading">Welcome back</h1>
                <p className="text-muted-foreground">Sign in with your mobile number, CNIC, email or username.</p>
            </div>

            {status && <div className="mb-5 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-small text-success">{status}</div>}

            <form onSubmit={submit} className="grid gap-5" noValidate>
                <FormField
                    label="Mobile, CNIC, email or username"
                    htmlFor="login"
                    error={form.errors.login}
                    required
                    hint={<span dir="rtl" lang="ur" className="mb-1.5 block font-urdu text-sm">موبائل نمبر، شناختی کارڈ نمبر، ای میل یا یوزر نیم لکھیں</span>}
                >
                    <Input
                        id="login"
                        autoComplete="username"
                        autoCapitalize="none"
                        autoCorrect="off"
                        spellCheck={false}
                        autoFocus
                        value={form.data.login}
                        onChange={(e) => form.setData('login', e.target.value)}
                        aria-invalid={!!form.errors.login}
                        placeholder="0300-1234567"
                    />
                </FormField>

                <FormField
                    label="Password"
                    htmlFor="password"
                    error={form.errors.password}
                    required
                    labelAside={
                        <Link href="/forgot-password" className="text-small font-medium text-primary hover:underline">
                            Forgot password?
                        </Link>
                    }
                >
                    <PasswordInput
                        id="password"
                        autoComplete="current-password"
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                        aria-invalid={!!form.errors.password}
                    />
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

            <div className="mt-8 rounded-xl border bg-muted/40 p-4 text-small text-muted-foreground">
                <p className="flex items-center gap-2 font-medium text-foreground">
                    <School className="size-4 shrink-0 text-primary" /> One sign-in for owners, staff, parents and students
                </p>
                <p className="mt-1.5">If your username is used in more than one school, add your school's code after it: <span className="font-mono text-foreground">ahmed@school-code</span></p>
            </div>

            <p className="mt-6 text-center text-small text-muted-foreground">
                Registered a new school or academy?{' '}
                <Link href="/register/status" className="font-medium text-primary hover:underline">Check your application</Link>
                <span className="mx-2">·</span>
                <a href="/download" className="font-medium text-primary hover:underline">Get the Android app</a>
            </p>
        </>
    );
}
