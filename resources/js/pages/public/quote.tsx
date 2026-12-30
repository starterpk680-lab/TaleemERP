import { Head, useForm } from '@inertiajs/react';
import { ArrowRight, Check, CheckCircle2, MessageSquareQuote } from 'lucide-react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

type Plan = { id: number; name: string; slug: string; description: string | null; features: string[] | null; max_students: number | null; max_branches: number | null };

export default function Quote({ plans, types, selectedPlan }: { plans: Plan[]; types: Record<string, string>; selectedPlan: string | null }) {
    const form = useForm({
        plan_id: String(plans.find((p) => p.slug === selectedPlan)?.id ?? ''),
        institution_name: '',
        institution_type: 'school',
        contact_person: '',
        phone: '',
        email: '',
        city: '',
        students_estimate: '',
        branches: '1',
        message: '',
        website: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/request-quote', { preserveScroll: true });
    };

    return (
        <>
            <Head title="Request a quote" />
            <div className="mb-8 max-w-2xl">
                <p className="text-small font-semibold tracking-wide text-primary uppercase">Pricing</p>
                <h1 className="mt-2 text-h2 font-heading">Request a quote</h1>
                <p className="mt-3 text-muted-foreground">Pricing depends on your number of students and campuses. Choose a plan and we'll contact you with a quote for your institution.</p>
            </div>

            <form onSubmit={submit} className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[1fr_1.1fr]" noValidate>
                <input type="text" name="website" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} className="hidden" tabIndex={-1} autoComplete="off" aria-hidden />
                <div className="grid content-start gap-3">
                    {plans.map((p) => {
                        const active = form.data.plan_id === String(p.id);
                        return (
                            <button
                                key={p.id}
                                type="button"
                                aria-pressed={active}
                                onClick={() => form.setData('plan_id', active ? '' : String(p.id))}
                                className={cn('surface-card p-5 text-left transition-all', active ? 'border-primary ring-2 ring-primary/20' : 'hover:border-primary/40')}
                            >
                                <div className="flex items-center justify-between">
                                    <span className="font-heading text-lg font-semibold">{p.name}</span>
                                    <span className={cn('flex size-6 items-center justify-center rounded-full border', active ? 'border-primary bg-primary text-primary-foreground' : '')}>{active && <Check className="size-4" />}</span>
                                </div>
                                {p.description && <p className="mt-1 text-small text-muted-foreground">{p.description}</p>}
                                {p.features && p.features.length > 0 && (
                                    <ul className="mt-3 grid gap-1.5 text-small sm:grid-cols-2">
                                        {p.features.map((f) => (
                                            <li key={f} className="flex items-center gap-2">
                                                <CheckCircle2 className="size-3.5 shrink-0 text-primary" /> {f}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <p className="mt-3 text-small font-semibold text-primary">Contact for quote</p>
                            </button>
                        );
                    })}
                    {plans.length === 0 && <p className="text-muted-foreground">Tell us about your institution and we'll suggest the right plan.</p>}
                </div>

                <div className="surface-card grid content-start gap-5 p-5 sm:p-6">
                    <div className="flex items-center gap-3">
                        <span className="flex size-9 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <MessageSquareQuote className="size-[18px]" />
                        </span>
                        <h2 className="font-heading text-lg font-semibold">Your details</h2>
                    </div>
                    <div className="grid gap-5 sm:grid-cols-[1.4fr_1fr]">
                        <FormField label="Institution name" htmlFor="q_name" error={form.errors.institution_name} required>
                            <Input id="q_name" value={form.data.institution_name} onChange={(e) => form.setData('institution_name', e.target.value)} aria-invalid={!!form.errors.institution_name} />
                        </FormField>
                        <FormField label="Type" htmlFor="q_type">
                            <NativeSelect id="q_type" value={form.data.institution_type} onChange={(e) => form.setData('institution_type', e.target.value)}>
                                {Object.entries(types).map(([v, l]) => (
                                    <option key={v} value={v}>
                                        {l}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                    </div>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <FormField label="Your name" htmlFor="q_person" error={form.errors.contact_person} required>
                            <Input id="q_person" value={form.data.contact_person} onChange={(e) => form.setData('contact_person', e.target.value)} aria-invalid={!!form.errors.contact_person} />
                        </FormField>
                        <FormField label="Mobile number" htmlFor="q_phone" error={form.errors.phone} required>
                            <Input id="q_phone" type="tel" inputMode="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} placeholder="03xx-xxxxxxx" aria-invalid={!!form.errors.phone} />
                        </FormField>
                        <FormField label="Email" htmlFor="q_email" error={form.errors.email}>
                            <Input id="q_email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        </FormField>
                        <FormField label="City" htmlFor="q_city" error={form.errors.city}>
                            <Input id="q_city" value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} />
                        </FormField>
                        <FormField label="Approx. students" htmlFor="q_students" error={form.errors.students_estimate}>
                            <Input id="q_students" type="number" inputMode="numeric" min={1} value={form.data.students_estimate} onChange={(e) => form.setData('students_estimate', e.target.value)} />
                        </FormField>
                        <FormField label="Campuses" htmlFor="q_branches" error={form.errors.branches}>
                            <Input id="q_branches" type="number" inputMode="numeric" min={1} value={form.data.branches} onChange={(e) => form.setData('branches', e.target.value)} />
                        </FormField>
                    </div>
                    <FormField label="Message" htmlFor="q_message" error={form.errors.message}>
                        <Textarea id="q_message" value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} placeholder="Anything that helps us prepare your quote" />
                    </FormField>
                    <Button type="submit" size="lg" loading={form.processing}>
                        Request quote <ArrowRight className="size-4" />
                    </Button>
                </div>
            </form>
        </>
    );
}
