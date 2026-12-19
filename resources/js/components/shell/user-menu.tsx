import { Link, router, usePage } from '@inertiajs/react';
import { ChevronsUpDown, LogOut, UserCog } from 'lucide-react';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { DropdownMenu, DropdownMenuContent, DropdownMenuGroup, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { useInitials } from '@/hooks/use-initials';
import { useIsMobile } from '@/hooks/use-mobile';

const typeLabel: Record<string, string> = {
    super_admin: 'Super Admin',
    staff: 'Staff',
    teacher: 'Teacher',
    student: 'Student',
    parent: 'Parent',
};

export function UserMenu() {
    const { auth } = usePage().props;
    const getInitials = useInitials();
    const { state } = useSidebar();
    const isMobile = useIsMobile();
    const user = auth.user;

    if (!user) return null;

    const role = user.role_label ?? (user.is_owner ? 'Owner / Admin' : typeLabel[user.user_type] ?? user.user_type);

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton size="lg" className="data-[state=open]:bg-sidebar-accent">
                            <Avatar className="size-8 rounded-lg">
                                <AvatarFallback className="rounded-lg bg-sidebar-primary text-sidebar-primary-foreground text-xs font-semibold">{getInitials(user.name)}</AvatarFallback>
                            </Avatar>
                            <span className="grid flex-1 text-left leading-tight">
                                <span className="truncate text-sm font-medium text-sidebar-accent-foreground">{user.name}</span>
                                <span className="truncate text-xs opacity-70">{role}</span>
                            </span>
                            <ChevronsUpDown className="ml-auto size-4 opacity-60" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent className="w-60" side={isMobile ? 'bottom' : state === 'collapsed' ? 'right' : 'top'} align="end">
                        <DropdownMenuLabel className="font-normal">
                            <div className="grid">
                                <span className="truncate font-medium">{user.name}</span>
                                <span className="truncate text-small text-muted-foreground">{user.email ?? user.username ?? user.phone}</span>
                            </div>
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuGroup>
                            <DropdownMenuItem asChild>
                                <Link href="/account" prefetch>
                                    <UserCog className="size-4" /> My account
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem variant="destructive" onSelect={() => router.post('/logout')}>
                            <LogOut className="size-4" /> Sign out
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
