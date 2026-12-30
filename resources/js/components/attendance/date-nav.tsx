import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { addDays } from '@/lib/dates';
import { formatDate } from '@/lib/format';

/** Previous / date picker / next, never past today. */
export function DateNav({ date, today, onChange }: { date: string; today: string; onChange: (d: string) => void }) {
    return (
        <div className="flex items-center gap-1.5">
            <Button type="button" variant="outline" size="icon" onClick={() => onChange(addDays(date, -1))} aria-label="Previous day"><ChevronLeft /></Button>
            <Input type="date" value={date} max={today} onChange={(e) => e.target.value && onChange(e.target.value)} className="w-40" aria-label="Date" />
            <Button type="button" variant="outline" size="icon" disabled={date >= today} onClick={() => onChange(addDays(date, 1))} aria-label="Next day"><ChevronRight /></Button>
            {date !== today ? <Button type="button" variant="ghost" size="sm" onClick={() => onChange(today)}>Today</Button> : <span className="hidden px-2 text-small text-muted-foreground sm:inline">Today · {formatDate(date)}</span>}
        </div>
    );
}

export const STATUS_STYLE: Record<string, { label: string; short: string; on: string; dot: string }> = {
    present: { label: 'Present', short: 'P', on: 'border-success bg-success text-success-foreground', dot: 'bg-success' },
    absent: { label: 'Absent', short: 'A', on: 'border-destructive bg-destructive text-white', dot: 'bg-destructive' },
    late: { label: 'Late', short: 'L', on: 'border-warning bg-warning text-warning-foreground', dot: 'bg-warning' },
    leave: { label: 'Leave', short: 'Lv', on: 'border-info bg-info text-info-foreground', dot: 'bg-info' },
    half_day: { label: 'Half day', short: 'H', on: 'border-primary bg-primary text-primary-foreground', dot: 'bg-primary' },
};
