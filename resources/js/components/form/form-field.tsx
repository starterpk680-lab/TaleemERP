import { AnimatePresence, m } from 'motion/react';
import type { ReactNode } from 'react';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type Props = {
    label: string;
    htmlFor: string;
    error?: string;
    hint?: ReactNode;
    required?: boolean;
    children: ReactNode;
    className?: string;
    labelAside?: ReactNode;
};

/** Label + control + animated validation message. */
export function FormField({ label, htmlFor, error, hint, required, children, className, labelAside }: Props) {
    return (
        <div className={cn('grid gap-1.5', className)}>
            <div className="flex items-center justify-between gap-2">
                <Label htmlFor={htmlFor} className="text-small font-medium">
                    {label}
                    {required && <span className="ml-0.5 text-destructive">*</span>}
                </Label>
                {labelAside}
            </div>
            {children}
            <AnimatePresence initial={false} mode="wait">
                {error ? (
                    <m.p
                        key="error"
                        role="alert"
                        id={`${htmlFor}-error`}
                        initial={{ opacity: 0, height: 0, y: -4 }}
                        animate={{ opacity: 1, height: 'auto', y: 0 }}
                        exit={{ opacity: 0, height: 0 }}
                        transition={{ duration: 0.16 }}
                        className="text-small text-destructive"
                    >
                        {error}
                    </m.p>
                ) : hint ? (
                    <m.p key="hint" initial={{ opacity: 0 }} animate={{ opacity: 1 }} className="text-small text-muted-foreground">
                        {hint}
                    </m.p>
                ) : null}
            </AnimatePresence>
        </div>
    );
}
