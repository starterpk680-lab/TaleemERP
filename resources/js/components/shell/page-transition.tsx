import { usePage } from '@inertiajs/react';
import { m } from 'motion/react';
import type { ReactNode } from 'react';

/** Animates only the content area between pages; the shell stays mounted. */
export function PageTransition({ children }: { children: ReactNode }) {
    const { url } = usePage();

    return (
        <m.div key={url.split('?')[0]} initial={{ opacity: 0, y: 8 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.22, ease: [0.22, 1, 0.36, 1] }}>
            {children}
        </m.div>
    );
}
