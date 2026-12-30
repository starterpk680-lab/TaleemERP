import { Head, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowDownToLine, ArrowUpFromLine, Boxes, History, Pencil, Plus, Search, SlidersHorizontal, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { SuggestInput } from '@/components/form/suggest-input';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Item = { id: number; name: string; category: string | null; unit: string; location: string | null; min_stock: number; stock: number; low: boolean };
type Move = { id: number; type: 'in' | 'out' | 'adjust'; quantity: number; unit_cost: number | null; date: string; party: string | null; note: string | null; by: string | null };
type Props = { items: Item[]; history: Move[]; historyItem: number | null; categories: string[]; lowCount: number; filters: { search: string | null; category: string | null; low: boolean }; today: string; can: { create: boolean; edit: boolean; delete: boolean } };
const n = (v: number) => String(Number(v));

function ItemForm({ item, url, categories, onClose }: { item: Item | null; url: string; categories: string[]; onClose: () => void }) {
    const form = useForm({ name: item?.name ?? '', category: item?.category ?? '', unit: item?.unit ?? 'pcs', location: item?.location ?? '', min_stock: item ? n(item.min_stock) : '', opening_stock: '' });
    const submit = (e: FormEvent) => { e.preventDefault(); if (item) form.put(`${url}/${item.id}`, { preserveScroll: true, onSuccess: onClose }); else form.post(url, { preserveScroll: true, onSuccess: onClose }); };
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent>
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{item ? 'Edit item' : 'Add an item'}</DialogTitle><DialogDescription>Stationery, furniture, lab equipment, uniforms, cleaning supplies…</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Name" htmlFor="iv_n" error={form.errors.name} required className="sm:col-span-2"><Input id="iv_n" autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                        <FormField label="Category" htmlFor="iv_c" error={form.errors.category}><SuggestInput id="iv_c" suggestions={categories} value={form.data.category} onValueChange={(v) => form.setData('category', v)} /></FormField>
                        <FormField label="Unit" htmlFor="iv_u" error={form.errors.unit} required><Input id="iv_u" value={form.data.unit} onChange={(e) => form.setData('unit', e.target.value)} placeholder="pcs, box, ream…" /></FormField>
                        <FormField label="Kept at" htmlFor="iv_l" error={form.errors.location}><Input id="iv_l" value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} placeholder="e.g. Store room" /></FormField>
                        <FormField label="Warn below" htmlFor="iv_m" error={form.errors.min_stock} hint="Low-stock level (optional)"><Input id="iv_m" type="number" min={0} value={form.data.min_stock} onChange={(e) => form.setData('min_stock', e.target.value)} /></FormField>
                        {!item && <FormField label="Current stock" htmlFor="iv_o" error={form.errors.opening_stock}><Input id="iv_o" type="number" min={0} value={form.data.opening_stock} onChange={(e) => form.setData('opening_stock', e.target.value)} /></FormField>}
                    </div>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function MoveForm({ item, type, url, today, onClose }: { item: Item; type: Move['type']; url: string; today: string; onClose: () => void }) {
    const form = useForm({ type, quantity: '', unit_cost: '', date: today, party: '', note: '' });
    const err = form.errors as Record<string, string>;
    const title = { in: `Add stock · ${item.name}`, out: `Issue · ${item.name}`, adjust: `Adjust · ${item.name}` }[type];
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent>
                <form onSubmit={(e) => { e.preventDefault(); form.post(`${url}/${item.id}/movements`, { preserveScroll: true, onSuccess: onClose }); }} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{title}</DialogTitle><DialogDescription>In stock: {n(item.stock)} {item.unit}.{type === 'adjust' ? ' Use a minus number to reduce (e.g. damaged or lost).' : ''}</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label={`Quantity (${item.unit})`} htmlFor="mv_q" error={err.quantity} required><Input id="mv_q" type="number" autoFocus value={form.data.quantity} onChange={(e) => form.setData('quantity', e.target.value)} /></FormField>
                        <FormField label="Date" htmlFor="mv_d" error={err.date}><Input id="mv_d" type="date" max={today} value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} /></FormField>
                        {type === 'in' && <FormField label="Unit cost (Rs)" htmlFor="mv_c" error={err.unit_cost} hint="Optional"><Input id="mv_c" type="number" min={0} value={form.data.unit_cost} onChange={(e) => form.setData('unit_cost', e.target.value)} /></FormField>}
                        {type !== 'adjust' && <FormField label={type === 'in' ? 'Supplier' : 'Issued to'} htmlFor="mv_p" error={err.party}><Input id="mv_p" value={form.data.party} onChange={(e) => form.setData('party', e.target.value)} placeholder={type === 'out' ? 'e.g. Class 5 / Mr. Ali' : ''} /></FormField>}
                        <FormField label="Note" htmlFor="mv_n" error={err.note} required={type === 'adjust'} className="sm:col-span-2"><Input id="mv_n" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></FormField>
                    </div>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Inventory({ items, history, historyItem, categories, lowCount, filters, today, can }: Props) {
    useBreadcrumbs([{ title: 'Inventory' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'inventory');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Item | 'new' | null>(null);
    const [moving, setMoving] = useState<{ item: Item; type: Move['type'] } | null>(null);
    const [search, setSearch] = useState(filters.search ?? '');
    const go = (p: Record<string, unknown>) => router.get(url, { search: filters.search ?? undefined, category: filters.category ?? undefined, low: filters.low ? 1 : undefined, ...p }, { preserveState: true, preserveScroll: true });
    const hItem = items.find((i) => i.id === historyItem);

    return (
        <>
            <Head title="Inventory" />
            <div className="space-y-6">
                <PageHeader title="Inventory" description="What the school has, what was bought and what was issued." actions={can.create ? <Button onClick={() => setEditing('new')}><Plus /> Add item</Button> : undefined} />
                <div className="flex flex-wrap gap-2">
                    <form className="relative w-full sm:w-64" onSubmit={(e) => { e.preventDefault(); go({ search: search || undefined }); }}><Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" /><Input className="pl-8" aria-label="Search items" placeholder="Search items" value={search} onChange={(e) => setSearch(e.target.value)} /></form>
                    {categories.length > 0 && <NativeSelect aria-label="Category" className="w-44" value={filters.category ?? ''} onChange={(e) => go({ category: e.target.value || undefined })}><option value="">All categories</option>{categories.map((c) => <option key={c}>{c}</option>)}</NativeSelect>}
                    {lowCount > 0 && <Button variant={filters.low ? 'default' : 'outline'} onClick={() => go({ low: filters.low ? undefined : 1 })}><AlertTriangle /> Low stock ({lowCount})</Button>}
                </div>
                {items.length === 0 ? <EmptyState icon={Boxes} title={filters.search || filters.category || filters.low ? 'No items match' : 'No items yet'} /> : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-small">
                            <thead className="border-b bg-muted/40 text-left text-muted-foreground"><tr><th className="px-3 py-2 font-medium">Item</th><th className="px-3 py-2 font-medium">Category</th><th className="px-3 py-2 text-right font-medium">In stock</th><th className="px-3 py-2" /></tr></thead>
                            <tbody className="divide-y">
                                {items.map((i) => (
                                    <tr key={i.id} className={cn(historyItem === i.id && 'bg-primary/5')}>
                                        <td className="px-3 py-2"><span className="font-medium">{i.name}</span>{i.location && <span className="block text-xs text-muted-foreground">{i.location}</span>}</td>
                                        <td className="px-3 py-2">{i.category ?? '—'}</td>
                                        <td className={cn('px-3 py-2 text-right tabular-nums whitespace-nowrap', i.low && 'font-semibold text-destructive')}>{n(i.stock)} {i.unit}{i.low && <span className="block text-xs font-normal">below {n(i.min_stock)}</span>}</td>
                                        <td className="px-3 py-2 text-right whitespace-nowrap">
                                            {(can.edit || can.create) && <>
                                                <Button size="sm" variant="ghost" onClick={() => setMoving({ item: i, type: 'in' })}><ArrowDownToLine /> In</Button>
                                                <Button size="sm" variant="ghost" disabled={i.stock <= 0} onClick={() => setMoving({ item: i, type: 'out' })}><ArrowUpFromLine /> Issue</Button>
                                                <Button size="icon" variant="ghost" aria-label="Adjust stock" onClick={() => setMoving({ item: i, type: 'adjust' })}><SlidersHorizontal /></Button>
                                            </>}
                                            <Button size="icon" variant="ghost" aria-label="History" onClick={() => go({ item: historyItem === i.id ? undefined : i.id })}><History /></Button>
                                            {can.edit && <Button size="icon" variant="ghost" aria-label="Edit" onClick={() => setEditing(i)}><Pencil /></Button>}
                                            {can.delete && <Button size="icon" variant="ghost" aria-label="Remove" onClick={async () => { if (await confirm({ title: `Remove ${i.name}?`, tone: 'danger', confirmText: 'Remove' })) router.delete(`${url}/${i.id}`, { preserveScroll: true }); }}><Trash2 /></Button>}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {hItem && (
                    <div className="rounded-lg border">
                        <h2 className="border-b px-4 py-2.5 font-semibold">History · {hItem.name}</h2>
                        {history.length === 0 ? <p className="p-4 text-small text-muted-foreground">No movements yet.</p> : (
                            <ul className="divide-y">{history.map((m) => (
                                <li key={m.id} className="flex flex-wrap justify-between gap-2 px-4 py-2 text-small">
                                    <span>{formatDate(m.date)} · {{ in: 'Stock in', out: 'Issued', adjust: 'Adjusted' }[m.type]}{m.party ? ` · ${m.party}` : ''}{m.note ? ` · ${m.note}` : ''}<span className="block text-xs text-muted-foreground">{m.by}</span></span>
                                    <span className={cn('tabular-nums font-medium', m.quantity < 0 ? 'text-destructive' : 'text-success')}>{m.quantity > 0 ? '+' : ''}{n(m.quantity)} {hItem.unit}{m.unit_cost ? <span className="block text-right text-xs font-normal text-muted-foreground">@ {formatMoney(m.unit_cost)}</span> : null}</span>
                                </li>
                            ))}</ul>
                        )}
                    </div>
                )}
            </div>
            {editing && <ItemForm item={editing === 'new' ? null : editing} url={url} categories={categories} onClose={() => setEditing(null)} />}
            {moving && <MoveForm item={moving.item} type={moving.type} url={url} today={today} onClose={() => setMoving(null)} />}
        </>
    );
}
