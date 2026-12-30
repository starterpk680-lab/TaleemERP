import type { ComponentType, ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = { icon: ComponentType<{ className?: string }>; title: string; description?: ReactNode; action?: ReactNode; className?: string };

export function EmptyState({ icon: Icon, title, description, action, className }: Props) {
    return (
        <div className={cn('flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed px-6 py-10 text-center', className)}>
            <div className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <Icon className="size-5" />
            </div>
            <div className="space-y-1">
                <p className="font-medium">{title}</p>
                {description && <p className="mx-auto max-w-sm text-small text-muted-foreground">{description}</p>}
            </div>
            {action}
        </div>
    );
}
