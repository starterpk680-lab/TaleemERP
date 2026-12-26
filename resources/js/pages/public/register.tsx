import { Head, useForm } from '@inertiajs/react';
import { AnimatePresence, m } from 'motion/react';
import { ArrowRight, BadgeCheck, Building2, CheckCircle2, Loader2, Phone, Rocket, Settings2, UserRound, XCircle } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

type Plan = { id: number; name: string; slug: string; description: string | null };
type Props = { plans: Plan[]; types: Record<string, string>; selectedPlan: string | null };

const slugify = (v: string) =>
    v
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[^a-z0-9\s-]/g, '')
        .trim()
        .replace(/[\s_]+/g, '-')
        .replace(/-+/g, '-')
        .slice(0, 60)
        .replace(/^-|-$/g, '');

function Section({ icon: Icon, title, children }: { icon: typeof Building2; title: string; children: ReactNode }) {
    return (
        <fieldset className="surface-card p-5 sm:p-6">
            <legend className="sr-only">{title}</legend>
            <div className="mb-5 flex items-center gap-3">
                <span className="flex size-9 items-center justify-center rounded-xl bg-primary/10 text-primary">
                    <Icon className="size-[18px]" />
                </span>
                <h2 className="font-heading text-lg font-semibold">{title}</h2>
            </div>
            <div className="grid grid-cols-[minmax(0,1fr)] gap-5">{children}</div>
        </fieldset>
    );
}

