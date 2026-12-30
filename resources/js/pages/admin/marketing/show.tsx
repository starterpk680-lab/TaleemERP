import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Ban, Check, CheckCheck, Clock, Eye, MousePointerClick, CornerDownLeft, Mail, MailWarning, MessageCircle, MessageSquareText, Pencil, Send, Smartphone, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { cn } from '@/lib/utils';
import { ProspectDialog, smsLength, STAGE, type Prospect } from './index';
import { waLink, WhatsAppCheck, WhatsAppMark } from './whatsapp';

type Message = { id: number; direction: 'out' | 'in'; kind: string; channel: 'email' | 'sms' | 'sms_app' | 'whatsapp'; subject: string | null; body: string; new_text: string | null; status: string; error: string | null; at: string | null;
    opened_at: string | null; last_opened_at: string | null; open_count: number; clicked_at: string | null; click_count: number; bounced: boolean; delivered: boolean; tracked: boolean;
};
type Props = {
    prospect: Prospect & { can_email: boolean; can_sms: boolean; may_contact: boolean; sms_to: string | null; whatsapp: boolean | null; unsubscribe_url: string };
    messages: Message[];
    statuses: Record<string, string>;
    smsReady: boolean;
    smsTexts: { id: number; name: string; en: string; ur: string | null }[];
};

const KIND: Record<string, string> = { intro: 'Introduction', follow_up: 'Follow-up', manual: 'You wrote', reply: 'Their reply', bounce: 'Not delivered' };

