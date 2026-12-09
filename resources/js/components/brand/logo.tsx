import { cn } from '@/lib/utils';

export function LogoMark({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 64 64" className={cn('size-9 shrink-0', className)} aria-hidden>
            <defs>
                <linearGradient id="taleem-mark" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" style={{ stopColor: 'color-mix(in oklab, var(--primary) 78%, white)' }} />
                    <stop offset="1" style={{ stopColor: 'var(--primary)' }} />
                </linearGradient>
            </defs>
            <rect width="64" height="64" rx="16" fill="url(#taleem-mark)" />
            <path d="M32 20c-4.6-3.2-10.4-4-16-3.4v26.2c5.6-.6 11.4.2 16 3.4 4.6-3.2 10.4-4 16-3.4V16.6c-5.6-.6-11.4.2-16 3.4Z" fill="none" stroke="#fff" strokeWidth="3.4" strokeLinejoin="round" />
            <path d="M32 20v26" stroke="#fff" strokeWidth="3.4" strokeLinecap="round" />
            <circle cx="32" cy="12.5" r="3" fill="#fbbf24" />
        </svg>
    );
}

export function Logo({ className, subtitle }: { className?: string; subtitle?: string }) {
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
