import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import type { NavGroup, NavItem } from '@/components/shell/nav';
import { useCan } from '@/hooks/use-can';
import type { SharedProps } from '@/types';

export type VisibleItem = NavItem & { locked: boolean; group: string };

/**
 * The menu items this person may see (sidebar and search use the same rules).
 * UI only: the server re-checks every page.
 */
export function useVisibleNav(groups: NavGroup[]) {
    const { props } = usePage<SharedProps>();
    const can = useCan();
    const modules = props.tenant?.modules;
    // The school owner also sees features their plan does not include (locked),
    // so they know they exist; opening one goes to the Subscription page.
    const showLocked = Boolean(props.tenant && props.auth.user?.is_owner);
    const billingUrl = props.tenant ? `/app/${props.tenant.slug}/billing` : '';
    const periodMode = (props.tenant?.attendance_mode ?? 'daily') !== 'daily';
    const chat = Boolean(props.tenant?.chat);
    const parent = props.auth.user?.user_type === 'parent';

    const visible = useMemo(
        () =>
            groups
                .map((g) => ({
                    ...g,
                    items: g.items
                        .map((i): VisibleItem => ({ ...i, group: g.label, locked: Boolean(i.module && props.tenant && !(modules ?? []).includes(i.module)) }))
                        .filter((i) => (i.locked ? showLocked : !i.can || can(i.can)) && (!i.periodMode || periodMode) && (!i.chat || chat) && (!i.parentOnly || parent)),
                }))
                .filter((g) => g.items.length > 0),
        [groups, modules, props.tenant, showLocked, can, periodMode, chat, parent],
    );

    const hrefOf = (item: VisibleItem) => (item.locked ? `${billingUrl}?feature=${item.module}` : item.href);

    return { visible, hrefOf };
}
