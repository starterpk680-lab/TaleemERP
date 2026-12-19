import { usePage } from '@inertiajs/react';
import { m } from 'motion/react';
import { BookOpenCheck, ShieldCheck, Smartphone } from 'lucide-react';
import { lazy, Suspense, type ReactNode } from 'react';
import { Logo, LogoMark } from '@/components/brand/logo';
import { ThemeToggle } from '@/components/shell/theme-toggle';
import { useFlashToast } from '@/hooks/use-flash-toast';

const BrandWordmark = lazy(() => import('@/components/brand/brand-wordmark'));

const points = [
    { icon: BookOpenCheck, title: 'One place for your whole school', text: 'Students, fees, attendance, exams and staff — connected.' },
    { icon: Smartphone, title: 'Works on every phone', text: 'Mark attendance or collect fees from any device.' },
    { icon: ShieldCheck, title: 'Your data stays yours', text: 'Every school is fully isolated and every action is audited.' },
];

export default function AuthLayout({ children }: { children: ReactNode }) {
    useFlashToast();
    const { tenant } = usePage().props;

    return (
        <div className="grid min-h-dvh grid-cols-[minmax(0,1fr)] lg:grid-cols-[1.05fr_1fr]">
            <aside className="relative hidden overflow-hidden bg-sidebar text-sidebar-foreground lg:flex lg:flex-col lg:justify-between lg:p-12">
                <div className="bg-grid pointer-events-none absolute inset-0 opacity-[0.08]" />
                <div className="pointer-events-none absolute -top-32 -left-24 size-[28rem] rounded-full bg-primary/40 blur-[120px]" />
                <div className="pointer-events-none absolute -right-24 -bottom-40 size-[26rem] rounded-full bg-secondary/30 blur-[120px]" />

                <a href="/" className="relative z-10 w-fit text-white">
                    <Logo onDark />
                </a>

                <div className="relative z-10 -mx-6 h-36 text-white xl:h-44">
                    <Suspense fallback={null}>
                        <BrandWordmark className="h-full w-full" fontSize={120} color="#ffffff" />
                    </Suspense>
                </div>

                <div className="relative z-10 max-w-md space-y-8">
                    <m.h2 initial={{ opacity: 0, y: 12 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.5 }} className="text-h2 font-heading leading-tight text-white">
                        Run your school with <span className="text-accent">clarity</span>, not paperwork.
                    </m.h2>
                    <ul className="space-y-5">
                        {points.map((p, i) => (
                            <m.li key={p.title} initial={{ opacity: 0, x: -10 }} animate={{ opacity: 1, x: 0 }} transition={{ delay: 0.15 + i * 0.08, duration: 0.4 }} className="flex gap-4">
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white/10 text-white ring-1 ring-white/10">
                                    <p.icon className="size-5" />
                                </span>
                                <span>
                                    <span className="block font-medium text-white">{p.title}</span>
                                    <span className="text-small text-sidebar-foreground/80">{p.text}</span>
                                </span>
                            </m.li>
                        ))}
                    </ul>
                </div>

                <p className="relative z-10 text-small text-sidebar-foreground/60">© {new Date().getFullYear()} TaleemERP · Built for schools & academies in Pakistan</p>
            </aside>

            <main className="relative flex flex-col px-5 py-6 sm:px-10">
                <div className="flex items-center justify-between">
                    <a href="/" className="lg:invisible">
                        <Logo />
                    </a>
                    <ThemeToggle />
                </div>
                <div className="flex flex-1 items-center justify-center py-10">
                    <m.div initial={{ opacity: 0, y: 14 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.35, ease: [0.22, 1, 0.36, 1] }} className="w-full max-w-[400px]">
                        {tenant && (
                            <div className="mb-6 flex items-center gap-3 rounded-xl border bg-card p-3">
                                {tenant.logo_url ? <img src={tenant.logo_url} alt="" className="size-10 rounded-lg object-cover" /> : <LogoMark className="size-10" />}
                                <div className="min-w-0">
                                    <p className="truncate font-medium">{tenant.name}</p>
                                    <p className="text-small text-muted-foreground">School sign-in</p>
                                </div>
                            </div>
                        )}
                        {children}
                    </m.div>
                </div>
            </main>
        </div>
    );
}
