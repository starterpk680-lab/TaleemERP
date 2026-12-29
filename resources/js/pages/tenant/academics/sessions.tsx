import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CalendarRange, CheckCircle2, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Session = { id: number; name: string; starts_on: string; ends_on: string; is_current: boolean; subjects: number; classes_ready: number; classes_total: number };

/** Suggest the next session: "2026-27" from April to March by default, or the year after the newest one. */
function suggest(newest?: Session): { name: string; starts_on: string; ends_on: string } {
    const now = new Date();
    const y = newest ? Number(newest.starts_on.slice(0, 4)) + 1 : now.getMonth() >= 2 ? now.getFullYear() : now.getFullYear() - 1;
    if (newest) {
        const next = (d: string) => `${Number(d.slice(0, 4)) + 1}${d.slice(4).replace('-02-29', '-02-28')}`;
        return { name: `${y}-${String(y + 1).slice(2)}`, starts_on: next(newest.starts_on), ends_on: next(newest.ends_on) };
    }
    return { name: `${y}-${String(y + 1).slice(2)}`, starts_on: `${y}-04-01`, ends_on: `${y + 1}-03-31` };
}

export default function Sessions({ sessions, can }: { sessions: Session[]; can: { create: boolean; edit: boolean; delete: boolean } }) {
    useBreadcrumbs([{ title: 'Academics' }, { title: 'Sessions' }]);
    const { tenant } = usePage().props;
    const base = tenantUrl(tenant?.slug ?? '', 'academics/sessions');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Session | 'new' | null>(null);
    const form = useForm({ name: '', starts_on: '', ends_on: '', make_current: false });

    const open = (s: Session | 'new') => {
        form.clearErrors();
        form.setData(s === 'new' ? { ...suggest(sessions[0]), make_current: sessions.length === 0 } : { name: s.name, starts_on: s.starts_on, ends_on: s.ends_on, make_current: false });
        setEditing(s);
    };
    const save = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        editing === 'new' ? form.post(base, opts) : form.put(`${base}/${(editing as Session).id}`, opts);
    };
    const makeCurrent = async (s: Session) => {
        if (await confirm({ title: `Make ${s.name} the current session?`, description: 'New admissions, attendance and fees will use this session.', confirmText: 'Make current' })) router.post(`${base}/${s.id}/current`, {}, { preserveScroll: true });
    };
    const remove = async (s: Session) => {
        if (await confirm({ title: `Delete session ${s.name}?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`${base}/${s.id}`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Academic sessions" />
            <div className="space-y-6">
                <PageHeader title="Academic sessions" description="One session is current at a time. Classes keep their subjects and timetable for each session." actions={can.create && <Button onClick={() => open('new')}><Plus /> New session</Button>} />
                {sessions.length === 0 ? (
                    <EmptyState icon={CalendarRange} title="No sessions yet" description="Create your current academic year (for example 2026-27) to start." action={can.create && <Button onClick={() => open('new')}><Plus /> Create session</Button>} />
                ) : (
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {sessions.map((s) => (
                            <article key={s.id} className={`surface-card p-5 ${s.is_current ? 'ring-2 ring-primary/40' : ''}`}>
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h2 className="font-heading text-h3">{s.name}</h2>
                                        <p className="text-small text-muted-foreground">{formatDate(s.starts_on)} – {formatDate(s.ends_on)}</p>
                                    </div>
                                    {s.is_current && <span className="flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-[12px] font-semibold text-primary"><CheckCircle2 className="size-3.5" /> Current</span>}
                                </div>
                                <div className="mt-3 rounded-lg bg-muted/50 p-2.5 text-small">
                                    <p className="font-medium">
                                        Subjects set for {s.classes_ready} of {s.classes_total} classes
                                    </p>
                                    <p className="text-muted-foreground">
                                        {s.subjects} subject{s.subjects === 1 ? '' : 's'} assigned in total. Each class needs its subjects (and teachers) for this session before timetable, exams and report cards.{' '}
                                        {s.classes_ready < s.classes_total && (
                                            <Link href={tenantUrl(tenant?.slug ?? '', 'academics/class-subjects')} className="font-medium text-primary hover:underline">
                                                Assign subjects →
                                            </Link>
                                        )}
                                    </p>
                                </div>
                                <div className="mt-4 flex flex-wrap gap-2">
                                    {can.edit && !s.is_current && <Button size="sm" variant="soft" onClick={() => makeCurrent(s)}>Make current</Button>}
                                    {can.edit && <Button size="sm" variant="outline" onClick={() => open(s)}><Pencil /> Edit</Button>}
                                    {can.delete && !s.is_current && <Button size="sm" variant="ghost" onClick={() => remove(s)} aria-label={`Delete ${s.name}`}><Trash2 /></Button>}
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </div>
            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{editing === 'new' ? 'New session' : 'Edit session'}</DialogTitle>
                        <DialogDescription>Most schools in Pakistan run April to March. If your new classes start earlier, right after the final exam, put that date: it may be before the old session ends.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={save} className="grid gap-4" noValidate>
                        <FormField label="Name" htmlFor="ss_name" error={form.errors.name} required><Input id="ss_name" placeholder="2026-27" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Starts on" htmlFor="ss_s" error={form.errors.starts_on} required><Input id="ss_s" type="date" value={form.data.starts_on} onChange={(e) => form.setData('starts_on', e.target.value)} /></FormField>
                            <FormField label="Ends on" htmlFor="ss_e" error={form.errors.ends_on} required><Input id="ss_e" type="date" value={form.data.ends_on} onChange={(e) => form.setData('ends_on', e.target.value)} /></FormField>
                        </div>
                        {editing === 'new' && sessions.length > 0 && (
                            <label className="flex items-center gap-2 text-small"><Checkbox checked={form.data.make_current} onCheckedChange={(c) => form.setData('make_current', c === true)} /> Make this the current session</label>
                        )}
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
