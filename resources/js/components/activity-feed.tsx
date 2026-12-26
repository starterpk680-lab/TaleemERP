import { Activity, KeyRound, LogIn, LogOut, Pencil, Plus, ShieldAlert, Trash2, type LucideIcon } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { humanize, timeAgo } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { ActivityItem } from '@/types';

const icons: Record<string, [LucideIcon, string]> = {
    login: [LogIn, 'bg-success/10 text-success'],
    logout: [LogOut, 'bg-muted text-muted-foreground'],
    login_failed: [ShieldAlert, 'bg-destructive/10 text-destructive'],
    login_lockout: [ShieldAlert, 'bg-destructive/10 text-destructive'],
    created: [Plus, 'bg-primary/10 text-primary'],
    provisioned: [Plus, 'bg-primary/10 text-primary'],
    updated: [Pencil, 'bg-info/10 text-info'],
    deleted: [Trash2, 'bg-destructive/10 text-destructive'],
    password_changed: [KeyRound, 'bg-warning/15 text-warning'],
    password_reset: [KeyRound, 'bg-warning/15 text-warning'],
};

export function ActivityFeed({ items, showInstitution = false }: { items: ActivityItem[]; showInstitution?: boolean }) {
    if (items.length === 0) {
        return <EmptyState icon={Activity} title="No activity yet" description="Sign-ins and changes will appear here as people use the system." />;
    }

    return (
        <ol className="relative space-y-1">
            {items.map((item) => {
                const [Icon, tone] = icons[item.action] ?? [Activity, 'bg-muted text-muted-foreground'];
                const text = item.description ?? `${humanize(item.action)}${item.subject ? ` ${item.subject.replace(/([a-z])([A-Z])/g, '$1 $2').toLowerCase()}` : ''}`;
                return (
                    <li key={item.id} className="flex items-start gap-3 rounded-lg p-2 transition-colors hover:bg-muted/50">
                        <span className={cn('mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg', tone)}>
                            <Icon className="size-4" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-small">
                                <span className="font-medium">{item.user ?? 'System'}</span> <span className="text-muted-foreground">· {text}</span>
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {timeAgo(item.created_at)}
                                {showInstitution && item.institution ? ` · ${item.institution}` : ''}
                            </p>
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}
