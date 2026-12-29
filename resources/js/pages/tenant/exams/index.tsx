import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CalendarRange, NotebookPen, Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

export type ExamRow = { id: number; name: string; type: string; type_label: string; session_id: number; start_date: string | null; end_date: string | null; instructions: string | null; published_at: string | null };
type Props = {
    sessions: { id: number; name: string; is_current: boolean }[];
    sessionId: number | null;
    exams: (ExamRow & { papers: number; results: number; marks_entered: number })[];
    types: Record<string, string>;
    can: { create: boolean };
};

export const dateRange = (a: string | null, b: string | null) => (a ? (b && b !== a ? `${formatDate(a)} – ${formatDate(b)}` : formatDate(a)) : 'Dates not set');

export function ExamForm({ open, onOpenChange, exam, types, sessionId, url }: { open: boolean; onOpenChange: (v: boolean) => void; exam?: ExamRow; types: Record<string, string>; sessionId: number | null; url: string }) {
    const form = useForm({ session_id: exam?.session_id ?? sessionId ?? '', name: exam?.name ?? '', type: exam?.type ?? 'term', start_date: exam?.start_date ?? '', end_date: exam?.end_date ?? '', instructions: exam?.instructions ?? '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
        if (exam) form.put(url, opts);
        else form.post(url, opts);
    };
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{exam ? 'Edit exam' : 'New exam'}</DialogTitle><DialogDescription>Papers, marks and results are added after the exam is created.</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Name" htmlFor="ex_name" error={form.errors.name} required className="sm:col-span-2"><Input id="ex_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="e.g. First term exam" autoFocus /></FormField>
                        {exam?.type !== 'reexam' && <FormField label="Type" htmlFor="ex_type" error={form.errors.type} className="sm:col-span-2" hint="The final / annual exam decides who moves up to the next class. Tests and term exams do not."><NativeSelect id="ex_type" value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>{Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect></FormField>}
                        <FormField label="Starts on" htmlFor="ex_sd" error={form.errors.start_date}><Input id="ex_sd" type="date" value={form.data.start_date} onChange={(e) => form.setData('start_date', e.target.value)} /></FormField>
                        <FormField label="Ends on" htmlFor="ex_ed" error={form.errors.end_date}><Input id="ex_ed" type="date" value={form.data.end_date} min={form.data.start_date || undefined} onChange={(e) => form.setData('end_date', e.target.value)} /></FormField>
                        <FormField label="Instructions for the date sheet" htmlFor="ex_in" error={form.errors.instructions} className="sm:col-span-2"><Textarea id="ex_in" className="min-h-16" value={form.data.instructions} onChange={(e) => form.setData('instructions', e.target.value)} placeholder="e.g. Students must reach school 15 minutes before the paper." /></FormField>
                    </div>
                    {form.errors.session_id && <p className="text-small text-destructive">{form.errors.session_id}</p>}
                    <DialogFooter><Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Cancel</Button><Button type="submit" loading={form.processing}>{exam ? 'Save' : 'Create exam'}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function ExamsIndex({ sessions, sessionId, exams, types, can }: Props) {
    useBreadcrumbs([{ title: 'Exams' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'exams');
    const [creating, setCreating] = useState(false);

    return (
        <>
            <Head title="Exams" />
            <div className="space-y-6">
                <PageHeader title="Exams & marks" description="Create an exam, add papers for each class (the date sheet), enter marks, then calculate and publish results."
                    actions={<>
                        {sessions.length > 1 && <NativeSelect aria-label="Session" value={sessionId ?? ''} onChange={(e) => router.get(base, { session: e.target.value }, { preserveState: true })} className="w-40">{sessions.map((s) => <option key={s.id} value={s.id}>{s.name}{s.is_current ? ' (current)' : ''}</option>)}</NativeSelect>}
                        {can.create && sessionId && <Button onClick={() => setCreating(true)}><Plus /> New exam</Button>}
                    </>} />
                {!sessionId ? <EmptyState icon={CalendarRange} title="No academic session" description="Create an academic session first (Academics → Sessions)." /> : exams.length === 0 ? (
                    <EmptyState icon={NotebookPen} title="No exams in this session" description={can.create ? 'Create the first exam, e.g. “First term exam” or a monthly test.' : 'Exams will appear here once they are created.'} action={can.create ? <Button onClick={() => setCreating(true)}><Plus /> New exam</Button> : undefined} />
                ) : (
                    <SectionCard title="Exams" bodyClassName="p-0">
                        <ul className="divide-y">
                            {exams.map((e) => (
                                <li key={e.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                                    <Link href={`${base}/${e.id}`} className="min-w-0 font-medium hover:underline">
                                        {e.name}
                                        <span className="block text-small font-normal text-muted-foreground">{e.type_label} · {dateRange(e.start_date, e.end_date)}</span>
                                    </Link>
                                    <span className="flex flex-wrap items-center gap-3 text-small text-muted-foreground">
                                        <span>{e.papers} {e.papers === 1 ? 'paper' : 'papers'}</span>
                                        <span>{e.marks_entered} marks entered</span>
                                        {e.published_at ? <StatusBadge status="published" /> : e.results > 0 ? <StatusBadge status="pending" label="Results calculated" /> : <StatusBadge status="draft" label="In progress" />}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
            </div>
            {creating && <ExamForm open={creating} onOpenChange={setCreating} types={types} sessionId={sessionId} url={base} />}
        </>
    );
}
