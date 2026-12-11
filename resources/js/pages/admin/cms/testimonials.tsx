import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Quote, Star, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { ImageField } from '@/components/cms/image-field';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useBreadcrumbs } from '@/lib/page-meta';

type Item = { id: number; name: string; role: string | null; institution: string | null; city: string | null; quote: string; rating: number | null; is_visible: boolean; photo: { uuid: string; url: string } | null };

const blank = { name: '', role: '', institution: '', city: '', quote: '', rating: '' as string, is_visible: true, photo: null as string | null, confirm: false };

export default function Testimonials({ items }: { items: Item[] }) {
    useBreadcrumbs([{ title: 'Website' }, { title: 'Testimonials' }]);
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Item | 'new' | null>(null);
    const [photoUrl, setPhotoUrl] = useState<string | null>(null);
    const form = useForm({ ...blank });

    const open = (item: Item | 'new') => {
        form.clearErrors();
        if (item === 'new') {
            form.setData({ ...blank });
            setPhotoUrl(null);
        } else {
            form.setData({ name: item.name, role: item.role ?? '', institution: item.institution ?? '', city: item.city ?? '', quote: item.quote, rating: item.rating ? String(item.rating) : '', is_visible: item.is_visible, photo: item.photo?.uuid ?? null, confirm: true });
            setPhotoUrl(item.photo?.url ?? null);
        }
        setEditing(item);
    };
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, rating: d.rating === '' ? null : Number(d.rating) }));
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        editing === 'new' ? form.post('/admin/website/testimonials', opts) : form.put(`/admin/website/testimonials/${(editing as Item).id}`, opts);
    };
    const remove = async (item: Item) => {
        if (await confirm({ title: `Delete testimonial from ${item.name}?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`/admin/website/testimonials/${item.id}`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Testimonials" />
            <div className="space-y-6">
                <PageHeader
                    title="Testimonials"
                    description="Shown by any page's Testimonials section. The section is hidden automatically until at least one testimonial is visible. Only publish real quotes you have permission to use."
                    actions={<Button onClick={() => open('new')}><Plus /> Add testimonial</Button>}
                />
                {items.length === 0 ? (
                    <EmptyState icon={Quote} title="No testimonials yet" description="When institutions share feedback you can publish, add it here." action={<Button onClick={() => open('new')}><Plus /> Add testimonial</Button>} />
                ) : (
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {items.map((t) => (
                            <figure key={t.id} className={`surface-card flex flex-col p-5 ${t.is_visible ? '' : 'opacity-60'}`}>
                                {t.rating && <div className="flex gap-0.5 text-accent">{Array.from({ length: 5 }, (_, i) => <Star key={i} className={`size-4 ${i < t.rating! ? 'fill-current' : 'opacity-30'}`} />)}</div>}
                                <blockquote className="mt-2 line-clamp-5 flex-1">“{t.quote}”</blockquote>
                                <figcaption className="mt-4 flex items-center gap-3 border-t pt-4">
                                    {t.photo ? <img src={t.photo.url} alt="" className="size-10 rounded-full object-cover" /> : <span className="flex size-10 items-center justify-center rounded-full bg-primary/10 font-semibold text-primary">{t.name[0]}</span>}
                                    <span className="min-w-0 flex-1 text-small">
                                        <span className="block font-semibold">{t.name}</span>
                                        <span className="block truncate text-muted-foreground">{[t.role, t.institution, t.city].filter(Boolean).join(' · ')}</span>
                                    </span>
                                    <Button variant="ghost" size="icon" onClick={() => open(t)} aria-label="Edit"><Pencil /></Button>
                                    <Button variant="ghost" size="icon" onClick={() => remove(t)} aria-label="Delete"><Trash2 /></Button>
                                </figcaption>
                                {!t.is_visible && <p className="mt-2 text-[12px] text-muted-foreground">Hidden</p>}
                            </figure>
                        ))}
                    </div>
                )}
            </div>

            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent className="max-h-[92dvh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{editing === 'new' ? 'Add testimonial' : 'Edit testimonial'}</DialogTitle>
                        <DialogDescription>Use the person's real words and details.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={save} className="grid gap-4" noValidate>
                        <FormField label="Quote" htmlFor="t_quote" error={form.errors.quote} required>
                            <Textarea id="t_quote" value={form.data.quote} maxLength={1000} onChange={(e) => form.setData('quote', e.target.value)} />
                        </FormField>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Name" htmlFor="t_name" error={form.errors.name} required><Input id="t_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                            <FormField label="Role" htmlFor="t_role" error={form.errors.role}><Input id="t_role" placeholder="Principal" value={form.data.role} onChange={(e) => form.setData('role', e.target.value)} /></FormField>
                            <FormField label="Institution" htmlFor="t_inst" error={form.errors.institution}><Input id="t_inst" value={form.data.institution} onChange={(e) => form.setData('institution', e.target.value)} /></FormField>
                            <FormField label="City" htmlFor="t_city" error={form.errors.city}><Input id="t_city" value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} /></FormField>
                        </div>
                        <FormField label="Rating (optional)" htmlFor="t_rating" error={form.errors.rating}>
                            <div className="flex gap-1">
                                {[1, 2, 3, 4, 5].map((n) => (
                                    <button key={n} type="button" aria-label={`${n} stars`} onClick={() => form.setData('rating', form.data.rating === String(n) ? '' : String(n))} className="text-accent">
                                        <Star className={`size-6 ${Number(form.data.rating) >= n ? 'fill-current' : 'opacity-30'}`} />
                                    </button>
                                ))}
                            </div>
                        </FormField>
                        <FormField label="Photo (optional)" htmlFor="t_photo">
                            <ImageField id="t_photo" value={form.data.photo} url={photoUrl} previewClassName="h-32 w-32 object-cover" onChange={(uuid, url) => { form.setData('photo', uuid); setPhotoUrl(url); }} />
                        </FormField>
                        <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">Show on the website <Switch checked={form.data.is_visible} onCheckedChange={(c) => form.setData('is_visible', c)} /></label>
                        <label className="flex items-start gap-3 text-small">
                            <Checkbox checked={form.data.confirm} onCheckedChange={(c) => form.setData('confirm', c === true)} className="mt-0.5" />
                            <span>This is a real testimonial and I have permission to publish it.</span>
                        </label>
                        {form.errors.confirm && <p className="-mt-2 text-small text-destructive">{form.errors.confirm}</p>}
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
