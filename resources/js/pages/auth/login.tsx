import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, School } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { PasswordInput } from '@/components/form/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function Login({ status }: { status?: string }) {
    const form = useForm({ login: '', password: '', remember: false });
    const [slug, setSlug] = useState('');

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/login', { onFinish: () => form.reset('password') });
    };

    const goToSchool = (e: FormEvent) => {
        e.preventDefault();
        const clean = slug.trim().toLowerCase().replace(/[^a-z0-9-]/g, '');
        if (clean.length >= 3) window.location.href = `/app/${clean}/login`;
    };

    return (
        <>
            <Head title="Sign in" />
            <div className="mb-8 space-y-2">
                <h1 className="text-h2 font-heading">Welcome back</h1>
                <p className="text-muted-foreground">Sign in with your email to continue.</p>
            </div>

            {status && <div className="mb-5 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-small text-success">{status}</div>}

            <form onSubmit={submit} className="grid gap-5" noValidate>
                <FormField label="Email address" htmlFor="login" error={form.errors.login} required>
                    <Input
                        id="login"
                        type="email"
                        autoComplete="email"
                        autoFocus
                        value={form.data.login}
                        onChange={(e) => form.setData('login', e.target.value)}
                        aria-invalid={!!form.errors.login}
                        placeholder="you@school.edu.pk"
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

            <div className="my-8 flex items-center gap-3 text-small text-muted-foreground">
                <span className="h-px flex-1 bg-border" /> Student, parent or staff without email? <span className="h-px flex-1 bg-border" />
            </div>

            <form onSubmit={goToSchool} className="rounded-xl border bg-muted/40 p-4">
                <Label htmlFor="school" className="mb-2 flex items-center gap-2 text-small font-medium">
                    <School className="size-4 text-primary" /> Go to your school's sign-in page
                </Label>
                <div className="flex gap-2">
                    <div className="flex min-w-0 flex-1 items-center rounded-lg border bg-card pl-3 text-small text-muted-foreground focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/25">
                        <span className="shrink-0">/app/</span>
                        <input
                            id="school"
                            value={slug}
                            onChange={(e) => setSlug(e.target.value)}
                            placeholder="your-school"
                            className="h-10 min-w-0 flex-1 bg-transparent pr-2 text-foreground outline-none"
                            autoCapitalize="none"
                            autoCorrect="off"
                        />
                    </div>
                    <Button type="submit" variant="outline" disabled={slug.trim().length < 3}>
                        Go
                    </Button>
                </div>
            </form>

            <p className="mt-6 text-center text-small text-muted-foreground">
                Registered a new school or academy?{' '}
                <Link href="/register/status" className="font-medium text-primary hover:underline">Check your application</Link>
                <span className="mx-2">·</span>
                <a href="/download" className="font-medium text-primary hover:underline">Get the Android app</a>
            </p>
        </>
    );
}