export default function Register({ plans, types, selectedPlan }: Props) {
    const preselected = plans.find((p) => p.slug === selectedPlan)?.id ?? '';
    const form = useForm({
        institution_name: '',
        institution_type: 'school',
        desired_slug: '',
        contact_person: '',
        designation: '',
        phone: '',
        whatsapp_phone: '',
        email: '',
        city: '',
        address: '',
        student_count_estimate: '',
        staff_count_estimate: '',
        branch_count: '1',
        requested_plan_id: String(preselected),
        message: '',
        agree: false,
        website: '',
    });
    const [slugTouched, setSlugTouched] = useState(false);
    const [slugState, setSlugState] = useState<'idle' | 'checking' | 'ok' | 'taken' | 'invalid'>('idle');
    const [sameWhatsapp, setSameWhatsapp] = useState(true);
    const reqId = useRef(0);

    // Suggest the address from the institution name until the user edits it.
    useEffect(() => {
        if (!slugTouched) form.setData('desired_slug', slugify(form.data.institution_name));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [form.data.institution_name]);

    useEffect(() => {
        const slug = form.data.desired_slug;
        if (slug.length < 3) {
            setSlugState(slug ? 'invalid' : 'idle');
            return;
        }
        setSlugState('checking');
        const id = ++reqId.current;
        const t = setTimeout(async () => {
            try {
                const res = await fetch(`/register/slug-check?slug=${encodeURIComponent(slug)}`, { headers: { Accept: 'application/json' } });
                const json = (await res.json()) as { valid: boolean; available: boolean };
                if (id === reqId.current) setSlugState(!json.valid ? 'invalid' : json.available ? 'ok' : 'taken');
            } catch {
                if (id === reqId.current) setSlugState('idle');
            }
        }, 400);
        return () => clearTimeout(t);
    }, [form.data.desired_slug]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, whatsapp_phone: sameWhatsapp ? '' : d.whatsapp_phone }));
        form.post('/register', {
            preserveScroll: true,
            onError: () => document.querySelector('[aria-invalid="true"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }),
        });
    };

    const slugHint = {
        idle: 'Lowercase letters, numbers and hyphens.',
        checking: (
            <span className="inline-flex items-center gap-1.5">
                <Loader2 className="size-3.5 animate-spin" /> Checking availability…
            </span>
        ),
        ok: (
            <span className="inline-flex items-center gap-1.5 text-success">
                <CheckCircle2 className="size-3.5" /> This address is available
            </span>
        ),
        taken: (
            <span className="inline-flex items-center gap-1.5 text-destructive">
                <XCircle className="size-3.5" /> Already taken — try adding your city
            </span>
        ),
        invalid: 'Use 3–60 lowercase letters, numbers and single hyphens.',
    }[slugState];

    return (
        <>
            <Head title="Register your institution" />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-10 lg:grid-cols-[1fr_20rem] lg:gap-12">
                <div className="min-w-0">
                    <div className="mb-8 max-w-2xl">
                        <p className="text-small font-semibold tracking-wide text-primary uppercase">Get started</p>
                        <h1 className="mt-2 text-h2 font-heading">Register your institution</h1>
                        <p className="mt-3 text-muted-foreground">Tell us about your school or academy. We review every application personally and your free trial starts as soon as it's approved.</p>
                    </div>

                    <form onSubmit={submit} className="grid grid-cols-[minmax(0,1fr)] gap-5" noValidate>
                        <input type="text" name="website" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} className="hidden" tabIndex={-1} autoComplete="off" aria-hidden />

                        <Section icon={Building2} title="Institution">
                            <div className="grid grid-cols-[minmax(0,1fr)] gap-5 sm:grid-cols-[1.4fr_1fr]">
                                <FormField label="Institution name" htmlFor="institution_name" error={form.errors.institution_name} required>
                                    <Input id="institution_name" value={form.data.institution_name} onChange={(e) => form.setData('institution_name', e.target.value)} placeholder="e.g. Al-Noor Public School" aria-invalid={!!form.errors.institution_name} />
                                </FormField>
                                <FormField label="Type" htmlFor="institution_type" error={form.errors.institution_type} required>
                                    <NativeSelect id="institution_type" value={form.data.institution_type} onChange={(e) => form.setData('institution_type', e.target.value)}>
                                        {Object.entries(types).map(([v, l]) => (
                                            <option key={v} value={v}>
                                                {l}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                            </div>
                            <FormField label="Your TaleemERP address" htmlFor="desired_slug" error={form.errors.desired_slug} hint={slugHint} required>
                                <div className={cn('flex min-w-0 items-center rounded-lg border bg-card shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/25', form.errors.desired_slug && 'border-destructive')}>
                                    <span className="max-w-[55%] shrink-0 truncate border-r py-2 pr-2 pl-3 text-small text-muted-foreground sm:max-w-none" title={`${typeof window !== 'undefined' ? window.location.host : ''}/app/`}>{typeof window !== 'undefined' ? window.location.host : ''}/app/</span>
                                    <input
                                        id="desired_slug"
                                        value={form.data.desired_slug}
                                        onChange={(e) => {
                                            setSlugTouched(true);
                                            form.setData('desired_slug', slugify(e.target.value));
                                        }}
                                        className="h-10 min-w-0 flex-1 bg-transparent px-2 outline-none"
                                        autoCapitalize="none"
                                        aria-invalid={!!form.errors.desired_slug || slugState === 'taken'}
                                    />
                                </div>
                            </FormField>
                            <div className="grid grid-cols-[minmax(0,1fr)] gap-5 sm:grid-cols-2">
                                <FormField label="City" htmlFor="city" error={form.errors.city} required>
                                    <Input id="city" value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} placeholder="e.g. Lahore" aria-invalid={!!form.errors.city} />
                                </FormField>
                                <FormField label="Address" htmlFor="address" error={form.errors.address}>
                                    <Input id="address" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} placeholder="Street, area" />
                                </FormField>
                            </div>
                        </Section>

                        <Section icon={UserRound} title="Contact person">
                            <div className="grid grid-cols-[minmax(0,1fr)] gap-5 sm:grid-cols-2">
                                <FormField label="Full name" htmlFor="contact_person" error={form.errors.contact_person} required>
                                    <Input id="contact_person" value={form.data.contact_person} onChange={(e) => form.setData('contact_person', e.target.value)} aria-invalid={!!form.errors.contact_person} />
                                </FormField>
                                <FormField label="Designation" htmlFor="designation" error={form.errors.designation}>
                                    <Input id="designation" value={form.data.designation} onChange={(e) => form.setData('designation', e.target.value)} placeholder="Owner, Principal…" />
                                </FormField>
                                <FormField label="Mobile number" htmlFor="phone" error={form.errors.phone} hint="We'll call you on this number. 0300-1234567 or +92 300 1234567." required>
                                    <div className="relative">
                                        <Phone className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <Input id="phone" type="tel" inputMode="tel" autoComplete="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} className="pl-9" placeholder="03xx-xxxxxxx" aria-invalid={!!form.errors.phone} />
                                    </div>
                                </FormField>
                                <FormField label="Email" htmlFor="email" error={form.errors.email} hint="Your login details will be sent here." required>
                                    <Input id="email" type="email" autoComplete="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} aria-invalid={!!form.errors.email} />
                                </FormField>
                            </div>
                            <div className="flex items-center gap-2.5">
                                <Checkbox id="same_wa" checked={sameWhatsapp} onCheckedChange={(v) => setSameWhatsapp(v === true)} />
                                <Label htmlFor="same_wa" className="font-normal text-muted-foreground">
                                    My WhatsApp number is the same
                                </Label>
                            </div>
                            <AnimatePresence initial={false}>
                                {!sameWhatsapp && (
                                    <m.div initial={{ opacity: 0, height: 0 }} animate={{ opacity: 1, height: 'auto' }} exit={{ opacity: 0, height: 0 }} className="overflow-hidden">
                                        <FormField label="WhatsApp number" htmlFor="whatsapp_phone" error={form.errors.whatsapp_phone}>
                                            <Input id="whatsapp_phone" type="tel" inputMode="tel" value={form.data.whatsapp_phone} onChange={(e) => form.setData('whatsapp_phone', e.target.value)} placeholder="03xx-xxxxxxx" />
                                        </FormField>
                                    </m.div>
                                )}
                            </AnimatePresence>
                        </Section>

                        <Section icon={Settings2} title="Size & plan">
                            <div className="grid grid-cols-[minmax(0,1fr)] gap-5 sm:grid-cols-3">
                                <FormField label="Approx. students" htmlFor="students" error={form.errors.student_count_estimate}>
                                    <Input id="students" type="number" inputMode="numeric" min={1} value={form.data.student_count_estimate} onChange={(e) => form.setData('student_count_estimate', e.target.value)} />
                                </FormField>
                                <FormField label="Approx. staff" htmlFor="staff" error={form.errors.staff_count_estimate}>
                                    <Input id="staff" type="number" inputMode="numeric" min={1} value={form.data.staff_count_estimate} onChange={(e) => form.setData('staff_count_estimate', e.target.value)} />
                                </FormField>
                                <FormField label="Campuses / branches" htmlFor="branches" error={form.errors.branch_count}>
                                    <Input id="branches" type="number" inputMode="numeric" min={1} value={form.data.branch_count} onChange={(e) => form.setData('branch_count', e.target.value)} />
                                </FormField>
                            </div>
                            {plans.length > 0 && (
                                <div className="grid grid-cols-[minmax(0,1fr)] gap-2">
                                    <Label className="text-small font-medium">Plan you're interested in (optional)</Label>
                                    <div className="grid grid-cols-[minmax(0,1fr)] gap-3 sm:grid-cols-3">
                                        {plans.map((p) => {
                                            const active = form.data.requested_plan_id === String(p.id);
                                            return (
                                                <button
                                                    key={p.id}
                                                    type="button"
                                                    onClick={() => form.setData('requested_plan_id', active ? '' : String(p.id))}
                                                    aria-pressed={active}
                                                    className={cn('rounded-xl border p-4 text-left transition-all', active ? 'border-primary bg-primary/5 ring-2 ring-primary/20' : 'hover:border-primary/40')}
                                                >
                                                    <span className="flex items-center justify-between font-semibold">
                                                        {p.name} {active && <CheckCircle2 className="size-4 text-primary" />}
                                                    </span>
                                                    {p.description && <span className="mt-1 block text-small text-muted-foreground">{p.description}</span>}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}
                            <FormField label="Anything we should know?" htmlFor="message" error={form.errors.message}>
                                <Textarea id="message" value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} placeholder="Current system, number of campuses, best time to call…" />
                            </FormField>
                        </Section>

                        <div className="surface-card flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                            <div>
                                <div className="flex items-start gap-2.5">
                                    <Checkbox id="agree" checked={form.data.agree} onCheckedChange={(v) => form.setData('agree', v === true)} aria-invalid={!!form.errors.agree} className="mt-0.5" />
                                    <Label htmlFor="agree" className="leading-snug font-normal">
                                        The information is correct and TaleemERP may contact me about this application.
                                    </Label>
                                </div>
                                {form.errors.agree && <p className="mt-1.5 text-small text-destructive">{form.errors.agree}</p>}
                            </div>
                            <Button type="submit" size="lg" loading={form.processing} className="shrink-0">
                                Submit application <ArrowRight className="size-4" />
                            </Button>
                        </div>
                    </form>
                </div>

                <aside className="lg:sticky lg:top-8 lg:self-start">
                    <div className="surface-card p-6">
                        <h2 className="font-heading font-semibold">What happens next</h2>
                        <ol className="mt-5 space-y-5">
                            {[
                                [BadgeCheck, 'We review your application', 'Usually within one working day. We may call you to understand your needs.'],
                                [Rocket, 'Your free trial starts', 'On approval you get a link to set your password. The trial starts that day.'],
                                [Settings2, 'Set up and go', 'Add classes, staff and students, then manage everything from your dashboard.'],
                            ].map(([Icon, title, text], i) => {
                                const I = Icon as typeof BadgeCheck;
                                return (
                                    <li key={i} className="flex gap-3">
                                        <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                            <I className="size-4" />
                                        </span>
                                        <span>
                                            <span className="block text-small font-semibold">{title as string}</span>
                                            <span className="text-small text-muted-foreground">{text as string}</span>
                                        </span>
                                    </li>
                                );
                            })}
                        </ol>
                    </div>
                    <p className="mt-4 px-1 text-small text-muted-foreground">
                        Prefer to talk first?{' '}
                        <a href="/request-quote" className="font-medium text-primary hover:underline">
                            Request a quote
                        </a>
                        .
                    </p>
                </aside>
            </div>
        </>
    );
}
