import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function SectionCard({ id, title, description, actions, children, className, bodyClassName }: { id?: string; title?: ReactNode; description?: ReactNode; actions?: ReactNode; children: ReactNode; className?: string; bodyClassName?: string }) {
    return (
        <section id={id} className={cn('surface-card scroll-mt-24', className)}>
            {(title || actions) && (
                <div className="flex flex-wrap items-start justify-between gap-3 border-b px-5 py-4">
                    <div className="min-w-0">
                        {title && <h2 className="font-heading text-[1.05rem] font-semibold">{title}</h2>}
                        {description && <p className="mt-0.5 text-small text-muted-foreground">{description}</p>}
                    </div>
                    {actions && <div className="flex max-w-full shrink-0 flex-wrap gap-2">{actions}</div>}
                </div>
            )}
            <div className={cn('p-5', bodyClassName)}>{children}</div>
        </section>
    );
}
