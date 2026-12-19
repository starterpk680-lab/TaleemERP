import { NotebookPen, Paperclip } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PortalPage, type PortalProps } from '@/components/portal/portal-page';
import { formatDate } from '@/lib/format';

type Entry = { id: number; date: string; subject: string | null; title: string | null; body: string; teacher: string | null; attachments: { name: string; url: string }[] };

export default function PortalDiary({ entries }: PortalProps & { entries: Entry[] }) {
    const byDate = entries.reduce<Record<string, Entry[]>>((m, e) => ({ ...m, [e.date]: [...(m[e.date] ?? []), e] }), {});
    return (
        <PortalPage title="Diary">
            {entries.length === 0 ? (
                <EmptyState icon={NotebookPen} title="No diary yet" description="What teachers write about each day’s classwork appears here." />
            ) : Object.entries(byDate).map(([date, items]) => (
                <section key={date}>
                    <h2 className="mb-2 text-small font-semibold">{formatDate(date)}</h2>
                    <ul className="space-y-2">
                        {items.map((e) => (
                            <li key={e.id} className="rounded-xl border bg-card p-3">
                                <p className="font-medium">{e.subject ?? 'General'}{e.title ? ` · ${e.title}` : ''}</p>
                                {e.teacher && <p className="text-xs text-muted-foreground">{e.teacher}</p>}
                                <p dir="auto" className="mt-2 text-small whitespace-pre-line">{e.body}</p>
                                {e.attachments.length > 0 && <div className="mt-2 flex flex-wrap gap-3">{e.attachments.map((f) => <a key={f.url} href={f.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-small text-primary"><Paperclip className="size-3.5" />{f.name}</a>)}</div>}
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </PortalPage>
    );
}
