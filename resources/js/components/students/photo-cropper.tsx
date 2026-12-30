import { Camera, ZoomIn } from 'lucide-react';
import { useEffect, useRef, useState, type PointerEvent as RPointerEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

const FRAME_W = 240;
const FRAME_H = 300; // 4:5 passport-style
const OUT_W = 480;
const OUT_H = 600;

/**
 * Choose a photo, drag/zoom to frame the face, and get back a compressed JPEG
 * (480×600, ~60–120 KB) — phone photos are often 4–8 MB.
 */
export function PhotoPicker({ value, onChange, label = 'Photo', compact = false }: { value: string | null; onChange: (file: File, preview: string) => void; label?: string; compact?: boolean }) {
    const input = useRef<HTMLInputElement>(null);
    const [src, setSrc] = useState<string | null>(null);
    const [img, setImg] = useState<HTMLImageElement | null>(null);
    const [zoom, setZoom] = useState(1);
    const [pos, setPos] = useState({ x: 0, y: 0 });
    const drag = useRef<{ x: number; y: number; px: number; py: number } | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (!src) return;
        const i = new Image();
        i.onload = () => {
            const b = Math.max(FRAME_W / i.width, FRAME_H / i.height);
            setImg(i);
            setZoom(1);
            setPos({ x: (FRAME_W - i.width * b) / 2, y: (FRAME_H - i.height * b) / 2 });
        };
        i.onerror = () => { setError('This file is not an image we can read. Use a JPG or PNG photo.'); setSrc(null); };
        i.src = src;
    }, [src]);

    const base = img ? Math.max(FRAME_W / img.width, FRAME_H / img.height) : 1;
    const scale = base * zoom;
    const w = img ? img.width * scale : 0;
    const h = img ? img.height * scale : 0;
    const clamp = (p: { x: number; y: number }) => ({ x: Math.min(0, Math.max(FRAME_W - w, p.x)), y: Math.min(0, Math.max(FRAME_H - h, p.y)) });
    const at = clamp(pos);

    const pick = (f: File | undefined) => {
        setError(null);
        if (!f) return;
        if (!f.type.startsWith('image/')) return setError('Choose a photo (JPG or PNG).');
        if (f.size > 15 * 1024 * 1024) return setError('This photo is larger than 15 MB.');
        const r = new FileReader();
        r.onload = () => setSrc(String(r.result));
        r.readAsDataURL(f);
    };

    const down = (e: RPointerEvent) => { (e.target as Element).setPointerCapture(e.pointerId); drag.current = { x: e.clientX, y: e.clientY, px: at.x, py: at.y }; };
    const move = (e: RPointerEvent) => { if (drag.current) setPos(clamp({ x: drag.current.px + e.clientX - drag.current.x, y: drag.current.py + e.clientY - drag.current.y })); };
    const up = () => { drag.current = null; };

    const save = () => {
        if (!img) return;
        const canvas = document.createElement('canvas');
        canvas.width = OUT_W;
        canvas.height = OUT_H;
        const ctx = canvas.getContext('2d')!;
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, OUT_W, OUT_H);
        const k = OUT_W / FRAME_W;
        ctx.drawImage(img, at.x * k, at.y * k, w * k, h * k);
        canvas.toBlob((blob) => {
            if (!blob) return;
            const file = new File([blob], 'photo.jpg', { type: 'image/jpeg' });
            onChange(file, canvas.toDataURL('image/jpeg', 0.8));
            setSrc(null);
            setImg(null);
        }, 'image/jpeg', 0.82);
    };

    return (
        <div className={compact ? 'flex shrink-0 flex-col items-center gap-1.5' : 'flex items-center gap-4'}>
            {value ? <img src={value} alt="" className="h-25 w-20 rounded-lg border object-cover" /> : <div className="flex h-25 w-20 items-center justify-center rounded-lg border border-dashed bg-muted/40 text-muted-foreground"><Camera className="size-6" /></div>}
            {compact ? (
                <>
                    <button type="button" className="text-small text-primary hover:underline" onClick={() => input.current?.click()}>{value ? 'Change' : 'Add photo'}</button>
                    {error && <p className="max-w-32 text-center text-small text-destructive">{error}</p>}
                </>
            ) : (
                <div className="space-y-1">
                    <Button type="button" variant="outline" size="sm" onClick={() => input.current?.click()}><Camera /> {value ? 'Change photo' : `Add ${label.toLowerCase()}`}</Button>
                    <p className="text-small text-muted-foreground">Passport-style photo. It is cropped and compressed before upload.</p>
                    {error && <p className="text-small text-destructive">{error}</p>}
                </div>
            )}
            <input ref={input} type="file" accept="image/*" capture="environment" className="hidden" onChange={(e) => { pick(e.target.files?.[0]); e.target.value = ''; }} />

            <Dialog open={!!img} onOpenChange={(o) => !o && (setSrc(null), setImg(null))}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader><DialogTitle>Frame the photo</DialogTitle><DialogDescription>Drag to move. Use the slider to zoom so the face fills the frame.</DialogDescription></DialogHeader>
                    <div className="mx-auto overflow-hidden rounded-lg border bg-muted touch-none select-none" style={{ width: FRAME_W, height: FRAME_H, cursor: 'grab' }} onPointerDown={down} onPointerMove={move} onPointerUp={up} onPointerCancel={up}>
                        {img && <img src={img.src} alt="" draggable={false} style={{ width: w, height: h, transform: `translate(${at.x}px, ${at.y}px)`, maxWidth: 'none' }} />}
                    </div>
                    <label className="flex items-center gap-3 text-small"><ZoomIn className="size-4 text-muted-foreground" /><input type="range" min={1} max={3} step={0.01} value={zoom} onChange={(e) => {
                        // Zoom around the frame centre.
                        const z = Number(e.target.value);
                        const r = z / zoom;
                        setPos({ x: FRAME_W / 2 - (FRAME_W / 2 - at.x) * r, y: FRAME_H / 2 - (FRAME_H / 2 - at.y) * r });
                        setZoom(z);
                    }} className="w-full accent-[var(--primary)]" aria-label="Zoom" /></label>
                    <DialogFooter><Button type="button" variant="outline" onClick={() => (setSrc(null), setImg(null))}>Cancel</Button><Button type="button" onClick={save}>Use photo</Button></DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
