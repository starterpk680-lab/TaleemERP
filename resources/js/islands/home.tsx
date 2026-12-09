/*
 * Small React "islands" for the server-rendered public home page.
 * Loaded as a deferred module, so the page is readable before this runs.
 */
import { lazy, StrictMode, Suspense } from 'react';
import { createRoot } from 'react-dom/client';
import RotatingText from '@/components/reactbits/RotatingText';

const BrandWordmark = lazy(() => import('@/components/brand/brand-wordmark'));

const rotating = document.getElementById('hero-rotating');
if (rotating) {
    const words = JSON.parse(rotating.dataset.words ?? '[]') as string[];
    createRoot(rotating).render(
        <StrictMode>
            <RotatingText
                texts={words}
                rotationInterval={2600}
                staggerDuration={0.02}
                splitBy="characters"
                mainClassName="inline-flex overflow-hidden rounded-xl bg-primary px-3 py-0.5 text-primary-foreground sm:px-4"
                splitLevelClassName="overflow-hidden pb-1"
                transition={{ type: 'spring', damping: 30, stiffness: 400 }}
            />
        </StrictMode>,
    );
}

const wordmark = document.getElementById('brand-wordmark');
if (wordmark) {
    createRoot(wordmark).render(
        <StrictMode>
            <Suspense fallback={null}>
                <BrandWordmark className="h-full w-full" fontSize={180} color="#ffffff" />
            </Suspense>
        </StrictMode>,
    );
}
