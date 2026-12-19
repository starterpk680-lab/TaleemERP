import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, Copy, Eye, EyeOff, MoreHorizontal, Pencil, Plus, Settings2, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { CmsIcon } from '@/components/cms/icon-picker';
import { ImageField } from '@/components/cms/image-field';
import { SchemaForm, type CmsField } from '@/components/cms/schema-form';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useBreadcrumbs } from '@/lib/page-meta';
import { cn } from '@/lib/utils';

type SectionType = { key: string; label: string; description: string; fields: CmsField[] };
type Section = { id: number; type: string; is_visible: boolean; sort_order: number; content: Record<string, unknown>; images: Record<string, string> };
type Page = { id: number; slug: string; title: string; meta_title: string | null; meta_description: string | null; status: 'published' | 'draft'; is_system: boolean; in_sitemap: boolean; url: string; og_image: { uuid: string; url: string } | null };

const TYPE_ICONS: Record<string, string> = {
    hero: 'sparkles', page_header: 'layout-dashboard', problems: 'circle-question-mark', feature_grid: 'layers', showcases: 'monitor', solutions: 'school', steps: 'list-checks',
    benefits: 'thumbs-up', dashboard_preview: 'chart-column', reasons: 'badge-check', stats: 'trending-up', plans: 'receipt', testimonials: 'quote', faq: 'message-square',
    contact: 'mail', cta: 'rocket', image_text: 'image', rich_text: 'file-text',
};

/** A short description of a section's content, shown on its card. */
const summary = (s: Section) => {
    const c = s.content;
    const title = String(c.title ?? '').trim() || String(c.eyebrow ?? '').trim();
    const count = Array.isArray(c.items) ? ` · ${(c.items as unknown[]).length} items` : '';
    return (title || '(no heading)') + count;
};

