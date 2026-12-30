import { CheckCircle2, Clock, Mail, MessageCircle, Phone, ShieldCheck, Sparkles, XCircle } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type ApplicationStatus = {
    reference: string;
    institution: string;
    contact_person: string;
    phone: string;
    email: string;
    status: 'pending' | 'approved' | 'rejected';
    submitted_at: string | null;
    ahead: number;
};
export type Contact = { phone: string | null; email: string | null; whatsapp: string | null };

/** Rippling rings behind a frosted glass card (CSS only — no extra script). */
export function WaitlistStage({ children }: { children: ReactNode }) {
    return (
        <section className="relative isolate flex min-h-[calc(100dvh-10rem)] items-center justify-center overflow-hidden px-4 py-14">
            {/* Edges fade out softly (mask), so the rings never show a box edge. */}
            <div aria-hidden className="absolute inset-0 -z-10 [mask-image:radial-gradient(circle_at_center,black_35%,transparent_72%)]">
                {[0, 1.5, 3, 4.5].map((d) => <span key={d} className="waitlist-ripple" style={{ animationDelay: `${d}s` }} />)}
            </div>
            <div className="w-full max-w-lg rounded-[2rem] border border-white/40 bg-card/70 p-6 shadow-[0_20px_60px_-20px_color-mix(in_oklab,var(--color-primary)_35%,transparent)] backdrop-blur-xl sm:p-8 dark:border-white/10">
                {children}
            </div>
        </section>
    );
}

const steps = [
    { key: 'received', label: 'Application received' },
    { key: 'review', label: 'Our team reviews it and calls you' },
    { key: 'approved', label: 'Approved — you get an email to set your password' },
    { key: 'start', label: 'Sign in — your free trial starts' },
];

/** The waiting-list card: where the application is and what happens next. */
export function WaitlistCard({ app, contact, fresh = false }: { app: ApplicationStatus; contact: Contact; fresh?: boolean }) {
    const done = app.status === 'approved' ? 3 : app.status === 'rejected' ? 1 : 1;
    const submitted = app.submitted_at ? new Date(app.submitted_at).toLocaleDateString('en-PK', { day: 'numeric', month: 'short', year: 'numeric' }) : null;
    return (
        <div className="space-y-6 text-center">
            <div className="mx-auto inline-flex items-center gap-2 rounded-full border border-primary/25 bg-primary/10 px-4 py-1.5 text-small font-medium text-primary">
                {app.status === 'approved' ? <CheckCircle2 className="size-4" /> : app.status === 'rejected' ? <XCircle className="size-4" /> : <Sparkles className="size-4" />}
                {app.status === 'approved' ? 'Approved' : app.status === 'rejected' ? 'Not approved' : fresh ? 'You’re on the list' : 'On the waiting list'}
            </div>
            <div>
                <h1 className="text-h2 font-heading text-balance">{app.institution}</h1>
                <p className="mt-2 text-muted-foreground text-pretty">
                    {app.status === 'approved' && 'Your school is ready. Check your email for the link to set your password, then sign in.'}
                    {app.status === 'rejected' && 'We could not approve this application. Please contact us and we will help.'}
                    {app.status === 'pending' && (
                        <>Thank you, {app.contact_person.split(' ')[0]}. <b className="text-foreground">We will contact you</b> on <span className="whitespace-nowrap">{app.phone}</span> or by email to confirm a few details and switch your school on.</>
                    )}
                </p>
            </div>

            {app.status === 'pending' && (
                <div className="grid grid-cols-2 gap-3 text-left">
                    <div className="rounded-2xl border bg-background/60 p-3">
                        <p className="text-xs text-muted-foreground">Application number</p>
                        <p className="font-mono text-base font-semibold whitespace-nowrap sm:text-lg">{app.reference}</p>
                    </div>
                    <div className="rounded-2xl border bg-background/60 p-3">
                        <p className="text-xs text-muted-foreground">Place in the queue</p>
                        <p className="text-base font-semibold sm:text-lg">{app.ahead === 0 ? 'Next in line' : `${app.ahead} ahead of you`}</p>
                    </div>
                </div>
            )}

            {app.status !== 'rejected' && (
                <ol className="space-y-2.5 text-left">
                    {steps.map((s, i) => {
                        const state = i < done || (app.status === 'approved' && i <= 2) ? 'done' : i === done ? 'now' : 'next';
                        return (
                            <li key={s.key} className="flex items-center gap-3 text-small">
                                <span className={cn('flex size-7 shrink-0 items-center justify-center rounded-full border', state === 'done' && 'border-success bg-success text-white', state === 'now' && 'border-primary text-primary', state === 'next' && 'text-muted-foreground')}>
                                    {state === 'done' ? <CheckCircle2 className="size-4" /> : state === 'now' ? <Clock className="size-4 animate-pulse" /> : <span className="text-xs">{i + 1}</span>}
                                </span>
                                <span className={cn(state === 'next' && 'text-muted-foreground', state === 'now' && 'font-medium')}>{s.label}{i === 0 && submitted ? ` · ${submitted}` : ''}</span>
                            </li>
                        );
                    })}
                </ol>
            )}

            <ContactLinks contact={contact} />
            <p className="flex items-center justify-center gap-1.5 text-xs text-muted-foreground"><ShieldCheck className="size-3.5" /> Keep your application number. You can check this page any time from Sign in.</p>
        </div>
    );
}

export function ContactLinks({ contact }: { contact: Contact }) {
    const items = [
        contact.phone && { href: `tel:${contact.phone.replace(/[^\d+]/g, '')}`, icon: Phone, label: contact.phone },
        contact.whatsapp && { href: contact.whatsapp, icon: MessageCircle, label: 'WhatsApp' },
        contact.email && { href: `mailto:${contact.email}`, icon: Mail, label: contact.email },
    ].filter(Boolean) as { href: string; icon: typeof Phone; label: string }[];
    if (!items.length) return null;
    return (
        <div className="flex flex-wrap justify-center gap-2">
            {items.map((i) => (
                <a key={i.href} href={i.href} target={i.href.startsWith('http') ? '_blank' : undefined} rel="noopener" className="inline-flex items-center gap-1.5 rounded-full border bg-background/70 px-3 py-1.5 text-small hover:border-primary hover:text-primary">
                    <i.icon className="size-4" /> {i.label}
                </a>
            ))}
        </div>
    );
}

