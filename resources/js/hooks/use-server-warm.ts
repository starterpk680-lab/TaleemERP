import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/** After this long without talking to the server, the host may have put it to sleep. */
const QUIET_MS = 2 * 60_000;

/**
 * Shared hosting stops idle PHP processes, so the first click after a quiet spell can take
 * seconds. When the person comes back (moves the mouse, taps, types, or returns to the browser
 * tab) after a quiet spell, wake the server straight away so it is ready by the time they click.
 * The wake-up has no cookies, so it never keeps a login alive.
 */
export function useServerWarm() {
    useEffect(() => {
        let lastContact = Date.now();
        let warming = false;
        const warm = () => {
            if (warming || Date.now() - lastContact < QUIET_MS || document.visibilityState !== 'visible') return;
            warming = true;
            lastContact = Date.now();
            fetch('/warm', { cache: 'no-store', credentials: 'omit', keepalive: true })
                .catch(() => undefined)
                .finally(() => { warming = false; });
        };
        const offFinish = router.on('finish', () => { lastContact = Date.now(); });
        const events: (keyof WindowEventMap)[] = ['pointermove', 'pointerdown', 'keydown', 'touchstart', 'focus'];
        events.forEach((e) => window.addEventListener(e, warm, { passive: true }));
        document.addEventListener('visibilitychange', warm);
        return () => {
            offFinish();
            events.forEach((e) => window.removeEventListener(e, warm));
            document.removeEventListener('visibilitychange', warm);
        };
    }, []);
}
