import { Head, router, usePage } from '@inertiajs/react';
import { Paperclip } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type St = 'done' | 'late' | 'not_done';
type Props = { homework: { id: number; title: string; description: string | null; class: string | null; section: string | null; subject: string | null; due_on: string; attachments: { name: string; url: string }[] }; students: { id: number; name: string; roll_no: number | null; section: string | null; status: St | null; remark: string | null }[]; canCheck: boolean };
const opts: [St, string, string][] = [['done', 'Done', 'border-success bg-success/10 text-success'], ['late', 'Late', 'border-warning bg-warning/10 text-amber-700'], ['not_done', 'Not done', 'border-destructive bg-destructive/10 text-destructive']];

export default function HomeworkCheck({ homework, students, canCheck }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'homework');
    useBreadcrumbs([{ title: 'Homework', href: url }, { title: homework.title }]);
    const [rows, setRows] = useState<Record<number, St | null>>(() => Object.fromEntries(students.map((s) => [s.id, s.status])));
    const [saving, setSaving] = useState(false);
    const counts = opts.map(([k]) => Object.values(rows).filter((v) => v === k).length);
    const save = () => router.post(`${url}/${homework.id}/check`, { checks: Object.fromEntries(Object.entries(rows).map(([id, status]) => [id, { status }])) }, { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) });

    return (
        <>
            <Head title={`Check · ${homework.title}`} />
            <div className="space-y-4">
                <div>
                    <h1 className="text-h2 font-semibold">{homework.title}</h1>
                    <p className="text-small text-muted-foreground">{homework.class}{homework.section ? ` – ${homework.section}` : ''}{homework.subject ? ` · ${homework.subject}` : ''} · due {formatDate(homework.due_on)}</p>
                    {homework.description && <p dir="auto" className="mt-2 text-small whitespace-pre-line">{homework.description}</p>}
                    {homework.attachments.map((f) => <a key={f.url} href={f.url} target="_blank" rel="noopener" className="mr-3 inline-flex items-center gap-1 text-small text-primary hover:underline"><Paperclip className="size-3.5" />{f.name}</a>)}
                </div>
                <div className="sticky top-14 z-10 flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-background/95 px-3 py-2 text-small backdrop-blur">
                    <span className="flex gap-4">{opts.map(([k, l], i) => <span key={k}>{l}: <b>{counts[i]}</b></span>)}<span className="text-muted-foreground">of {students.length}</span></span>
                    {canCheck && <span className="flex gap-2"><Button size="sm" variant="outline" onClick={() => setRows(Object.fromEntries(students.map((s) => [s.id, 'done' as St])))}>All done</Button><Button size="sm" onClick={save} loading={saving}>Save</Button></span>}
                </div>
                <div className="overflow-hidden rounded-lg border">
                    <ul className="divide-y">
                        {students.map((s) => (
                            <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                <span className="text-small"><span className="mr-2 text-muted-foreground tabular-nums">{s.roll_no ?? '—'}</span><span className="font-medium">{s.name}</span>{s.section && <span className="text-muted-foreground"> · {s.section}</span>}</span>
                                <span className="flex gap-1">
                                    {opts.map(([k, l, cls]) => <button key={k} type="button" disabled={!canCheck} aria-pressed={rows[s.id] === k} onClick={() => setRows((r) => ({ ...r, [s.id]: r[s.id] === k ? null : k }))} className={cn('rounded-md border px-2.5 py-1 text-xs font-medium', rows[s.id] === k ? cls : 'text-muted-foreground hover:bg-muted')}>{l}</button>)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>
        </>
    );
}
