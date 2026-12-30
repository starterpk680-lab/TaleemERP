import { Check, ChevronDown } from 'lucide-react';
import * as React from 'react';
import { Input } from '@/components/ui/input';
import { Popover, PopoverAnchor, PopoverContent } from '@/components/ui/popover';
import { cn } from '@/lib/utils';

export type SuggestItem = string | { value: string; label?: string; hint?: string };
export type SuggestGroup = { label: string; items: SuggestItem[] };

type Props = Omit<React.ComponentProps<'input'>, 'value' | 'onChange' | 'list'> & {
    value: string;
    onValueChange: (value: string) => void;
    /** A flat list, or groups with a heading each. */
    suggestions: SuggestItem[] | SuggestGroup[];
};

type Row = { value: string; label: string; hint?: string; group?: string };

const isGroups = (s: SuggestItem[] | SuggestGroup[]): s is SuggestGroup[] => s.length > 0 && typeof s[0] === 'object' && s[0] !== null && 'items' in s[0];
const toRow = (i: SuggestItem, group?: string): Row => (typeof i === 'string' ? { value: i, label: i, group } : { value: i.value, label: i.label ?? i.value, hint: i.hint, group });

/**
 * A text box that also offers suggestions in a themed list — the person can pick one
 * or type anything else. Replaces the browser's unstyled <datalist>.
 */
export function SuggestInput({ value, onValueChange, suggestions, className, onKeyDown, onBlur, ...props }: Props) {
    const [open, setOpen] = React.useState(false);
    const [active, setActive] = React.useState(0);
    const [typed, setTyped] = React.useState(false);
    const listId = React.useId();
    const listRef = React.useRef<HTMLDivElement>(null);

    const all = React.useMemo<Row[]>(() => (isGroups(suggestions) ? suggestions.flatMap((g) => g.items.map((i) => toRow(i, g.label))) : (suggestions as SuggestItem[]).map((i) => toRow(i))), [suggestions]);
    // Show everything until the person types; then only what matches what they typed.
    const q = typed ? value.trim().toLowerCase() : '';
    const rows = q ? all.filter((r) => r.label.toLowerCase().includes(q) || r.value.toLowerCase().includes(q) || (r.group ?? '').toLowerCase().includes(q)) : all;

    React.useEffect(() => setActive(0), [q]);
    React.useEffect(() => {
        listRef.current?.querySelector<HTMLElement>(`[data-index="${active}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [active]);

    const pick = (r: Row) => {
        onValueChange(r.value);
        setTyped(false);
        setOpen(false);
    };

    return (
        <Popover open={open && rows.length > 0} onOpenChange={setOpen}>
            <PopoverAnchor asChild>
                <div className="relative">
                    <Input
                        {...props}
                        role="combobox"
                        aria-expanded={open && rows.length > 0}
                        aria-controls={listId}
                        aria-autocomplete="list"
                        autoComplete="off"
                        value={value}
                        className={cn('pr-9', className)}
                        onFocus={(e) => {
                            setOpen(true);
                            props.onFocus?.(e);
                        }}
                        onClick={() => setOpen(true)}
                        onChange={(e) => {
                            onValueChange(e.target.value);
                            setTyped(true);
                            setOpen(true);
                        }}
                        onBlur={(e) => {
                            // Leave time for a click on a suggestion to land first.
                            setTimeout(() => setOpen(false), 120);
                            onBlur?.(e);
                        }}
                        onKeyDown={(e) => {
                            if (e.key === 'ArrowDown') {
                                e.preventDefault();
                                setOpen(true);
                                setActive((a) => Math.min(a + 1, rows.length - 1));
                            } else if (e.key === 'ArrowUp') {
                                e.preventDefault();
                                setActive((a) => Math.max(a - 1, 0));
                            } else if (e.key === 'Enter' && open && rows[active]) {
                                e.preventDefault();
                                pick(rows[active]);
                            } else if (e.key === 'Escape' && open) {
                                e.stopPropagation();
                                setOpen(false);
                            }
                            onKeyDown?.(e);
                        }}
                    />
                    <button type="button" tabIndex={-1} aria-label="Show suggestions" className="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-muted-foreground hover:text-foreground" onMouseDown={(e) => e.preventDefault()} onClick={() => { setTyped(false); setOpen((o) => !o); }}>
                        <ChevronDown className="size-4" />
                    </button>
                </div>
            </PopoverAnchor>
            <PopoverContent align="start" className="w-(--radix-popover-trigger-width) min-w-56 p-1" onOpenAutoFocus={(e) => e.preventDefault()} onCloseAutoFocus={(e) => e.preventDefault()} onInteractOutside={(e) => { if ((e.target as HTMLElement).closest('[data-slot=input]')) e.preventDefault(); }}>
                <div ref={listRef} id={listId} role="listbox" className="max-h-64 overflow-y-auto overscroll-contain">
                    {rows.map((r, i) => (
                        <React.Fragment key={`${r.group ?? ''}|${r.value}`}>
                            {r.group && r.group !== rows[i - 1]?.group && <div className="px-2.5 pt-2 pb-1 text-xs font-medium tracking-wide text-muted-foreground uppercase">{r.group}</div>}
                            <div
                                role="option"
                                aria-selected={i === active}
                                data-index={i}
                                className={cn('flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-1.5 text-small', i === active && 'bg-primary/10 text-foreground')}
                                onMouseDown={(e) => e.preventDefault()}
                                onMouseEnter={() => setActive(i)}
                                onClick={() => pick(r)}
                            >
                                <span className="min-w-0 flex-1 truncate">{r.label}</span>
                                {r.hint && <span className="shrink-0 text-xs text-muted-foreground">{r.hint}</span>}
                                {r.value === value && <Check className="size-3.5 shrink-0 text-primary" />}
                            </div>
                        </React.Fragment>
                    ))}
                </div>
            </PopoverContent>
        </Popover>
    );
}
