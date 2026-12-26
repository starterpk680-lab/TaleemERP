import { useEffect, useRef, useState } from 'react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';

type Series = { key: string; label: string; color?: string };

type Props<T extends Record<string, unknown>> = {
    data: T[];
    xKey: keyof T & string;
    series: Series[];
    height?: number;
    valueFormatter?: (v: number) => string;
};

/**
 * Bar thickness adapts to the container width and number of bars:
 *   barSize = clamp(8, (width / bars) × 0.55, 48)
 * recalculated on every resize, so bars look right on phones and desktops.
 */
export function ResponsiveBarChart<T extends Record<string, unknown>>({ data, xKey, series, height = 260, valueFormatter = (v) => String(v) }: Props<T>) {
    const ref = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(0);

    useEffect(() => {
        if (!ref.current) return;
        const observer = new ResizeObserver(([entry]) => setWidth(entry.contentRect.width));
        observer.observe(ref.current);
        return () => observer.disconnect();
    }, []);

    const slots = Math.max(1, data.length * series.length);
    const barSize = Math.max(8, Math.min(48, ((width || 320) / slots) * 0.55));
    const palette = ['var(--chart-1)', 'var(--chart-2)', 'var(--chart-3)', 'var(--chart-4)', 'var(--chart-5)'];

    return (
        <div ref={ref} style={{ height }} className="w-full">
            <ResponsiveContainer width="100%" height="100%">
                <BarChart data={data} margin={{ top: 8, right: 8, left: -16, bottom: 0 }} barGap={4}>
                    <CartesianGrid vertical={false} stroke="var(--border)" strokeDasharray="3 3" />
                    <XAxis dataKey={xKey as never} tickLine={false} axisLine={false} tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }} interval="preserveStartEnd" />
                    <YAxis allowDecimals={false} tickLine={false} axisLine={false} tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }} width={44} tickFormatter={(v: number) => valueFormatter(v)} />
                    <Tooltip
                        cursor={{ fill: 'var(--muted)', opacity: 0.6 }}
                        contentStyle={{ background: 'var(--popover)', border: '1px solid var(--border)', borderRadius: 12, color: 'var(--popover-foreground)', boxShadow: '0 10px 30px -10px rgb(0 0 0 / 0.25)' }}
                        formatter={(v) => valueFormatter(Number(v))}
                    />
                    {series.map((s, i) => (
                        <Bar key={s.key} dataKey={s.key} name={s.label} fill={s.color ?? palette[i % palette.length]} radius={[6, 6, 0, 0]} barSize={barSize} animationDuration={700} />
                    ))}
                </BarChart>
            </ResponsiveContainer>
        </div>
    );
}
