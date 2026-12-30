import { Head, Link, useForm } from '@inertiajs/react';
import { ExternalLink, FilePlus2, Lock, Pencil } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DataTable } from '@/components/data/data-table';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { timeAgo } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';

type Row = { id: number; slug: string; title: string; status: string; is_system: boolean; url: string; sections: number; visible_sections: number; updated_at: string };

const slugify = (s: string) => s.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 78);

export default function CmsPages({ pages }: { pages: Row[] }) {
    useBreadcrumbs([{ title: 'Website' }, { title: 'Pages' }]);
    const [open, setOpen] = useState(false);
    const [touched, setTouched] = useState(false);
    const form = useForm({ title: '', slug: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/admin/website/pages', { onSuccess: () => setOpen(false) });
    };

    return (
        <>
            <Head title="Website pages" />
            <div className="space-y-6">
                <PageHeader
                    title="Website pages"
                    description="Every page of the public website. Changes go live as soon as you save."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <a href="/" target="_blank" rel="noreferrer"><ExternalLink /> View website</a>
                            </Button>
                            <Button onClick={() => { form.reset(); setTouched(false); setOpen(true); }}>
                                <FilePlus2 /> New page
                            </Button>
                        </>
                    }
                />
                <DataTable
                    rows={pages}
                    rowKey={(r) => r.id}
                    columns={[
                        {
                            key: 'title',
                            header: 'Page',
                            cell: (r) => (
                                <Link href={`/admin/website/pages/${r.id}`} className="font-medium hover:text-primary">
                                    <span className="flex items-center gap-1.5">{r.title} {r.is_system && <Lock className="size-3.5 text-muted-foreground" aria-label="Core page" />}</span>
                                    <span className="block text-small font-normal text-muted-foreground">{r.slug === 'home' ? '/' : `/${r.slug}`}</span>
                                </Link>
                            ),
                        },
                        { key: 'sections', header: 'Sections', cell: (r) => `${r.visible_sections} shown${r.sections > r.visible_sections ? ` · ${r.sections - r.visible_sections} hidden` : ''}` },
                        { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status === 'published' ? 'active' : 'inactive'} label={r.status === 'published' ? 'Published' : 'Draft'} /> },
                        { key: 'updated', header: 'Updated', cell: (r) => timeAgo(r.updated_at) },
                    ]}
                    actions={(r) => (
                        <div className="flex justify-end gap-1">
                            <Button variant="ghost" size="sm" asChild>
                                <a href={`${r.url}${r.status === 'draft' ? '?preview=1' : ''}`} target="_blank" rel="noreferrer" aria-label={`Open ${r.title}`}><ExternalLink /></a>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={`/admin/website/pages/${r.id}`}><Pencil /> Edit</Link>
                            </Button>
                        </div>
                    )}
                />
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>New page</DialogTitle>
                        <DialogDescription>The page starts as a draft so you can build it before visitors see it.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="grid gap-4" noValidate>
                        <FormField label="Title" htmlFor="np_title" error={form.errors.title} required>
                            <Input id="np_title" value={form.data.title} onChange={(e) => form.setData({ title: e.target.value, slug: touched ? form.data.slug : slugify(e.target.value) })} />
                        </FormField>
                        <FormField label="Address" htmlFor="np_slug" error={form.errors.slug} required hint={`${typeof window !== 'undefined' ? window.location.host : ''}/${form.data.slug || 'your-page'}`}>
                            <Input id="np_slug" value={form.data.slug} onChange={(e) => { setTouched(true); form.setData('slug', slugify(e.target.value)); }} />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
                            <Button type="submit" loading={form.processing}>Create page</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
