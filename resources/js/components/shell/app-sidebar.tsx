import { Link, usePage } from '@inertiajs/react';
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

export function AppSidebar({ groups, subtitle }: { groups: NavGroup[]; subtitle?: string }) {
    const { url } = usePage();
    const can = useCan();
    const { setOpenMobile } = useSidebar();
    const path = url.split('?')[0];

    const visible = groups
        .map((g) => ({ ...g, items: g.items.filter((i) => !i.can || can(i.can)) }))
        .filter((g) => g.items.length > 0);

    return (
        <Sidebar collapsible="icon" variant="sidebar" className="border-r-0">
            <SidebarHeader className="px-3 pt-4 pb-2">
                <Link href="/dashboard" className="flex items-center gap-2 rounded-lg px-1 py-1 text-sidebar-accent-foreground" prefetch>
                    <span className="group-data-[collapsible=icon]:hidden">
                        <Logo subtitle={subtitle} className="[&_.text-muted-foreground]:text-sidebar-foreground/70" />
                    </span>
                    <LogoMark className="hidden size-8 group-data-[collapsible=icon]:block" />
                </Link>
            </SidebarHeader>

            <SidebarContent className="px-1">
                {visible.map((group) => (
                    <SidebarGroup key={group.label}>
                        <SidebarGroupLabel className="text-[11px] tracking-wider text-sidebar-foreground/50 uppercase">{group.label}</SidebarGroupLabel>
                        <SidebarMenu>
                            {group.items.map((item) => {
                                const active = path === item.href || (item.prefix === true && path.startsWith(item.href + '/'));
                                return (
                                    <SidebarMenuItem key={item.href}>
                                        <SidebarMenuButton
                                            asChild
                                            isActive={active}
                                            tooltip={item.title}
                                            className="h-10 gap-3 rounded-lg text-[0.9rem] transition-colors duration-150 data-[active=true]:bg-sidebar-primary data-[active=true]:text-sidebar-primary-foreground data-[active=true]:shadow-sm"
                                        >
                                            <Link href={item.href} prefetch onClick={() => setOpenMobile(false)}>
                                                <item.icon />
                                                <span>{item.title}</span>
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
