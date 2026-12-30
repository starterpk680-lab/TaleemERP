import { FileText, Image as ImageIcon, Loader2, Paperclip, Upload, X } from 'lucide-react';
import * as React from 'react';
import { Button } from '@/components/ui/button';
import { compressImage } from '@/lib/compress-image';
import { cn } from '@/lib/utils';

const formatSize = (b: number) => (b >= 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);

/** Plain words for an accept list: ".pdf,.jpg" → "PDF, JPG". */
function describe(accept?: string) {
    if (!accept) return 'Any file';
    const words = accept.split(',').map((a) => a.trim().toLowerCase()).map((a) => (a === 'image/*' ? 'photo' : a.startsWith('.') ? a.slice(1).toUpperCase() : a.includes('pdf') ? 'PDF' : a.startsWith('image/') ? a.slice(6).toUpperCase() : a.split('/').pop()?.toUpperCase() ?? a));
    return Array.from(new Set(words.map((w) => (w === 'JPEG' ? 'JPG' : w)))).join(', ');
}

function accepts(file: File, accept?: string) {
    if (!accept) return true;
    const name = file.name.toLowerCase();
    return accept.split(',').map((a) => a.trim().toLowerCase()).some((a) => (a.startsWith('.') ? name.endsWith(a) : a.endsWith('/*') ? file.type.startsWith(a.slice(0, -1)) : file.type === a));
}

type Props = {
    id?: string;
    accept?: string;
    multiple?: boolean;
    /** Most files allowed when multiple. */
    max?: number;
    files: File[];
    /** The new full list after a pick or a removal. */
    onFilesChange?: (files: File[]) => void;
    /** Take over picked files yourself (e.g. to shrink photos first); the list is then up to you. */
    onPick?: (picked: File[]) => void;
    /** Hide the built-in list when the page shows its own. */
    hideList?: boolean;
    disabled?: boolean;
    capture?: 'user' | 'environment';
    /** Shrink big photos before upload (keeps 2400 px so writing stays readable). Default on. */
    shrinkImages?: boolean;
    'aria-invalid'?: boolean;
    className?: string;
};

/**
 * A themed file chooser — tap to browse or drop a file — that replaces the browser's
 * plain "Choose file" button, and lists what was picked with its size.
 */
export function FilePicker({ id, accept, multiple, max = multiple ? 10 : 1, files, onFilesChange, onPick, hideList, disabled, capture, shrinkImages = true, className, ...rest }: Props) {
    const input = React.useRef<HTMLInputElement>(null);
    const [over, setOver] = React.useState(false);
    const [busy, setBusy] = React.useState(false);
    const full = multiple ? files.length >= max : false;
    const off = disabled || full || busy;

    const take = async (list: FileList | null) => {
        const picked = Array.from(list ?? []).filter((f) => accepts(f, accept));
        if (!picked.length) return;
        if (onPick) return onPick(picked);
        const room = multiple ? picked.slice(0, Math.max(0, max - files.length)) : picked.slice(0, 1);
        let ready = room;
        if (shrinkImages && room.some((f) => f.type.startsWith('image/'))) {
            setBusy(true);
            ready = await Promise.all(room.map((f) => compressImage(f)));
            setBusy(false);
        }
        onFilesChange?.(multiple ? [...files, ...ready] : ready);
    };

    return (
        <div className={cn('space-y-2', className)}>
            <label
                htmlFor={id}
                onDragOver={(e) => { if (off) return; e.preventDefault(); setOver(true); }}
                onDragLeave={() => setOver(false)}
                onDrop={(e) => { e.preventDefault(); setOver(false); if (!off) void take(e.dataTransfer.files); }}
                className={cn(
                    'flex items-center gap-3 rounded-lg border border-dashed border-input bg-card px-3 py-3 text-small transition-colors',
                    off ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:border-primary hover:bg-primary/5',
                    over && 'border-primary bg-primary/10',
                    rest['aria-invalid'] && 'border-destructive',
                    'has-[input:focus-visible]:border-ring has-[input:focus-visible]:ring-[3px] has-[input:focus-visible]:ring-ring/25',
                )}
            >
                <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary">{busy ? <Loader2 className="size-4 animate-spin" /> : <Upload className="size-4" />}</span>
                <span className="min-w-0 flex-1">
                    <span className="block font-medium text-foreground">{busy ? 'Preparing photo…' : full ? `Limit reached (${max})` : multiple ? (files.length ? 'Add more files' : 'Choose files') : files.length ? 'Choose a different file' : 'Choose a file'}</span>
                    <span className="block truncate text-xs text-muted-foreground">{describe(accept)}{multiple ? ` · up to ${max}` : ''} · tap to browse or drop here</span>
                </span>
                <input
                    ref={input}
                    id={id}
                    type="file"
                    className="sr-only"
                    accept={accept}
                    multiple={multiple}
                    capture={capture}
                    disabled={off}
                    aria-invalid={rest['aria-invalid']}
                    onChange={(e) => { void take(e.target.files); e.target.value = ''; }}
                />
            </label>
            {!hideList && files.length > 0 && (
                <ul className="space-y-1.5">
                    {files.map((f, i) => (
                        <li key={`${f.name}-${f.size}-${i}`} className="flex items-center gap-2 rounded-md border bg-card px-2.5 py-1.5 text-small">
                            {f.type.startsWith('image/') ? <ImageIcon className="size-4 shrink-0 text-muted-foreground" /> : f.type.includes('pdf') ? <FileText className="size-4 shrink-0 text-muted-foreground" /> : <Paperclip className="size-4 shrink-0 text-muted-foreground" />}
                            <span className="min-w-0 flex-1 truncate">{f.name}</span>
                            <span className="shrink-0 text-xs text-muted-foreground tabular-nums">{formatSize(f.size)}</span>
                            {onFilesChange && <Button type="button" size="icon-sm" variant="ghost" aria-label={`Remove ${f.name}`} onClick={() => onFilesChange(files.filter((_, j) => j !== i))}><X /></Button>}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
