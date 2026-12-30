import { Megaphone, Paperclip, Pin } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PortalPage, type PortalProps } from '@/components/portal/portal-page';
import { formatDate } from '@/lib/format';

type N = { id: number; title: string; body: string; publish_on: string; is_pinned: boolean; attachment: { name: string; url: string } | null };

export default function PortalNotices({ notices }: PortalProps & { notices: N[] }) {
    return (
        <PortalPage title="Notices" switcher={false}>
            {notices.length === 0 ? <EmptyState icon={Megaphone} title="No notices" /> : (
                <ul className="space-y-3">{notices.map((n) => (
                    <li key={n.id} className="rounded-xl border bg-card p-4">
                        <p className="flex items-center gap-1.5 font-semibold">{n.is_pinned && <Pin className="size-4 text-primary" />}{n.title}</p>
                        <p className="text-xs text-muted-foreground">{formatDate(n.publish_on)}</p>
                        <p dir="auto" className="mt-2 text-small whitespace-pre-line">{n.body}</p>
                        {n.attachment && <a href={n.attachment.url} target="_blank" rel="noopener" className="mt-2 inline-flex items-center gap-1 text-small text-primary"><Paperclip className="size-3.5" />{n.attachment.name}</a>}
                    </li>
                ))}</ul>
            )}
        </PortalPage>
    );
}
