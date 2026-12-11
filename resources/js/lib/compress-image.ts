/**
 * Makes a photo smaller before upload while keeping writing readable.
 * - Longest side 2400 px: a full A4 page at about 200 dpi, so small print and
 *   handwriting stay sharp. A phone screenshot (1080×2400) keeps its full size.
 * - Camera photos become JPEG at quality 0.82.
 * - Screenshots and other PNGs stay PNG (sharp text, no JPEG smudges) unless that
 *   would be too big; then JPEG is used.
 * - Files under 400 KB, and anything that is not a picture (PDFs), are sent as they are.
 */
export async function compressImage(file: File, maxSide = 2400, quality = 0.82): Promise<File> {
    if (!file.type.startsWith('image/') || file.type === 'image/gif' || file.size < 400 * 1024) return file;
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' } as ImageBitmapOptions);
        const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        const ctx = canvas.getContext('2d');
        if (ctx) {
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        }
        bitmap.close();
        const encode = (type: string, q?: number) => new Promise<Blob | null>((ok) => canvas.toBlob(ok, type, q));
        const base = file.name.replace(/\.[^.]+$/, '');
        if (file.type === 'image/png') {
            const png = await encode('image/png');
            if (png && png.size <= 3 * 1024 * 1024) return png.size < file.size ? new File([png], `${base}.png`, { type: 'image/png' }) : file;
        }
        const blob = await encode('image/jpeg', quality);
        if (!blob || blob.size >= file.size) return file;
        return new File([blob], `${base}.jpg`, { type: 'image/jpeg' });
    } catch {
        return file;
    }
}

export const formatBytes = (n: number) => (n < 1024 * 1024 ? `${Math.max(1, Math.round(n / 1024))} KB` : `${(n / 1048576).toFixed(1)} MB`);
