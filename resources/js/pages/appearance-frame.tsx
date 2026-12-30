import { Head } from '@inertiajs/react';
import { Bell, CalendarCheck, GraduationCap, LayoutDashboard, Search, Settings, Users, Wallet } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ResponsiveBarChart } from '@/components/charts/responsive-bar-chart';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';

type Message = { type: 'taleem-appearance'; css: string; attrs: Record<string, string>; mode: 'light' | 'dark'; view: 'dashboard' | 'website' };

const chart = [
    { month: 'Jul', collected: 182, pending: 34 },
    { month: 'Aug', collected: 205, pending: 28 },
    { month: 'Sep', collected: 198, pending: 31 },
    { month: 'Oct', collected: 224, pending: 22 },
    { month: 'Nov', collected: 236, pending: 19 },
    { month: 'Dec', collected: 241, pending: 17 },
];

/**
 * Live preview used inside Appearance settings (in an iframe so the draft
 * tokens never affect the editor itself). All figures are sample data.
 */
export default function AppearanceFrame({ brand }: { brand: { on_light: string | null; on_dark: string | null } }) {
    const [view, setView] = useState<'dashboard' | 'website'>('dashboard');

    useEffect(() => {
        const onMessage = (e: MessageEvent<Message>) => {
            if (e.origin !== window.location.origin || e.data?.type !== 'taleem-appearance') return;
            const style = document.getElementById('taleem-tokens');
            if (style) style.textContent = e.data.css;
            const root = document.documentElement;
            Object.entries(e.data.attrs).forEach(([k, v]) => root.setAttribute(k, v));
            root.classList.toggle('dark', e.data.mode === 'dark');
            setView(e.data.view);
        };
        window.addEventListener('message', onMessage);
        window.parent.postMessage({ type: 'taleem-appearance-ready' }, window.location.origin);
        return () => window.removeEventListener('message', onMessage);
    }, []);

    const nav = [
        { icon: LayoutDashboard, label: 'Dashboard', active: true },
        { icon: GraduationCap, label: 'Students' },
        { icon: CalendarCheck, label: 'Attendance' },
        { icon: Wallet, label: 'Fees' },
        { icon: Users, label: 'Staff' },
        { icon: Settings, label: 'Settings' },
    ];

    if (view === 'website') {
        return (
            <div className="min-h-dvh bg-background font-[family-name:var(--font-body)] text-foreground">
                <Head title="Preview" />
                <header className="flex items-center justify-between border-b bg-[var(--header)] px-6 py-4 text-[var(--header-foreground)]">
                    {brand.on_light ? <img src={brand.on_light} alt="" className="h-8" /> : <span className="font-heading text-lg font-bold">Taleem<span className="text-primary">ERP</span></span>}
                    <nav className="hidden gap-6 text-small text-muted-foreground sm:flex"><span>Features</span><span>Solutions</span><span>Pricing</span><span>Contact</span></nav>
                    <Button size="sm">Get Started</Button>
                </header>
                <section className="relative overflow-hidden px-6 py-16 text-center">
                    <div className="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_50%_at_50%_0%,color-mix(in_oklab,var(--primary)_18%,transparent),transparent)]" />
                    <p className="relative text-small font-semibold tracking-wide text-primary uppercase">For schools & academies</p>
                    <h1 className="relative mx-auto mt-3 max-w-2xl font-heading text-4xl leading-tight font-bold tracking-tight">Everything your school needs. <span className="text-primary">All in one simple system.</span></h1>
                    <p className="relative mx-auto mt-4 max-w-xl text-muted-foreground">Admissions, attendance, fees, examinations and payroll in one organised platform.</p>
                    <div className="relative mt-7 flex justify-center gap-3"><Button size="lg">Get Started</Button><Button size="lg" variant="outline">Explore features</Button></div>
                </section>
                <section className="grid gap-4 px-6 pb-12 sm:grid-cols-3">
                    {[['Student records', 'One complete profile for every student.'], ['Individual fees', 'Each student keeps their own fee plan.'], ['Exams & results', 'Marks, grades and report cards.']].map(([t, d]) => (
                        <div key={t} className="surface-card p-5">
                            <span className="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary"><GraduationCap className="size-5" /></span>
                            <h3 className="mt-4 font-heading font-semibold">{t}</h3>
                            <p className="mt-1 text-small text-muted-foreground">{d}</p>
                        </div>
                    ))}
                </section>
                <section className="mx-6 mb-10 rounded-2xl bg-sidebar p-8 text-center text-sidebar-foreground">
                    <h2 className="font-heading text-2xl font-bold text-white">Bring your school into one system.</h2>
                    <div className="mt-5 flex justify-center gap-3"><Button className="bg-white text-slate-900 hover:bg-white/90">Get Started</Button><Button variant="outline" className="border-white/30 bg-transparent text-white hover:bg-white/10">Contact us</Button></div>
                </section>
            </div>
        );
    }

    return (
        <div className="flex min-h-dvh bg-background font-[family-name:var(--font-dashboard)] text-foreground">
            <Head title="Preview" />
            <aside className="hidden w-56 shrink-0 flex-col bg-sidebar p-3 text-sidebar-foreground sm:flex">
                <div className="px-2 py-2">{brand.on_dark ? <img src={brand.on_dark} alt="" className="h-8" /> : <span className="font-heading text-lg font-bold text-white">Taleem<span className="text-primary">ERP</span></span>}</div>
                <nav className="mt-4 space-y-1">
                    {nav.map((n) => (
                        <span key={n.label} className={cn('flex items-center gap-3 rounded-lg px-3 py-2 text-small', n.active ? 'bg-sidebar-primary text-sidebar-primary-foreground' : 'hover:bg-sidebar-accent')}>
                            <n.icon className="size-4" /> {n.label}
                        </span>
                    ))}
                </nav>
            </aside>
            <div className="min-w-0 flex-1">
                <header className="flex items-center gap-3 border-b bg-[var(--header)] px-5 py-3 text-[var(--header-foreground)]">
                    <div className="relative max-w-xs flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input placeholder="Search students…" className="pl-9" />
                    </div>
                    <Bell className="ml-auto size-5 text-muted-foreground" />
                    <span className="flex size-8 items-center justify-center rounded-full bg-primary text-small font-semibold text-primary-foreground">AK</span>
                </header>
                <main className="space-y-5 p-5">
                    <div>
                        <h1 className="text-h2 font-heading">Dashboard</h1>
                        <p className="text-muted-foreground">Al-Noor Public School · sample data</p>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {[['Students', '486', 'primary'], ['Present today', '452', 'success'], ['Fees collected', 'Rs 241k', 'secondary'], ['Pending', 'Rs 17k', 'danger']].map(([l, v, t]) => (
                            <div key={l} className="surface-card p-4">
                                <p className="text-small text-muted-foreground">{l}</p>
                                <p className={cn('mt-1 font-heading text-2xl font-bold', t === 'success' && 'text-success', t === 'danger' && 'text-destructive', t === 'secondary' && 'text-secondary', t === 'primary' && 'text-primary')}>{v}</p>
                            </div>
                        ))}
                    </div>
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-5 lg:grid-cols-5">
                        <section className="surface-card p-4 lg:col-span-3">
                            <h2 className="mb-2 text-h4 font-heading">Fee collection</h2>
                            <ResponsiveBarChart data={chart} xKey="month" height={200} series={[{ key: 'collected', label: 'Collected (k)' }, { key: 'pending', label: 'Pending (k)' }]} />
                        </section>
                        <section className="surface-card space-y-4 p-4 lg:col-span-2">
                            <h2 className="text-h4 font-heading">Quick form</h2>
                            <div className="grid gap-1.5"><Label htmlFor="pf_name">Student name</Label><Input id="pf_name" defaultValue="Ayesha Khan" /></div>
                            <label className="flex items-center gap-2 text-small"><Checkbox defaultChecked /> Send SMS to guardian</label>
                            <label className="flex items-center justify-between text-small">Late fee <Switch defaultChecked /></label>
                            <div className="flex flex-wrap gap-2"><Button>Save</Button><Button variant="outline">Cancel</Button><Button variant="destructive" size="sm">Delete</Button></div>
                        </section>
                    </div>
                    <section className="surface-card overflow-hidden">
                        <table className="w-full text-table">
                            <thead className="bg-muted/60 text-left text-muted-foreground"><tr><th className="px-4 py-2.5 font-medium">Student</th><th className="px-4 py-2.5 font-medium">Class</th><th className="px-4 py-2.5 font-medium">Fee</th><th className="px-4 py-2.5 font-medium">Status</th></tr></thead>
                            <tbody className="divide-y">
                                {[['Ahmed Raza', '5-A', 'Rs 2,500', 'paid'], ['Fatima Noor', '7-B', 'Rs 3,000', 'partial'], ['Bilal Ahmed', '9-A', 'Rs 3,500', 'unpaid']].map(([n, c, f, s]) => (
                                    <tr key={n}><td className="px-4 py-2.5 font-medium">{n}</td><td className="px-4 py-2.5">{c}</td><td className="px-4 py-2.5 tabular-nums">{f}</td><td className="px-4 py-2.5"><StatusBadge status={s === 'paid' ? 'active' : s === 'partial' ? 'expiring' : 'rejected'} label={s === 'paid' ? 'Paid' : s === 'partial' ? 'Partly paid' : 'Unpaid'} /></td></tr>
                                ))}
                            </tbody>
                        </table>
                    </section>
                </main>
            </div>
        </div>
    );
}
