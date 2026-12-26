import { usePage } from '@inertiajs/react';
import { useId } from 'react';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

export function LogoMark({ className }: { className?: string }) {
    // Unique per instance: a shared id breaks when the first copy sits in a hidden
    // container (e.g. the desktop-only panel on phones) and the mark renders white.
    const id = `taleem-mark-${useId().replace(/:/g, '')}`;
    return (
        <svg viewBox="0 0 64 64" className={cn('size-9 shrink-0', className)} aria-hidden>
            <defs>
                <linearGradient id={id} x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" style={{ stopColor: 'color-mix(in oklab, var(--primary) 78%, white)' }} />
                    <stop offset="1" style={{ stopColor: 'var(--primary)' }} />
                </linearGradient>
            </defs>
            <rect width="64" height="64" rx="16" fill={`url(#${id})`} />
            <path d="M32 20c-4.6-3.2-10.4-4-16-3.4v26.2c5.6-.6 11.4.2 16 3.4 4.6-3.2 10.4-4 16-3.4V16.6c-5.6-.6-11.4.2-16 3.4Z" fill="none" stroke="#fff" strokeWidth="3.4" strokeLinejoin="round" />
            <path d="M32 20v26" stroke="#fff" strokeWidth="3.4" strokeLinecap="round" />
            <circle cx="32" cy="12.5" r="3" fill="#fbbf24" />
        </svg>
    );
}

/**
 * Platform logo. Uses the logo uploaded in Appearance → Branding when there is
 * one (the dark-background version on dark surfaces), otherwise the built-in mark.
 */
export function Logo({ className, subtitle, onDark = false }: { className?: string; subtitle?: string; onDark?: boolean }) {
    const branding = usePage<SharedProps>().props.branding;
    const src = onDark ? branding?.on_dark : branding?.on_light;
    if (src) {
        return (
            <span className={cn('grid gap-0.5', className)}>
                <img src={src} alt="TaleemERP" className="h-9 w-auto max-w-[11rem] object-contain object-left" />
                {subtitle && <span className="truncate text-[11px] font-medium text-muted-foreground">{subtitle}</span>}
            </span>
        );
    }
    return (
        <span className={cn('flex items-center gap-2.5', className)}>
            <LogoMark />
            <span className="grid leading-tight">
                <span className="font-heading text-[1.05rem] font-bold tracking-tight">
                    Taleem<span className="text-primary">ERP</span>
                </span>
                {subtitle && <span className="truncate text-[11px] font-medium text-muted-foreground">{subtitle}</span>}
            </span>
        </span>
    );
}
