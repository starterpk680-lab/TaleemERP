import { Link, router, usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { AppHeader } from '@/components/shell/app-header';
import { AppSidebar } from '@/components/shell/app-sidebar';
import type { NavGroup } from '@/components/shell/nav';
import { PageTransition } from '@/components/shell/page-transition';
import { SubscriptionBanner } from '@/components/shell/subscription-banner';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { useServerWarm } from '@/hooks/use-server-warm';
import { useCurrentBreadcrumbs } from '@/lib/page-meta';

type Props = { groups: NavGroup[]; subtitle?: string; headerActions?: ReactNode; bottomNav?: ReactNode; children: ReactNode };

export function ShellLayout({ groups, subtitle, headerActions, bottomNav, children }: Props) {
    const { sidebarOpen, auth, branding, embedded } = usePage().props;
    const breadcrumbs = useCurrentBreadcrumbs();
    useFlashToast();
    useServerWarm();

    // Inside the TaleemERP app: the app draws its own title bar and menu, so show the page only.
    if (embedded) {
        return (
            <div className="app-surface min-h-svh min-w-0 bg-background">
                <main className="w-full px-4 py-4 sm:px-6">
                    <PageTransition>{children}</PageTransition>
                </main>
            </div>
        );
    }

    return (
        <SidebarProvider defaultOpen={sidebarOpen}>
            <AppSidebar groups={groups} subtitle={subtitle} />
            <SidebarInset className="app-surface min-w-0 bg-background">
                {auth.impersonating && (
                    <div className="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-warning px-3 py-1.5 text-small font-medium text-warning-foreground">
                        <span className="flex items-center gap-2">
                            <ShieldAlert className="size-4" /> Viewing as {auth.user?.name} (Super Admin). All actions are recorded.
                        </span>
                        <button type="button" onClick={() => router.post('/impersonation/stop')} className="rounded-md bg-black/15 px-2 py-0.5 font-semibold hover:bg-black/25">
                            Stop viewing
                        </button>
                    </div>
                )}
                {branding?.preview && (
                    <div className="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-info px-3 py-1.5 text-small font-medium text-info-foreground">
                        <span>Appearance preview — only you see these unsaved changes.</span>
                        <Link href="/admin/appearance" className="rounded-md bg-black/15 px-2 py-0.5 font-semibold hover:bg-black/25">Back to Appearance</Link>
                        <button type="button" onClick={() => router.delete('/admin/appearance/preview', { preserveScroll: true })} className="rounded-md bg-black/15 px-2 py-0.5 font-semibold hover:bg-black/25">
                            End preview
                        </button>
                    </div>
                )}
                <SubscriptionBanner />
                <AppHeader breadcrumbs={breadcrumbs} actions={headerActions} groups={groups} />
                <main className="mx-auto w-full max-w-[1440px] flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                    <PageTransition>{children}</PageTransition>
                </main>
                {bottomNav}
            </SidebarInset>
        </SidebarProvider>
    );
}
