import { Head, router, usePage } from '@inertiajs/react';
import { MessageCircle, RefreshCw, RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Pagination } from '@/components/data/pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { formatDate, formatMoney } from '@/lib/format';
import { sendJson } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/pagination';
import { sources } from './outbox';

type Msg = { id: number; to: string; name: string | null; body: string; parts: number; status: string; error: string | null; sent_at: string | null; delivered_at: string | null; wa: string | null };
type Props = { batch: { id: number; title: string; channel: 'sms' | 'whatsapp'; source: string; total: number; parts: number; cost: number; status: string; created_at: string | null; by: string | null }; counts: Record<string, number>; messages: Paginated<Msg>; filters: { status: string | null }; canRetry: boolean; slow: string | null };

const label: Record<string, [string, string]> = {
    queued: ['Queued', 'text-muted-foreground'], sending: ['Sending', 'text-muted-foreground'], sent: ['Sent', 'text-info'], delivered: ['Delivered', 'text-success'], failed: ['Failed', 'text-destructive'], expired: ['Not sent: too late', 'text-destructive'], manual: ['Opened in WhatsApp', 'text-success'],
};

export default function Batch({ batch, counts, messages, filters, canRetry, slow }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'communication');
    useBreadcrumbs([{ title: 'Outbox', href: `${base}/outbox` }, { title: batch.title }]);
    const wa = batch.channel === 'whatsapp';
    const pending = (counts.queued ?? 0) + (counts.sending ?? 0);
    const [opened, setOpened] = useState<number[]>([]);

    // Refresh while SMS are going out.
    useEffect(() => {
        if (wa || !pending) return;
        const t = window.setInterval(() => router.reload({ only: ['batch', 'counts', 'messages', 'canRetry', 'slow'] }), 8000);
        return () => window.clearInterval(t);
    }, [wa, pending]);

    const open = (m: Msg) => {
        setOpened((o) => [...o, m.id]);
        void sendJson(`${base}/messages/${m.id}/opened`, 'POST', {});
    };
    const tabs: [string | null, string][] = [[null, `All ${batch.total}`], ...Object.entries(counts).map(([k, v]) => [k, `${label[k]?.[0] ?? k} ${v}`] as [string, string])];

    return (
        <>
            <Head title={batch.title} />
            <div className="space-y-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-h2 font-semibold">{batch.title}</h1>
                        <p className="text-small text-muted-foreground">{wa ? 'WhatsApp' : 'SMS'} · {sources[batch.source] ?? batch.source} · {formatDate(batch.created_at, true)}{batch.by ? ` · ${batch.by}` : ''}{!wa ? ` · ${batch.parts} parts${batch.cost ? ` · about ${formatMoney(batch.cost)}` : ''}` : ''}</p>
                    </div>
                    <div className="flex gap-2">
                        {!wa && pending > 0 && <Button variant="outline" onClick={() => router.reload()}><RefreshCw /> Refresh</Button>}
                        {canRetry && <Button variant="outline" onClick={() => router.post(`${base}/outbox/${batch.id}/retry`, {}, { preserveScroll: true })}><RotateCcw /> Retry failed</Button>}
                    </div>
                </div>
                {wa && <Alert><MessageCircle /><AlertDescription><span>Press <b>Open</b> to start each chat in WhatsApp with the message filled in, then press Send there. TaleemERP cannot see whether you actually sent it.</span></AlertDescription></Alert>}
                {!wa && pending > 0 && <Alert><AlertDescription>{slow ? `${slow}. Android lets one phone send only about 30 SMS parts in 30 minutes.` : `${pending} still sending. The server sends in short bursts every minute.`}</AlertDescription></Alert>}
                <div className="flex flex-wrap gap-1.5">
                    {tabs.map(([k, l]) => <button key={k ?? 'all'} type="button" onClick={() => router.get(`${base}/outbox/${batch.id}`, { status: k ?? undefined }, { preserveState: true })} className={cn('rounded-full border px-3 py-1 text-small', (filters.status ?? null) === k ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted')}>{l}</button>)}
                </div>
                <div className="overflow-hidden rounded-lg border">
                    <ul className="divide-y">
                        {messages.data.map((m) => {
                            const st = opened.includes(m.id) && m.status === 'queued' ? 'manual' : m.status;
                            return (
                                <li key={m.id} className="flex flex-wrap items-start justify-between gap-3 px-4 py-3">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-small font-medium">{m.name ?? m.to} <span className="font-normal text-muted-foreground">{m.name ? m.to : ''}</span></p>
                                        <p dir="auto" className={cn('mt-0.5 text-small whitespace-pre-line text-muted-foreground', /[؀-ۿ]/.test(m.body) && 'font-urdu')}>{m.body}</p>
                                        {m.error && <p className="mt-1 text-xs text-destructive">{m.error}</p>}
                                    </div>
                                    <div className="flex items-center gap-3 text-xs">
                                        <span className={cn('font-medium', label[st]?.[1])}>{wa && st === 'queued' ? 'Not opened' : label[st]?.[0] ?? st}</span>
                                        {m.delivered_at ? <span className="text-muted-foreground">{formatDate(m.delivered_at, true)}</span> : m.sent_at && <span className="text-muted-foreground">{formatDate(m.sent_at, true)}</span>}
                                        {m.wa && <Button size="sm" variant={st === 'queued' ? 'default' : 'outline'} asChild><a href={m.wa} target="_blank" rel="noopener noreferrer" onClick={() => open(m)}><MessageCircle /> Open</a></Button>}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </div>
                <Pagination page={messages} />
            </div>
        </>
    );
}
