import { Head, router, useForm } from '@inertiajs/react';
import { MailOpen } from 'lucide-react';
import { Button } from '@/components/ui/button';

export default function VerifyEmail({ status }: { status?: string }) {
    const form = useForm({});

    return (
        <>
            <Head title="Verify your email" />
            <div className="mb-6 flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                <MailOpen className="size-6" />
            </div>
            <div className="mb-6 space-y-2">
                <h1 className="text-h2 font-heading">Check your inbox</h1>
                <p className="text-muted-foreground">We sent a verification link to your email address. Click it to activate your account.</p>
            </div>
            {status && <div className="mb-5 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-small text-success">{status}</div>}
            <div className="flex flex-col gap-3 sm:flex-row">
                <Button loading={form.processing} onClick={() => form.post('/email/verification-notification')}>
                    Resend link
                </Button>
                <Button variant="ghost" onClick={() => router.post('/logout')}>
                    Sign out
                </Button>
            </div>
        </>
    );
}
