import { Head, useForm } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { FormField } from '@/components/form/form-field';
import { type ApplicationStatus, type Contact, ContactLinks, WaitlistCard, WaitlistStage } from '@/components/public/waitlist';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export default function RegisterStatus({ application, contact, notFound, reference }: { application: ApplicationStatus | null; contact: Contact; notFound: boolean; reference?: string }) {
    const form = useForm({ reference: reference ?? '', email: '' });
    return (
        <>
            <Head title="Check your application" />
            <WaitlistStage>
                {application ? (
                    <WaitlistCard app={application} contact={contact} />
                ) : (
                    <form onSubmit={(e) => { e.preventDefault(); form.post('/register/status'); }} className="space-y-4" noValidate>
                        <div className="text-center">
                            <h1 className="text-h2 font-heading">Check your application</h1>
                            <p className="mt-2 text-muted-foreground">Enter the application number from your email and the email you registered with.</p>
                        </div>
                        <FormField label="Application number" htmlFor="ref" error={form.errors.reference}>
                            <Input id="ref" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value.toUpperCase())} placeholder="TE-1A2B3C4D" autoCapitalize="characters" className="font-mono" />
                        </FormField>
                        <FormField label="Email" htmlFor="em" error={form.errors.email}>
                            <Input id="em" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} autoComplete="email" />
                        </FormField>
                        {notFound && <p className="text-small text-destructive">We could not find an application with these details. Check the number in your email, or contact us.</p>}
                        <Button type="submit" size="lg" loading={form.processing} className="w-full"><Search className="size-4" /> Check status</Button>
                        <ContactLinks contact={contact} />
                    </form>
                )}
            </WaitlistStage>
        </>
    );
}
