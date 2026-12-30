import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PortalBottomNav } from '@/components/portal/portal-page';
import { BranchSwitcher } from '@/components/shell/branch-switcher';
import { portalNav, tenantNav } from '@/components/shell/nav';
import { ShellLayout } from '@/layouts/shell-layout';

export default function TenantLayout({ children }: { children: ReactNode }) {
    const { tenant, auth } = usePage().props;
    const slug = tenant?.slug ?? '';
    const portal = auth.user?.user_type === 'student' || auth.user?.user_type === 'parent';

    return (
        <ShellLayout groups={portal ? portalNav(slug) : tenantNav(slug)} subtitle={tenant?.name} headerActions={portal ? undefined : <BranchSwitcher />} bottomNav={portal ? <PortalBottomNav /> : undefined}>
            {children}
        </ShellLayout>
    );
}
