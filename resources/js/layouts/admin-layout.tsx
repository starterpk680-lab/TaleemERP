import type { ReactNode } from 'react';
import { adminNav } from '@/components/shell/nav';
import { ShellLayout } from '@/layouts/shell-layout';

export default function AdminLayout({ children }: { children: ReactNode }) {
    return (
        <ShellLayout groups={adminNav()} subtitle="Super Admin">
            {children}
        </ShellLayout>
    );
}
