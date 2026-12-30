import { router } from '@inertiajs/react';
import { CornerDownLeft, Hash, Lock, Search } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import type { NavGroup } from '@/components/shell/nav';
import { KEYWORDS, SECTIONS, searchKey } from '@/components/shell/search-index';
import { useVisibleNav } from '@/components/shell/use-visible-nav';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { useCan } from '@/hooks/use-can';
import { SECTION_EVENT } from '@/hooks/use-hash-tab';
import { cn } from '@/lib/utils';

type Entry = {
    id: string;
    title: string;
    /** Where it lives, e.g. "Institution › Settings". */
    trail: string;
    href: string;
    icon: NavGroup['items'][number]['icon'] | null;
    locked: boolean;
    words: string;
};

const norm = (s: string) =>
    s
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9\u0600-\u06ff]+/g, ' ')
        .trim();

/** Higher is better; 0 = no match. Every typed word must match the start of some word. */
function score(entry: Entry, tokens: string[]): number {
    const title = norm(entry.title);
    const titleWords = title.split(' ');
    const all = `${title} ${entry.words}`.split(' ');
    let total = 0;
    for (const t of tokens) {
        if (titleWords.some((w) => w.startsWith(t))) total += 10;
        else if (title.includes(t)) total += 6;
        else if (all.some((w) => w.startsWith(t))) total += 3;
        else return 0;
    }
    if (title.startsWith(tokens.join(' '))) total += 8;
    return total;
}

