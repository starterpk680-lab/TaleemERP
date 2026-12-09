import { Head, Link } from '@inertiajs/react';
import { m } from 'motion/react';
import { CheckCircle2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

export default function QuoteDone() {
    return (
        <>
            <Head title="Quote requested" />
            <div className="mx-auto max-w-xl py-12 text-center">
                <m.div initial={{ scale: 0.6, opacity: 0 }} animate={{ scale: 1, opacity: 1 }} transition={{ type: 'spring', damping: 14, stiffness: 180 }} className="mx-auto flex size-16 items-center justify-center rounded-full bg-success/10 text-success">
                    <CheckCircle2 className="size-8" />
                </m.div>
                <h1 className="mt-6 text-h2 font-heading">Thank you — we'll be in touch</h1>
                <p className="mt-3 text-muted-foreground">We've received your request and will contact you with a quote for your institution.</p>
                <div className="mt-8 flex justify-center gap-3">
                    <Button asChild variant="outline">
                        <Link href="/">Back to home</Link>
                    </Button>
                    <Button asChild>
                        <Link href="/register">Register now</Link>
                    </Button>
                </div>
            </div>
        </>
    );
}
