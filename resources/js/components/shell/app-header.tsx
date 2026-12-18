import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Fragment, type ReactNode } from 'react';
import { LogoMark } from '@/components/brand/logo';
import { CommandSearch } from '@/components/shell/command-search';
import type { NavGroup } from '@/components/shell/nav';
import { NotificationBell } from '@/components/shell/notification-bell';
import { ThemeToggle } from '@/components/shell/theme-toggle';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

export function AppHeader({ breadcrumbs = [], actions, groups = [] }: { breadcrumbs?: BreadcrumbItem[]; actions?: ReactNode; groups?: NavGroup[] }) {
    const { branding, tenant } = usePage().props;
    return (
        <header className="sticky top-0 z-30 flex h-14 shrink-0 items-center gap-2 border-b bg-header/85 px-3 text-header-foreground backdrop-blur-md supports-[backdrop-filter]:bg-header/70 sm:h-16 sm:px-5">
            <SidebarTrigger className="-ml-1 size-9 text-header-foreground/80" />
            {/* Phones: the sidebar is hidden, so show the logo in the top bar. */}
            <Link href="/dashboard" className="flex min-w-0 items-center gap-2 md:hidden">
                {branding?.institution_logo ? (
                    <img src={branding.institution_logo} alt="" className="size-8 shrink-0 rounded-lg bg-white object-contain p-0.5" />
                ) : (
                    <LogoMark className="size-8" />
                )}
                <span className="truncate font-heading text-[0.95rem] font-semibold">
                    {tenant?.name ?? (
                        <>
                            Taleem<span className="text-primary">ERP</span>
                        </>
                    )}
                </span>
            </Link>
            <nav aria-label="Breadcrumb" className="hidden min-w-0 items-center gap-1 text-small text-muted-foreground sm:flex">
                {breadcrumbs.map((b, i) => (
                    <Fragment key={`${b.title}-${i}`}>
                        {i > 0 && <ChevronRight className="size-3.5 opacity-60" />}
                        {b.href && i < breadcrumbs.length - 1 ? (
                            <Link href={b.href} className="truncate transition-colors hover:text-foreground">
                                {b.title}
                            </Link>
                        ) : (
                            <span className="truncate font-medium text-foreground">{b.title}</span>
                        )}
                    </Fragment>
                ))}
            </nav>
            <div className="ml-auto flex items-center gap-1.5 sm:gap-2">
                {groups.length > 0 && <CommandSearch groups={groups} />}
                {actions}
                <NotificationBell />
                <ThemeToggle />
            </div>
        </header>
    );
}
