import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { adminNav, portalNav, tenantNav } from '@/components/shell/nav';
import { ShellLayout } from '@/layouts/shell-layout';

/** /account is shared by every user; show the shell that matches who they are. */
export default function AccountLayout({ children }: { children: ReactNode }) {
    const { auth, account_context } = usePage<{ account_context?: { slug: string; name: string } | null }>().props;
    const user = auth.user;

    if (user?.is_super_admin) {
        return (
            <ShellLayout groups={adminNav()} subtitle="Super Admin">
                {children}
            </ShellLayout>
        );
    }

    const slug = account_context?.slug ?? '';
    const portal = user?.user_type === 'student' || user?.user_type === 'parent';

    return (
        <ShellLayout groups={portal ? portalNav(slug) : tenantNav(slug)} subtitle={account_context?.name}>
            {children}
        </ShellLayout>
    );
}
