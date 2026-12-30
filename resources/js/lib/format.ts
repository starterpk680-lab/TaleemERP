const TZ = 'Asia/Karachi';

export function formatNumber(value: number): string {
    return new Intl.NumberFormat('en-PK').format(value);
}

export function formatMoney(value: number, currency = 'PKR'): string {
    const amount = new Intl.NumberFormat('en-PK', { maximumFractionDigits: value % 1 === 0 ? 0 : 2 }).format(value);
    return currency === 'PKR' ? `Rs ${amount}` : `${currency} ${amount}`;
}

export function formatDate(iso: string | null | undefined, withTime = false): string {
    if (!iso) return '—';
    const d = new Date(iso);
    return new Intl.DateTimeFormat('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
        timeZone: TZ,
    }).format(d);
}

export function timeAgo(iso: string | null | undefined): string {
    if (!iso) return '';
    const seconds = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
    const rtf = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
    const steps: [number, Intl.RelativeTimeFormatUnit][] = [
        [60, 'second'],
        [60, 'minute'],
        [24, 'hour'],
        [7, 'day'],
        [4.35, 'week'],
        [12, 'month'],
        [Number.POSITIVE_INFINITY, 'year'],
    ];
    let value = seconds;
    for (const [size, unit] of steps) {
        if (Math.abs(value) < size) return rtf.format(-Math.round(value), unit);
        value /= size;
    }
    return '';
}

/** Humanise audit actions ("login_failed" → "Login failed"). */
export function humanize(value: string): string {
    const s = value.replace(/[_.-]+/g, ' ').trim();
    return s.charAt(0).toUpperCase() + s.slice(1);
}
