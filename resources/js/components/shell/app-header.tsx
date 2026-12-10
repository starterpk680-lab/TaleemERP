import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Fragment, type ReactNode } from 'react';
import { NotificationBell } from '@/components/shell/notification-bell';
import { ThemeToggle } from '@/components/shell/theme-toggle';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

export function AppHeader({ breadcrumbs = [], actions }: { breadcrumbs?: BreadcrumbItem[]; actions?: ReactNode }) {
    return (
        <header className="sticky top-0 z-30 flex h-14 shrink-0 items-center gap-2 border-b bg-header/85 px-3 text-header-foreground backdrop-blur-md supports-[backdrop-filter]:bg-header/70 sm:h-16 sm:px-5">
            <SidebarTrigger className="-ml-1 size-9 text-header-foreground/80" />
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
                {actions}
                <NotificationBell />
                <ThemeToggle />
            </div>
        </header>
    );
}