export default function EditPage({ page, sections, types }: { page: Page; sections: Section[]; types: SectionType[] }) {
    useBreadcrumbs([{ title: 'Website', href: '/admin/website/pages' }, { title: page.title }]);
    const confirm = useConfirm();
    const typeMap = useMemo(() => Object.fromEntries(types.map((t) => [t.key, t])), [types]);
    const [order, setOrder] = useState(sections);
    useEffect(() => setOrder(sections), [sections]);

    const [editing, setEditing] = useState<Section | null>(null);
    const [draft, setDraft] = useState<Record<string, unknown>>({});
    const [images, setImages] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [adding, setAdding] = useState<{ after: number | null } | null>(null);
    const [settingsOpen, setSettingsOpen] = useState(false);

    const meta = useForm({ title: page.title, slug: page.slug, meta_title: page.meta_title ?? '', meta_description: page.meta_description ?? '', status: page.status, in_sitemap: page.in_sitemap, og_image: page.og_image?.uuid ?? null as string | null });
    const [ogUrl, setOgUrl] = useState(page.og_image?.url ?? null);

    const openEditor = (s: Section) => {
        setEditing(s);
        setDraft(structuredClone(s.content));
        setImages(s.images);
        setDirty(false);
    };
    const closeEditor = async () => {
        if (dirty && !(await confirm({ title: 'Discard changes?', description: 'Your unsaved changes to this section will be lost.', confirmText: 'Discard', tone: 'danger' }))) return;
        setEditing(null);
    };
    const saveSection = (e: FormEvent) => {
        e.preventDefault();
        if (!editing) return;
        router.put(`/admin/website/sections/${editing.id}`, { content: draft } as never, {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: () => {
                setDirty(false);
                setEditing(null);
            },
        });
    };

    const move = (index: number, d: -1 | 1) => {
        const next = [...order];
        [next[index], next[index + d]] = [next[index + d], next[index]];
        setOrder(next); // optimistic
        router.put(`/admin/website/pages/${page.id}/sections/order`, { ids: next.map((s) => s.id) }, { preserveScroll: true, only: ['sections'], onError: () => setOrder(sections) });
    };
    const toggle = (s: Section) => {
        setOrder(order.map((x) => (x.id === s.id ? { ...x, is_visible: !x.is_visible } : x)));
        router.post(`/admin/website/sections/${s.id}/toggle`, {}, { preserveScroll: true, only: ['sections', 'flash'] });
    };
    const remove = async (s: Section) => {
        if (await confirm({ title: `Delete “${typeMap[s.type]?.label}” section?`, description: summary(s), confirmText: 'Delete', tone: 'danger' }))
            router.delete(`/admin/website/sections/${s.id}`, { preserveScroll: true });
    };
    const add = (type: string) => {
        router.post(`/admin/website/pages/${page.id}/sections`, { type, after: adding?.after ?? null }, { preserveScroll: true, onSuccess: () => setAdding(null) });
    };
    const saveMeta = (e: FormEvent) => {
        e.preventDefault();
        meta.transform((d) => (page.slug === 'home' ? { ...d, slug: undefined } : d));
        meta.put(`/admin/website/pages/${page.id}`, { preserveScroll: true, onSuccess: () => setSettingsOpen(false) });
    };
    const deletePage = async () => {
        if (await confirm({ title: `Delete “${page.title}”?`, description: 'The page and all its sections will be removed. Remove any menu links to it as well.', confirmText: 'Delete page', tone: 'danger', typeToConfirm: page.slug }))
            router.delete(`/admin/website/pages/${page.id}`);
    };

    const type = editing ? typeMap[editing.type] : null;

    return (
        <>
            <Head title={`Edit ${page.title}`} />
            <div className="space-y-6">
                <Link href="/admin/website/pages" className="inline-flex items-center gap-1.5 text-small text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" /> All pages
                </Link>
                <PageHeader
                    eyebrow={<StatusBadge status={page.status === 'published' ? 'active' : 'inactive'} label={page.status === 'published' ? 'Published' : 'Draft'} />}
                    title={page.title}
                    description={<a href={page.url} target="_blank" rel="noreferrer" className="hover:text-primary">{page.slug === 'home' ? '/' : `/${page.slug}`}</a>}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <a href={`${page.url}?preview=1`} target="_blank" rel="noreferrer"><Eye /> Preview</a>
                            </Button>
                            <Button variant="outline" onClick={() => setSettingsOpen(true)}><Settings2 /> Page settings</Button>
                            <Button onClick={() => setAdding({ after: null })}><Plus /> Add section</Button>
                        </>
                    }
                />

                {page.status === 'draft' && (
                    <div className="rounded-xl border border-warning/30 bg-warning/10 p-4 text-small">
                        This page is a <strong>draft</strong> — visitors can't see it yet. Use Preview to check it, then publish it from Page settings.
                    </div>
                )}

                <ol className="space-y-3">
                    {order.map((s, i) => {
                        const t = typeMap[s.type];
                        return (
                            <li key={s.id} className={cn('surface-card group flex items-center gap-3 p-3 pr-2 transition-opacity sm:gap-4 sm:p-4', !s.is_visible && 'opacity-60')}>
                                <span className="hidden w-6 text-center font-mono text-small text-muted-foreground sm:block">{i + 1}</span>
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <CmsIcon name={TYPE_ICONS[s.type] ?? 'layers'} className="size-5" />
                                </span>
                                <button type="button" onClick={() => openEditor(s)} className="min-w-0 flex-1 text-left">
                                    <span className="flex items-center gap-2 text-small font-medium text-muted-foreground">
                                        {t?.label ?? s.type} {!s.is_visible && <span className="rounded bg-muted px-1.5 text-[11px]">Hidden</span>}
                                    </span>
                                    <span className="block truncate font-medium">{summary(s)}</span>
                                </button>
                                <div className="flex items-center gap-0.5">
                                    <Switch checked={s.is_visible} onCheckedChange={() => toggle(s)} aria-label={s.is_visible ? 'Hide section' : 'Show section'} className="mr-1" />
                                    <Button variant="ghost" size="icon" className="hidden sm:inline-flex" disabled={i === 0} onClick={() => move(i, -1)} aria-label="Move up"><ArrowUp /></Button>
                                    <Button variant="ghost" size="icon" className="hidden sm:inline-flex" disabled={i === order.length - 1} onClick={() => move(i, 1)} aria-label="Move down"><ArrowDown /></Button>
                                    <Button variant="outline" size="sm" onClick={() => openEditor(s)}><Pencil /> <span className="hidden sm:inline">Edit</span></Button>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button variant="ghost" size="icon" aria-label="More"><MoreHorizontal /></Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem className="sm:hidden" disabled={i === 0} onSelect={() => move(i, -1)}><ArrowUp /> Move up</DropdownMenuItem>
                                            <DropdownMenuItem className="sm:hidden" disabled={i === order.length - 1} onSelect={() => move(i, 1)}><ArrowDown /> Move down</DropdownMenuItem>
                                            <DropdownMenuItem onSelect={() => setAdding({ after: s.id })}><Plus /> Add section below</DropdownMenuItem>
                                            <DropdownMenuItem onSelect={() => router.post(`/admin/website/sections/${s.id}/duplicate`, {}, { preserveScroll: true })}><Copy /> Duplicate</DropdownMenuItem>
                                            <DropdownMenuItem onSelect={() => toggle(s)}>{s.is_visible ? <><EyeOff /> Hide</> : <><Eye /> Show</>}</DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem variant="destructive" onSelect={() => remove(s)}><Trash2 /> Delete</DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </li>
                        );
                    })}
                    {order.length === 0 && <li className="rounded-xl border border-dashed p-10 text-center text-muted-foreground">This page has no sections yet. Add one to get started.</li>}
                </ol>
            </div>

            {/* Section editor */}
            <Sheet open={editing !== null} onOpenChange={(o) => !o && closeEditor()}>
                <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-xl">
                    <SheetHeader className="border-b p-5">
                        <SheetTitle>Edit {type?.label}</SheetTitle>
                        <SheetDescription>{type?.description}</SheetDescription>
                    </SheetHeader>
                    <form id="section-form" onSubmit={saveSection} className="flex-1 overflow-y-auto p-5" noValidate>
                        {type && (
                            <SchemaForm
                                fields={type.fields}
                                value={draft}
                                onChange={(v) => { setDraft(v); setDirty(true); }}
                                images={images}
                                onImage={(uuid, url) => setImages((m) => ({ ...m, [uuid]: url }))}
                            />
                        )}
                    </form>
                    <SheetFooter className="flex-row justify-end gap-2 border-t p-4">
                        <Button type="button" variant="outline" onClick={closeEditor}>Cancel</Button>
                        <Button type="submit" form="section-form" loading={saving}>Save & publish</Button>
                    </SheetFooter>
                </SheetContent>
            </Sheet>

            {/* Add section */}
            <Dialog open={adding !== null} onOpenChange={(o) => !o && setAdding(null)}>
                <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>Add a section</DialogTitle>
                        <DialogDescription>Choose a layout. You can edit the content right after adding it.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {types.map((t) => (
                            <button key={t.key} type="button" onClick={() => add(t.key)} className="flex gap-3 rounded-xl border p-3 text-left transition-colors hover:border-primary hover:bg-primary/5">
                                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"><CmsIcon name={TYPE_ICONS[t.key] ?? 'layers'} className="size-[18px]" /></span>
                                <span>
                                    <span className="block text-small font-semibold">{t.label}</span>
                                    <span className="block text-[12.5px] text-muted-foreground">{t.description}</span>
                                </span>
                            </button>
                        ))}
                    </div>
                </DialogContent>
            </Dialog>

            {/* Page settings */}
            <Sheet open={settingsOpen} onOpenChange={setSettingsOpen}>
                <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-lg">
                    <SheetHeader className="border-b p-5">
                        <SheetTitle>Page settings</SheetTitle>
                        <SheetDescription>Address, status and how the page appears in Google and when shared.</SheetDescription>
                    </SheetHeader>
                    <form id="meta-form" onSubmit={saveMeta} className="grid flex-1 content-start gap-5 overflow-y-auto p-5" noValidate>
                        <FormField label="Page title" htmlFor="pm_title" error={meta.errors.title} required>
                            <Input id="pm_title" value={meta.data.title} onChange={(e) => meta.setData('title', e.target.value)} />
                        </FormField>
                        {page.slug !== 'home' && (
                            <FormField label="Address" htmlFor="pm_slug" error={meta.errors.slug} required hint="Changing this breaks old links — update menus too.">
                                <Input id="pm_slug" value={meta.data.slug} onChange={(e) => meta.setData('slug', e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'))} />
                            </FormField>
                        )}
                        <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">
                            <span><span className="font-medium">Published</span><span className="block text-muted-foreground">Visible to everyone on the website.</span></span>
                            <Switch checked={meta.data.status === 'published'} disabled={page.slug === 'home'} onCheckedChange={(c) => meta.setData('status', c ? 'published' : 'draft')} />
                        </label>
                        {meta.errors.status && <p className="-mt-3 text-small text-destructive">{meta.errors.status}</p>}
                        <FormField label="Search engine title" htmlFor="pm_mt" error={meta.errors.meta_title} hint={`${meta.data.meta_title.length}/60 recommended`}>
                            <Input id="pm_mt" value={meta.data.meta_title} maxLength={160} onChange={(e) => meta.setData('meta_title', e.target.value)} />
                        </FormField>
                        <FormField label="Search engine description" htmlFor="pm_md" error={meta.errors.meta_description} hint={`${meta.data.meta_description.length}/160 recommended`}>
                            <Textarea id="pm_md" value={meta.data.meta_description} maxLength={320} onChange={(e) => meta.setData('meta_description', e.target.value)} />
                        </FormField>
                        <div className="rounded-lg border p-3">
                            <p className="text-[12px] text-muted-foreground">Google preview</p>
                            <p className="mt-1 truncate text-[15px] text-[#1a0dab] dark:text-[#8ab4f8]">{meta.data.meta_title || meta.data.title}</p>
                            <p className="truncate text-[12px] text-success">{page.url}</p>
                            <p className="line-clamp-2 text-[13px] text-muted-foreground">{meta.data.meta_description || 'Add a description so people know what this page is about.'}</p>
                        </div>
                        <FormField label="Share image (1200 × 630 recommended)" htmlFor="pm_og" error={(meta.errors as Record<string, string>).og_image}>
                            <ImageField id="pm_og" value={meta.data.og_image} url={ogUrl} onChange={(uuid, url) => { meta.setData('og_image', uuid); setOgUrl(url); }} />
                        </FormField>
                        <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">
                            Include in sitemap.xml <Switch checked={meta.data.in_sitemap} onCheckedChange={(c) => meta.setData('in_sitemap', c)} />
                        </label>
                        {!page.is_system && (
                            <Button type="button" variant="ghost" className="justify-start text-destructive hover:text-destructive" onClick={deletePage}><Trash2 /> Delete this page</Button>
                        )}
                    </form>
                    <SheetFooter className="flex-row justify-end gap-2 border-t p-4">
                        <Button type="button" variant="outline" onClick={() => setSettingsOpen(false)}>Cancel</Button>
                        <Button type="submit" form="meta-form" loading={meta.processing}>Save settings</Button>
                    </SheetFooter>
                </SheetContent>
            </Sheet>
        </>
    );
}
