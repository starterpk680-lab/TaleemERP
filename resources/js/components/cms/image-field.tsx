import { ImagePlus, Loader2, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { uploadFile } from '@/lib/http';

/** Upload/preview/remove an image; the value is the stored file's uuid. */
export function ImageField({
    value,
    url,
    onChange,
    uploadUrl = '/admin/website/media',
    hint = 'JPG, PNG or WebP, up to 3 MB.',
    accept = 'image/png,image/jpeg,image/webp',
    id,
    previewClassName = 'h-36 w-full object-cover',
}: {
    value: string | null;
    url?: string | null;
    onChange: (uuid: string | null, url: string | null) => void;
    uploadUrl?: string;
    hint?: string;
    accept?: string;
    id?: string;
    previewClassName?: string;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);

    const pick = async (file: File | undefined) => {
        if (!file) return;
        setBusy(true);
        try {
            const res = await uploadFile(uploadUrl, file);
            onChange(res.uuid, res.url);
        } catch (e) {
            toast.error((e as Error).message);
        } finally {
            setBusy(false);
            if (input.current) input.current.value = '';
        }
    };

    return (
        <div className="space-y-2">
            {value && url ? (
                <div className="group relative overflow-hidden rounded-lg border bg-muted">
                    <img src={url} alt="" className={previewClassName} />
                    <div className="absolute inset-x-0 bottom-0 flex justify-end gap-2 bg-gradient-to-t from-black/60 to-transparent p-2">
                        <Button type="button" size="sm" variant="secondary" onClick={() => input.current?.click()} disabled={busy}>
                            {busy ? <Loader2 className="animate-spin" /> : <ImagePlus />} Replace
                        </Button>
                        <Button type="button" size="sm" variant="destructive" onClick={() => onChange(null, null)} aria-label="Remove image">
                            <Trash2 />
                        </Button>
                    </div>
                </div>
            ) : (
                <button
                    id={id}
                    type="button"
                    onClick={() => input.current?.click()}
                    disabled={busy}
                    className="flex w-full items-center justify-center gap-2 rounded-lg border border-dashed p-5 text-small text-muted-foreground transition-colors hover:border-primary hover:bg-primary/5 hover:text-primary"
                >
                    {busy ? <Loader2 className="size-4 animate-spin" /> : <ImagePlus className="size-4" />} {busy ? 'Uploading…' : 'Upload image'}
                </button>
            )}
            <input ref={input} type="file" accept={accept} className="sr-only" tabIndex={-1} onChange={(e) => pick(e.target.files?.[0])} />
            <p className="text-[12px] text-muted-foreground">{hint}</p>
        </div>
    );
}
