import { localToday } from '@/lib/dates';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowUpCircle, CheckCircle2, Info, Sparkles, TriangleAlert } from 'lucide-react';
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
type Action = 'promote' | 'repeat' | 'leave' | 'graduate' | 'wait';
type Result = { result: 'pass' | 'fail' | 'incomplete' | string; percentage: number; grade: string; failed_subjects: number; reexam?: 'waiting' | 'done' };
type ExamOption = { id: number; name: string; type: string; type_label: string; end_date: string | null; published: boolean };
type Props = { sessions: { id: number; name: string; is_current: boolean }[]; classes: ClassOption[]; filters: { from: number | null; class: number | null; exam: number | null }; suggestedTo: { session: number | null; class: number | null }; students: Row[]; moved: number; exams: ExamOption[]; finalWaiting: { id: number; name: string } | null; results: Record<number, Result>; reexam: { max: number; exam: { id: number; name: string } | null } | null };

const ALL_ACTIONS: { value: Action; label: string; tone: string; help: string }[] = [
    { value: 'promote', label: 'Promote', tone: 'border-success/40 bg-success/10 text-success', help: 'Moves up to the next class in the new session.' },
    { value: 'repeat', label: 'Repeat', tone: 'border-warning/40 bg-warning/10 text-amber-700 dark:text-warning', help: 'Stays in the same class for the new session. No class to choose.' },
    { value: 'graduate', label: 'Pass out', tone: 'border-primary/40 bg-primary/10 text-primary', help: 'Finished school (completed the last class, e.g. Matric or 2nd year). Leaves with a passed-out record.' },
    { value: 'leave', label: 'Left', tone: 'border-destructive/40 bg-destructive/10 text-destructive', help: 'Left the school (moved away, changed school). No class to choose.' },
    { value: 'wait', label: 'Decide later', tone: 'border-info/40 bg-info/10 text-info', help: 'Waits for the re-exam. Stays here for now; come back when it is decided.' },
];

