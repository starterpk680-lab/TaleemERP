import { Link, usePage } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { Logo, LogoMark } from '@/components/brand/logo';
import type { NavGroup } from '@/components/shell/nav';
import { UserMenu } from '@/components/shell/user-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCan } from '@/hooks/use-can';
import type { SharedProps } from '@/types';

export function AppSidebar({ groups, subtitle }: { groups: NavGroup[]; subtitle?: string }) {
    const { url, props } = usePage<SharedProps>();
    const branding = props.branding;
    const can = useCan();
    const { setOpenMobile } = useSidebar();
    const path = url.split('?')[0];

    const modules = props.tenant?.modules ?? [];
    // The school owner also sees features their plan does not include (locked),
    // so they know they exist; clicking one opens the Subscription page.
    const showLocked = Boolean(props.tenant && props.auth.user?.is_owner);
    const billingUrl = props.tenant ? `/app/${props.tenant.slug}/billing` : '';
    const visible = groups
        .map((g) => ({
            ...g,
            items: g.items
                .map((i) => ({ ...i, locked: Boolean(i.module && props.tenant && !modules.includes(i.module)) }))
                .filter((i) => (i.locked ? showLocked : (!i.can || can(i.can))) && (!i.periodMode || (props.tenant?.attendance_mode ?? 'daily') !== 'daily') && (!i.chat || Boolean(props.tenant?.chat)) && (!i.parentOnly || props.auth.user?.user_type === 'parent')),
        }))
        .filter((g) => g.items.length > 0);
    // A more specific item (e.g. “New admission”) wins over a prefix match (“All students”).
    const exact = visible.some((g) => g.items.some((i) => i.href === path));

    return (
        <Sidebar collapsible="icon" variant="sidebar" className="border-r-0">
            <SidebarHeader className="px-3 pt-4 pb-2">
                <Link href="/dashboard" className="flex items-center gap-2 rounded-lg px-1 py-1 text-sidebar-accent-foreground" prefetch>
                    {branding?.institution_logo ? (
                        <>
                            <img src={branding.institution_logo} alt="" className="size-9 shrink-0 rounded-lg bg-white object-contain p-0.5 group-data-[collapsible=icon]:size-8" />
                            <span className="grid min-w-0 leading-tight group-data-[collapsible=icon]:hidden">
                                <span className="truncate font-heading text-[0.95rem] font-semibold">{subtitle}</span>
                                <span className="text-[11px] text-sidebar-foreground/70">TaleemERP</span>
                            </span>
                        </>
                    ) : (
                        <>
                            <span className="group-data-[collapsible=icon]:hidden">
                                <Logo subtitle={subtitle} onDark={branding?.sidebar_dark ?? true} className="[&_.text-muted-foreground]:text-sidebar-foreground/70" />
                            </span>
                            <LogoMark className="hidden size-8 group-data-[collapsible=icon]:block" />
                        </>
                    )}
                </Link>
            </SidebarHeader>

            <SidebarContent className="px-1">
                {visible.map((group) => (
                    <SidebarGroup key={group.label}>
                        <SidebarGroupLabel className="text-[11px] tracking-wider text-sidebar-foreground/50 uppercase">{group.label}</SidebarGroupLabel>
                        <SidebarMenu>
                            {group.items.map((item) => {
                                const active = path === item.href || (item.prefix === true && path.startsWith(item.href + '/') && !exact);
                                return (
                                    <SidebarMenuItem key={item.href}>
                                        <SidebarMenuButton
                                            asChild
                                            isActive={active}
                                            tooltip={item.locked ? `${item.title} — not in your plan` : item.title}
                                            className={`h-10 gap-3 rounded-lg text-[0.9rem] transition-colors duration-150 data-[active=true]:bg-sidebar-primary data-[active=true]:text-sidebar-primary-foreground data-[active=true]:shadow-sm ${item.locked ? 'opacity-55 hover:opacity-90' : ''}`}
                                        >
                                            {/* Loads the page while the pointer rests on it, so the click feels instant. */}
                                            <Link href={item.locked ? `${billingUrl}?feature=${item.module}` : item.href} prefetch={!item.locked} onClick={() => setOpenMobile(false)}>
                                                <item.icon />
                                                <span>{item.title}</span>
                                                {item.locked && <Lock className="ml-auto size-3.5! opacity-80" aria-label="Upgrade to unlock" />}
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                );
                            })}
                        </SidebarMenu>
                    </SidebarGroup>
                ))}
            </SidebarContent>

            <SidebarFooter className="p-2">
                <UserMenu />
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}
