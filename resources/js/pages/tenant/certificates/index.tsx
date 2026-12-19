import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Award, FileText, Pencil, Plus, Printer, Search, Trash2 } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { localToday } from '@/lib/dates';
import { formatDate } from '@/lib/format';
import { sendJson, type HttpError } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/pagination';

type Tpl = { id: number; type: string; name: string; title: string; body: string; is_urdu: boolean; orientation: 'landscape' | 'portrait'; border: 'classic' | 'simple' | 'none' };
type Issued = { id: number; serial_no: string; title: string; student: string | null; admission_no: string | null; student_id: number; issued_on: string; by: string | null };
type Stu = { id: number; name: string; detail: string };
type Props = { templates: Tpl[]; issued: Paginated<Issued>; types: Record<string, string>; placeholders: string[]; filters: { search: string | null }; preset: { student: Stu | null }; printId: number | null; can: { create: boolean; edit: boolean; delete: boolean } };

function TplForm({ t, url, types, placeholders, onClose }: { t: Tpl | null; url: string; types: Record<string, string>; placeholders: string[]; onClose: () => void }) {
    const form = useForm({ type: t?.type ?? 'custom', name: t?.name ?? '', title: t?.title ?? '', body: t?.body ?? '', is_urdu: t?.is_urdu ?? false, orientation: t?.orientation ?? 'landscape', border: t?.border ?? 'classic' });
    const submit = (e: FormEvent) => { e.preventDefault(); if (t) form.put(`${url}/${t.id}`, { preserveScroll: true, onSuccess: onClose }); else form.post(url, { preserveScroll: true, onSuccess: onClose }); };
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{t ? 'Edit template' : 'New certificate template'}</DialogTitle><DialogDescription>Placeholders are filled from the student’s record when you issue it; you can still edit the text before issuing.</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Name" htmlFor="ct_n" error={form.errors.name} required><Input id="ct_n" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                        <FormField label="Type" htmlFor="ct_ty"><NativeSelect id="ct_ty" value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>{Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect></FormField>
                        <FormField label="Heading on certificate" htmlFor="ct_t" error={form.errors.title} required className="sm:col-span-2"><Input id="ct_t" dir="auto" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></FormField>
                        <FormField label="Text" htmlFor="ct_b" error={form.errors.body} required className="sm:col-span-2"><Textarea id="ct_b" dir={form.data.is_urdu ? 'rtl' : 'ltr'} className={cn('min-h-40', form.data.is_urdu && 'font-urdu text-base')} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} /></FormField>
                        <p className="text-xs text-muted-foreground sm:col-span-2">{placeholders.join(' ')}</p>
                        <FormField label="Page" htmlFor="ct_o"><NativeSelect id="ct_o" value={form.data.orientation} onChange={(e) => form.setData('orientation', e.target.value as Tpl['orientation'])}><option value="landscape">A4 landscape</option><option value="portrait">A4 portrait</option></NativeSelect></FormField>
                        <FormField label="Border" htmlFor="ct_br"><NativeSelect id="ct_br" value={form.data.border} onChange={(e) => form.setData('border', e.target.value as Tpl['border'])}><option value="classic">Classic double</option><option value="simple">Simple line</option><option value="none">None (pre-printed paper)</option></NativeSelect></FormField>
                        <label className="flex items-center gap-2 text-small"><Switch checked={form.data.is_urdu} onCheckedChange={(v) => form.setData('is_urdu', v)} /> Urdu text (right to left)</label>
                    </div>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Certificates({ templates, issued, types, placeholders, filters, preset, printId, can }: Props) {
    useBreadcrumbs([{ title: 'Certificates' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'certificates');
    const confirm = useConfirm();
    const [tplId, setTplId] = useState<number | ''>(templates[0]?.id ?? '');
    const [student, setStudent] = useState<Stu | null>(preset.student);
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Stu[]>([]);
    const [extra, setExtra] = useState({ conduct: 'good', reason: "parents' wish", achievement: '' });
    const [draft, setDraft] = useState<{ title: string; body: string } | null>(null);
    const [issuedOn, setIssuedOn] = useState(localToday());
    const [error, setError] = useState<string | null>(null);
    const [editing, setEditing] = useState<Tpl | 'new' | null>(null);
    const [search, setSearch] = useState(filters.search ?? '');
    const tpl = templates.find((t) => t.id === tplId);
    const needs = (k: string) => !!tpl?.body.includes(`{${k}}`);

    useEffect(() => { if (printId) window.open(`${base}/${printId}/print`, '_blank', 'noopener'); }, [printId, base]);
    useEffect(() => {
        if (q.trim().length < 2) { setResults([]); return; }
        const t = window.setTimeout(async () => { const r = await fetch(`${base}/students?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }); if (r.ok) setResults(await r.json()); }, 250);
        return () => window.clearTimeout(t);
    }, [q, base]);
    useEffect(() => { setDraft(null); }, [tplId, student]);

    const fill = async () => {
        if (!tpl || !student) return;
        try { setDraft(await sendJson<{ title: string; body: string }>(`${base}/fill`, 'POST', { template_id: tpl.id, student_id: student.id, extra })); setError(null); }
        catch (e) { setError((e as HttpError).message); }
    };
    const issue = () => draft && tpl && student && router.post(base, { template_id: tpl.id, student_id: student.id, title: draft.title, body: draft.body, issued_on: issuedOn }, { preserveScroll: true, onSuccess: () => { setDraft(null); setStudent(null); } });

    return (
        <>
            <Head title="Certificates" />
            <div className="space-y-6">
                <PageHeader title="Certificates" description="Character, school leaving, bonafide and achievement certificates with serial numbers, printed on A4." />
                {printId && <Alert><Printer /><AlertDescription><span>Certificate issued. If the print window did not open, <a href={`${base}/${printId}/print`} target="_blank" rel="noopener" className="font-medium underline">open it here</a>.</span></AlertDescription></Alert>}
                <Tabs defaultValue={can.create ? 'issue' : 'issued'}>
                    <TabsList>{can.create && <TabsTrigger value="issue">Issue</TabsTrigger>}<TabsTrigger value="issued">Issued</TabsTrigger><TabsTrigger value="templates">Templates</TabsTrigger></TabsList>
                    {can.create && <TabsContent value="issue" className="mt-4">
                        <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]">
                            <SectionCard title="Student and template">
                                <div className="space-y-3">
                                    <FormField label="Certificate" htmlFor="ci_t"><NativeSelect id="ci_t" value={tplId} onChange={(e) => setTplId(Number(e.target.value))}>{templates.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</NativeSelect></FormField>
                                    {student ? <div className="flex items-center justify-between rounded-md border p-2.5 text-small"><span><b>{student.name}</b> <span className="text-muted-foreground">· {student.detail}</span></span><Button size="sm" variant="ghost" onClick={() => setStudent(null)}>Change</Button></div> : (
                                        <div className="relative">
                                            <FormField label="Student" htmlFor="ci_q"><Input id="ci_q" autoComplete="off" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Name or admission no." /></FormField>
                                            {results.length > 0 && <ul className="absolute z-10 mt-1 w-full overflow-hidden rounded-md border bg-popover shadow-md">{results.map((r) => <li key={r.id}><button type="button" className="w-full px-3 py-2 text-left text-small hover:bg-muted" onClick={() => { setStudent(r); setResults([]); setQ(''); }}><b>{r.name}</b> <span className="text-muted-foreground">· {r.detail}</span></button></li>)}</ul>}
                                        </div>
                                    )}
                                    {needs('conduct') && <FormField label="Conduct" htmlFor="ci_c"><Input id="ci_c" value={extra.conduct} onChange={(e) => setExtra((x) => ({ ...x, conduct: e.target.value }))} /></FormField>}
                                    {needs('reason') && <FormField label="Reason for leaving" htmlFor="ci_r"><Input id="ci_r" value={extra.reason} onChange={(e) => setExtra((x) => ({ ...x, reason: e.target.value }))} /></FormField>}
                                    {needs('achievement') && <FormField label="Achievement" htmlFor="ci_a"><Input id="ci_a" value={extra.achievement} onChange={(e) => setExtra((x) => ({ ...x, achievement: e.target.value }))} placeholder="e.g. first position in the inter-school debate" /></FormField>}
                                    {error && <p className="text-small text-destructive">{error}</p>}
                                    <Button disabled={!tpl || !student} onClick={() => void fill()}><FileText /> Prepare text</Button>
                                </div>
                            </SectionCard>
                            <SectionCard title="Check the text">
                                {!draft ? <p className="text-small text-muted-foreground">Choose a student and press “Prepare text”. You can correct anything before issuing.</p> : (
                                    <div className="space-y-3">
                                        <FormField label="Heading" htmlFor="ci_h"><Input id="ci_h" dir="auto" value={draft.title} onChange={(e) => setDraft({ ...draft, title: e.target.value })} /></FormField>
                                        <FormField label="Text" htmlFor="ci_b"><Textarea id="ci_b" dir={tpl?.is_urdu ? 'rtl' : 'ltr'} className={cn('min-h-56', tpl?.is_urdu && 'font-urdu text-base')} value={draft.body} onChange={(e) => setDraft({ ...draft, body: e.target.value })} /></FormField>
                                        <FormField label="Date of issue" htmlFor="ci_d"><Input id="ci_d" type="date" className="w-44" value={issuedOn} onChange={(e) => setIssuedOn(e.target.value)} /></FormField>
                                        <Button onClick={issue}><Award /> Issue and print</Button>
                                    </div>
                                )}
                            </SectionCard>
                        </div>
                    </TabsContent>}
                    <TabsContent value="issued" className="mt-4 space-y-4">
                        <form className="relative w-full sm:w-72" onSubmit={(e) => { e.preventDefault(); router.get(base, { search: search || undefined }, { preserveState: true }); }}><Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" /><Input className="pl-8" aria-label="Search" placeholder="Serial no. or student name" value={search} onChange={(e) => setSearch(e.target.value)} /></form>
                        {issued.data.length === 0 ? <EmptyState icon={Award} title="No certificates issued" /> : (
                            <div className="overflow-hidden rounded-lg border"><ul className="divide-y">
                                {issued.data.map((c) => (
                                    <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                                        <span className="text-small"><b>{c.serial_no}</b> · {c.title}<span className="block text-xs text-muted-foreground">{c.student} ({c.admission_no}) · {formatDate(c.issued_on)}{c.by ? ` · ${c.by}` : ''}</span></span>
                                        <span className="flex gap-1">
                                            <Button size="sm" variant="outline" asChild><a href={`${base}/${c.id}/print`} target="_blank" rel="noopener"><Printer /> Print</a></Button>
                                            {can.delete && <Button size="icon" variant="ghost" aria-label="Cancel certificate" onClick={async () => { if (await confirm({ title: `Cancel ${c.serial_no}?`, description: 'The serial number is not reused.', tone: 'danger', confirmText: 'Cancel certificate' })) router.delete(`${base}/${c.id}`, { preserveScroll: true }); }}><Trash2 /></Button>}
                                        </span>
                                    </li>
                                ))}
                            </ul></div>
                        )}
                        <Pagination page={issued} />
                    </TabsContent>
                    <TabsContent value="templates" className="mt-4 space-y-3">
                        {can.edit && <Button onClick={() => setEditing('new')}><Plus /> New template</Button>}
                        <div className="grid grid-cols-[minmax(0,1fr)] gap-3 md:grid-cols-2">
                            {templates.map((t) => (
                                <div key={t.id} className="rounded-lg border bg-card p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <div><h3 className="font-semibold">{t.name}</h3><p className="text-xs text-muted-foreground">{types[t.type]} · A4 {t.orientation}{t.is_urdu ? ' · Urdu' : ''}</p></div>
                                        <span className="flex">{can.edit && <Button size="icon" variant="ghost" aria-label="Edit" onClick={() => setEditing(t)}><Pencil /></Button>}{can.delete && <Button size="icon" variant="ghost" aria-label="Delete" onClick={async () => { if (await confirm({ title: `Delete ${t.name}?`, tone: 'danger', confirmText: 'Delete' })) router.delete(`${base}/templates/${t.id}`, { preserveScroll: true }); }}><Trash2 /></Button>}</span>
                                    </div>
                                    <p dir={t.is_urdu ? 'rtl' : 'ltr'} className={cn('mt-2 line-clamp-4 text-small whitespace-pre-line text-muted-foreground', t.is_urdu && 'font-urdu')}>{t.body}</p>
                                </div>
                            ))}
                        </div>
                    </TabsContent>
                </Tabs>
            </div>
            {editing && <TplForm t={editing === 'new' ? null : editing} url={`${base}/templates`} types={types} placeholders={placeholders} onClose={() => setEditing(null)} />}
        </>
    );
}
