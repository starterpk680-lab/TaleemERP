import { usePage } from '@inertiajs/react';
import { Monitor, Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useAppearance, type Appearance } from '@/hooks/use-appearance';

const options: { value: Appearance; label: string; icon: typeof Sun }[] = [
    { value: 'light', label: 'Light', icon: Sun },
    { value: 'dark', label: 'Dark', icon: Moon },
    { value: 'system', label: 'System', icon: Monitor },
];

export function ThemeToggle() {
    const { appearance, resolvedAppearance, updateAppearance } = useAppearance();
    const allowed = usePage().props.theme?.allow_toggle ?? true;

    if (!allowed) return null;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon-sm" aria-label="Change theme" className="text-header-foreground/80">
                    {resolvedAppearance === 'dark' ? <Moon className="size-[18px]" /> : <Sun className="size-[18px]" />}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-36">
                {options.map(({ value, label, icon: Icon }) => (
                    <DropdownMenuItem key={value} onSelect={() => updateAppearance(value)} className={appearance === value ? 'font-medium text-primary' : ''}>
                        <Icon className="size-4" /> {label}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
