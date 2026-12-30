import { createInertiaApp, router } from '@inertiajs/react';
import { domAnimation, LazyMotion, MotionConfig } from 'motion/react';
import { ConfirmProvider } from '@/components/feedback/confirm-dialog';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AccountLayout from '@/layouts/account-layout';
import AdminLayout from '@/layouts/admin-layout';
import AuthLayout from '@/layouts/auth-layout';
import PublicLayout from '@/layouts/public-layout';
import TenantLayout from '@/layouts/tenant-layout';

const appName = import.meta.env.VITE_APP_NAME || 'TaleemERP';

void createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    // Persistent layouts by page folder: the shell stays mounted between pages.
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('public/'):
                return PublicLayout;
            case name.startsWith('admin/'):
                return AdminLayout;
            case name.startsWith('tenant/') || name.startsWith('portal/'):
                return name === 'tenant/suspended' ? null : TenantLayout;
            case name.startsWith('account/'):
                return AccountLayout;
            default:
                return null;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <LazyMotion features={domAnimation} strict>
                <MotionConfig reducedMotion="user">
                    <TooltipProvider delayDuration={150}>
                        <ConfirmProvider>
                            {app}
                            <Toaster />
                        </ConfirmProvider>
                    </TooltipProvider>
                </MotionConfig>
            </LazyMotion>
        );
    },
    progress: {
        color: 'var(--primary)',
        delay: 180,
        showSpinner: false,
    },
});

initializeTheme();

// A link that lands on a normal (non-Inertia) page, such as the public website,
// opens that page properly instead of inside Inertia's preview popup.
let lastVisit: { url: URL; method: string } | null = null;
router.on('start', (event) => {
    lastVisit = { url: event.detail.visit.url, method: event.detail.visit.method };
});
router.on('httpException', (event) => {
    const response = event.detail.response;
    if (lastVisit && lastVisit.method === 'get' && response.status < 400) {
        event.preventDefault();
        window.location.href = lastVisit.url.href;
    }
});
