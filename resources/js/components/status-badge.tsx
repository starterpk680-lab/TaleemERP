import { cn } from '@/lib/utils';

const tones: Record<string, string> = {
    success: 'border-success/25 bg-success/10 text-success',
    warning: 'border-warning/30 bg-warning/10 text-amber-700 dark:text-warning',
    danger: 'border-destructive/25 bg-destructive/10 text-destructive',
    info: 'border-info/25 bg-info/10 text-info',
    primary: 'border-primary/25 bg-primary/10 text-primary',
    neutral: 'border-border bg-muted text-muted-foreground',
};

const map: Record<string, [string, keyof typeof tones]> = {
    // subscription
    trial: ['Trial', 'info'],
    active: ['Active', 'success'],
    expiring: ['Expiring', 'warning'],
    grace: ['Grace (read-only)', 'danger'],
    locked: ['Locked', 'danger'],
    suspended: ['Suspended', 'danger'],
    closed: ['Closed', 'neutral'],
    // applications
    pending: ['Pending', 'warning'],
    approved: ['Approved', 'success'],
    rejected: ['Rejected', 'danger'],
    // payments
    submitted: ['Awaiting review', 'warning'],
    // quotations
    new: ['New', 'primary'],
    contacted: ['Contacted', 'info'],
    accepted: ['Accepted', 'success'],
    // subscription period types
    paid: ['Paid', 'success'],
    manual: ['Manual', 'neutral'],
    inactive: ['Inactive', 'neutral'],
    // students
    withdrawn: ['Withdrawn', 'danger'],
    transferred: ['Transferred', 'info'],
    graduated: ['Graduated', 'primary'],
    // fees
    unpaid: ['Unpaid', 'neutral'],
    partial: ['Partly paid', 'warning'],
    overdue: ['Overdue', 'danger'],
    cancelled: ['Cancelled', 'neutral'],
    reversed: ['Reversed', 'danger'],
    valid: ['Valid', 'success'],
    // exams
    draft: ['Draft', 'warning'],
    final: ['Final', 'success'],
    published: ['Published', 'success'],
    pass: ['Pass', 'success'],
    fail: ['Fail', 'danger'],
    incomplete: ['Incomplete', 'neutral'],
};

export function StatusBadge({ status, label, className }: { status: string; label?: string; className?: string }) {
    const [text, tone] = map[status] ?? [status, 'neutral'];
    return (
        <span className={cn('inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11.5px] font-medium whitespace-nowrap', tones[tone], className)}>
            <span className="size-1.5 rounded-full bg-current opacity-80" aria-hidden />
            {label ?? text}
        </span>
    );
}
