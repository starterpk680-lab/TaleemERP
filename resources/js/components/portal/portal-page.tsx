import { Head, Link, router, usePage } from '@inertiajs/react';
import { Award, CalendarDays, ChevronDown, ClipboardCheck, House, NotebookPen, NotebookText, Wallet } from 'lucide-react';
import type { ReactNode } from 'react';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

export type Child = { id: number; name: string; admission_no: string; class: string | null; photo: string | null; status: string };
export type PortalProps = { portal: { children: Child[]; child: Child | null; modules: { fees: boolean; exams: boolean; homework: boolean; notices: boolean; events: boolean } } };

const initials = (n: string) => n.split(/\s+/).map((p) => p[0]).slice(0, 2).join('').toUpperCase();

export function ChildAvatar({ child, className }: { child: Child; className?: string }) {
    return child.photo ? <img src={child.photo} alt="" className={cn('size-10 rounded-full object-cover', className)} /> : <span className={cn('flex size-10 items-center justify-center rounded-full bg-primary/15 text-small font-semibold text-primary', className)}>{initials(child.name)}</span>;
}

/** Child switcher: parents with more than one child pick whose records to see. */
export function ChildSwitcher() {
    const { portal } = usePage<PortalProps>().props;
    const child = portal?.child;
    if (!child) return null;
    const many = portal.children.length > 1;
    const body = (
        <span className="flex min-w-0 items-center gap-3 text-left">
            <ChildAvatar child={child} />
            <span className="min-w-0"><span className="block truncate font-semibold">{child.name}</span><span className="block truncate text-xs text-muted-foreground">{[child.class, child.admission_no].filter(Boolean).join(' · ')}</span></span>
            {many && <ChevronDown className="ml-auto size-4 shrink-0 text-muted-foreground" />}
        </span>
    );
    if (!many) return <div className="rounded-xl border bg-card p-3">{body}</div>;
    return (
        <DropdownMenu>
            <DropdownMenuTrigger className="w-full rounded-xl border bg-card p-3 hover:bg-muted/40 sm:w-80" aria-label="Choose child">{body}</DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-[var(--radix-dropdown-menu-trigger-width)] min-w-64">
                {portal.children.map((c) => (
                    <DropdownMenuItem key={c.id} onSelect={() => router.get(window.location.pathname, { child: c.id }, { preserveScroll: true })} className={cn('gap-3 py-2', c.id === child.id && 'bg-muted')}>
                        <ChildAvatar child={c} className="size-8" />
                        <span><span className="block font-medium">{c.name}</span><span className="block text-xs text-muted-foreground">{c.class ?? c.status}</span></span>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function PortalPage({ title, description, actions, children, switcher = true }: { title: string; description?: ReactNode; actions?: ReactNode; children: ReactNode; switcher?: boolean }) {
    const { tenant } = usePage().props;
    useBreadcrumbs([{ title: tenant?.name ?? 'Portal' }, { title }]);
    return (
        <>
            <Head title={title} />
            <div className="mx-auto max-w-4xl space-y-5 pb-20 lg:pb-0">
                {switcher && <ChildSwitcher />}
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <div><h1 className="text-h2 font-semibold">{title}</h1>{description && <p className="text-small text-muted-foreground">{description}</p>}</div>
                    {actions}
                </div>
                {children}
            </div>
        </>
    );
}

/** Mobile bottom tab bar for students and parents. */
export function PortalBottomNav() {
    const { tenant } = usePage().props;
    const page = usePage();
    const slug = tenant?.slug ?? '';
    const mods = tenant?.modules ?? [];
    const items = [
        { title: 'Home', href: tenantUrl(slug, 'portal'), icon: House, exact: true },
        { title: 'Attendance', href: tenantUrl(slug, 'portal/attendance'), icon: ClipboardCheck },
        mods.includes('homework') ? { title: 'Homework', href: tenantUrl(slug, 'portal/homework'), icon: NotebookText } : { title: 'Diary', href: tenantUrl(slug, 'portal/diary'), icon: NotebookPen },
        ...(mods.includes('exams') ? [{ title: 'Results', href: tenantUrl(slug, 'portal/results'), icon: Award }] : []),
        ...(mods.includes('fees') ? [{ title: 'Fees', href: tenantUrl(slug, 'portal/fees'), icon: Wallet }] : []),
    ];
    const path = page.url.split('?')[0];
    return (
        <nav aria-label="Portal" className="fixed inset-x-0 bottom-0 z-40 border-t bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden">
            <ul className="mx-auto flex max-w-lg">
                {items.map((i) => {
                    const href = new URL(i.href, window.location.origin).pathname;
                    const active = i.exact ? path === href : path.startsWith(href);
                    return (
                        <li key={i.title} className="flex-1">
                            <Link href={i.href} className={cn('flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium', active ? 'text-primary' : 'text-muted-foreground')}>
                                <i.icon className="size-5" />{i.title}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
