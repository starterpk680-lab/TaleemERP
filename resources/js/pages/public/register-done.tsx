import { Head, Link } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { type ApplicationStatus, type Contact, ContactLinks, WaitlistCard, WaitlistStage } from '@/components/public/waitlist';
import { Button } from '@/components/ui/button';

export default function RegisterDone({ reference, application, contact }: { reference: string | null; application: ApplicationStatus | null; contact: Contact }) {
    return (
        <>
            <Head title="You’re on the list" />
            <WaitlistStage>
                {application ? (
                    <WaitlistCard app={application} contact={contact} fresh />
                ) : (
                    // Reloaded later: the application details are no longer in this browser session.
                    <div className="space-y-5 text-center">
                        <CheckCircle2 className="mx-auto size-12 text-success" />
                        <h1 className="text-h2 font-heading">Application received</h1>
                        <p className="text-muted-foreground">We will contact you soon. {reference && <>Your application number is <b className="font-mono text-foreground">{reference}</b>.</>}</p>
                        <ContactLinks contact={contact} />
                        <Button asChild variant="outline"><Link href="/register/status">Check my application</Link></Button>
                    </div>
                )}
                <div className="mt-6 text-center"><Button asChild variant="ghost" size="sm"><a href="/">Back to home</a></Button></div>
            </WaitlistStage>
        </>
    );
}
