import { Head, router } from '@inertiajs/react';
import { CheckCircle2, Eye, Lock, Mail, Send, ShieldCheck, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Switch } from '@/components/ui/switch';
import { useBreadcrumbs } from '@/lib/page-meta';
import { adminUrl } from '@/lib/urls';

type Template = { key: string; name: string; about: string; audience: 'school' | 'team'; required: boolean; enabled: boolean; subject: string };
type Check = { name: string; ok: boolean; found: string | null; fix: string };
type Props = {
    templates: Template[];
    sender: { mailer: string; from: string | null; from_name: string | null; reply_to: string | null; logo: boolean };
    deliverability: { domain: string | null; checks: Check[] };
};

export default function Emails({ templates, sender, deliverability }: Props) {
    useBreadcrumbs([{ title: 'System' }, { title: 'Emails' }]);
    const [preview, setPreview] = useState<Template | null>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const mailReady = !['log', 'array'].includes(sender.mailer);

    const toggle = (t: Template, on: boolean) =>
        router.put(adminUrl(`emails/${t.key}`), { enabled: on }, { preserveScroll: true, onStart: () => setBusy(t.key), onFinish: () => setBusy(null) });
    const test = (t: Template) =>
        router.post(adminUrl(`emails/${t.key}/test`), {}, { preserveScroll: true, onStart: () => setBusy(`test-${t.key}`), onFinish: () => setBusy(null) });

    const group = (audience: Template['audience'], title: string, description: string) => (
        <SectionCard title={title} description={description}>
            <ul className="divide-y">
                {templates.filter((t) => t.audience === audience).map((t) => (
                    <li key={t.key} className="flex flex-col gap-3 py-3 sm:flex-row sm:items-center">
                        <div className="min-w-0 flex-1">
                            <p className="flex flex-wrap items-center gap-2 font-medium">
                                {t.name}
                                {t.required && <Badge variant="secondary" className="gap-1"><Lock className="size-3" /> Always on</Badge>}
                                {!t.enabled && <Badge variant="outline">Off</Badge>}
                            </p>
                            <p className="text-small text-muted-foreground">{t.about}</p>
                            <p className="mt-0.5 truncate text-xs text-muted-foreground">Subject: “{t.subject}”</p>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            <Button size="sm" variant="outline" onClick={() => setPreview(t)}><Eye /> Preview</Button>
                            <Button size="sm" variant="ghost" disabled={!mailReady} loading={busy === `test-${t.key}`} onClick={() => test(t)}><Send /> Test</Button>
                            <Switch aria-label={`${t.name}: ${t.enabled ? 'on' : 'off'}`} checked={t.enabled} disabled={t.required || busy === t.key} onCheckedChange={(on) => toggle(t, on)} />
                        </div>
                    </li>
                ))}
            </ul>
        </SectionCard>
    );

    return (
        <>
            <Head title="Emails" />
            <div className="space-y-6">
                <PageHeader title="Emails" description="Every email the platform sends, in one design with your logo and colours. Switch each one on or off, preview it, or send a test to yourself." />

                <SectionCard title={<span className="flex items-center gap-2"><Mail className="size-4 text-primary" /> Sender</span>}>
                    <dl className="grid gap-3 text-small sm:grid-cols-3">
                        <div><dt className="text-muted-foreground">Sent from</dt><dd className="font-medium">{sender.from_name} &lt;{sender.from ?? 'not set'}&gt;</dd></div>
                        <div><dt className="text-muted-foreground">Replies to schools go to</dt><dd className="font-medium">{sender.reply_to ?? 'the sender address (set CONTACT_EMAIL to use your support address)'}</dd></div>
                        <div><dt className="text-muted-foreground">Logo in emails</dt><dd className="font-medium">{sender.logo ? 'Your uploaded logo' : 'App icon and name (upload a PNG logo in Appearance → Branding to use it)'}</dd></div>
                    </dl>
                    {!mailReady && <p className="mt-3 flex items-center gap-2 text-small text-warning"><TriangleAlert className="size-4" /> Email is not configured (mailer “{sender.mailer}”): nothing is sent. Set the MAIL_* values in the server’s .env.</p>}
                </SectionCard>

                {deliverability.domain && (
                    <SectionCard title={<span className="flex items-center gap-2"><ShieldCheck className="size-4 text-primary" /> Inbox, not spam</span>}
                        description={`Mail providers trust email from ${deliverability.domain} only when these DNS records are set. Fix any ✗ in hPanel → Domains → ${deliverability.domain} → DNS.`}>
                        <ul className="space-y-3">
                            {deliverability.checks.map((c) => (
                                <li key={c.name} className="flex gap-3">
                                    {c.ok ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-success" /> : <TriangleAlert className="mt-0.5 size-4 shrink-0 text-warning" />}
                                    <div className="min-w-0 text-small">
                                        <p className="font-medium">{c.name}</p>
                                        {c.found && <p className="break-all font-mono text-xs text-muted-foreground">{c.found}</p>}
                                        {!c.ok && <p className="text-muted-foreground">{c.fix}</p>}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}

                {group('school', 'Emails to schools', 'Sent to school owners and users. Replies go to your support address.')}
                {group('team', 'Emails to you', 'Alerts for super admins.')}
            </div>

            <Dialog open={preview !== null} onOpenChange={(o) => !o && setPreview(null)}>
                <DialogContent className="max-w-3xl gap-3 p-4 sm:p-6">
                    <DialogHeader>
                        <DialogTitle>{preview?.name}</DialogTitle>
                        <DialogDescription>Subject: “{preview?.subject}”. Sample values; real emails use the school’s own details.</DialogDescription>
                    </DialogHeader>
                    {preview && <iframe title={`Preview: ${preview.name}`} src={adminUrl(`emails/${preview.key}/preview`)} className="h-[70vh] w-full rounded-lg border bg-white" />}
                    {preview && (
                        <div className="flex justify-end">
                            <Button variant="outline" disabled={!mailReady} loading={busy === `test-${preview.key}`} onClick={() => test(preview)}><Send /> Send test to me</Button>
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
