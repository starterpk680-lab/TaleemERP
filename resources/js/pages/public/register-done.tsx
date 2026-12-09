import { Head, Link } from '@inertiajs/react';
import { m } from 'motion/react';
import { CheckCircle2, Mail, Phone } from 'lucide-react';
import { Button } from '@/components/ui/button';

export default function RegisterDone({ reference }: { reference: string | null }) {
    return (
        <>
            <Head title="Application received" />
            <div className="mx-auto max-w-xl py-10 text-center">
                <m.div initial={{ scale: 0.6, opacity: 0 }} animate={{ scale: 1, opacity: 1 }} transition={{ type: 'spring', damping: 14, stiffness: 180 }} className="mx-auto flex size-16 items-center justify-center rounded-full bg-success/10 text-success">
                    <CheckCircle2 className="size-8" />
                </m.div>
                <h1 className="mt-6 text-h2 font-heading">Application received</h1>
                <p className="mt-3 text-muted-foreground">Thank you! Our team will review your application and contact you shortly. Your free trial starts as soon as it's approved.</p>
                <div className="surface-card mt-8 grid gap-3 p-5 text-left text-small">
                    <p className="flex items-center gap-2">
                        <Mail className="size-4 text-primary" /> A confirmation has been sent to your email.
                    </p>
                    <p className="flex items-center gap-2">
                        <Phone className="size-4 text-primary" /> Keep your phone nearby — we may call to confirm a few details.
                    </p>
                    {reference && <p className="text-muted-foreground">Reference: <span className="font-mono text-foreground">{reference}</span></p>}
                </div>
                <Button asChild variant="outline" className="mt-8">
                    <Link href="/">Back to home</Link>
                </Button>
            </div>
        </>
    );
}
