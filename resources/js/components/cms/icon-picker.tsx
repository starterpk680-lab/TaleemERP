import { Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { CMS_ICONS } from '@/lib/cms-icons';
import { cn } from '@/lib/utils';

export function CmsIcon({ name, className }: { name: string; className?: string }) {
    const Icon = CMS_ICONS[name] ?? CMS_ICONS['circle-check'];
    return <Icon className={className} />;
}

/** Searchable grid of the icons available to website content. */
export function IconPicker({ value, onChange, id }: { value: string; onChange: (v: string) => void; id?: string }) {
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const names = useMemo(() => Object.keys(CMS_ICONS).filter((n) => n.includes(q.trim().toLowerCase())), [q]);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button id={id} type="button" variant="outline" className="w-full justify-start gap-3 font-normal">
                    <CmsIcon name={value} className="size-4 text-primary" />
                    <span className="truncate text-muted-foreground">{value}</span>
                </Button>
            </PopoverTrigger>
            <PopoverContent className="w-80 p-2" align="start">
                <div className="relative mb-2">
                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search icons…" className="pl-8" />
                </div>
                <div className="grid max-h-64 grid-cols-7 gap-1 overflow-y-auto">
                    {names.map((n) => (
                        <button
                            key={n}
                            type="button"
                            title={n}
                            aria-label={n}
                            onClick={() => {
                                onChange(n);
                                setOpen(false);
                            }}
                            className={cn('flex aspect-square items-center justify-center rounded-md hover:bg-muted', n === value && 'bg-primary text-primary-foreground hover:bg-primary')}
                        >
                            <CmsIcon name={n} className="size-[18px]" />
                        </button>
                    ))}
                    {names.length === 0 && <p className="col-span-7 py-6 text-center text-small text-muted-foreground">No icons match.</p>}
                </div>
            </PopoverContent>
        </Popover>
    );
}
