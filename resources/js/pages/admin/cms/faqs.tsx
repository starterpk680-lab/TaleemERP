import { Head, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, House, MessageSquare, Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useBreadcrumbs } from '@/lib/page-meta';

type Faq = { id: number; question: string; answer: string; category: string; on_home: boolean; is_visible: boolean; sort_order: number };

export default function Faqs({ items, categories }: { items: Faq[]; categories: string[] }) {
    useBreadcrumbs([{ title: 'Website' }, { title: 'FAQs' }]);
    const confirm = useConfirm();
    const [list, setList] = useState(items);
    useEffect(() => setList(items), [items]);
    const [editing, setEditing] = useState<Faq | 'new' | null>(null);
    const form = useForm({ question: '', answer: '', category: 'General', on_home: false, is_visible: true });
    const groups = useMemo(() => {
        const map = new Map<string, Faq[]>();
        list.forEach((f) => map.set(f.category, [...(map.get(f.category) ?? []), f]));
        return [...map.entries()];
    }, [list]);

    const open = (f: Faq | 'new') => {
        form.clearErrors();
        form.setData(f === 'new' ? { question: '', answer: '', category: categories[0] ?? 'General', on_home: false, is_visible: true } : { question: f.question, answer: f.answer, category: f.category, on_home: f.on_home, is_visible: f.is_visible });
        setEditing(f);
    };
    const save = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        editing === 'new' ? form.post('/admin/website/faqs', opts) : form.put(`/admin/website/faqs/${(editing as Faq).id}`, opts);
    };
    const move = (group: Faq[], i: number, d: -1 | 1) => {
        const g = [...group];
        [g[i], g[i + d]] = [g[i + d], g[i]];
        const next = groups.flatMap(([c, fs]) => (c === group[0].category ? g : fs));
        setList(next);
        router.put('/admin/website/faqs/order', { ids: next.map((f) => f.id) }, { preserveScroll: true, only: ['items'] });
    };
    const remove = async (f: Faq) => {
        if (await confirm({ title: 'Delete this question?', description: f.question, confirmText: 'Delete', tone: 'danger' })) router.delete(`/admin/website/faqs/${f.id}`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="FAQs" />
            <div className="space-y-6">
                <PageHeader title="FAQs" description="Questions shown by FAQ sections. Mark the most important ones to show on the homepage; the FAQ page shows all visible questions by category." actions={<Button onClick={() => open('new')}><Plus /> Add question</Button>} />
                {list.length === 0 && <EmptyState icon={MessageSquare} title="No questions yet" action={<Button onClick={() => open('new')}><Plus /> Add question</Button>} />}
                {groups.map(([category, faqs]) => (
                    <section key={category} className="surface-card overflow-hidden">
                        <h2 className="border-b px-5 py-3 font-heading text-h4">{category} <span className="text-small font-normal text-muted-foreground">({faqs.length})</span></h2>
                        <ul className="divide-y">
                            {faqs.map((f, i) => (
                                <li key={f.id} className={`flex items-start gap-3 px-5 py-3 ${f.is_visible ? '' : 'opacity-60'}`}>
                                    <div className="min-w-0 flex-1">
                                        <p className="font-medium">{f.question}</p>
                                        <p className="mt-0.5 line-clamp-2 text-small text-muted-foreground">{f.answer}</p>
                                        <div className="mt-1.5 flex gap-2 text-[11.5px]">
                                            {f.on_home && <span className="inline-flex items-center gap-1 rounded bg-primary/10 px-1.5 py-0.5 text-primary"><House className="size-3" /> Homepage</span>}
                                            {!f.is_visible && <span className="rounded bg-muted px-1.5 py-0.5">Hidden</span>}
                                        </div>
                                    </div>
                                    <Button variant="ghost" size="icon" disabled={i === 0} onClick={() => move(faqs, i, -1)} aria-label="Move up"><ArrowUp /></Button>
                                    <Button variant="ghost" size="icon" disabled={i === faqs.length - 1} onClick={() => move(faqs, i, 1)} aria-label="Move down"><ArrowDown /></Button>
                                    <Button variant="ghost" size="icon" onClick={() => open(f)} aria-label="Edit"><Pencil /></Button>
                                    <Button variant="ghost" size="icon" onClick={() => remove(f)} aria-label="Delete"><Trash2 /></Button>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>

            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader><DialogTitle>{editing === 'new' ? 'Add question' : 'Edit question'}</DialogTitle></DialogHeader>
                    <form onSubmit={save} className="grid gap-4" noValidate>
                        <FormField label="Question" htmlFor="f_q" error={form.errors.question} required><Input id="f_q" value={form.data.question} onChange={(e) => form.setData('question', e.target.value)} /></FormField>
                        <FormField label="Answer" htmlFor="f_a" error={form.errors.answer} required><Textarea id="f_a" className="min-h-32" value={form.data.answer} onChange={(e) => form.setData('answer', e.target.value)} /></FormField>
                        <FormField label="Category" htmlFor="f_c" error={form.errors.category} required hint="Type a new name to create a category.">
                            <Input id="f_c" list="faq-categories" value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} />
                            <datalist id="faq-categories">{categories.map((c) => <option key={c} value={c} />)}</datalist>
                        </FormField>
                        <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">Show on the homepage <Switch checked={form.data.on_home} onCheckedChange={(c) => form.setData('on_home', c)} /></label>
                        <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">Visible on the website <Switch checked={form.data.is_visible} onCheckedChange={(c) => form.setData('is_visible', c)} /></label>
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
