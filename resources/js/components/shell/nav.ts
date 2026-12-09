import { Building2, ClipboardList, CreditCard, FileText, Globe, House, Inbox, Layers, LayoutDashboard, Menu, MessageSquareQuote, MessagesSquare, Paintbrush, Palette, Settings, UserCog, Wallet, type LucideIcon } from 'lucide-react';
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
            label: 'Website',
            items: [
                { title: 'Pages', href: adminUrl('website/pages'), icon: Globe, prefix: true, can: ['platform.cms.manage'] },
                { title: 'FAQs', href: adminUrl('website/faqs'), icon: MessagesSquare, can: ['platform.cms.manage'] },
                { title: 'Testimonials', href: adminUrl('website/testimonials'), icon: MessageSquareQuote, can: ['platform.cms.manage'] },
                { title: 'Menus', href: adminUrl('website/menus'), icon: Menu, can: ['platform.cms.manage'] },
                { title: 'Inbox', href: adminUrl('website/messages'), icon: Inbox, can: ['platform.cms.manage'] },
            ],
        },
        {
            label: 'System',
            items: [
                { title: 'Appearance', href: adminUrl('appearance'), icon: Paintbrush, can: ['platform.appearance.edit'] },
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
                { title: 'Logo & branding', href: tenantUrl(slug, 'settings/branding'), icon: Paintbrush, can: ['settings.view', 'settings.edit'] },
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
