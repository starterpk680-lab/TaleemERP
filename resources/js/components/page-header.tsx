import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = { title: string; description?: ReactNode; actions?: ReactNode; className?: string; eyebrow?: ReactNode };

export function PageHeader({ title, description, actions, className, eyebrow }: Props) {
    return (
        <div className={cn('flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between', className)}>
            <div className="min-w-0 space-y-1">
                {eyebrow && <div className="text-small font-medium text-primary">{eyebrow}</div>}
                <h1 className="text-h3 truncate font-heading">{title}</h1>
                {description && <p className="max-w-2xl text-muted-foreground">{description}</p>}
            </div>
            {actions && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}