export function CommandSearch({ groups }: { groups: NavGroup[] }) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const listRef = useRef<HTMLDivElement>(null);
    const { visible, hrefOf } = useVisibleNav(groups);
    const can = useCan();

    const entries = useMemo(() => {
        const list: Entry[] = [];
        for (const g of visible) {
            for (const item of g.items) {
                const key = searchKey(item.href);
                const href = hrefOf(item);
                list.push({ id: item.href, title: item.title, trail: g.label, href, icon: item.icon, locked: item.locked, words: norm(`${g.label} ${KEYWORDS[key] ?? ''}`) });
                if (item.locked) continue;
                for (const s of SECTIONS[key] ?? []) {
                    if (s.can && !can(s.can)) continue;
                    list.push({
                        id: `${item.href}#${s.hash ?? s.title}`,
                        title: s.title,
                        trail: `${g.label} › ${item.title}`,
                        href: s.hash ? `${item.href}#${s.hash}` : item.href,
                        icon: null,
                        locked: false,
                        words: norm(`${item.title} ${s.keywords ?? ''}`),
                    });
                }
            }
        }
        // The same page can sit in two menus (e.g. "My account"): keep the first.
        return list.filter((e, i) => list.findIndex((x) => x.id === e.id) === i);
    }, [visible, hrefOf, can]);

    const results = useMemo(() => {
        const tokens = norm(query).split(' ').filter(Boolean);
        if (tokens.length === 0) return entries.filter((e) => e.icon);
        return entries
            .map((e) => ({ e, s: score(e, tokens) }))
            .filter((r) => r.s > 0)
            .sort((a, b) => b.s - a.s)
            .slice(0, 20)
            .map((r) => r.e);
    }, [entries, query]);

    useEffect(() => setActive(0), [query, open]);

    // Ctrl+K / Cmd+K anywhere, or "/" when not typing in a field.
    useEffect(() => {
        const onKey = (e: globalThis.KeyboardEvent) => {
            const typing = e.target instanceof HTMLElement && (e.target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName));
            if (((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') || (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey)) {
                e.preventDefault();
                setOpen((o) => !o);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    useEffect(() => {
        listRef.current?.querySelector<HTMLElement>(`[data-index="${active}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [active]);

    const go = (entry: Entry | undefined) => {
        if (!entry) return;
        setOpen(false);
        setQuery('');
        const [path, hash] = entry.href.split('#');
        const reveal = () => {
            if (!hash) return;
            window.dispatchEvent(new Event(SECTION_EVENT));
            // Wait for the tab to switch, then bring the section into view.
            requestAnimationFrame(() => setTimeout(() => document.getElementById(hash)?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 60));
        };
        if (path === window.location.pathname) {
            if (hash) {
                window.history.replaceState(window.history.state, '', `${path}${window.location.search}#${hash}`);
                reveal();
            }
            return;
        }
        router.visit(entry.href, { onSuccess: reveal });
    };

    const onInputKey = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive((a) => Math.min(a + 1, results.length - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive((a) => Math.max(a - 1, 0));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            go(results[active]);
        }
    };

    const mac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                aria-label="Search pages and settings"
                className="flex h-9 items-center gap-2 rounded-lg border border-input/70 bg-background/60 px-2.5 text-small text-muted-foreground transition-colors hover:bg-accent hover:text-foreground sm:w-56 lg:w-72"
            >
                <Search className="size-4 shrink-0" />
                <span className="hidden flex-1 text-left sm:inline">Search pages & settings…</span>
                <kbd className="hidden rounded border bg-muted px-1.5 py-0.5 font-sans text-[11px] font-medium lg:inline">{mac ? '⌘' : 'Ctrl'} K</kbd>
            </button>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent hideClose className="top-3 right-auto bottom-auto left-3 w-[calc(100%-1.5rem)] gap-0 overflow-hidden rounded-2xl p-0 sm:top-[12vh] sm:left-1/2 sm:w-full sm:max-w-xl sm:translate-y-0">
                    <DialogTitle className="sr-only">Search</DialogTitle>
                    <DialogDescription className="sr-only">Type to find a page or a setting, then press Enter.</DialogDescription>
                    <div className="flex items-center gap-2 border-b px-4">
                        <Search className="size-4 shrink-0 text-muted-foreground" />
                        <input
                            autoFocus
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            onKeyDown={onInputKey}
                            placeholder="Search… e.g. fee, salary, hazri, password"
                            aria-label="Search pages and settings"
                            role="combobox"
                            aria-expanded="true"
                            aria-controls="command-search-results"
                            aria-activedescendant={results[active] ? `cs-${active}` : undefined}
                            className="h-12 w-full bg-transparent text-[0.95rem] outline-none placeholder:text-muted-foreground"
                        />
                        <kbd className="hidden rounded border bg-muted px-1.5 py-0.5 text-[11px] text-muted-foreground sm:inline">Esc</kbd>
                    </div>
                    <div ref={listRef} id="command-search-results" role="listbox" className="max-h-[60dvh] overflow-y-auto p-2">
                        {results.length === 0 ? (
                            <p className="px-3 py-8 text-center text-small text-muted-foreground">Nothing found for “{query}”. Try another word, like “fee” or “attendance”.</p>
                        ) : (
                            results.map((r, i) => (
                                <button
                                    key={r.id}
                                    id={`cs-${i}`}
                                    data-index={i}
                                    type="button"
                                    role="option"
                                    aria-selected={i === active}
                                    onMouseMove={() => setActive(i)}
                                    onClick={() => go(r)}
                                    className={cn('flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left', i === active ? 'bg-primary/10 text-foreground' : 'text-foreground/90')}
                                >
                                    <span className={cn('flex size-8 shrink-0 items-center justify-center rounded-md border', i === active ? 'border-primary/30 text-primary' : 'text-muted-foreground')}>
                                        {r.icon ? <r.icon className="size-4" /> : <Hash className="size-4" />}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">{r.title}</span>
                                        <span className="block truncate text-[12px] text-muted-foreground">{r.locked ? 'Not in your plan — see Subscription' : r.trail}</span>
                                    </span>
                                    {r.locked ? <Lock className="size-3.5 text-muted-foreground" /> : i === active && <CornerDownLeft className="size-3.5 text-muted-foreground" />}
                                </button>
                            ))
                        )}
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
