import { usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { AppHeader } from '@/components/shell/app-header';
import { AppSidebar } from '@/components/shell/app-sidebar';
import type { NavGroup } from '@/components/shell/nav';
import { PageTransition } from '@/components/shell/page-transition';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { useCurrentBreadcrumbs } from '@/lib/page-meta';

type Props = { groups: NavGroup[]; subtitle?: string; headerActions?: ReactNode; children: ReactNode };

export function ShellLayout({ groups, subtitle, headerActions, children }: Props) {
    const { sidebarOpen, auth } = usePage().props;
    const breadcrumbs = useCurrentBreadcrumbs();
    useFlashToast();

    return (
        <SidebarProvider defaultOpen={sidebarOpen}>
            <AppSidebar groups={groups} subtitle={subtitle} />
            <SidebarInset className="app-surface min-w-0 bg-background">
                {auth.impersonating && (
                    <div className="flex items-center justify-center gap-2 bg-warning px-3 py-1.5 text-small font-medium text-warning-foreground">
                        <ShieldAlert className="size-4" /> You are viewing this institution as a Super Admin. All actions are recorded.
                    </div>
                )}
                <AppHeader breadcrumbs={breadcrumbs} actions={headerActions} />
                <main className="mx-auto w-full max-w-[1440px] flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                    <PageTransition>{children}</PageTransition>
                </main>
            </SidebarInset>
        </SidebarProvider>
    );
}
