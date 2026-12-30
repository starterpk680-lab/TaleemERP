import { Head, router } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { LogoMark } from '@/components/brand/logo';
import { Button } from '@/components/ui/button';

export default function Suspended({ reason, status }: { reason: string | null; status: string }) {
    return (
        <>
            <Head title="Access paused" />
            <div className="flex min-h-dvh items-center justify-center bg-background p-6">
                <div className="surface-card w-full max-w-md p-8 text-center">
                    <LogoMark className="mx-auto mb-6 size-12" />
                    <div className="mx-auto mb-4 flex size-12 items-center justify-center rounded-full bg-destructive/10 text-destructive">
                        <Lock className="size-5" />
                    </div>
                    <h1 className="text-h3 font-heading">{status === 'closed' ? 'This institution is closed' : status === 'locked' ? 'Subscription expired' : 'Access is temporarily paused'}</h1>
                    <p className="mt-2 text-muted-foreground">
                        {status === 'locked'
                            ? 'Your data is safe and has not been deleted. Please ask your institution owner or administrator to renew the subscription — access returns as soon as the payment is verified.'
                            : 'Your data is safe and has not been deleted. Please contact TaleemERP support to restore access.'}
                    </p>
                    {reason && <p className="mt-4 rounded-lg bg-muted px-4 py-3 text-small">Reason: {reason}</p>}
                    <Button variant="outline" className="mt-6" onClick={() => router.post('/logout')}>
                        Sign out
                    </Button>
                </div>
            </div>
        </>
    );
}
