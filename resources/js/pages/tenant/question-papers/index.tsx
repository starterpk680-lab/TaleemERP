import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Copy, FileQuestion, Library, Pencil, Plus, Printer, Search, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import type { Paginated } from '@/types/pagination';

type Option = { id: number; name: string };
type Row = { id: number; title: string; class: string | null; subject: string | null; total_marks: number; status: string; questions: number; updated_at: string | null; editor: string | null };
type Props = {
    papers: Paginated<Row>;
    filters: { class: number | null; subject: number | null; search: string | null };
    classes: Option[]; subjects: Option[]; exams: Option[];
    can: { create: boolean; edit: boolean; delete: boolean };
};

export default function QuestionPapers({ papers, filters, classes, subjects, exams, can }: Props) {
    useBreadcrumbs([{ title: 'Question papers' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'question-papers');
    const confirm = useConfirm();
    const [creating, setCreating] = useState(false);
    const [search, setSearch] = useState(filters.search ?? '');
    const form = useForm({ title: '', class_id: filters.class ?? '', subject_id: filters.subject ?? '', exam_id: '' });
    const filter = (patch: Record<string, unknown>) => router.get(base, { ...filters, ...patch }, { preserveState: true, replace: true });
    const create = (e: FormEvent) => { e.preventDefault(); form.post(base); };
    const remove = async (p: Row) => {
        if (await confirm({ title: `Delete “${p.title}”?`, description: 'The paper is removed from this list.', confirmText: 'Delete', tone: 'danger' })) router.delete(`${base}/${p.id}`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Question papers" />
            <div className="space-y-6">
                <PageHeader title="Question papers" description="Make printable papers with sections, MCQs, short and long questions, images and optional Urdu text."
                    actions={can.create ? <><Button asChild><Link href={`${base}/generate`}><Library /> Generate from bank</Link></Button><Button variant="outline" onClick={() => setCreating(true)}><Plus /> Blank paper</Button></> : undefined} />
                <form className="flex flex-wrap gap-2" onSubmit={(e) => { e.preventDefault(); filter({ search: search || null }); }}>
                    <div className="relative w-full sm:w-64"><Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" /><Input className="pl-8" placeholder="Search by title" value={search} onChange={(e) => setSearch(e.target.value)} aria-label="Search" /></div>
                    <NativeSelect aria-label="Class" className="w-40" value={filters.class ?? ''} onChange={(e) => filter({ class: e.target.value || null })}><option value="">All classes</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect>
                    <NativeSelect aria-label="Subject" className="w-44" value={filters.subject ?? ''} onChange={(e) => filter({ subject: e.target.value || null })}><option value="">All subjects</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect>
                </form>
                {papers.data.length === 0 ? (
                    <EmptyState icon={FileQuestion} title={filters.class || filters.subject || filters.search ? 'No papers match' : 'No question papers yet'} description={can.create ? 'Generate a paper from the question bank in a minute, or start a blank one and write your own questions.' : undefined} action={can.create ? <span className="flex flex-wrap justify-center gap-2"><Button asChild><Link href={`${base}/generate`}><Library /> Generate from bank</Link></Button><Button variant="outline" onClick={() => setCreating(true)}><Plus /> Blank paper</Button></span> : undefined} />
                ) : (
                    <div className="overflow-hidden rounded-lg border">
                        <ul className="divide-y">
                            {papers.data.map((p) => (
                                <li key={p.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                                    <Link href={`${base}/${p.id}`} className="min-w-0 font-medium hover:underline">{p.title}
                                        <span className="block text-small font-normal text-muted-foreground">{[p.class, p.subject].filter(Boolean).join(' · ') || 'No class or subject'} · {p.questions} {p.questions === 1 ? 'question' : 'questions'} · {Number(p.total_marks)} marks · edited {formatDate(p.updated_at)}{p.editor ? ` by ${p.editor}` : ''}</span>
                                    </Link>
                                    <span className="flex items-center gap-1">
                                        <StatusBadge status={p.status} />
                                        <Button variant="ghost" size="icon" asChild aria-label="Edit"><Link href={`${base}/${p.id}`}><Pencil /></Link></Button>
                                        <Button variant="ghost" size="icon" asChild aria-label="Print"><a href={`${base}/${p.id}/print`} target="_blank" rel="noopener"><Printer /></a></Button>
                                        {can.create && <Button variant="ghost" size="icon" aria-label="Duplicate" onClick={() => router.post(`${base}/${p.id}/duplicate`)}><Copy /></Button>}
                                        {can.delete && <Button variant="ghost" size="icon" aria-label="Delete" onClick={() => remove(p)}><Trash2 /></Button>}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                <Pagination page={papers} />
            </div>
            <Dialog open={creating} onOpenChange={setCreating}>
                <DialogContent>
                    <form onSubmit={create} noValidate className="space-y-4">
                        <DialogHeader><DialogTitle>New question paper</DialogTitle><DialogDescription>You can change all of this later in the editor.</DialogDescription></DialogHeader>
                        <FormField label="Title" htmlFor="qp_t" error={form.errors.title} required><Input id="qp_t" autoFocus value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} placeholder="e.g. Class 8 Science — First term" /></FormField>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <FormField label="Class" htmlFor="qp_c" error={form.errors.class_id}><NativeSelect id="qp_c" value={form.data.class_id} onChange={(e) => form.setData('class_id', e.target.value)}><option value="">—</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                            <FormField label="Subject" htmlFor="qp_s" error={form.errors.subject_id}><NativeSelect id="qp_s" value={form.data.subject_id} onChange={(e) => form.setData('subject_id', e.target.value)}><option value="">—</option>{subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                            <FormField label="Exam (optional)" htmlFor="qp_e" error={form.errors.exam_id} className="sm:col-span-2"><NativeSelect id="qp_e" value={form.data.exam_id} onChange={(e) => form.setData('exam_id', e.target.value)}><option value="">—</option>{exams.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</NativeSelect></FormField>
                        </div>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setCreating(false)}>Cancel</Button><Button type="submit" loading={form.processing}>Create and edit</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
