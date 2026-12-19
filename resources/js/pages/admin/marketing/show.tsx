import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Ban, Check, CheckCheck, Clock, Eye, MousePointerClick, CornerDownLeft, Mail, MailWarning, Pencil, Send, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { cn } from '@/lib/utils';
import { ProspectDialog, STAGE, type Prospect } from './index';

type Message = { id: number; direction: 'out' | 'in'; kind: string; subject: string; body: string; new_text: string | null; status: string; error: string | null; at: string | null;
    opened_at: string | null; last_opened_at: string | null; open_count: number; clicked_at: string | null; click_count: number; bounced: boolean; delivered: boolean; tracked: boolean;
};
type Props = {
    prospect: Prospect & { can_email: boolean; unsubscribe_url: string };
    messages: Message[];
    statuses: Record<string, string>;
};

const KIND: Record<string, string> = { intro: 'Introduction', follow_up: 'Follow-up', manual: 'Your reply', reply: 'Their reply', bounce: 'Not delivered' };

export default function MarketingConversation({ prospect, messages, statuses }: Props) {
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Marketing', href: '/admin/marketing' }, { title: prospect.school_name }]);
    const confirm = useConfirm();
    const [editing, setEditing] = useState(false);
    const form = useForm({ body: '' });
    const send = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/admin/marketing/prospects/${prospect.id}/reply`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const remove = async () => {
        if (await confirm({ title: `Remove ${prospect.school_name}?`, description: 'The school and its emails are deleted from Marketing.', confirmText: 'Remove', tone: 'danger' })) {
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
                    {prospect.notes && <span className="text-muted-foreground">· {prospect.notes}</span>}
                </div>

                <div className="mx-auto max-w-3xl space-y-4">
                    {messages.length === 0 && <p className="surface-card p-6 text-center text-sm text-muted-foreground">No emails yet. Select this school on the list and press “Send intro email”, or write below.</p>}
                    {messages.map((m) => <Bubble key={m.id} m={m} />)}

                    {prospect.can_email ? (
                        <form onSubmit={send} className="surface-card space-y-3 p-4">
                            <label htmlFor="reply" className="text-sm font-medium">Write to {prospect.contact_name || prospect.school_name}</label>
                            <Textarea id="reply" rows={6} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} placeholder="Your message… It goes out at once, in the same email thread." />
                            {form.errors.body && <p className="text-sm text-destructive">{form.errors.body}</p>}
                            <div className="flex justify-end"><Button type="submit" loading={form.processing} disabled={form.data.body.trim().length < 2}><Send /> Send</Button></div>
                        </form>
                    ) : (
                        <p className="flex items-start gap-2 rounded-lg border bg-muted/40 p-4 text-sm text-muted-foreground">
                            <Ban className="mt-0.5 size-4 shrink-0" /> No more emails go to this school ({statuses[prospect.status]}). Change the stage under Edit if they ask you to write again.
                        </p>
                    )}
                </div>
            </div>
            <ProspectDialog open={editing} onClose={() => setEditing(false)} prospect={prospect} statuses={statuses} />
        </>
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
                    {m.kind === 'bounce' ? <MailWarning className="size-3.5 text-destructive" /> : incoming ? <CornerDownLeft className="size-3.5" /> : <Mail className="size-3.5" />}
                    <span className="font-medium text-foreground">{KIND[m.kind] ?? m.kind}</span>
                    {m.at && <span>{formatDate(m.at, true)}</span>}
                    <OutStatus m={m} />
                </header>
                <p className="mb-2 font-medium">{m.subject}</p>
                <p className="break-words whitespace-pre-line">{text}</p>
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
