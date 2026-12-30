import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/pagination';

/** Server-side pagination (keeps filters via withQueryString on the server). */
export function Pagination<T>({ page, className }: { page: Paginated<T>; className?: string }) {
    if (page.last_page <= 1) {
        return page.total > 0 ? <p className={cn('text-small text-muted-foreground', className)}>{page.total} result{page.total === 1 ? '' : 's'}</p> : null;
    }

    const numbers = page.links.slice(1, -1);

    return (
        <div className={cn('flex flex-col items-center justify-between gap-3 sm:flex-row', className)}>
            <p className="text-small text-muted-foreground">
                Showing {page.from}–{page.to} of {page.total}
            </p>
            <nav className="flex items-center gap-1" aria-label="Pagination">
                <PageLink href={page.prev_page_url} label="Previous">
                    <ChevronLeft className="size-4" />
                </PageLink>
                {numbers.map((l, i) =>
                    l.url ? (
                        <Link
                            key={i}
                            href={l.url}
                            preserveScroll
                            preserveState
                            className={cn('hidden size-9 items-center justify-center rounded-lg text-small font-medium transition-colors sm:flex', l.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')}
                        >
                            {l.label}
                        </Link>
                    ) : (
                        <span key={i} className="hidden px-1 text-muted-foreground sm:inline">
                            …
                        </span>
                    ),
                )}
                <span className="px-2 text-small text-muted-foreground sm:hidden">
                    {page.current_page} / {page.last_page}
                </span>
                <PageLink href={page.next_page_url} label="Next">
                    <ChevronRight className="size-4" />
                </PageLink>
            </nav>
        </div>
    );
}

function PageLink({ href, label, children }: { href: string | null; label: string; children: React.ReactNode }) {
    if (!href) {
        return (
            <span aria-disabled className="flex size-9 items-center justify-center rounded-lg border text-muted-foreground/50">
                {children}
            </span>
        );
    }
    return (
        <Link href={href} preserveScroll preserveState aria-label={label} className="flex size-9 items-center justify-center rounded-lg border bg-card transition-colors hover:bg-muted">
            {children}
        </Link>
    );
}
