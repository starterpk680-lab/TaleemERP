import { ChevronDown, ChevronUp, ChevronsUpDown, Inbox } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { cn } from '@/lib/utils';

export type Column<T> = {
    key: string;
    header: string;
    cell: (row: T) => ReactNode;
    sortValue?: (row: T) => string | number;
    className?: string;
    /** Show this column on the mobile card (first one becomes the card title). */
    mobile?: boolean;
    align?: 'left' | 'right' | 'center';
};

type Props<T> = {
    rows: T[];
    columns: Column<T>[];
    rowKey: (row: T) => string | number;
    actions?: (row: T) => ReactNode;
    emptyTitle?: string;
    emptyDescription?: string;
    className?: string;
};

/**
 * Professional table on desktop, readable cards on phones (< md).
 * Client-side sorting for small lists; server-paginated lists pass sorted rows.
 */
export function DataTable<T>({ rows, columns, rowKey, actions, emptyTitle = 'Nothing here yet', emptyDescription, className }: Props<T>) {
    const [sort, setSort] = useState<{ key: string; dir: 'asc' | 'desc' } | null>(null);

    const sorted = useMemo(() => {
        if (!sort) return rows;
        const col = columns.find((c) => c.key === sort.key);
        if (!col?.sortValue) return rows;
        const factor = sort.dir === 'asc' ? 1 : -1;
        return [...rows].sort((a, b) => {
            const av = col.sortValue!(a);
            const bv = col.sortValue!(b);
            return av < bv ? -factor : av > bv ? factor : 0;
        });
    }, [rows, columns, sort]);

    if (rows.length === 0) {
        return <EmptyState icon={Inbox} title={emptyTitle} description={emptyDescription} className={className} />;
    }

    const toggle = (key: string) =>
        setSort((s) => (s?.key !== key ? { key, dir: 'asc' } : s.dir === 'asc' ? { key, dir: 'desc' } : null));

    const mobileCols = columns.filter((c) => c.mobile !== false);
    const [titleCol, ...restCols] = mobileCols;

    return (
        <div className={className}>
            {/* Desktop / tablet */}
            <div className="hidden overflow-x-auto rounded-xl border md:block">
                <table className="w-full text-table">
                    <thead className="bg-muted/60 text-left text-small text-muted-foreground">
                        <tr>
                            {columns.map((col) => (
                                <th key={col.key} className={cn('px-4 py-3 font-medium whitespace-nowrap', col.align === 'right' && 'text-right', col.className)}>
                                    {col.sortValue ? (
                                        <button type="button" onClick={() => toggle(col.key)} className="inline-flex items-center gap-1 hover:text-foreground">
                                            {col.header}
                                            {sort?.key === col.key ? (
                                                sort.dir === 'asc' ? <ChevronUp className="size-3.5" /> : <ChevronDown className="size-3.5" />
                                            ) : (
                                                <ChevronsUpDown className="size-3.5 opacity-50" />
                                            )}
                                        </button>
                                    ) : (
                                        col.header
                                    )}
                                </th>
                            ))}
                            {actions && <th className="px-4 py-3" aria-label="Actions" />}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {sorted.map((row) => (
                            <tr key={rowKey(row)} className="bg-card transition-colors hover:bg-muted/40">
                                {columns.map((col) => (
                                    <td key={col.key} className={cn('px-4 py-3 align-middle', col.align === 'right' && 'text-right', col.className)}>
                                        {col.cell(row)}
                                    </td>
                                ))}
                                {actions && <td className="px-4 py-3 text-right">{actions(row)}</td>}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {/* Phones */}
            <ul className="grid gap-3 md:hidden">
                {sorted.map((row) => (
                    <li key={rowKey(row)} className="surface-card p-4">
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0 font-medium">{titleCol?.cell(row)}</div>
                            {actions && <div className="shrink-0">{actions(row)}</div>}
                        </div>
                        {restCols.length > 0 && (
                            <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-small">
                                {restCols.map((col) => (
                                    <div key={col.key} className="min-w-0">
                                        <dt className="text-muted-foreground">{col.header}</dt>
                                        <dd className="truncate">{col.cell(row)}</dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </li>
                ))}
            </ul>
        </div>
    );
}
