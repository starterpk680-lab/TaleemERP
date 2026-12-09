import { Head, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CornerDownRight, ExternalLink, Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { CmsIcon, IconPicker } from '@/components/cms/icon-picker';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useBreadcrumbs } from '@/lib/page-meta';

type Item = { id: number; location: string; parent_id: number | null; label: string; url: string; icon: string | null; description: string | null; new_tab: boolean; is_visible: boolean; sort_order: number };

export default function Menus({ locations, items, pages }: { locations: Record<string, string>; items: Item[]; pages: { title: string; url: string }[]; icons: string[] }) {
    useBreadcrumbs([{ title: 'Website' }, { title: 'Menus' }]);
    const confirm = useConfirm();
    const [list, setList] = useState(items);
    useEffect(() => setList(items), [items]);
    const [tab, setTab] = useState('header');
    const [editing, setEditing] = useState<Item | 'new' | null>(null);
    const form = useForm({ location: 'header', parent_id: '' as string, label: '', url: '', icon: 'circle-check', description: '', new_tab: false, is_visible: true });

    const open = (item: Item | 'new', parent?: number) => {
        form.clearErrors();
        form.setData(
            item === 'new'
                ? { location: tab, parent_id: parent ? String(parent) : '', label: '', url: '', icon: 'circle-check', description: '', new_tab: false, is_visible: true }
                : { location: item.location, parent_id: item.parent_id ? String(item.parent_id) : '', label: item.label, url: item.url, icon: item.icon ?? 'circle-check', description: item.description ?? '', new_tab: item.new_tab, is_visible: item.is_visible },
        );
        setEditing(item);
    };
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, parent_id: d.parent_id ? Number(d.parent_id) : null, icon: d.parent_id ? d.icon : null }));
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        editing === 'new' ? form.post('/admin/website/menus', opts) : form.put(`/admin/website/menus/${(editing as Item).id}`, opts);
    };
    const siblings = (item: Item) => list.filter((x) => x.location === item.location && x.parent_id === item.parent_id).sort((a, b) => a.sort_order - b.sort_order || a.id - b.id);
    const move = (item: Item, d: -1 | 1) => {
        const sibs = siblings(item);
        const i = sibs.findIndex((x) => x.id === item.id);
        [sibs[i], sibs[i + d]] = [sibs[i + d], sibs[i]];
        const orderMap = new Map(sibs.map((x, idx) => [x.id, idx]));
        setList(list.map((x) => (orderMap.has(x.id) ? { ...x, sort_order: orderMap.get(x.id)! } : x)));
        router.put('/admin/website/menus/order', { ids: sibs.map((x) => x.id) }, { preserveScroll: true, only: ['items'] });
    };
    const remove = async (item: Item) => {
        const kids = list.filter((x) => x.parent_id === item.id).length;
        if (await confirm({ title: `Remove “${item.label}”?`, description: kids ? `Its ${kids} dropdown link(s) will be removed too.` : undefined, confirmText: 'Remove', tone: 'danger' }))
            router.delete(`/admin/website/menus/${item.id}`, { preserveScroll: true });
    };

    const Row = ({ item, child = false }: { item: Item; child?: boolean }) => {
        const sibs = siblings(item);
        const i = sibs.findIndex((x) => x.id === item.id);
        return (
            <div className={`flex items-center gap-2 py-2.5 pr-2 ${child ? 'pl-10' : 'pl-4'} ${item.is_visible ? '' : 'opacity-55'}`}>
                {child ? <CornerDownRight className="size-4 shrink-0 text-muted-foreground" /> : null}
                {child && item.icon && <CmsIcon name={item.icon} className="size-4 shrink-0 text-primary" />}
                <div className="min-w-0 flex-1">
                    <p className="truncate font-medium">{item.label} {item.new_tab && <ExternalLink className="inline size-3.5 text-muted-foreground" />}</p>
                    <p className="truncate font-mono text-[12px] text-muted-foreground">{item.url}</p>
                </div>
                {!item.is_visible && <span className="rounded bg-muted px-1.5 text-[11px]">Hidden</span>}
                {item.location === 'header' && !child && (
                    <Button variant="ghost" size="sm" className="hidden sm:inline-flex" onClick={() => open('new', item.id)}><Plus /> Dropdown link</Button>
                )}
                <Button variant="ghost" size="icon" disabled={i === 0} onClick={() => move(item, -1)} aria-label="Move up"><ArrowUp /></Button>
                <Button variant="ghost" size="icon" disabled={i === sibs.length - 1} onClick={() => move(item, 1)} aria-label="Move down"><ArrowDown /></Button>
                <Button variant="ghost" size="icon" onClick={() => open(item)} aria-label="Edit"><Pencil /></Button>
                <Button variant="ghost" size="icon" onClick={() => remove(item)} aria-label="Remove"><Trash2 /></Button>
            </div>
        );
    };

    return (
        <>
            <Head title="Menus" />
            <div className="space-y-6">
                <PageHeader title="Menus" description="Links in the website header and footer. Header links with dropdown links open a menu." actions={<Button onClick={() => open('new')}><Plus /> Add link</Button>} />
                <Tabs value={tab} onValueChange={setTab}>
                    <TabsList className="flex-wrap">
                        {Object.entries(locations).map(([k, l]) => <TabsTrigger key={k} value={k}>{l}</TabsTrigger>)}
                    </TabsList>
                    {Object.keys(locations).map((loc) => {
                        const top = list.filter((x) => x.location === loc && !x.parent_id).sort((a, b) => a.sort_order - b.sort_order || a.id - b.id);
                        return (
                            <TabsContent key={loc} value={loc}>
                                <div className="surface-card divide-y overflow-hidden">
                                    {top.map((item) => (
                                        <div key={item.id}>
                                            <Row item={item} />
                                            {list.filter((x) => x.parent_id === item.id).sort((a, b) => a.sort_order - b.sort_order || a.id - b.id).map((c) => <Row key={c.id} item={c} child />)}
                                        </div>
                                    ))}
                                    {top.length === 0 && <p className="p-8 text-center text-muted-foreground">No links here yet.</p>}
                                </div>
                                {loc === 'header' && <p className="mt-3 text-small text-muted-foreground">"Sign In" and "Get Started" buttons are always shown on the right of the header.</p>}
                            </TabsContent>
                        );
                    })}
                </Tabs>
            </div>

            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{editing === 'new' ? 'Add link' : 'Edit link'}</DialogTitle>
                        <DialogDescription>{form.data.parent_id ? 'A link inside a header dropdown, with an icon and short description.' : `Shown in: ${locations[form.data.location]}`}</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={save} className="grid gap-4" noValidate>
                        {editing === 'new' && !form.data.parent_id && (
                            <FormField label="Menu" htmlFor="m_loc" error={form.errors.location}>
                                <NativeSelect id="m_loc" value={form.data.location} onChange={(e) => form.setData('location', e.target.value)}>
                                    {Object.entries(locations).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
                                </NativeSelect>
                            </FormField>
                        )}
                        <FormField label="Label" htmlFor="m_label" error={form.errors.label} required><Input id="m_label" value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} /></FormField>
                        <FormField label="Link" htmlFor="m_url" error={form.errors.url} required hint="A page like /pricing, a section like /features#feature-fees, or a full https:// link.">
                            <Input id="m_url" list="menu-pages" value={form.data.url} onChange={(e) => form.setData('url', e.target.value)} />
                            <datalist id="menu-pages">{pages.map((p) => <option key={p.url} value={p.url}>{p.title}</option>)}</datalist>
                        </FormField>
                        {form.data.parent_id && (
                            <div className="grid gap-4 sm:grid-cols-[10rem_1fr]">
                                <FormField label="Icon" htmlFor="m_icon"><IconPicker id="m_icon" value={form.data.icon} onChange={(v) => form.setData('icon', v)} /></FormField>
                                <FormField label="Short description" htmlFor="m_desc" error={form.errors.description}><Input id="m_desc" maxLength={150} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></FormField>
                            </div>
                        )}
                        <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">Open in a new tab <Switch checked={form.data.new_tab} onCheckedChange={(c) => form.setData('new_tab', c)} /></label>
                        <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">Visible <Switch checked={form.data.is_visible} onCheckedChange={(c) => form.setData('is_visible', c)} /></label>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button>
                            <Button type="submit" loading={form.processing}>Save</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
