import { Head, Link } from '@inertiajs/react';
import { LogoMark } from '@/components/brand/logo';
import { Button } from '@/components/ui/button';

const messages: Record<number, [string, string]> = {
    403: ['Not allowed', "Your account doesn't have permission to open this page. Ask your administrator if you need access."],
    404: ['Page not found', "We couldn't find that page. It may have moved, or the address may be wrong."],
    419: ['Session expired', 'Please refresh the page and try again.'],
    423: ['Read-only', 'This institution is currently read-only.'],
    429: ['Slow down', 'Too many requests. Please wait a moment and try again.'],
    500: ['Something went wrong', 'An unexpected error occurred. Our team has been notified.'],
    503: ['Back soon', "We're doing some quick maintenance. Please try again in a few minutes."],
};

export default function ErrorPage({ status }: { status: number }) {
    const [title, text] = messages[status] ?? messages[500];

    return (
        <>
            <Head title={title} />
            <div className="relative flex min-h-dvh items-center justify-center overflow-hidden bg-background p-6">
                <div className="bg-grid pointer-events-none absolute inset-0 opacity-40 [mask-image:radial-gradient(ellipse_at_center,black,transparent_70%)]" />
                <div className="relative max-w-md text-center">
                    <LogoMark className="mx-auto mb-8 size-12" />
                    <p className="font-heading text-7xl font-bold tracking-tight text-primary/90">{status}</p>
                    <h1 className="mt-3 text-h3 font-heading">{title}</h1>
                    <p className="mt-2 text-muted-foreground">{text}</p>
                    <div className="mt-8 flex justify-center gap-3">
                        <Button variant="outline" onClick={() => window.history.back()}>
                            Go back
                        </Button>
                        <Button asChild>
                            <Link href="/dashboard">Go to dashboard</Link>
                        </Button>
                    </div>
                </div>
            </div>
        </>
    );
}