export default function MarketingConversation({ prospect, messages, statuses, smsReady, smsTexts }: Props) {
    const [checking, setChecking] = useState(false);
    const [by, setBy] = useState<'email' | 'sms'>(prospect.can_email ? 'email' : 'sms');
    const canPhone = Boolean(prospect.sms_to) && prospect.may_contact;
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Marketing', href: '/admin/marketing' }, { title: prospect.school_name }]);
    const confirm = useConfirm();
    const [editing, setEditing] = useState(false);
    const form = useForm({ body: '' });
    const send = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/admin/marketing/prospects/${prospect.id}/reply`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const remove = async () => {
        if (await confirm({ title: `Remove ${prospect.school_name}?`, description: 'The school and its messages are deleted from Marketing.', confirmText: 'Remove', tone: 'danger' })) {
            router.delete(`/admin/marketing/prospects/${prospect.id}`);
        }
    };

    return (
        <>
            <Head title={`${prospect.school_name} · Marketing`} />
            <div className="space-y-6">
                <PageHeader
                    title={prospect.school_name}
                    description={[prospect.contact_name, prospect.email, prospect.phone, prospect.city].filter(Boolean).join(' · ')}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild><Link href="/admin/marketing"><ArrowLeft /> Back</Link></Button>
                            <Button variant="outline" onClick={() => setEditing(true)}><Pencil /> Edit</Button>
                            <Button variant="ghost" size="icon" aria-label="Remove school" onClick={remove}><Trash2 /></Button>
                        </div>
                    }
                />
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <StatusBadge status={STAGE[prospect.status] ?? 'inactive'} label={statuses[prospect.status]} />
                    {prospect.follow_up_at && prospect.status === 'contacted' && <span className="text-muted-foreground">Follow-up planned {formatDate(prospect.follow_up_at)}</span>}
                    {canPhone && (
                        <button type="button" className="inline-flex items-center gap-1.5 hover:underline" aria-expanded={checking} onClick={() => setChecking((c) => !c)}>
                            <WhatsAppMark on={prospect.whatsapp} /> <span className="text-xs text-primary">{prospect.whatsapp === null ? 'Check' : 'Check again'}</span>
                        </button>
                    )}
                    {prospect.notes && <span className="text-muted-foreground">· {prospect.notes}</span>}
                </div>

                {checking && canPhone && prospect.sms_to && (
                    <div className="surface-card max-w-md p-4">
                        <WhatsAppCheck school={{ id: prospect.id, phone: prospect.phone ?? prospect.sms_to, sms_to: prospect.sms_to }} onAnswered={() => setChecking(false)} />
                    </div>
                )}

                <div className="mx-auto max-w-3xl space-y-4">
                    {messages.length === 0 && <p className="surface-card p-6 text-center text-sm text-muted-foreground">Nothing sent yet. Write below, or select this school on the list to send the intro.</p>}
                    {messages.map((m) => <Bubble key={m.id} m={m} />)}

                    {prospect.can_email && canPhone && (
                        <div className="flex gap-2" role="group" aria-label="Write by">
                            <Button type="button" size="sm" variant={by === 'email' ? 'default' : 'outline'} aria-pressed={by === 'email'} onClick={() => setBy('email')}><Mail /> Email</Button>
                            <Button type="button" size="sm" variant={by === 'sms' ? 'default' : 'outline'} aria-pressed={by === 'sms'} onClick={() => setBy('sms')}><MessageSquareText /> SMS or WhatsApp</Button>
                        </div>
                    )}
                    {canPhone && (by === 'sms' || !prospect.can_email) ? (
                        <TextForm prospect={prospect} ready={smsReady} texts={smsTexts} />
                    ) : prospect.can_email ? (
                        <form onSubmit={send} className="surface-card space-y-3 p-4">
                            <label htmlFor="reply" className="text-sm font-medium">Write to {prospect.contact_name || prospect.school_name}</label>
                            <Textarea id="reply" rows={6} className="[unicode-bidi:plaintext]" value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} placeholder="Your message… It goes out at once, in the same email thread." />
                            {form.errors.body && <p className="text-sm text-destructive">{form.errors.body}</p>}
                            <div className="flex justify-end"><Button type="submit" loading={form.processing} disabled={form.data.body.trim().length < 2}><Send /> Send</Button></div>
                        </form>
                    ) : (
                        <p className="flex items-start gap-2 rounded-lg border bg-muted/40 p-4 text-sm text-muted-foreground">
                            <Ban className="mt-0.5 size-4 shrink-0" /> {prospect.may_contact ? 'There is no address to write to. Add an email or a mobile number under Edit.' : `Nothing more goes to this school (${statuses[prospect.status]}). Change the stage under Edit if they ask you to write again.`}
                        </p>
                    )}
                </div>
            </div>
            <ProspectDialog open={editing} onClose={() => setEditing(false)} prospect={prospect} statuses={statuses} />
        </>
    );
}

/** SMS from our phone, or the same text opened in WhatsApp or the SMS app of this device. */
function TextForm({ prospect, ready, texts }: { prospect: Props['prospect']; ready: boolean; texts: Props['smsTexts'] }) {
    const form = useForm({ body: '' });
    const text = form.data.body.trim();
    const to = prospect.sms_to ?? '';
    const links = { whatsapp: waLink(to, text), sms_app: `sms:${to}?body=${encodeURIComponent(text)}` };
    const direct = ready && prospect.can_sms;
    const send = (e: FormEvent) => {
        e.preventDefault();
        if (direct) form.post(`/admin/marketing/prospects/${prospect.id}/sms`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const opened = (via: keyof typeof links) =>
        router.post(`/admin/marketing/prospects/${prospect.id}/opened`, { via, body: text }, { preserveScroll: true, onSuccess: () => form.reset() });
    const empty = text.length < 2;
    return (
        <form onSubmit={send} className="surface-card space-y-3 p-4">
            <label htmlFor="sms" className="text-sm font-medium">Write to {prospect.contact_name || prospect.school_name} on {prospect.phone}</label>
            {texts.length > 0 && (
                <div className="space-y-2">
                    {texts.map((t) => (
                        <div key={t.id} className="flex flex-wrap items-center gap-2">
                            <span className="text-xs text-muted-foreground">Use “{t.name}”:</span>
                            <Button type="button" size="sm" variant="outline" onClick={() => form.setData('body', t.en)}>English</Button>
                            {t.ur && <Button type="button" size="sm" variant="outline" onClick={() => form.setData('body', t.ur ?? '')}>Urdu</Button>}
                            {t.ur && <Button type="button" size="sm" variant="outline" onClick={() => form.setData('body', `${t.en}\n\n${t.ur}`)}>Both</Button>}
                        </div>
                    ))}
                </div>
            )}
            <Textarea id="sms" rows={6} maxLength={1000} className="[unicode-bidi:plaintext]" value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} placeholder="Your message…" />
            <p className="text-xs text-muted-foreground">{smsLength(text)}{text.length > 480 ? ' · too long for “Send SMS” (480 letters)' : ''}</p>
            {form.errors.body && <p className="text-sm text-destructive">{form.errors.body}</p>}
            <div className="flex flex-wrap gap-2">
                <Button type="submit" loading={form.processing} disabled={empty || !direct || text.length > 480}><Send /> Send SMS</Button>
                {([['whatsapp', 'Open in WhatsApp', MessageCircle], ['sms_app', 'Open in SMS app', Smartphone]] as const).map(([via, label, Icon]) =>
                    empty || (via === 'whatsapp' && prospect.whatsapp === false) ? <Button key={via} type="button" variant="outline" disabled><Icon /> {label}</Button>
                        : <Button key={via} variant="outline" asChild><a href={links[via]} target={via === 'whatsapp' ? '_blank' : undefined} rel="noreferrer" onClick={() => opened(via)}><Icon /> {label}</a></Button>)}
            </div>
            <p className="text-xs text-muted-foreground">
                {!ready ? <>“Send SMS” needs your phone: <Link href="/admin/marketing#settings" className="underline">Marketing → Settings → SMS</Link>. </> : !prospect.can_sms ? 'To use “Send SMS”, tick “They agreed to get SMS” under Edit. ' : ''}
                {prospect.whatsapp === false ? 'This number is not on WhatsApp. ' : ''}“Open in…” puts the text into the app on this device, and you press send there. Answers come to that phone, not here.
            </p>
        </form>
    );
}

function Bubble({ m }: { m: Message }) {
    const [full, setFull] = useState(false);
    const incoming = m.direction === 'in';
    const text = incoming && !full ? (m.new_text || m.body) : m.body;
    const shortened = incoming && m.new_text !== null && m.new_text.trim() !== m.body.trim();
    return (
        <div className={cn('flex', incoming ? 'justify-start' : 'justify-end')}>
            <article className={cn('w-full max-w-[85%] rounded-2xl border p-4 text-sm', incoming ? 'rounded-tl-sm bg-card' : 'rounded-tr-sm bg-primary/5', m.kind === 'bounce' && 'border-destructive/40 bg-destructive/5')}>
                <header className="mb-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                    {m.kind === 'bounce' ? <MailWarning className="size-3.5 text-destructive" /> : incoming ? <CornerDownLeft className="size-3.5" /> : m.channel === 'email' ? <Mail className="size-3.5" /> : <MessageSquareText className="size-3.5" />}
                    <span className="font-medium text-foreground">{KIND[m.kind] ?? m.kind}{m.channel === 'whatsapp' ? ' · WhatsApp' : m.channel !== 'email' ? ' · SMS' : ''}</span>
                    {m.at && <span>{formatDate(m.at, true)}</span>}
                    <OutStatus m={m} />
                </header>
                {m.subject && <p className="mb-2 font-medium [unicode-bidi:plaintext]">{m.subject}</p>}
                <p className="break-words whitespace-pre-line [unicode-bidi:plaintext]">{text}</p>
                {shortened && (
                    <button type="button" className="mt-2 text-xs text-primary hover:underline" onClick={() => setFull((f) => !f)}>{full ? 'Hide quoted text' : 'Show full email'}</button>
                )}
            </article>
        </div>
    );
}

function OutStatus({ m }: { m: Message }) {
    if (m.direction === 'in') return null;
    if (m.status === 'queued') {
        return (
            <span className="ml-auto inline-flex items-center gap-1">
                <Clock className="size-3" /> Waiting to send
                <button type="button" className="ml-1 text-destructive hover:underline" onClick={() => router.post(`/admin/marketing/messages/${m.id}/cancel`, {}, { preserveScroll: true })}>Cancel</button>
            </span>
        );
    }
    if (m.status === 'failed') return <span className="ml-auto text-destructive">Failed: {m.error}</span>;
    if (m.status === 'cancelled') return <span className="ml-auto">Cancelled</span>;
    if (m.status === 'manual') return <span className="ml-auto">Opened in {m.channel === 'whatsapp' ? 'WhatsApp' : 'the SMS app'}</span>;
    if (m.channel === 'sms') {
        return (
            <span className="ml-auto inline-flex items-center gap-1">
                {m.status === 'handed' ? <Clock className="size-3" /> : m.status === 'delivered' ? <CheckCheck className="size-3.5 text-success" /> : <Check className="size-3.5" />}
                {m.status === 'handed' ? 'Waiting for your phone' : m.status === 'delivered' ? 'Delivered' : 'Sent'}
            </span>
        );
    }
    if (m.bounced) return <span className="ml-auto inline-flex items-center gap-1 text-destructive"><MailWarning className="size-3" /> Not delivered</span>;
    return (
        <span className="ml-auto inline-flex flex-wrap items-center gap-x-2.5 gap-y-1">
            <span className="inline-flex items-center gap-1" title={m.delivered ? 'The mail server accepted it and no bounce came back.' : 'Accepted by our mail server. Marked delivered if no bounce comes back within 2 hours.'}>
                {m.delivered ? <CheckCheck className="size-3.5 text-success" /> : <Check className="size-3.5" />} {m.delivered ? 'Delivered' : 'Sent'}
            </span>
            {m.opened_at && (
                <span className="inline-flex items-center gap-1 text-primary" title={`First opened ${formatDate(m.opened_at, true)}${m.last_opened_at ? `, last ${formatDate(m.last_opened_at, true)}` : ''}. Approximate.`}>
                    <Eye className="size-3.5" /> Opened{m.open_count > 1 ? ` ${m.open_count}×` : ''}
                </span>
            )}
            {m.clicked_at && <span className="inline-flex items-center gap-1 text-primary" title={`Clicked ${formatDate(m.clicked_at, true)}`}><MousePointerClick className="size-3.5" /> Clicked</span>}
            {!m.opened_at && m.tracked && m.delivered && <span>Not opened yet</span>}
        </span>
    );
}
