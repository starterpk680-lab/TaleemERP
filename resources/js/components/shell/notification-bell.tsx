import { router, usePage } from '@inertiajs/react';
import { Bell, CalendarCheck, CheckCheck, Megaphone, NotebookPen } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { timeAgo } from '@/lib/format';
import { sendJson } from '@/lib/http';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Item = { id: number; type: string; title: string; body: string | null; url: string | null; read: boolean; created_at: string | null };
const icons: Record<string, typeof Bell> = { notice: Megaphone, homework: NotebookPen, result: CalendarCheck };

/** Bell with unread badge; loads the latest notifications when opened. */
export function NotificationBell() {
    const page = usePage();
    const slug = page.props.tenant?.slug;
    const shared = page.props.notifications?.unread ?? null;
    const [unread, setUnread] = useState(shared ?? 0);
    const [items, setItems] = useState<Item[] | null>(null);
    const [open, setOpen] = useState(false);
    useEffect(() => { if (shared !== null) setUnread(shared); }, [shared]);
    if (!slug || shared === null) return null;

    const load = async () => {
        try {
            const res = await fetch(tenantUrl(slug, 'notifications'), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const json = (await res.json()) as { items: Item[]; unread: number };
            setItems(json.items);
            setUnread(json.unread);
        } catch {
            setItems([]);
        }
    };
    const markAll = async () => {
        await sendJson(tenantUrl(slug, 'notifications/read'), 'POST', {});
        setItems((xs) => xs?.map((x) => ({ ...x, read: true })) ?? null);
        setUnread(0);
    };
    const openItem = async (n: Item) => {
        if (!n.read) {
            void sendJson(tenantUrl(slug, 'notifications/read'), 'POST', { ids: [n.id] });
            setUnread((u) => Math.max(0, u - 1));
        }
        setOpen(false);
        if (n.url) router.visit(n.url);
    };

    return (
        <Popover open={open} onOpenChange={(v) => { setOpen(v); if (v) void load(); }}>
            <PopoverTrigger asChild>
                <Button variant="ghost" size="icon" className="relative size-9 text-header-foreground/80" aria-label={unread ? `Notifications, ${unread} unread` : 'Notifications'}>
                    <Bell />
                    {unread > 0 && <span className="absolute top-1 right-1 flex min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] leading-4 font-semibold text-white">{unread > 99 ? '99+' : unread}</span>}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-80 p-0">
                <div className="flex items-center justify-between border-b px-3 py-2">
                    <span className="text-small font-semibold">Notifications</span>
                    {unread > 0 && <Button variant="ghost" size="sm" className="h-7" onClick={() => void markAll()}><CheckCheck /> Mark all read</Button>}
                </div>
                <div className="max-h-96 overflow-y-auto">
                    {items === null ? <p className="p-4 text-small text-muted-foreground">Loading…</p> : items.length === 0 ? <p className="p-6 text-center text-small text-muted-foreground">You’re all caught up.</p> : (
                        <ul className="divide-y">
                            {items.map((n) => {
                                const Icon = icons[n.type] ?? Bell;
                                return (
                                    <li key={n.id}>
                                        <button type="button" onClick={() => void openItem(n)} className={cn('flex w-full gap-3 px-3 py-2.5 text-left hover:bg-muted', !n.read && 'bg-primary/5')}>
                                            <Icon className={cn('mt-0.5 size-4 shrink-0', n.read ? 'text-muted-foreground' : 'text-primary')} />
                                            <span className="min-w-0 flex-1">
                                                <span className={cn('block truncate text-small', !n.read && 'font-semibold')}>{n.title}</span>
                                                {n.body && <span className="line-clamp-2 block text-xs text-muted-foreground">{n.body}</span>}
                                                <span className="block text-[11px] text-muted-foreground">{timeAgo(n.created_at)}</span>
                                            </span>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            </PopoverContent>
        </Popover>
    );
}
