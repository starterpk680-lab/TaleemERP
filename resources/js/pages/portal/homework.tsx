import { NotebookText, Paperclip } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PortalPage, type PortalProps } from '@/components/portal/portal-page';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';

type Hw = { id: number; title: string; description: string | null; subject: string | null; assigned_on: string; due_on: string; check: 'done' | 'late' | 'not_done' | null; attachments: { name: string; url: string }[] };
const check: Record<string, [string, string]> = { done: ['Done', 'text-success'], late: ['Done late', 'text-amber-700'], not_done: ['Not done', 'text-destructive'] };

function List({ items, today }: { items: Hw[]; today: string }) {
    return (
        <ul className="space-y-2">
            {items.map((h) => (
                <li key={h.id} className="rounded-xl border bg-card p-3">
                    <div className="flex items-start justify-between gap-2">
                        <div><p className="font-medium">{h.title}</p><p className="text-xs text-muted-foreground">{h.subject ?? 'General'} · given {formatDate(h.assigned_on)}</p></div>
                        <div className="text-right text-xs"><span className={cn('block font-medium', h.due_on === today ? 'text-primary' : h.due_on < today ? 'text-muted-foreground' : '')}>Due {h.due_on === today ? 'today' : formatDate(h.due_on)}</span>{h.check && <span className={check[h.check][1]}>{check[h.check][0]}</span>}</div>
                    </div>
                    {h.description && <p dir="auto" className="mt-2 text-small whitespace-pre-line">{h.description}</p>}
                    {h.attachments.length > 0 && <div className="mt-2 flex flex-wrap gap-3">{h.attachments.map((f) => <a key={f.url} href={f.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-small text-primary"><Paperclip className="size-3.5" />{f.name}</a>)}</div>}
                </li>
            ))}
        </ul>
    );
}

export default function PortalHomework({ upcoming, past, today }: PortalProps & { upcoming: Hw[]; past: Hw[]; today: string }) {
    return (
        <PortalPage title="Homework">
            {upcoming.length === 0 && past.length === 0 ? <EmptyState icon={NotebookText} title="No homework" description="Homework set by teachers appears here." /> : <>
                <section><h2 className="mb-2 text-small font-semibold">Due</h2>{upcoming.length ? <List items={upcoming} today={today} /> : <p className="text-small text-muted-foreground">Nothing due.</p>}</section>
                {past.length > 0 && <section><h2 className="mb-2 text-small font-semibold text-muted-foreground">Last 30 days</h2><List items={past} today={today} /></section>}
            </>}
        </PortalPage>
    );
}
