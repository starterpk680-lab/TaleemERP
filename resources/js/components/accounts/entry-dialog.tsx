import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { FilePicker } from '@/components/form/file-picker';
import { NativeSelect } from '@/components/form/native-select';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { localToday } from '@/lib/dates';

export type Entry = { id: number; date: string; amount: number; category_id: number; party: string | null; method: string; reference: string | null; description: string | null };

/** Add / edit an expense or income entry (with optional receipt photo/PDF). */
export function EntryDialog({ kind, entry, url, categoryUrl, categories, methods, onClose, note }: {
    kind: 'expense' | 'income'; entry: Entry | null; url: string; categoryUrl: string; categories: { id: number; name: string }[]; methods: Record<string, string>; onClose: () => void; note?: string;
}) {
    const dateKey = kind === 'expense' ? 'spent_on' : 'received_on';
    const partyKey = kind === 'expense' ? 'payee' : 'payer';
    const form = useForm<Record<string, string | number | File | null>>({
        category_id: entry?.category_id ?? categories[0]?.id ?? '', [dateKey]: entry?.date ?? localToday(), amount: entry ? String(entry.amount) : '', [partyKey]: entry?.party ?? '',
        method: entry?.method ?? 'cash', reference: entry?.reference ?? '', description: entry?.description ?? '', attachment: null,
    });
    const [newCat, setNewCat] = useState<string | null>(null);
    const cat = useForm({ name: '' });
    const err = form.errors as Record<string, string>;
    const submit = (e: FormEvent) => { e.preventDefault(); form.post(entry ? `${url}/${entry.id}` : url, { preserveScroll: true, forceFormData: true, onSuccess: onClose }); };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader><DialogTitle>{entry ? 'Edit' : 'Add'} {kind === 'expense' ? 'expense' : 'income'}</DialogTitle>{note && <DialogDescription>{note}</DialogDescription>}</DialogHeader>
                <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2" noValidate>
                    <FormField label="Category" htmlFor="e_cat" error={err.category_id} className="sm:col-span-2">
                        {newCat === null ? (
                            <div className="flex gap-2">
                                <NativeSelect id="e_cat" value={String(form.data.category_id)} onChange={(e) => form.setData('category_id', Number(e.target.value))}>{categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect>
                                <Button type="button" variant="outline" onClick={() => setNewCat('')}>New</Button>
                            </div>
                        ) : (
                            <div className="flex gap-2">
                                <Input autoFocus value={cat.data.name} onChange={(e) => cat.setData('name', e.target.value)} placeholder="Category name" aria-label="New category" />
                                <Button type="button" loading={cat.processing} onClick={() => cat.post(categoryUrl, { preserveScroll: true, preserveState: true, onSuccess: () => { setNewCat(null); cat.reset(); } })}>Add</Button>
                                <Button type="button" variant="ghost" onClick={() => setNewCat(null)}>Cancel</Button>
                            </div>
                        )}
                        {cat.errors.name && <p className="text-small text-destructive">{cat.errors.name}</p>}
                    </FormField>
                    <FormField label="Date" htmlFor="e_date" error={err[dateKey]} required><Input id="e_date" type="date" max={localToday()} value={String(form.data[dateKey])} onChange={(e) => form.setData(dateKey, e.target.value)} /></FormField>
                    <FormField label="Amount (Rs)" htmlFor="e_amt" error={err.amount} required><Input id="e_amt" type="number" min={1} inputMode="numeric" value={String(form.data.amount)} onChange={(e) => form.setData('amount', e.target.value)} /></FormField>
                    <FormField label={kind === 'expense' ? 'Paid to' : 'Received from'} htmlFor="e_party" error={err[partyKey]}><Input id="e_party" value={String(form.data[partyKey] ?? '')} onChange={(e) => form.setData(partyKey, e.target.value)} /></FormField>
                    <FormField label="Method" htmlFor="e_method" error={err.method}><NativeSelect id="e_method" value={String(form.data.method)} onChange={(e) => form.setData('method', e.target.value)}>{Object.entries(methods).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                    <FormField label="Reference / bill no." htmlFor="e_ref" error={err.reference}><Input id="e_ref" value={String(form.data.reference ?? '')} onChange={(e) => form.setData('reference', e.target.value)} /></FormField>
                    <FormField label="Bill / receipt (photo or PDF)" htmlFor="e_file" error={err.attachment}><FilePicker id="e_file" accept=".pdf,image/*" files={form.data.attachment ? [form.data.attachment as File] : []} onFilesChange={(fs) => form.setData('attachment', fs[0] ?? null)} /></FormField>
                    <FormField label="Details" htmlFor="e_desc" error={err.description} className="sm:col-span-2"><Textarea id="e_desc" className="min-h-16" value={String(form.data.description ?? '')} onChange={(e) => form.setData('description', e.target.value)} /></FormField>
                    <DialogFooter className="sm:col-span-2"><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
