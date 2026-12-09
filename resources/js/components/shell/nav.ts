import { House, LayoutDashboard, Palette, UserCog, type LucideIcon } from 'lucide-react';
import { adminUrl, tenantUrl } from '@/lib/urls';

export type NavItem = {
    title: string;
    href: string;
    icon: LucideIcon;
    /** Any of these permissions shows the item (UI only — server re-checks). */
    can?: string[];
    /** Match nested URLs as active. */
    prefix?: boolean;
};

export type NavGroup = { label: string; items: NavItem[] };

/** Navigation grows module by module as each phase ships. */
export function adminNav(): NavGroup[] {
    return [
        { label: 'Platform', items: [{ title: 'Dashboard', href: adminUrl(), icon: LayoutDashboard }] },
        {
            label: 'System',
            items: [
                { title: 'UI kit', href: adminUrl('ui-kit'), icon: Palette },
                { title: 'My account', href: '/account', icon: UserCog },
            ],
        },
    ];
}

export function tenantNav(slug: string): NavGroup[] {
    return [
        { label: 'Overview', items: [{ title: 'Dashboard', href: tenantUrl(slug, 'dashboard'), icon: LayoutDashboard, can: ['dashboard.view'] }] },
        { label: 'Account', items: [{ title: 'My account', href: '/account', icon: UserCog }] },
    ];
}

export function portalNav(slug: string): NavGroup[] {
    return [
        { label: 'Portal', items: [{ title: 'Home', href: tenantUrl(slug, 'portal'), icon: House }] },
        { label: 'Account', items: [{ title: 'My account', href: '/account', icon: UserCog }] },
    ];
}