export default function Promotion({ sessions, classes, filters, suggestedTo, students, moved, exams, finalWaiting, results, reexam }: Props) {
    // Waiting is only offered where the school holds a re-exam.
    const ACTIONS = ALL_ACTIONS.filter((a) => a.value !== 'wait' || reexam);
    useBreadcrumbs([{ title: 'Students', href: tenantUrl(usePage().props.tenant?.slug ?? '', 'students') }, { title: 'Promotion' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'students/promotion');
    const confirm = useConfirm();
    const fromClass = classes.find((c) => c.id === filters.class);
    const pending = students.filter((s) => !s.placed);
    const isLast = !suggestedTo.class;
    const hasResults = Object.keys(results).length > 0;
    const exam = exams.find((x) => x.id === filters.exam);
    const fromSession = sessions.find((s) => s.id === filters.from);
    const nextSession = sessions.find((s) => s.id === suggestedTo.session);
    /** Pass → promote (or pass out from the last class); fail → repeat, or wait when a re-exam is still to come; no full result → the usual default, to be checked. */
    const suggest = (id: number): Action => {
        const r = results[id];
        if (r?.reexam === 'waiting') return 'wait';
        if (r?.result === 'fail') return 'repeat';
        return isLast ? 'graduate' : 'promote';
    };
    const noResult = hasResults ? pending.filter((s) => !results[s.student_id] || (results[s.student_id].result !== 'pass' && results[s.student_id].result !== 'fail')).length : 0;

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
            decisions: Object.fromEntries(pending.map((s) => [s.student_id, { action: suggest(s.student_id) }])),
        }));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [filters.from, filters.class, filters.exam, students]);
    useEffect(() => { if (toClass && toClass.sections.length === 1) form.setData('to_section_id', toClass.sections[0].id); /* eslint-disable-next-line react-hooks/exhaustive-deps */ }, [form.data.to_class_id]);

    const counts = useMemo(() => { const c: Record<Action, number> = { promote: 0, repeat: 0, leave: 0, graduate: 0, wait: 0 }; Object.values(form.data.decisions).forEach((d) => c[d.action]++); return c; }, [form.data.decisions]);
    const moving = counts.promote + counts.repeat + counts.leave + counts.graduate;
    const setAll = (a: Action) => form.setData('decisions', Object.fromEntries(pending.map((s) => [s.student_id, { action: a }])));
    const useResults = () => form.setData('decisions', Object.fromEntries(pending.map((s) => [s.student_id, { action: suggest(s.student_id) }])));
    const go = (next: Record<string, unknown>) => router.get(url, { ...filters, ...next }, { preserveScroll: true });

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        const toSession = sessions.find((s) => s.id === form.data.to_session_id)?.name;
        if (!(await confirm({ title: `Apply to ${moving} student${moving === 1 ? '' : 's'}?`, description: `${[counts.promote && `${counts.promote} promoted to ${toClass?.name ?? '—'}`, counts.repeat && `${counts.repeat} repeating ${fromClass?.name}`, counts.graduate && `${counts.graduate} passing out (finished school)`, counts.leave && `${counts.leave} leaving the school`].filter(Boolean).join(', ')} — session ${toSession}. ${exam ? `Results used: ${exam.name}.` : 'No exam results are used.'} New roll numbers are assigned. You can correct individual students afterwards.${counts.wait ? ` ${counts.wait} wait for the re-exam and stay here.` : ''}`, confirmText: 'Apply' }))) return;
        form.transform((d) => ({ ...d, decisions: Object.fromEntries(Object.entries(d.decisions).filter(([, v]) => v.action !== 'wait').map(([id, v]) => [id, { action: v.action, section_id: v.section_id ?? null }])), to_class_id: d.to_class_id || null, to_section_id: d.to_section_id || null, repeat_section_id: d.repeat_section_id || null }));
        form.post(url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Promotion" />
            <form onSubmit={submit} className="space-y-6" noValidate>
                <PageHeader title="Promote students" description="End of session: move a class up into the new session, keep repeaters in the same class and mark students who left. Do one class at a time." />

                <SectionCard title="1. Choose the class">
                    <div className="grid items-start gap-4 sm:grid-cols-3">
                        <FormField label="From session" htmlFor="pr_from"><NativeSelect id="pr_from" value={filters.from ?? ''} onChange={(e) => go({ from: e.target.value, exam: undefined })}>{sessions.map((s) => <option key={s.id} value={s.id}>{s.name}{s.is_current ? ' (current)' : ''}</option>)}</NativeSelect></FormField>
                        <FormField label="Class" htmlFor="pr_class"><NativeSelect id="pr_class" value={filters.class ?? ''} onChange={(e) => go({ class: e.target.value, exam: undefined })}>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                        <FormField label="Which exam decides?" htmlFor="pr_exam" hint={exams.length ? 'Pass → Promote, Fail → Repeat. You can change anyone.' : 'No exam results for this class yet.'}>
                            <NativeSelect id="pr_exam" value={filters.exam ?? 'none'} disabled={!exams.length} onChange={(e) => go({ exam: e.target.value })}><option value="none">Don’t use results</option>{exams.map((x) => <option key={x.id} value={x.id}>{x.name} · {x.type_label}{x.published ? '' : ' (not published)'}</option>)}</NativeSelect>
                        </FormField>
                    </div>
                </SectionCard>

                {pending.length > 0 && (exam?.type === 'final' ? (
                    <Alert><CheckCircle2 /><AlertDescription><p>The final exam “{exam.name}” decides: who passed moves up, who failed repeats.{' '}
                        {reexam && (reexam.exam ? <>Who failed {reexam.max === 1 ? '1 subject' : `up to ${reexam.max} subjects`} is decided by <Link href={tenantUrl(slug, `exams/${reexam.exam.id}`)} className="font-medium text-primary hover:underline">{reexam.exam.name}</Link>.{' '}</>
                            : <>Who failed {reexam.max === 1 ? '1 subject' : `up to ${reexam.max} subjects`} waits for the re-exam, which you create on the <Link href={tenantUrl(slug, `exams/${exam.id}`)} className="font-medium text-primary hover:underline">exam page</Link>.{' '}</>)}
                        Check the list below, then apply.</p></AlertDescription></Alert>
                ) : exam ? (
                    <Alert><TriangleAlert /><AlertDescription>“{exam.name}” is a {exam.type_label.toLowerCase()}, not the final exam. Use it only if your school decides by it.</AlertDescription></Alert>
                ) : (
                    <Alert><TriangleAlert /><AlertDescription>
                        <p><b className="text-foreground">No exam results are used, so every student is set to {isLast ? 'Pass out' : 'Promote'}, also those who failed.</b>{' '}
                            {finalWaiting ? <>The final exam “{finalWaiting.name}” has no results for {fromClass?.name} yet. <Link href={tenantUrl(slug, `exams/${finalWaiting.id}`)} className="font-medium text-primary hover:underline">Enter the marks and calculate →</Link></>
                                : exams.some((x) => x.type === 'final') ? 'Choose the final exam above to use it.'
                                    : exams.length ? 'This class has no exam of the type “Final / annual exam” in this session. If one of them is your final exam, choose it above.'
                                        : 'Calculate the results of the final exam first (Exams), or decide for each student yourself.'}</p>
                    </AlertDescription></Alert>
                ))}

                {moved > 0 && fromSession?.is_current && nextSession && (
                    <Alert><Info /><AlertDescription><p>{moved} student{moved === 1 ? '' : 's'} of this class {moved === 1 ? 'is' : 'are'} already moved to {nextSession.name}, but {fromSession.name} is still the current session. Attendance, fees and messages do not reach {moved === 1 ? 'this student' : 'them'} until you make {nextSession.name} current. Do that when all classes are moved. <Link href={tenantUrl(slug, 'academics/sessions')} className="font-medium text-primary hover:underline">Open sessions →</Link></p></AlertDescription></Alert>
                )}

                {!suggestedTo.session && sessions.length > 0 && <Alert><AlertDescription>Create the next academic session first (Academics → Sessions). Students are promoted into it. It may start before this one ends, for example right after the final exam.</AlertDescription></Alert>}

                {students.length === 0 ? (
                    moved > 0 ? <EmptyState icon={CheckCircle2} title={`${fromClass?.name} is done`} description={`${moved} student${moved === 1 ? '' : 's'} moved to the new session. Choose the next class.`} />
                        : <EmptyState icon={ArrowUpCircle} title="No active students in this class" description="Choose another class or session." />
                ) : (
                    <>
                        <SectionCard title="2. Where do they go?">
                            <div className="grid gap-4 sm:grid-cols-4">
                                <FormField label="Into session" htmlFor="pr_to" error={form.errors.to_session_id} required><NativeSelect id="pr_to" value={form.data.to_session_id} onChange={(e) => form.setData('to_session_id', e.target.value ? Number(e.target.value) : '')}><option value="">Choose</option>{sessions.filter((s) => s.id !== filters.from).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                                {counts.promote > 0 && <>
                                    <FormField label={`Promoted to class (${counts.promote})`} htmlFor="pr_toclass" error={form.errors.to_class_id} required><NativeSelect id="pr_toclass" value={form.data.to_class_id} onChange={(e) => form.setData('to_class_id', e.target.value ? Number(e.target.value) : '')}><option value="">Choose</option>{classes.filter((c) => c.id !== filters.class).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                                    <FormField label="Section" htmlFor="pr_tosec" error={form.errors.to_section_id} required><NativeSelect id="pr_tosec" value={form.data.to_section_id} disabled={!toClass} onChange={(e) => form.setData('to_section_id', e.target.value ? Number(e.target.value) : '')}><option value="">Choose</option>{toClass?.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                                </>}
                                <FormField label="Date" htmlFor="pr_date" error={form.errors.date}><Input id="pr_date" type="date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} /></FormField>
                                {counts.repeat > 0 && fromClass && fromClass.sections.length > 1 && <FormField label={`Repeaters stay in ${fromClass.name} — section`} htmlFor="pr_rep"><NativeSelect id="pr_rep" value={form.data.repeat_section_id} onChange={(e) => form.setData('repeat_section_id', e.target.value ? Number(e.target.value) : '')}>{fromClass.sections.map((s) => <option key={s.id} value={s.id}>Section {s.name}</option>)}</NativeSelect></FormField>}
                            </div>
                            <ul className="mt-3 space-y-1 text-small text-muted-foreground">
                                {counts.repeat > 0 && <li>{counts.repeat} repeating: they stay in <b className="text-foreground">{fromClass?.name}</b> for the new session — no class to choose.</li>}
                                {counts.graduate > 0 && <li>{counts.graduate} passing out: they finished school and are marked as passed out — no class to choose.</li>}
                                {counts.leave > 0 && <li>{counts.leave} left: they are marked as left the school — no class to choose.</li>}
                                {counts.wait > 0 && <li>{counts.wait} waiting for the re-exam: they stay here until you decide.</li>}
                                {isLast && <li>{fromClass?.name} is your highest class, so students are marked as passed out by default.</li>}
                            </ul>
                        </SectionCard>

                        <div className="grid gap-2 rounded-xl border bg-muted/30 p-3 text-small sm:grid-cols-2 lg:grid-cols-4">
                            {ACTIONS.map((a) => <p key={a.value} className="flex gap-2"><span className={cn('h-fit shrink-0 rounded-md border px-2 py-0.5 text-xs font-medium', a.tone)}>{a.label}</span><span className="text-muted-foreground">{a.help}</span></p>)}
                        </div>

                        <SectionCard title={`3. Decide for each student (${pending.length})`} actions={<div className="flex flex-wrap gap-1">{hasResults && <Button type="button" size="sm" variant="outline" onClick={useResults}><Sparkles /> Use results</Button>}{ACTIONS.map((a) => <Button key={a.value} type="button" size="sm" variant="ghost" onClick={() => setAll(a.value)}>All: {a.label}</Button>)}</div>}>
                            {hasResults && noResult > 0 && <Alert className="mb-3"><Info /><AlertDescription>{noResult} student{noResult === 1 ? ' has' : 's have'} no full result in this exam (absent from a paper or not calculated). Check their choice before applying.</AlertDescription></Alert>}
                            <ul className="divide-y">
                                {students.map((s) => {
                                    const d = form.data.decisions[s.student_id];
                                    const r = results[s.student_id];
                                    return (
                                        <li key={s.student_id} className="flex flex-col gap-2 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                            <div className="min-w-0"><p className="font-medium">{s.roll_no ? <span className="mr-2 text-muted-foreground tabular-nums">{s.roll_no}.</span> : null}{s.name}</p><p className="text-small text-muted-foreground">{s.admission_no} · {s.section}{s.father_name ? ` · ${s.father_name}` : ''}{s.status === 'inactive' ? ' · inactive' : ''}</p>{hasResults && <p className={cn('mt-0.5 text-xs font-medium', r?.result === 'pass' ? 'text-success' : r?.result === 'fail' ? 'text-destructive' : 'text-amber-700 dark:text-warning')}>{r ? `${r.result === 'pass' ? 'Passed' : r.result === 'fail' ? `Failed${r.failed_subjects ? ` in ${r.failed_subjects} subject${r.failed_subjects === 1 ? '' : 's'}` : ''}` : 'Result incomplete'}${r.reexam === 'waiting' ? ', re-exam to come' : r.reexam === 'done' ? ' after the re-exam' : ''} · ${r.percentage}% · ${r.grade}` : 'No result in this exam'}</p>}</div>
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
                            <p className="text-small text-muted-foreground">{counts.promote} promote · {counts.repeat} repeat · {counts.graduate} pass out · {counts.leave} left{counts.wait ? ` · ${counts.wait} later` : ''}</p>
                            {(form.errors as Record<string, string>).decisions && <p className="text-small text-destructive">{(form.errors as Record<string, string>).decisions}</p>}
                            <Button type="submit" loading={form.processing} disabled={moving === 0 || !form.data.to_session_id}><ArrowUpCircle /> Apply promotion</Button>
                        </div>
                    </>
                )}
            </form>
        </>
    );
}
