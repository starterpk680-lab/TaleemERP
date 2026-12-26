import { useEffect, useSyncExternalStore } from 'react';
import type { BreadcrumbItem } from '@/types';

/**
 * Persistent layouts stay mounted between pages, so pages publish their
 * breadcrumbs here and the header subscribes.
 */
let crumbs: BreadcrumbItem[] = [];
const listeners = new Set<() => void>();

export function useBreadcrumbs(items: BreadcrumbItem[]): void {
    const key = JSON.stringify(items);
    useEffect(() => {
        crumbs = JSON.parse(key) as BreadcrumbItem[];
        listeners.forEach((l) => l());
    }, [key]);
}

export function useCurrentBreadcrumbs(): BreadcrumbItem[] {
    return useSyncExternalStore(
        (cb) => {
            listeners.add(cb);
            return () => listeners.delete(cb);
        },
        () => crumbs,
        () => crumbs,
    );
}
