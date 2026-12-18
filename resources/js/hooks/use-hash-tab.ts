import { useCallback, useEffect, useState } from 'react';

/** Fired by the search box when it opens a section of the page that is already showing. */
export const SECTION_EVENT = 'taleem:section';

const read = (allowed: readonly string[], fallback: string) => {
    if (typeof window === 'undefined') return fallback;
    const hash = decodeURIComponent(window.location.hash.slice(1));
    return allowed.includes(hash) ? hash : fallback;
};

/**
 * Tabs that follow the address bar (#attendance), so search results, links and a
 * page refresh all open the right tab.
 */
export function useHashTab(allowed: readonly string[], fallback: string) {
    const [tab, setTabState] = useState(() => read(allowed, fallback));

    useEffect(() => {
        const sync = () => setTabState(read(allowed, fallback));
        window.addEventListener('hashchange', sync);
        window.addEventListener(SECTION_EVENT, sync);
        return () => {
            window.removeEventListener('hashchange', sync);
            window.removeEventListener(SECTION_EVENT, sync);
        };
    }, [allowed, fallback]);

    const setTab = useCallback((value: string) => {
        setTabState(value);
        // replaceState keeps Inertia's history entry and does not fire hashchange.
        window.history.replaceState(window.history.state, '', `${window.location.pathname}${window.location.search}#${value}`);
    }, []);

    return [tab, setTab] as const;
}
