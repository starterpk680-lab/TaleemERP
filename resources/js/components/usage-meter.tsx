import { cn } from '@/lib/utils';
import { formatNumber } from '@/lib/format';

export function UsageMeter({ label, used, limit, unit = '' }: { label: string; used: number; limit: number | null; unit?: string }) {
    const pct = limit ? Math.min(100, Math.round((used / limit) * 100)) : 0;
    const tone = pct >= 95 ? 'bg-destructive' : pct >= 80 ? 'bg-warning' : 'bg-primary';
    return (
        <div>
            <div className="mb-1.5 flex items-baseline justify-between gap-2 text-small">
                <span className="text-muted-foreground">{label}</span>
                <span className="font-medium tabular-nums">
                    {formatNumber(used)}
                    {unit} <span className="text-muted-foreground">/ {limit === null ? 'Unlimited' : `${formatNumber(limit)}${unit}`}</span>
                </span>
            </div>
            <div className="h-2 overflow-hidden rounded-full bg-muted">
                <div className={cn('h-full rounded-full transition-[width] duration-700', limit === null ? 'w-[6%] bg-success/60' : tone)} style={limit === null ? undefined : { width: `${Math.max(pct, used > 0 ? 3 : 0)}%` }} />
            </div>
        </div>
    );
}
