import { Head, Link, router, usePage } from '@inertiajs/react';
import { Inbox, MessageCircle, Send, Smartphone } from 'lucide-react';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import type { Paginated } from '@/types/pagination';

type Batch = { id: number; title: string; channel: 'sms' | 'whatsapp'; source: string; total: number; sent: number; failed: number; parts: number; cost: number; status: string; by: string | null; created_at: string | null };
export const sources: Record<string, string> = { bulk: 'Bulk', marketing: 'Marketing', single: 'Single', absent_alert: 'Absence alert', notice: 'Notice', fee_reminder: 'Fee reminder' };

export default function Outbox({ batches, filters }: { batches: Paginated<Batch>; filters: { source: string | null } }) {
    useBreadcrumbs([{ title: 'Outbox' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'communication');
    const can = (usePage().props.auth.can ?? []) as string[];
    const owner = usePage().props.auth.user?.is_owner;

    return (
        <>
            <Head title="Outbox" />
            <div className="space-y-6">
                <PageHeader title="Outbox" description="Every message sent from TaleemERP, with delivery status where the gateway reports it."
                    actions={<>
                        <NativeSelect aria-label="Type" className="w-44" value={filters.source ?? ''} onChange={(e) => router.get(`${base}/outbox`, { source: e.target.value || undefined }, { preserveState: true })}><option value="">All messages</option>{Object.entries(sources).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect>
                        {(owner || can.includes('messages.bulk')) && <Button asChild><Link href={`${base}/compose`}><Send /> New message</Link></Button>}
                    </>} />
                {batches.data.length === 0 ? <EmptyState icon={Inbox} title="Nothing sent yet" description="Messages you send appear here with their status." /> : (
                    <div className="overflow-hidden rounded-lg border">
                        <ul className="divide-y">
                            {batches.data.map((b) => {
                                const pending = b.total - b.sent - b.failed;
                                return (
                                    <li key={b.id}>
                                        <Link href={`${base}/outbox/${b.id}`} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 hover:bg-muted/40">
                                            <span className="flex min-w-0 items-center gap-3">
                                                {b.channel === 'sms' ? <Smartphone className="size-4 shrink-0 text-muted-foreground" /> : <MessageCircle className="size-4 shrink-0 text-success" />}
                                                <span className="min-w-0"><span className="block truncate font-medium">{b.title}</span><span className="block text-xs text-muted-foreground">{sources[b.source] ?? b.source} · {formatDate(b.created_at, true)}{b.by ? ` · ${b.by}` : ''}</span></span>
                                            </span>
                                            <span className="flex items-center gap-3 text-small tabular-nums">
                                                <span>{b.sent}/{b.total} sent</span>
                                                {b.failed > 0 && <span className="text-destructive">{b.failed} failed</span>}
                                                {b.channel === 'sms' && b.cost > 0 && <span className="text-muted-foreground">{formatMoney(b.cost)}</span>}
                                                {pending > 0 ? <StatusBadge status="pending" label={b.channel === 'sms' ? 'Sending' : 'To open'} /> : <StatusBadge status={b.failed ? 'partial' : 'paid'} label={b.failed ? 'Done with errors' : 'Done'} />}
                                            </span>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                )}
                <Pagination page={batches} />
            </div>
        </>
    );
}
