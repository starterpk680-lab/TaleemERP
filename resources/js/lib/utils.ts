import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

/**
 * Our own type sizes (app.css) are font sizes. Without telling tailwind-merge,
 * it treats `text-small` as a colour and silently drops `text-primary-foreground`
 * next to it — small green buttons ended up with dark text.
 */
const twMerge = extendTailwindMerge({
    extend: {
        classGroups: {
            'font-size': [{ text: ['small', 'table', 'button', 'h1', 'h2', 'h3', 'h4'] }],
        },
    },
});

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}
