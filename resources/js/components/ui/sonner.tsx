import { Toaster as Sonner, type ToasterProps } from 'sonner';
import { useAppearance } from '@/hooks/use-appearance';
import { useIsMobile } from '@/hooks/use-mobile';

function Toaster(props: ToasterProps) {
    const { resolvedAppearance } = useAppearance();
    const isMobile = useIsMobile();

    return (
        <Sonner
            theme={resolvedAppearance}
            position={isMobile ? 'top-center' : 'top-right'}
            richColors
            closeButton
            duration={4500}
            toastOptions={{ classNames: { toast: 'font-sans !rounded-xl !shadow-xl', title: '!font-medium' } }}
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                    '--border-radius': 'calc(var(--radius) + 2px)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
