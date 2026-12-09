/** WCAG 2.1 contrast helpers for the Appearance colour checker. */
const channel = (c: number) => {
    const s = c / 255;
    return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
};

export function luminance(hex: string): number {
    const h = hex.replace('#', '');
    const [r, g, b] = [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16));
    return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
}

export function contrast(a: string, b: string): number {
    const [la, lb] = [luminance(a) + 0.05, luminance(b) + 0.05];
    return Math.round((Math.max(la, lb) / Math.min(la, lb)) * 100) / 100;
}

/** Same rule the server uses to pick text colour on a filled background. */
export const onColor = (hex: string, dark = '#0b1220') => (luminance(hex) > 0.42 ? dark : '#ffffff');
