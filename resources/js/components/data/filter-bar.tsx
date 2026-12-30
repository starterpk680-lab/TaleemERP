import { router } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type Tab = { value: string; label: string; count?: number };

type Props = {
    url: string;
    filters: Record<string, string | number | null | undefined>;
    tabs?: { key: string; items: Tab[] };
    search?: boolean;
    searchPlaceholder?: string;
    children?: ReactNode;
};

/**
 * Status tabs + debounced search. Only the list reloads (Inertia partial
 * visit with preserved state); the rest of the page stays put.
 */
export function FilterBar({ url, filters, tabs, search = true, searchPlaceholder = 'Search…', children }: Props) {
    const [term, setTerm] = useState(String(filters.search ?? ''));
    const first = useRef(true);

    const visit = (next: Record<string, unknown>) =>
        router.get(url, { ...filters, ...next, page: undefined }, { preserveState: true, preserveScroll: true, replace: true, only: ['items', 'filters', 'counts'] });

    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const t = setTimeout(() => visit({ search: term || undefined }), 350);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [term]);

    return (
        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            {tabs && (
                <div className="flex gap-1 overflow-x-auto rounded-xl bg-muted p-1" role="tablist">
                    {tabs.items.map((t) => {
                        const active = String(filters[tabs.key] ?? '') === t.value;
                        return (
                            <button
                                key={t.value}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                onClick={() => visit({ [tabs.key]: t.value })}
                                className={cn(
                                    'flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-small font-medium whitespace-nowrap transition-all',
                                    active ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {t.label}
                                {t.count !== undefined && t.count > 0 && (
                                    <span className={cn('rounded-full px-1.5 text-[11px] tabular-nums', active ? 'bg-primary text-primary-foreground' : 'bg-background')}>{t.count}</span>
                                )}
                            </button>
                        );
                    })}
                </div>
            )}
            <div className="flex flex-1 flex-col gap-2 sm:flex-row lg:max-w-xl lg:justify-end">
                {children}
                {search && (
                    <div className="relative flex-1 sm:max-w-xs">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input value={term} onChange={(e) => setTerm(e.target.value)} placeholder={searchPlaceholder} className="pr-9 pl-9" aria-label="Search" />
                        {term && (
                            <button type="button" onClick={() => setTerm('')} className="absolute top-1/2 right-2 -translate-y-1/2 rounded p-1 text-muted-foreground hover:text-foreground" aria-label="Clear search">
                                <X className="size-4" />
                            </button>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}
