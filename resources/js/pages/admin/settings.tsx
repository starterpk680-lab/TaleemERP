import { Head, router, useForm } from '@inertiajs/react';
import { Building, Mail, Send, ShieldCheck, Smartphone } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useBreadcrumbs } from '@/lib/page-meta';

type Payments = Record<'jazzcash_number' | 'jazzcash_title' | 'easypaisa_number' | 'easypaisa_title' | 'bank_name' | 'bank_title' | 'bank_account' | 'bank_iban' | 'instructions', string>;

export default function PlatformSettings({ payments, security, mail }: { payments: Payments; security: { require_email_verification: boolean; alert_email: string }; mail: { mailer: string; from: string | null } }) {
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Settings' }]);
    const form = useForm({ ...payments, require_email_verification: security.require_email_verification, alert_email: security.alert_email });
    const [testing, setTesting] = useState(false);
    const mailReady = !['log', 'array'].includes(mail.mailer);

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put('/admin/settings', { preserveScroll: true });
    };
    const field = (k: keyof Payments, label: string, placeholder?: string) => (
        <FormField label={label} htmlFor={k} error={form.errors[k]}>
            <Input id={k} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} placeholder={placeholder} />
        </FormField>
    );

    return (
        <>
            <Head title="Platform settings" />
            <form onSubmit={save} className="space-y-6" noValidate>
                <PageHeader title="Platform settings" description="Payment accounts shown to institutions on their Subscription page, and sign-in security." actions={<Button type="submit" loading={form.processing}>Save settings</Button>} />

                <SectionCard id="wallets" title={<span className="flex items-center gap-2"><Smartphone className="size-4 text-primary" /> Mobile wallets</span>} description="Leave a method empty to hide it from institutions.">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {field('jazzcash_number', 'JazzCash number', '03XX XXXXXXX')}
                        {field('jazzcash_title', 'JazzCash account title')}
                        {field('easypaisa_number', 'Easypaisa number', '03XX XXXXXXX')}
                        {field('easypaisa_title', 'Easypaisa account title')}
                    </div>
                </SectionCard>

                <SectionCard id="bank" title={<span className="flex items-center gap-2"><Building className="size-4 text-primary" /> Bank transfer</span>}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {field('bank_name', 'Bank name', 'e.g. Meezan Bank')}
                        {field('bank_title', 'Account title')}
                        {field('bank_account', 'Account number')}
                        {field('bank_iban', 'IBAN', 'PK00XXXX0000000000000000')}
                    </div>
                    <FormField label="Payment instructions" htmlFor="instructions" error={form.errors.instructions} className="mt-4" hint="Shown above the payment form, e.g. which amount to send and to include the institution name in the reference.">
                        <Textarea id="instructions" value={form.data.instructions} onChange={(e) => form.setData('instructions', e.target.value)} />
                    </FormField>
                </SectionCard>

                <SectionCard id="security" title={<span className="flex items-center gap-2"><ShieldCheck className="size-4 text-primary" /> Security</span>}>
                    <label className="flex items-center justify-between gap-4">
                        <span>
                            <span className="font-medium">Require email verification</span>
                            <span className="block text-small text-muted-foreground">School owners must confirm their email before using the app (accounts a school creates never need it). Turn on only after email delivery works.</span>
                        </span>
                        <Switch checked={form.data.require_email_verification} onCheckedChange={(c) => form.setData('require_email_verification', c)} />
                    </label>
                    <FormField label="Security alert email" htmlFor="alert_email" error={form.errors.alert_email} className="mt-5" hint="Where wrong-password and locked-account alerts go. Use your personal Gmail. Empty: every super admin’s own email.">
                        <Input id="alert_email" type="email" value={form.data.alert_email} onChange={(e) => form.setData('alert_email', e.target.value)} placeholder="you@gmail.com" />
                    </FormField>
                    <p className="mt-2 text-small text-muted-foreground">Rules: after 3 wrong passwords the person and you get an email; after 5 the account is locked until the password is reset. See <a href="/admin/security" className="font-medium text-primary underline-offset-2 hover:underline">Security</a>.</p>
                </SectionCard>

                <SectionCard id="email" title={<span className="flex items-center gap-2"><Mail className="size-4 text-primary" /> Email delivery</span>}>
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-small">
                            Mailer: <code className="font-mono">{mail.mailer}</code>
                            {mail.from && <> · From: <code className="font-mono">{mail.from}</code></>}
                            {!mailReady && (
                                <span className="mt-1 block text-warning">
                                    Email is not configured — messages are only written to the log. Set MAIL_MAILER=smtp and the MAIL_* values in the server's .env (Hostinger email works).
                                </span>
                            )}
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            loading={testing}
                            onClick={() => router.post('/admin/settings/test-mail', {}, { preserveScroll: true, onStart: () => setTesting(true), onFinish: () => setTesting(false) })}
                        >
                            <Send /> Send test email to me
                        </Button>
                    </div>
                </SectionCard>
            </form>
        </>
    );
}
