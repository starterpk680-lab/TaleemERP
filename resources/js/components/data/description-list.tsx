import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function DescriptionList({ items, columns = 2, className }: { items: [string, ReactNode][]; columns?: 1 | 2 | 3; className?: string }) {
    return (
        <dl className={cn('grid gap-x-6 gap-y-4', columns === 2 && 'sm:grid-cols-2', columns === 3 && 'sm:grid-cols-2 lg:grid-cols-3', className)}>
            {items.map(([label, value]) => (
                <div key={label} className="min-w-0">
                    <dt className="text-small text-muted-foreground">{label}</dt>
                    <dd className="mt-0.5 font-medium break-words">{value === null || value === undefined || value === '' ? <span className="text-muted-foreground">—</span> : value}</dd>
                </div>
            ))}
        </dl>
    );
}
