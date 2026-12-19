import { router, usePage } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { tenantUrl } from '@/lib/urls';

export function BranchSwitcher() {
    const { branches, tenant } = usePage().props;

    if (!tenant || !branches || branches.items.length === 0) return null;

    const active = branches.items.find((b) => b.id === branches.active_id) ?? branches.items[0];
    const single = branches.items.length === 1;

    const choose = (id: number) => {
        if (id === active.id) return;
        router.post(tenantUrl(tenant.slug, 'branch'), { branch_id: id }, { preserveScroll: true });
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild disabled={single}>
                <Button variant="outline" size="sm" className="max-w-[12rem] gap-2 bg-card">
                    <Building2 className="size-4 text-primary" />
                    <span className="truncate">{active.name}</span>
                    {!single && <ChevronsUpDown className="size-3.5 opacity-60" />}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-60">
                <DropdownMenuLabel className="text-small text-muted-foreground">Switch branch</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {branches.items.map((b) => (
                    <DropdownMenuItem key={b.id} onSelect={() => choose(b.id)} className="justify-between">
                        <span className="truncate">
                            {b.name} <span className="text-muted-foreground">· {b.code}</span>
                        </span>
                        {b.id === active.id && <Check className="size-4 text-primary" />}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
