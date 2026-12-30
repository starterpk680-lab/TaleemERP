import { useEffect, useState } from 'react';
import TechText from '@/components/reactbits/TechText';

type Props = {
    text?: string;
    fontSize?: number;
    className?: string;
    /** Text colour; defaults to the current text colour. */
    color?: string;
    /** Colour of the dashed outlines; defaults to the brand primary token. */
    accentColor?: string;
    intro?: 'none' | 'type' | 'assemble' | 'metrics';
};

const readVar = (name: string, fallback: string) =>
    getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;

/**
 * Interactive TaleemERP wordmark (React Bits "Tech Text"): letters turn into
 * dashed vector outlines under the cursor and sweep by themselves on phones.
 * Colours and font come from the live design tokens.
 */
export default function BrandWordmark({ text = 'TaleemERP', fontSize = 140, className, color, accentColor, intro = 'assemble' }: Props) {
    const [ready, setReady] = useState<null | { font: string; accent: string }>(null);

    useEffect(() => {
        let alive = true;
        const font = readVar('--font-heading', "'Plus Jakarta Sans Variable', sans-serif");
        const accent = readVar('--primary', '#0b7a5c');
        // Canvas text needs the web font loaded first, or it draws in a fallback font.
        document.fonts.load(`700 ${fontSize}px ${font}`).catch(() => undefined).finally(() => {
            if (alive) setReady({ font, accent });
        });
        return () => {
            alive = false;
        };
    }, [fontSize]);

    if (!ready) return <div className={className} aria-label={text} role="img" />;

    return (
        <TechText
            text={text}
            fontFamily={ready.font}
            fontWeight={700}
            fontSize={fontSize}
            letterSpacing={-0.04}
            color={color ?? 'currentColor'}
            accentColor={accentColor ?? ready.accent}
            align="center"
            intro={intro}
            introDuration={1.8}
            labels={false}
            specks={10}
            className={className}
        />
    );
}
