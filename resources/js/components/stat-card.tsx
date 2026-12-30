import { animate, useInView, useMotionValue, useTransform, m } from 'motion/react';
import { useEffect, useRef, type ComponentType } from 'react';
import { cn } from '@/lib/utils';
import { formatNumber } from '@/lib/format';

type Tone = 'primary' | 'secondary' | 'accent' | 'info' | 'success' | 'warning' | 'danger';

const toneClasses: Record<Tone, string> = {
    primary: 'bg-primary/10 text-primary',
    secondary: 'bg-secondary/10 text-secondary',
    accent: 'bg-accent/15 text-amber-600 dark:text-accent',
    info: 'bg-info/10 text-info',
    success: 'bg-success/10 text-success',
    warning: 'bg-warning/15 text-warning',
    danger: 'bg-destructive/10 text-destructive',
};

type Props = {
    label: string;
    value: number;
    icon: ComponentType<{ className?: string }>;
    tone?: Tone;
    hint?: string;
    format?: (n: number) => string;
    className?: string;
};

/** KPI card with a one-time count-up on first view. */
export function StatCard({ label, value, icon: Icon, tone = 'primary', hint, format = formatNumber, className }: Props) {
    const ref = useRef<HTMLDivElement>(null);
    const inView = useInView(ref, { once: true });
    const mv = useMotionValue(0);
    const text = useTransform(mv, (v) => format(Math.round(v)));

    useEffect(() => {
        if (!inView) return;
        const controls = animate(mv, value, { duration: 0.8, ease: [0.22, 1, 0.36, 1] });
        return () => controls.stop();
    }, [inView, value, mv]);

    return (
        <div ref={ref} className={cn('surface-card group relative overflow-hidden p-5 transition-transform duration-200 hover:-translate-y-0.5', className)}>
            <div className="flex items-start justify-between gap-3">
                <div className="space-y-1.5">
                    <p className="text-small font-medium text-muted-foreground">{label}</p>
                    <m.p className="font-heading text-3xl font-semibold tabular-nums tracking-tight">{text}</m.p>
                </div>
                <div className={cn('flex size-11 items-center justify-center rounded-xl', toneClasses[tone])}>
                    <Icon className="size-5" />
                </div>
            </div>
            {hint && <p className="mt-3 text-small text-muted-foreground">{hint}</p>}
        </div>
    );
}
