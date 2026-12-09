import { localToday } from '@/lib/dates';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowUpCircle, CheckCircle2 } from 'lucide-react';
import { useEffect, useMemo, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import type { ClassOption } from '@/types/students';

type Row = { student_id: number; name: string; admission_no: string; father_name: string | null; section: string; section_id: number; roll_no: number | null; status: string; placed: boolean };
type Action = 'promote' | 'repeat' | 'leave' | 'graduate';
type Props = { sessions: { id: number; name: string; is_current: boolean }[]; classes: ClassOption[]; filters: { from: number | null; class: number | null }; suggestedTo: { session: number | null; class: number | null }; students: Row[] };

const ACTIONS: { value: Action; label: string; tone: string }[] = [
    { value: 'promote', label: 'Promote', tone: 'border-success/40 bg-success/10 text-success' },
    { value: 'repeat', label: 'Repeat', tone: 'border-warning/40 bg-warning/10 text-amber-700 dark:text-warning' },
    { value: 'graduate', label: 'Pass out', tone: 'border-primary/40 bg-primary/10 text-primary' },
    { value: 'leave', label: 'Left', tone: 'border-destructive/40 bg-destructive/10 text-destructive' },
];

export default function Promotion({ sessions, classes, filters, suggestedTo, students }: Props) {
    useBreadcrumbs([{ title: 'Students', href: tenantUrl(usePage().props.tenant?.slug ?? '', 'students') }, { title: 'Promotion' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'students/promotion');
    const confirm = useConfirm();
    const fromClass = classes.find((c) => c.id === filters.class);
    const pending = students.filter((s) => !s.placed);
    const isLast = !suggestedTo.class;

    const form = useForm({
        from_session_id: filters.from, from_class_id: filters.class, to_session_id: suggestedTo.session ?? ('' as number | ''), to_class_id: suggestedTo.class ?? ('' as number | ''), to_section_id: '' as number | '', repeat_section_id: '' as number | '',
        date: localToday(),
        decisions: {} as Record<number, { action: Action; section_id?: number | null }>,
    });
    const toClass = classes.find((c) => c.id === form.data.to_class_id);

    useEffect(() => {
        form.setData((d) => ({
            ...d, from_session_id: filters.from, from_class_id: filters.class, to_session_id: suggestedTo.session ?? '', to_class_id: suggestedTo.class ?? '',
            to_section_id: '', repeat_section_id: fromClass?.sections[0]?.id ?? '',
            decisions: Object.fromEntries(pending.map((s) => [s.student_id, { action: (isLast ? 'graduate' : 'promote') as Action }])),
        }));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [filters.from, filters.class, students]);
    useEffect(() => { if (toClass && toClass.sections.length === 1) form.setData('to_section_id', toClass.sections[0].id); /* eslint-disable-next-line react-hooks/exhaustive-deps */ }, [form.data.to_class_id]);

    const counts = useMemo(() => { const c: Record<Action, number> = { promote: 0, repeat: 0, leave: 0, graduate: 0 }; Object.values(form.data.decisions).forEach((d) => c[d.action]++); return c; }, [form.data.decisions]);
    const setAll = (a: Action) => form.setData('decisions', Object.fromEntries(pending.map((s) => [s.student_id, { action: a }])));
    const go = (next: Record<string, unknown>) => router.get(url, { ...filters, ...next }, { preserveScroll: true });

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        const toSession = sessions.find((s) => s.id === form.data.to_session_id)?.name;
        if (!(await confirm({ title: `Apply to ${pending.length} students?`, description: `${counts.promote} promoted to ${toClass?.name ?? '—'}, ${counts.repeat} repeating ${fromClass?.name}, ${counts.graduate} passing out, ${counts.leave} leaving — in session ${toSession}. New roll numbers are assigned. You can correct individual students afterwards.`, confirmText: 'Apply' }))) return;
        form.transform((d) => ({ ...d, decisions: Object.fromEntries(Object.entries(d.decisions).map(([id, v]) => [id, { action: v.action, section_id: v.section_id ?? null }])), to_class_id: d.to_class_id || null, to_section_id: d.to_section_id || null, repeat_section_id: d.repeat_section_id || null }));
        form.post(url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Promotion" />
            <form onSubmit={submit} className="space-y-6" noValidate>
                <PageHeader title="Promote students" description="End of session: move a class up into the new session, keep repeaters in the same class and mark students who left. Do one class at a time." />

                <SectionCard title="1. Choose the class">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <FormField label="From session" htmlFor="pr_from"><NativeSelect id="pr_from" value={filters.from ?? ''} onChange={(e) => go({ from: e.target.value })}>{sessions.map((s) => <option key={s.id} value={s.id}>{s.name}{s.is_current ? ' (current)' : ''}</option>)}</NativeSelect></FormField>
                        <FormField label="Class" htmlFor="pr_class"><NativeSelect id="pr_class" value={filters.class ?? ''} onChange={(e) => go({ class: e.target.value })}>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                    </div>
                </SectionCard>

                {!suggestedTo.session && sessions.length > 0 && <Alert><AlertDescription>Create the next academic session first (Academics → Sessions). Students are promoted into it.</AlertDescription></Alert>}

                {students.length === 0 ? (
                    <EmptyState icon={ArrowUpCircle} title="No active students in this class" description="Choose another class or session." />
                ) : (
                    <>
                        <SectionCard title="2. Where do they go?">
                            <div className="grid gap-4 sm:grid-cols-4">
                                <FormField label="Into session" htmlFor="pr_to" error={form.errors.to_session_id} required><NativeSelect id="pr_to" value={form.data.to_session_id} onChange={(e) => form.setData('to_session_id', e.target.value ? Number(e.target.value) : '')}><option value="">Choose</option>{sessions.filter((s) => s.id !== filters.from).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                                <FormField label="Promoted to class" htmlFor="pr_toclass" error={form.errors.to_class_id}><NativeSelect id="pr_toclass" value={form.data.to_class_id} onChange={(e) => form.setData('to_class_id', e.target.value ? Number(e.target.value) : '')}><option value="">—</option>{classes.filter((c) => c.id !== filters.class).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                                <FormField label="Section" htmlFor="pr_tosec" error={form.errors.to_section_id}><NativeSelect id="pr_tosec" value={form.data.to_section_id} disabled={!toClass} onChange={(e) => form.setData('to_section_id', e.target.value ? Number(e.target.value) : '')}><option value="">—</option>{toClass?.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                                <FormField label="Date" htmlFor="pr_date" error={form.errors.date}><Input id="pr_date" type="date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} /></FormField>
                                {counts.repeat > 0 && fromClass && fromClass.sections.length > 1 && <FormField label={`Repeaters stay in ${fromClass.name}`} htmlFor="pr_rep"><NativeSelect id="pr_rep" value={form.data.repeat_section_id} onChange={(e) => form.setData('repeat_section_id', e.target.value ? Number(e.target.value) : '')}>{fromClass.sections.map((s) => <option key={s.id} value={s.id}>Section {s.name}</option>)}</NativeSelect></FormField>}
                            </div>
                            {isLast && <p className="mt-3 text-small text-muted-foreground">{fromClass?.name} is your highest class, so students are marked as passed out by default.</p>}
                        </SectionCard>

                        <SectionCard title={`3. Decide for each student (${pending.length})`} actions={<div className="flex flex-wrap gap-1">{ACTIONS.map((a) => <Button key={a.value} type="button" size="sm" variant="ghost" onClick={() => setAll(a.value)}>All: {a.label}</Button>)}</div>}>
                            <ul className="divide-y">
                                {students.map((s) => {
                                    const d = form.data.decisions[s.student_id];
                                    return (
                                        <li key={s.student_id} className="flex flex-col gap-2 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                            <div className="min-w-0"><p className="font-medium">{s.roll_no ? <span className="mr-2 text-muted-foreground tabular-nums">{s.roll_no}.</span> : null}{s.name}</p><p className="text-small text-muted-foreground">{s.admission_no} · {s.section}{s.father_name ? ` · ${s.father_name}` : ''}{s.status === 'inactive' ? ' · inactive' : ''}</p></div>
                                            {s.placed ? (
                                                <span className="inline-flex items-center gap-1.5 text-small text-success"><CheckCircle2 className="size-4" /> Already placed in the new session</span>
                                            ) : (
                                                <div className="flex flex-wrap gap-1" role="radiogroup" aria-label={`Decision for ${s.name}`}>
                                                    {ACTIONS.map((a) => <button key={a.value} type="button" role="radio" aria-checked={d?.action === a.value} onClick={() => form.setData('decisions', { ...form.data.decisions, [s.student_id]: { action: a.value } })} className={cn('rounded-md border px-2.5 py-1 text-small transition-colors', d?.action === a.value ? `${a.tone} font-medium` : 'text-muted-foreground hover:bg-muted')}>{a.label}</button>)}
                                                </div>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </SectionCard>

                        <div className="sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 rounded-t-xl border bg-background/95 px-4 py-3 shadow-lg backdrop-blur">
                            <p className="text-small text-muted-foreground">{counts.promote} promote · {counts.repeat} repeat · {counts.graduate} pass out · {counts.leave} left</p>
                            {(form.errors as Record<string, string>).decisions && <p className="text-small text-destructive">{(form.errors as Record<string, string>).decisions}</p>}
                            <Button type="submit" loading={form.processing} disabled={pending.length === 0 || !form.data.to_session_id}><ArrowUpCircle /> Apply promotion</Button>
                        </div>
                    </>
                )}
            </form>
        </>
    );
}
