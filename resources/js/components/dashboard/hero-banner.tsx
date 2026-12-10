import { m } from 'motion/react';
import { Sparkles } from 'lucide-react';
import { useMemo, type ReactNode } from 'react';
import { dailyLine } from '@/lib/daily-lines';
import { cn } from '@/lib/utils';

/**
 * Dashboard welcome banner: a deep brand-green panel with today's line as the
 * headline. Words blur in one by one (in the spirit of React Bits "Blur Text"),
 * and the italic accent gets a slow shine. Motion respects "reduce motion".
 */
export function HeroBanner({ eyebrow, meta, actions, aside, className }: { eyebrow: ReactNode; meta?: ReactNode; actions?: ReactNode; aside?: ReactNode; className?: string }) {
    const parts = useMemo(() => dailyLine(), []);
    let i = 0;

    return (
        <section
            className={cn(
                'relative overflow-hidden rounded-2xl p-6 text-white sm:p-8 lg:p-10',
                'bg-[color-mix(in_oklab,var(--primary)_42%,#03140c)]',
                className,
            )}
        >
            {/* Soft light and texture */}
            <div className="bg-grid pointer-events-none absolute inset-0 opacity-[0.05]" />
            <div className="pointer-events-none absolute -top-28 -right-20 size-80 rounded-full bg-[color-mix(in_oklab,var(--primary)_70%,white)] opacity-25 blur-[100px]" />
            <div className="pointer-events-none absolute -bottom-32 left-1/3 size-72 rounded-full bg-accent opacity-10 blur-[110px]" />

            <div className="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div className="max-w-3xl space-y-4">
                    <p className="flex items-center gap-2 text-small font-medium text-white/75">
                        <Sparkles className="size-4 text-accent" /> {eyebrow}
                    </p>
                    <h1 className="font-heading text-[1.85rem] leading-[1.12] font-bold tracking-tight text-balance sm:text-[2.4rem] lg:text-[2.75rem]">
                        {parts.map((part, pi) =>
                            part.text.split(/(\s+)/).map((word, wi) => {
                                if (/^\s+$/.test(word)) return word;
                                if (!word) return null;
                                const delay = 0.08 + i++ * 0.06;
                                return (
                                    <m.span
                                        key={`${pi}-${wi}`}
                                        initial={{ opacity: 0, filter: 'blur(10px)', y: 8 }}
                                        animate={{ opacity: 1, filter: 'blur(0px)', y: 0 }}
                                        transition={{ duration: 0.55, delay, ease: [0.22, 1, 0.36, 1] }}
                                        className={cn('inline-block', part.accent && 'font-accent-serif shiny-text text-[1.08em] text-[color-mix(in_oklab,var(--accent)_75%,white)]')}
                                    >
                                        {word}
                                    </m.span>
                                );
                            }),
                        )}
                    </h1>
                    {meta && <div className="text-white/75">{meta}</div>}
                    {actions && <div className="flex flex-wrap items-center gap-x-5 gap-y-3 pt-1">{actions}</div>}
                </div>
                {aside && <div className="shrink-0">{aside}</div>}
            </div>
        </section>
    );
}

/** Cream pill button used in the banner. */
export const heroPrimaryClass =
    'inline-flex h-11 items-center gap-2 rounded-full bg-[#f4efd9] px-5 text-[0.95rem] font-semibold text-[color-mix(in_oklab,var(--primary)_45%,#03140c)] shadow-sm transition hover:bg-white focus-visible:ring-[3px] focus-visible:ring-white/40 focus-visible:outline-none';

/** Quiet text link with an arrow, used next to the pill. */
export const heroLinkClass = 'group inline-flex items-center gap-1.5 text-[0.95rem] font-medium text-white/85 transition hover:text-white';
