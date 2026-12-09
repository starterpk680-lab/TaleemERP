import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import BrandWordmark from '@/components/brand/brand-wordmark';

export function mountWordmark(): void {
    const el = document.querySelector<HTMLElement>('[data-wordmark]');
    if (!el) return;
    createRoot(el).render(
        <StrictMode>
            <BrandWordmark className="h-full w-full" fontSize={150} color="#ffffff" />
        </StrictMode>,
    );
}
