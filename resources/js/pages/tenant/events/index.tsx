import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CalendarPlus, ChevronLeft, ChevronRight, Copy, NotebookPen, Pencil, Rss, Trash2 } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { addDays } from '@/lib/dates';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Ev = { id: number; title: string; type: string; description: string | null; starts_on: string; ends_on: string; start_time: string | null; end_time: string | null; location: string | null; audience: string; all_branches: boolean };
type ExamDay = { exam_id: number; date: string; title: string; papers: string[] };
type Props = { month: string; range: { from: string; to: string }; events: Ev[]; exams: ExamDay[]; upcoming: Ev[]; types: Record<string, string>; audiences: Record<string, string>; today: string; feedUrl: string; can: { create: boolean; edit: boolean; delete: boolean } };

const colors: Record<string, string> = { holiday: 'bg-destructive/15 text-destructive', event: 'bg-primary/15 text-primary', meeting: 'bg-info/15 text-info', ptm: 'bg-amber-500/15 text-amber-700 dark:text-amber-400', sports: 'bg-success/15 text-success', other: 'bg-muted text-foreground', exam: 'bg-violet-500/15 text-violet-700 dark:text-violet-300' };
const shiftMonth = (m: string, d: number) => { const [y, mo] = m.split('-').map(Number); const dt = new Date(y, mo - 1 + d, 1); return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}`; };

function EventForm({ ev, date, url, types, audiences, onClose }: { ev: Ev | null; date: string; url: string; types: Props['types']; audiences: Props['audiences']; onClose: () => void }) {
    const form = useForm({ title: ev?.title ?? '', type: ev?.type ?? 'event', description: ev?.description ?? '', starts_on: ev?.starts_on ?? date, ends_on: ev?.ends_on ?? date, start_time: ev?.start_time ?? '', end_time: ev?.end_time ?? '', location: ev?.location ?? '', audience: ev?.audience ?? 'everyone', all_branches: ev?.all_branches ?? false });
    const submit = (e: FormEvent) => { e.preventDefault(); if (ev) form.put(`${url}/${ev.id}`, { preserveScroll: true, onSuccess: onClose }); else form.post(url, { preserveScroll: true, onSuccess: onClose }); };
    const err = form.errors as Record<string, string>;
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{ev ? 'Edit event' : 'Add to calendar'}</DialogTitle><DialogDescription>Holidays, functions, meetings and PTMs.</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Title" htmlFor="ev_t" error={err.title} required className="sm:col-span-2"><Input id="ev_t" autoFocus value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></FormField>
                        <FormField label="Type" htmlFor="ev_ty"><NativeSelect id="ev_ty" value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>{Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect></FormField>
                        <FormField label="For" htmlFor="ev_a"><NativeSelect id="ev_a" value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>{Object.entries(audiences).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect></FormField>
                        <FormField label="From" htmlFor="ev_s" error={err.starts_on}><Input id="ev_s" type="date" value={form.data.starts_on} onChange={(e) => form.setData((d) => ({ ...d, starts_on: e.target.value, ends_on: d.ends_on < e.target.value ? e.target.value : d.ends_on }))} /></FormField>
                        <FormField label="To" htmlFor="ev_e" error={err.ends_on}><Input id="ev_e" type="date" min={form.data.starts_on} value={form.data.ends_on} onChange={(e) => form.setData('ends_on', e.target.value)} /></FormField>
                        {form.data.type !== 'holiday' && <>
                            <FormField label="Starts" htmlFor="ev_st" hint="Optional"><Input id="ev_st" type="time" value={form.data.start_time} onChange={(e) => form.setData('start_time', e.target.value)} /></FormField>
                            <FormField label="Ends" htmlFor="ev_et"><Input id="ev_et" type="time" value={form.data.end_time} onChange={(e) => form.setData('end_time', e.target.value)} /></FormField>
                            <FormField label="Where" htmlFor="ev_l" className="sm:col-span-2"><Input id="ev_l" value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} /></FormField>
                        </>}
                        <FormField label="Details" htmlFor="ev_d" className="sm:col-span-2"><Textarea id="ev_d" className="min-h-16" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></FormField>
                    </div>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Calendar({ month, range, events, exams, upcoming, types, audiences, today, feedUrl, can }: Props) {
    useBreadcrumbs([{ title: 'Calendar' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'calendar');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<{ ev: Ev | null; date: string } | null>(null);
    const [selected, setSelected] = useState<string>(today.startsWith(month) ? today : `${month}-01`);
    const days = useMemo(() => { const out: string[] = []; for (let d = range.from; d <= range.to; d = addDays(d, 1)) out.push(d); return out; }, [range]);
    const on = (d: string) => ({ evs: events.filter((e) => e.starts_on <= d && e.ends_on >= d), ex: exams.filter((x) => x.date === d) });
    const label = new Date(`${month}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
    const sel = on(selected);

    return (
        <>
            <Head title="Calendar" />
            <div className="space-y-6">
                <PageHeader title="Calendar" description="School events, holidays and exam papers in one place." actions={can.create ? <Button onClick={() => setEditing({ ev: null, date: selected })}><CalendarPlus /> Add event</Button> : undefined} />
                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
                    <div className="rounded-lg border bg-card">
                        <div className="flex items-center justify-between border-b px-3 py-2">
                            <Button size="icon" variant="ghost" aria-label="Previous month" onClick={() => router.get(url, { month: shiftMonth(month, -1) }, { preserveState: true })}><ChevronLeft /></Button>
                            <span className="font-semibold">{label}</span>
                            <Button size="icon" variant="ghost" aria-label="Next month" onClick={() => router.get(url, { month: shiftMonth(month, 1) }, { preserveState: true })}><ChevronRight /></Button>
                        </div>
                        <div className="grid grid-cols-[repeat(7,minmax(0,1fr))] border-b text-center text-xs font-medium text-muted-foreground">{['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => <div key={d} className="py-1.5">{d}</div>)}</div>
                        <div className="grid grid-cols-[repeat(7,minmax(0,1fr))]">
                            {days.map((d) => {
                                const { evs, ex } = on(d);
                                const out = !d.startsWith(month);
                                return (
                                    <button key={d} type="button" onClick={() => setSelected(d)} className={cn('flex min-h-16 flex-col items-start justify-start border-r border-b p-1 text-left sm:min-h-24', out && 'bg-muted/30 text-muted-foreground', selected === d && 'ring-2 ring-primary ring-inset')}>
                                        <span className={cn('inline-flex size-6 items-center justify-center rounded-full text-xs', d === today && 'bg-primary font-semibold text-primary-foreground')}>{Number(d.slice(8))}</span>
                                        <span className="mt-0.5 hidden w-full flex-col gap-0.5 sm:flex">
                                            {evs.slice(0, 2).map((e) => <span key={e.id} className={cn('truncate rounded px-1 text-[11px]', colors[e.type])}>{e.title}</span>)}
                                            {ex.slice(0, 1).map((x) => <span key={x.exam_id} className={cn('truncate rounded px-1 text-[11px]', colors.exam)}>{x.title}</span>)}
                                            {evs.length + ex.length > 3 && <span className="text-[10px] text-muted-foreground">+{evs.length + ex.length - 3} more</span>}
                                        </span>
                                        <span className="mt-1 flex gap-0.5 sm:hidden">{evs.map((e) => <span key={e.id} className={cn('size-1.5 rounded-full', colors[e.type])} />)}{ex.length > 0 && <span className={cn('size-1.5 rounded-full', colors.exam)} />}</span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                    <div className="space-y-4">
                        <div className="rounded-lg border bg-card p-3">
                            <h2 className="mb-2 font-semibold">{formatDate(selected)}</h2>
                            {sel.evs.length + sel.ex.length === 0 ? <p className="text-small text-muted-foreground">Nothing on this day.</p> : (
                                <ul className="space-y-2">
                                    {sel.evs.map((e) => (
                                        <li key={e.id} className="rounded-md border p-2 text-small">
                                            <div className="flex items-start justify-between gap-1">
                                                <span><span className={cn('mr-1 rounded px-1 text-[11px]', colors[e.type])}>{types[e.type]}</span><b>{e.title}</b></span>
                                                <span className="flex">{can.edit && <Button size="icon" variant="ghost" className="size-7" aria-label="Edit" onClick={() => setEditing({ ev: e, date: e.starts_on })}><Pencil className="size-3.5" /></Button>}{can.delete && <Button size="icon" variant="ghost" className="size-7" aria-label="Delete" onClick={async () => { if (await confirm({ title: `Delete ${e.title}?`, tone: 'danger', confirmText: 'Delete' })) router.delete(`${url}/${e.id}`, { preserveScroll: true }); }}><Trash2 className="size-3.5" /></Button>}</span>
                                            </div>
                                            <p className="text-xs text-muted-foreground">{e.starts_on !== e.ends_on ? `${formatDate(e.starts_on)} – ${formatDate(e.ends_on)}` : ''}{e.start_time ? ` ${e.start_time}${e.end_time ? `–${e.end_time}` : ''}` : ''}{e.location ? ` · ${e.location}` : ''} · {audiences[e.audience]}</p>
                                            {e.description && <p className="mt-1 text-xs whitespace-pre-line">{e.description}</p>}
                                        </li>
                                    ))}
                                    {sel.ex.map((x) => <li key={x.exam_id} className="rounded-md border p-2 text-small"><span className={cn('mr-1 rounded px-1 text-[11px]', colors.exam)}><NotebookPen className="inline size-3" /> Exam</span><b>{x.title}</b><p className="mt-1 text-xs text-muted-foreground">{x.papers.join(' · ')}</p></li>)}
                                </ul>
                            )}
                        </div>
                        <div className="rounded-lg border bg-card p-3">
                            <h2 className="mb-2 font-semibold">Coming up</h2>
                            {upcoming.length === 0 ? <p className="text-small text-muted-foreground">No upcoming events.</p> : <ul className="space-y-1.5 text-small">{upcoming.map((e) => <li key={e.id}><span className="text-muted-foreground">{formatDate(e.starts_on)}</span> · {e.title}</li>)}</ul>}
                        </div>
                        <div className="rounded-lg border bg-card p-3 text-small">
                            <h2 className="mb-1 flex items-center gap-1.5 font-semibold"><Rss className="size-4" /> Subscribe</h2>
                            <p className="text-xs text-muted-foreground">Add this private link in Google Calendar (“From URL”) or on a phone to see events and exam days there. Staff-only events are not included. Anyone with the link can see it.</p>
                            <div className="mt-2 flex items-center gap-1"><code className="min-w-0 flex-1 truncate rounded bg-muted px-1.5 py-1 text-[11px]">{feedUrl}</code><Button size="icon" variant="ghost" className="size-7" aria-label="Copy link" onClick={() => void navigator.clipboard?.writeText(feedUrl)}><Copy className="size-3.5" /></Button></div>
                        </div>
                    </div>
                </div>
            </div>
            {editing && <EventForm ev={editing.ev} date={editing.date} url={url} types={types} audiences={audiences} onClose={() => setEditing(null)} />}
        </>
    );
}
