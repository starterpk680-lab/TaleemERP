import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

/** UI-only permission helper. The server always re-checks. */
export function useCan() {
    const can = usePage().props.auth.can;

    return useCallback(
        (permission: string | string[]) => {
            const list = Array.isArray(permission) ? permission : [permission];
            return list.some((p) => can.includes(p));
        },
        [can],
    );
}
