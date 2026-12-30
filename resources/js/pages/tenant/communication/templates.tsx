import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Lock, MessageSquareText, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type T = { id: number; key: string | null; name: string; body_en: string | null; body_ur: string | null; parts_en: number; parts_ur: number };

function TemplateForm({ t, url, placeholders, onClose }: { t: T | null; url: string; placeholders: string[]; onClose: () => void }) {
    const form = useForm({ name: t?.name ?? '', body_en: t?.body_en ?? '', body_ur: t?.body_ur ?? '' });
    const submit = (e: FormEvent) => { e.preventDefault(); if (t) form.put(`${url}/${t.id}`, { preserveScroll: true, onSuccess: onClose }); else form.post(url, { preserveScroll: true, onSuccess: onClose }); };
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{t ? `Edit ${t.name}` : 'New template'}</DialogTitle><DialogDescription>Write it in English, Urdu or both. Placeholders are replaced for each person.</DialogDescription></DialogHeader>
                    <FormField label="Name" htmlFor="tp_n" error={form.errors.name} required><Input id="tp_n" value={form.data.name} disabled={!!t?.key} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                    <FormField label="English" htmlFor="tp_en" error={form.errors.body_en}><Textarea id="tp_en" className="min-h-24" value={form.data.body_en} onChange={(e) => form.setData('body_en', e.target.value)} /></FormField>
                    <FormField label="Urdu" htmlFor="tp_ur" error={form.errors.body_ur}><Textarea id="tp_ur" dir="rtl" lang="ur" className="min-h-24 font-urdu text-base" value={form.data.body_ur} onChange={(e) => form.setData('body_ur', e.target.value)} /></FormField>
                    <p className="text-xs text-muted-foreground">Placeholders: {placeholders.join(' ')}</p>
                    {t?.key?.startsWith('result_') && <p className="text-xs text-muted-foreground">Sent after results are published, one SMS per student. {'{position}'} is like “1st”; {'{failed_list}'} lists subjects not passed; {'{subject_marks}'} lists every subject's marks (makes the SMS longer).</p>}
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Templates({ templates, placeholders, resultPlaceholders }: { templates: T[]; placeholders: string[]; resultPlaceholders: string[] }) {
    useBreadcrumbs([{ title: 'Message templates' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'communication/templates');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<T | 'new' | null>(null);

    return (
        <>
            <Head title="Message templates" />
            <div className="space-y-6">
                <PageHeader title="Message templates" description="Ready-made English and Urdu texts for SMS and WhatsApp. Built-in templates are used by automatic messages (absence alerts, fee reminders)." actions={<Button onClick={() => setEditing('new')}><Plus /> New template</Button>} />
                <div className="grid grid-cols-[minmax(0,1fr)] gap-4 md:grid-cols-2">
                    {templates.map((t) => (
                        <div key={t.id} className="rounded-lg border bg-card p-4">
                            <div className="flex items-start justify-between gap-2">
                                <h2 className="flex items-center gap-2 font-semibold"><MessageSquareText className="size-4 text-primary" />{t.name}{t.key && <Lock className="size-3.5 text-muted-foreground" aria-label="Built-in" />}</h2>
                                <span className="flex">
                                    <Button size="icon" variant="ghost" aria-label="Edit" onClick={() => setEditing(t)}><Pencil /></Button>
                                    {!t.key && <Button size="icon" variant="ghost" aria-label="Delete" onClick={async () => { if (await confirm({ title: `Delete ${t.name}?`, tone: 'danger', confirmText: 'Delete' })) router.delete(`${url}/${t.id}`, { preserveScroll: true }); }}><Trash2 /></Button>}
                                </span>
                            </div>
                            {t.body_en && <p className="mt-2 text-small whitespace-pre-line">{t.body_en}<span className="ml-2 text-xs text-muted-foreground">({t.parts_en} SMS)</span></p>}
                            {t.body_ur && <p dir="rtl" lang="ur" className="mt-2 font-urdu text-base">{t.body_ur}<span dir="ltr" className="mr-2 font-sans text-xs text-muted-foreground">({t.parts_ur} SMS)</span></p>}
                        </div>
                    ))}
                </div>
            </div>
            {editing && <TemplateForm t={editing === 'new' ? null : editing} url={url} placeholders={editing !== 'new' && editing.key?.startsWith('result_') ? resultPlaceholders : placeholders} onClose={() => setEditing(null)} />}
        </>
    );
}
