import { Building2, ClipboardList, CreditCard, FileText, House, Layers, LayoutDashboard, Palette, Settings, UserCog, Wallet, type LucideIcon } from 'lucide-react';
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
        {
            label: 'Platform',
            items: [
                { title: 'Dashboard', href: adminUrl(), icon: LayoutDashboard },
                { title: 'Applications', href: adminUrl('applications'), icon: ClipboardList, prefix: true, can: ['platform.applications.manage'] },
                { title: 'Institutions', href: adminUrl('institutions'), icon: Building2, prefix: true, can: ['platform.institutions.manage'] },
            ],
        },
        {
            label: 'Billing',
            items: [
                { title: 'Payments', href: adminUrl('payments'), icon: Wallet, prefix: true, can: ['platform.payments.manage'] },
                { title: 'Quotations', href: adminUrl('quotations'), icon: FileText, prefix: true, can: ['platform.quotations.manage'] },
                { title: 'Plans', href: adminUrl('plans'), icon: Layers, can: ['platform.plans.manage'] },
            ],
        },
        {
            label: 'System',
            items: [
                { title: 'Settings', href: adminUrl('settings'), icon: Settings, can: ['platform.settings.edit'] },
                { title: 'UI kit', href: adminUrl('ui-kit'), icon: Palette },
                { title: 'My account', href: '/account', icon: UserCog },
            ],
        },
    ];
}

export function tenantNav(slug: string): NavGroup[] {
    return [
        { label: 'Overview', items: [{ title: 'Dashboard', href: tenantUrl(slug, 'dashboard'), icon: LayoutDashboard, can: ['dashboard.view'] }] },
        {
            label: 'Account',
            items: [
                { title: 'Subscription', href: tenantUrl(slug, 'billing'), icon: CreditCard, can: ['billing.view'] },
                { title: 'My account', href: '/account', icon: UserCog },
            ],
        },
    ];
}

export function portalNav(slug: string): NavGroup[] {
    return [
        { label: 'Portal', items: [{ title: 'Home', href: tenantUrl(slug, 'portal'), icon: House }] },
        { label: 'Account', items: [{ title: 'My account', href: '/account', icon: UserCog }] },
    ];
}
