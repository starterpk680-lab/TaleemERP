/*
 * Recharts for the homepage dashboard preview. SAMPLE DATA comes from the
 * server-rendered data-points attribute; this file is loaded lazily.
 */
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Legend, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';

type Point = Record<string, string | number>;

const axis = { tickLine: false, axisLine: false, tick: { fill: 'var(--muted-foreground)', fontSize: 11 } } as const;
const tooltip = {
    contentStyle: { background: 'var(--popover)', border: '1px solid var(--border)', borderRadius: 12, color: 'var(--popover-foreground)', fontSize: 12 },
    cursor: { fill: 'var(--muted)', opacity: 0.5 },
} as const;
const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function Finance({ data }: { data: Point[] }) {
    return (
        <ResponsiveContainer width="100%" height="100%">
            <AreaChart data={data} margin={{ top: 8, right: 8, left: -18, bottom: 0 }}>
                <defs>
                    <linearGradient id="g-collected" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor="var(--primary)" stopOpacity={0.35} />
                        <stop offset="100%" stopColor="var(--primary)" stopOpacity={0} />
                    </linearGradient>
                    <linearGradient id="g-pending" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor="var(--accent)" stopOpacity={0.35} />
                        <stop offset="100%" stopColor="var(--accent)" stopOpacity={0} />
                    </linearGradient>
                </defs>
                <CartesianGrid vertical={false} stroke="var(--border)" strokeDasharray="3 3" />
                <XAxis dataKey="month" {...axis} />
                <YAxis {...axis} width={40} />
                <Tooltip {...tooltip} formatter={(v) => `Rs ${v} lakh`} />
                <Legend iconType="circle" iconSize={8} wrapperStyle={{ fontSize: 12 }} />
                <Area type="monotone" dataKey="collected" name="Collected" stroke="var(--primary)" strokeWidth={2.5} fill="url(#g-collected)" isAnimationActive={!reduce} />
                <Area type="monotone" dataKey="pending" name="Pending" stroke="var(--accent)" strokeWidth={2} fill="url(#g-pending)" isAnimationActive={!reduce} />
            </AreaChart>
        </ResponsiveContainer>
    );
}

function Enrolment({ data }: { data: Point[] }) {
    return (
        <ResponsiveContainer width="100%" height="100%">
            <BarChart data={data} margin={{ top: 8, right: 8, left: -18, bottom: 0 }}>
                <CartesianGrid vertical={false} stroke="var(--border)" strokeDasharray="3 3" />
                <XAxis dataKey="class" {...axis} interval={0} />
                <YAxis {...axis} width={40} allowDecimals={false} />
                <Tooltip {...tooltip} formatter={(v) => `${v} students`} />
                <Bar dataKey="students" fill="var(--secondary)" radius={[6, 6, 0, 0]} maxBarSize={34} isAnimationActive={!reduce} />
            </BarChart>
        </ResponsiveContainer>
    );
}

function Attendance({ data }: { data: Point[] }) {
    const colors = ['var(--success)', 'var(--destructive)', 'var(--info)'];
    const total = data.reduce((s, d) => s + Number(d.value), 0);
    const present = Number(data[0]?.value ?? 0);
    return (
        <div className="relative h-full">
            <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                    <Pie data={data} dataKey="value" nameKey="name" innerRadius="58%" outerRadius="80%" paddingAngle={3} stroke="none" isAnimationActive={!reduce}>
                        {data.map((_, i) => (
                            <Cell key={i} fill={colors[i % colors.length]} />
                        ))}
                    </Pie>
                    <Tooltip {...tooltip} formatter={(v) => `${v} students`} />
                    <Legend iconType="circle" iconSize={8} wrapperStyle={{ fontSize: 12 }} />
                </PieChart>
            </ResponsiveContainer>
            <div className="pointer-events-none absolute inset-x-0 top-[38%] -translate-y-1/2 text-center">
                <p className="font-heading text-2xl font-bold">{Math.round((present / total) * 100)}%</p>
                <p className="text-[11px] text-muted-foreground">present</p>
            </div>
        </div>
    );
}

const charts = { finance: Finance, enrolment: Enrolment, attendance: Attendance } as const;

export function mountCharts(): void {
    document.querySelectorAll<HTMLElement>('[data-chart]').forEach((el) => {
        const Chart = charts[el.dataset.chart as keyof typeof charts];
        if (!Chart) return;
        const data = JSON.parse(el.dataset.points ?? '[]') as Point[];
        el.innerHTML = '';
        createRoot(el).render(
            <StrictMode>
                <Chart data={data} />
            </StrictMode>,
        );
    });
}
