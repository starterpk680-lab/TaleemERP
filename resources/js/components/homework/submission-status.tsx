import { cn } from '@/lib/utils';

export type SubmissionStatus = 'submitted' | 'resubmitted' | 'returned' | 'completed';
export type SubFile = { name: string; url: string; mime?: string };

const tone: Record<SubmissionStatus, string> = {
    submitted: 'border-primary/30 bg-primary/10 text-primary',
    resubmitted: 'border-primary/30 bg-primary/10 text-primary',
    returned: 'border-warning/40 bg-warning/10 text-amber-700',
    completed: 'border-success/30 bg-success/10 text-success',
};
const label: Record<SubmissionStatus, string> = { submitted: 'Handed in', resubmitted: 'Handed in again', returned: 'Returned for correction', completed: 'Completed' };

export function SubmissionChip({ status, className }: { status: SubmissionStatus; className?: string }) {
    return <span className={cn('inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium', tone[status], className)}>{label[status]}</span>;
}

/** Photos as thumbnails, other files as links. */
export function SubmissionFiles({ files }: { files: SubFile[] }) {
    if (!files.length) return null;
    return (
        <div className="flex flex-wrap gap-2">
            {files.map((f) => f.mime?.startsWith('image/')
                ? <a key={f.url} href={f.url} target="_blank" rel="noopener" title={f.name}><img src={f.url} alt={f.name} loading="lazy" className="size-20 rounded-md border object-cover" /></a>
                : <a key={f.url} href={f.url} target="_blank" rel="noopener" className="inline-flex items-center rounded-md border px-2 py-1 text-small text-primary hover:underline">{f.name}</a>)}
        </div>
    );
}
