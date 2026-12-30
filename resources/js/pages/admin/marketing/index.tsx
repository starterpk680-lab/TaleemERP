import { Head, Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Eye, FileUp, Inbox, Mail, Megaphone, MessageSquareText, MousePointerClick, Pencil, Plus, RefreshCw, Send, Trash2, TriangleAlert } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { useHashTab } from '@/hooks/use-hash-tab';
import { formatDate, timeAgo } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import type { Paginated } from '@/types/pagination';

export type Prospect = {
    id: number; school_name: string; contact_name: string | null; email: string | null; phone: string | null; city: string | null; status: string; notes: string | null;
    unread_replies: number; followed_up: boolean; last_contacted_at: string | null; replied_at: string | null; follow_up_at: string | null;
    opened_at?: string | null; clicked_at?: string | null; sms_ok?: boolean; can_email?: boolean; can_sms?: boolean;
};
type Template = { id: number; name: string; kind: string; subject: string; body: string; is_default: boolean };
type Settings = { sender_name: string; daily_limit: number; follow_up: boolean; follow_up_days: number; send_from: string; send_to: string; read_replies: boolean; style: 'personal' | 'tracked'; imap_host: string; imap_port: number; sms_institution_id: number | null; sms_daily_limit: number };
type Sending = { sent_today: number; waiting: number; from: string; sender: string; inbox: { at: string; ok: boolean; found: number; message: string } | null; inbox_ready: boolean; mail_password_set: boolean; sms_today: number; sms_waiting: number; sms_ready: boolean };
type SmsSender = { id: number; name: string; via: string; ready: boolean };
type Props = {
    items: Paginated<Prospect>; filters: { status: string; search: string }; statuses: Record<string, string>; counts: Record<string, number>;
    templates: Template[]; kinds: Record<string, string>; placeholders: Record<string, string>; settings: Settings; sending: Sending;
    stats: { sent: number; delivered: number; opened: number; clicked: number; replied: number; bounced: number; texted: number };
    smsSenders: SmsSender[];
};

/** Badge colours for the school's stage. */
export const STAGE: Record<string, string> = {
    new: 'inactive', queued: 'pending', contacted: 'submitted', replied: 'new', interested: 'approved', converted: 'active',
    not_interested: 'withdrawn', unsubscribed: 'cancelled', bounced: 'rejected',
};
const TABS = ['schools', 'templates', 'settings'] as const;

/** The same filling the server does, for the preview. */
export function fill(text: string, p: Pick<Prospect, 'school_name' | 'contact_name' | 'city'> | null, sender: string): string {
    const site = typeof window !== 'undefined' ? window.location.host : '';
    return text
        .replaceAll('{school}', p?.school_name ?? 'Al-Noor School')
        .replaceAll('{name}', p?.contact_name?.trim() || 'Sir/Madam')
        .replaceAll('{city}', p?.city ?? '')
        .replaceAll('{sender}', sender)
        .replaceAll('{site}', site);
}

/** How long an SMS is; special signs and Urdu make its parts shorter. */
export function smsLength(text: string): string {
    const plain = /^[\x20-\x5f\x61-\x7e\n\r]*$/.test(text) && !/[\\^{}[\]~|]/.test(text);
    const [one, more] = plain ? [160, 153] : [70, 67];
    const parts = text.length <= one ? 1 : Math.ceil(text.length / more);
    return `${text.length} letters, ${parts} SMS`;
}

export default function Marketing(props: Props) {
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Marketing' }]);
    const [tab, setTab] = useHashTab(TABS, 'schools');
    const { counts, sending } = props;

    return (
        <>
            <Head title="Marketing" />
            <div className="space-y-6">
                <PageHeader
                    title="Marketing"
                    description={`Introduce ${'TaleemERP'} to schools by email from ${sending.from}, or by SMS and WhatsApp. Today: ${sending.sent_today} emails sent, ${sending.waiting} waiting${sending.sms_ready || sending.sms_waiting ? ` · ${sending.sms_today} SMS sent, ${sending.sms_waiting} waiting` : ''}.`}
                />
                <Funnel stats={props.stats} tracking={props.settings.style === 'tracked'} />
                <Tabs value={tab} onValueChange={setTab}>
                    <TabsList>
                        <TabsTrigger value="schools">Schools{counts.unread ? <span className="ml-1.5 rounded-full bg-primary px-1.5 text-[11px] text-primary-foreground">{counts.unread}</span> : null}</TabsTrigger>
                        <TabsTrigger value="templates">Templates</TabsTrigger>
                        <TabsTrigger value="settings">Settings</TabsTrigger>
                    </TabsList>
                    <TabsContent value="schools" className="mt-4"><Schools {...props} /></TabsContent>
                    <TabsContent value="templates" className="mt-4"><Templates {...props} /></TabsContent>
                    <TabsContent value="settings" className="mt-4"><SettingsTab {...props} /></TabsContent>
                </Tabs>
            </div>
        </>
    );
}

function Funnel({ stats, tracking }: { stats: Props['stats']; tracking: boolean }) {
    if (stats.sent === 0 && stats.texted === 0) return null;
    const pct = (n: number) => (stats.sent ? `${Math.round((n / stats.sent) * 100)}%` : '—');
    const schools = (n: number) => `${n} school${n === 1 ? '' : 's'}`;
    const items = [
        { label: 'Schools emailed', value: String(stats.sent), sub: stats.bounced ? `${stats.bounced} bounced` : 'all time' },
        { label: 'Delivered', value: pct(stats.delivered), sub: schools(stats.delivered) },
        { label: 'Opened', value: tracking || stats.opened ? pct(stats.opened) : '—', sub: tracking ? `${schools(stats.opened)} · approximate` : 'personal style: not tracked' },
        { label: 'Clicked the link', value: tracking || stats.clicked ? pct(stats.clicked) : '—', sub: schools(stats.clicked) },
        { label: 'Replied', value: pct(stats.replied), sub: `${schools(stats.replied)} by email` },
        ...(stats.texted ? [{ label: 'SMS / WhatsApp', value: String(stats.texted), sub: 'schools written to' }] : []),
    ];
    return (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:auto-cols-fr lg:grid-flow-col lg:grid-cols-none">
            {items.map((i) => (
                <div key={i.label} className="surface-card px-4 py-3">
                    <p className="text-xs text-muted-foreground">{i.label}</p>
                    <p className="mt-1 font-heading text-2xl font-semibold tabular-nums">{i.value}</p>
                    <p className="text-xs text-muted-foreground">{i.sub}</p>
                </div>
            ))}
        </div>
    );
}

/* ------------------------------------------------------------------ Schools */

function Schools({ items, filters, statuses, counts, templates, sending }: Props) {
    const [picked, setPicked] = useState<Prospect[]>([]);
    const selected = picked.map((p) => p.id);
    const [adding, setAdding] = useState(false);
    const [importing, setImporting] = useState(false);
    const [sendBy, setSendBy] = useState<'email' | 'sms' | null>(null);
    const byEmail = picked.filter((p) => p.can_email);
    const bySms = picked.filter((p) => p.can_sms);
    const sendTo = sendBy === 'sms' ? bySms : byEmail;
    const free = (p: Prospect) => p.status === 'new' && Boolean(p.can_email || p.can_sms);
    const sendable = items.data.filter(free);
    const allOnPage = sendable.length > 0 && sendable.every((p) => selected.includes(p.id));
    const toggle = (p: Prospect) => setPicked((s) => (s.some((x) => x.id === p.id) ? s.filter((x) => x.id !== p.id) : [...s, p]));

    const filterTabs = [
        { value: 'all', label: 'All', count: counts.all },
        { value: 'new', label: 'Not contacted', count: counts.new },
        { value: 'queued', label: 'Waiting', count: counts.queued },
        { value: 'contacted', label: 'Contacted', count: counts.contacted },
        { value: 'replied', label: 'Replied', count: counts.replied },
        { value: 'interested', label: 'Interested', count: counts.interested },
        { value: 'converted', label: 'Signed up', count: counts.converted },
        { value: 'stopped', label: 'Stopped', count: counts.stopped },
    ];

    return (
        <div className="space-y-4">
            {!sending.mail_password_set && (
                <p className="flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm"><TriangleAlert className="mt-0.5 size-4 shrink-0" /> Email sending is not set up on the server, so no emails can be sent yet.</p>
            )}
            <div className="flex flex-wrap items-center gap-2">
                <Button onClick={() => setAdding(true)}><Plus /> Add school</Button>
                <Button variant="outline" onClick={() => setImporting(true)}><FileUp /> Import list</Button>
                <div className="flex flex-wrap gap-2 sm:ml-auto">
                    <Button variant="outline" disabled={byEmail.length === 0} onClick={() => setSendBy('email')}>
                        <Send /> Send intro email{byEmail.length ? ` (${byEmail.length})` : ''}
                    </Button>
                    <Button variant="outline" disabled={bySms.length === 0} onClick={() => setSendBy('sms')}>
                        <MessageSquareText /> Send intro SMS{bySms.length ? ` (${bySms.length})` : ''}
                    </Button>
                </div>
            </div>
            <FilterBar url="/admin/marketing" filters={filters} searchPlaceholder="School, name, email, phone, city…" tabs={{ key: 'status', items: filterTabs }} />
            {items.data.length === 0 ? (
                <EmptyState icon={Megaphone} title="No schools yet" description="Add a school, or import a list (school, owner or principal name, email or mobile number, city). Then select schools and send the intro email or SMS." />
            ) : (
                <div className="surface-card overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="w-10 px-3 py-2.5">
                                        <Checkbox aria-label="Select all not contacted on this page" checked={allOnPage} disabled={sendable.length === 0}
                                            onCheckedChange={(c) => setPicked((s) => { const rest = s.filter((p) => !sendable.some((x) => x.id === p.id)); return c ? [...rest, ...sendable] : rest; })} />
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">School</th>
                                    <th className="px-3 py-2.5 font-medium">Contact</th>
                                    <th className="px-3 py-2.5 font-medium">Stage</th>
                                    <th className="px-3 py-2.5 font-medium">Last message</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {items.data.map((p) => (
                                    <tr key={p.id} className={p.unread_replies ? 'bg-primary/5' : undefined}>
                                        <td className="px-3 py-2.5">
                                            <Checkbox aria-label={`Select ${p.school_name}`} checked={selected.includes(p.id)} disabled={!free(p)} onCheckedChange={() => toggle(p)} />
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <Link href={`/admin/marketing/prospects/${p.id}`} className="font-medium hover:underline">{p.school_name}</Link>
                                            <p className="text-xs text-muted-foreground">{p.city || '—'}</p>
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <p>{p.contact_name || '—'}</p>
                                            <p className="text-xs text-muted-foreground">{p.email || 'No email'}</p>
                                            {p.phone && <p className="text-xs whitespace-nowrap text-muted-foreground">{p.phone}{p.can_sms ? ' · SMS ok' : ''}</p>}
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <StatusBadge status={STAGE[p.status] ?? 'inactive'} label={statuses[p.status]} />
                                                {p.clicked_at ? (
                                                    <span className="inline-flex items-center gap-1 rounded-full border border-primary/30 px-2 py-0.5 text-[11px] font-medium text-primary"><MousePointerClick className="size-3" /> Clicked</span>
                                                ) : p.opened_at ? (
                                                    <span className="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium text-muted-foreground"><Eye className="size-3" /> Opened</span>
                                                ) : null}
                                                {p.unread_replies > 0 && <span className="inline-flex items-center gap-1 rounded-full bg-primary px-2 py-0.5 text-[11px] font-medium text-primary-foreground"><Inbox className="size-3" /> {p.unread_replies} new</span>}
                                            </div>
                                            {p.follow_up_at && p.status === 'contacted' && <p className="mt-0.5 text-xs text-muted-foreground">Follow-up {formatDate(p.follow_up_at)}</p>}
                                        </td>
                                        <td className="px-3 py-2.5 text-muted-foreground">{p.last_contacted_at ? timeAgo(p.last_contacted_at) : '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
            <Pagination page={items} />

            <ProspectDialog open={adding} onClose={() => setAdding(false)} />
            <ImportDialog open={importing} onClose={() => setImporting(false)} />
            {sendBy && <SendDialog key={sendBy} sms={sendBy === 'sms'} smsReady={sending.sms_ready} onClose={() => setSendBy(null)} ids={sendTo.map((p) => p.id)} intros={templates.filter((t) => t.kind === (sendBy === 'sms' ? 'sms' : 'intro'))} first={sendTo[0] ?? null} sender={sending.sender} onSent={() => setPicked([])} />}
        </div>
    );
}

export function ProspectDialog({ open, onClose, prospect, statuses }: { open: boolean; onClose: () => void; prospect?: Prospect; statuses?: Record<string, string> }) {
    const form = useForm({
        school_name: prospect?.school_name ?? '', contact_name: prospect?.contact_name ?? '', email: prospect?.email ?? '', phone: prospect?.phone ?? '',
        city: prospect?.city ?? '', sms_ok: prospect?.sms_ok ?? false, notes: prospect?.notes ?? '', status: prospect?.status ?? '',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const done = { preserveScroll: true, onSuccess: () => { if (!prospect) form.reset(); onClose(); } };
        if (prospect) form.put(`/admin/marketing/prospects/${prospect.id}`, done);
        else form.post('/admin/marketing/prospects', done);
    };
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{prospect ? 'Edit school' : 'Add a school'}</DialogTitle>
                    <DialogDescription>An email or a mobile number is enough.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <FormField label="School / institution" htmlFor="mp_school" error={form.errors.school_name} required>
                        <Input id="mp_school" value={form.data.school_name} onChange={(e) => form.setData('school_name', e.target.value)} />
                    </FormField>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Owner or principal" htmlFor="mp_name" error={form.errors.contact_name}>
                            <Input id="mp_name" value={form.data.contact_name} onChange={(e) => form.setData('contact_name', e.target.value)} placeholder="e.g. Mr. Ahmed Raza" />
                        </FormField>
                        <FormField label="Email" htmlFor="mp_email" error={form.errors.email}>
                            <Input id="mp_email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        </FormField>
                        <FormField label="Mobile number" htmlFor="mp_phone" error={form.errors.phone}>
                            <Input id="mp_phone" type="tel" placeholder="0300-1234567" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                        </FormField>
                        <FormField label="City" htmlFor="mp_city" error={form.errors.city}>
                            <Input id="mp_city" value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} />
                        </FormField>
                    </div>
                    <label className="flex items-start gap-2.5 text-sm">
                        <Checkbox className="mt-0.5" checked={form.data.sms_ok} disabled={!form.data.phone.trim()} onCheckedChange={(c) => form.setData('sms_ok', c === true)} />
                        <span><span className="font-medium">They agreed to get SMS</span><br /><span className="text-muted-foreground">They gave you this number themselves. SMS to people who did not agree are against PTA rules and can get your SIM blocked.</span></span>
                    </label>
                    {prospect && statuses && (
                        <FormField label="Stage" htmlFor="mp_status" error={form.errors.status} hint="“Not interested”, “Signed up” and “Unsubscribed” stop all messages. Choose one of them if they answer an SMS with “no”.">
                            <NativeSelect id="mp_status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                                {Object.entries(statuses).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                            </NativeSelect>
                        </FormField>
                    )}
                    <FormField label="Notes" htmlFor="mp_notes" error={form.errors.notes}>
                        <Textarea id="mp_notes" value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} placeholder="Students, decision maker, call summary…" />
                    </FormField>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
                        <Button type="submit" loading={form.processing}>{prospect ? 'Save' : 'Add school'}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ImportDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
    const form = useForm<{ file: File | null }>({ file: null });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/admin/marketing/prospects/import', { forceFormData: true, preserveScroll: true, onSuccess: () => { form.reset(); onClose(); } });
    };
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Import schools</DialogTitle>
                    <DialogDescription>Excel (.xlsx) or CSV. First row: column names.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <div className="rounded-lg border bg-muted/40 p-3 text-sm">
                        <p className="font-medium">Columns</p>
                        <p className="mt-1 font-mono text-xs">school · name · email · phone · city · agreed</p>
                        <p className="mt-2 text-xs text-muted-foreground">“school” is needed, and an email or a mobile number. “name” is the owner or principal. Write “yes” under “agreed” only for those who agreed to get SMS. Schools already on the list are skipped.</p>
                    </div>
                    <FormField label="File" htmlFor="mp_file" error={form.errors.file} required>
                        <Input id="mp_file" type="file" accept=".xlsx,.csv,.txt" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                    </FormField>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
                        <Button type="submit" loading={form.processing} disabled={!form.data.file}>Import</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function SendDialog({ sms, smsReady, onClose, ids, intros, first, sender, onSent }: { sms: boolean; smsReady: boolean; onClose: () => void; ids: number[]; intros: Template[]; first: Prospect | null; sender: string; onSent: () => void }) {
    const [templateId, setTemplateId] = useState<number | ''>(intros.find((t) => t.is_default)?.id ?? intros[0]?.id ?? '');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const t = intros.find((x) => x.id === templateId);
    const send = () =>
        router.post('/admin/marketing/send', { ids, template_id: templateId }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (e) => setError(Object.values(e)[0] ?? null), onSuccess: () => { onSent(); onClose(); } });
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Send the intro {sms ? 'SMS' : 'email'} to {ids.length} school{ids.length === 1 ? '' : 's'}</DialogTitle>
                    <DialogDescription>They go out one by one, a few minutes apart, in working hours, within your daily limit.</DialogDescription>
                </DialogHeader>
                {sms && !smsReady && <p className="flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm"><TriangleAlert className="mt-0.5 size-4 shrink-0" /> Choose the phone that sends SMS first: Marketing → Settings → SMS. Without it, open a school and use “Open in WhatsApp”.</p>}
                <FormField label="Template" htmlFor="ms_tpl" error={error ?? undefined}>
                    <NativeSelect id="ms_tpl" value={templateId} onChange={(e) => setTemplateId(Number(e.target.value))}>
                        {intros.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
                    </NativeSelect>
                </FormField>
                {t && (
                    <div className="rounded-lg border bg-muted/30 p-4 text-sm">
                        <p className="text-xs text-muted-foreground">Preview{first ? ` for ${first.school_name}` : ''}</p>
                        {!sms && <p className="mt-1 font-medium">{fill(t.subject, first, sender)}</p>}
                        <p className="mt-3 whitespace-pre-line">{fill(t.body, first, sender)}</p>
                        <p className="mt-3 border-t pt-2 text-xs text-muted-foreground">{sms ? `${smsLength(fill(t.body, first, sender))}. Answers come to that phone as SMS, not here.` : '+ one line at the bottom saying they can reply “stop” to get no more emails.'}</p>
                    </div>
                )}
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
                    <Button onClick={send} loading={busy} disabled={!t || (sms && !smsReady)}><Send /> Send</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ------------------------------------------------------------------ Templates */

function Templates({ templates, kinds, placeholders, sending }: Props) {
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Template | 'new' | null>(null);
    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-2">
                <p className="text-sm text-muted-foreground">Keep them short and personal: 3–5 lines get the most replies.</p>
                <Button className="ml-auto" onClick={() => setEditing('new')}><Plus /> New template</Button>
            </div>
            <div className="grid gap-4 lg:grid-cols-2">
                {templates.map((t) => (
                    <article key={t.id} className="surface-card flex flex-col p-5">
                        <div className="flex items-start justify-between gap-2">
                            <div>
                                <h3 className="font-heading text-h4">{t.name}</h3>
                                <p className="text-xs text-muted-foreground">{kinds[t.kind]}{t.is_default ? ' · default' : ''}</p>
                            </div>
                            <div className="flex gap-1">
                                <Button size="icon" variant="ghost" aria-label={`Edit ${t.name}`} onClick={() => setEditing(t)}><Pencil /></Button>
                                <Button size="icon" variant="ghost" aria-label={`Delete ${t.name}`} onClick={async () => { if (await confirm({ title: `Delete “${t.name}”?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`/admin/marketing/templates/${t.id}`, { preserveScroll: true }); }}><Trash2 /></Button>
                            </div>
                        </div>
                        {t.kind !== 'sms' && <p className="mt-3 text-sm font-medium">{fill(t.subject, null, sending.sender)}</p>}
                        <p className="mt-2 text-sm whitespace-pre-line text-muted-foreground">{fill(t.body, null, sending.sender)}</p>
                    </article>
                ))}
            </div>
            {editing && <TemplateDialog template={editing === 'new' ? null : editing} kinds={kinds} placeholders={placeholders} sender={sending.sender} onClose={() => setEditing(null)} />}
        </div>
    );
}

function TemplateDialog({ template, kinds, placeholders, sender, onClose }: { template: Template | null; kinds: Record<string, string>; placeholders: Record<string, string>; sender: string; onClose: () => void }) {
    const form = useForm({ name: template?.name ?? '', kind: template?.kind ?? 'intro', subject: template?.subject ?? '', body: template?.body ?? '', is_default: template?.is_default ?? false });
    const lines = useMemo(() => form.data.body.split('\n').filter((l) => l.trim()).length, [form.data.body]);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onClose };
        if (template) form.put(`/admin/marketing/templates/${template.id}`, opts);
        else form.post('/admin/marketing/templates', opts);
    };
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{template ? 'Edit template' : 'New template'}</DialogTitle>
                    <DialogDescription>Write it as a person, not an advert. Placeholders are filled for each school.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4 lg:grid-cols-2" noValidate>
                    <div className="grid content-start gap-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Name" htmlFor="mt_name" error={form.errors.name} required><Input id="mt_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                            <FormField label="Used for" htmlFor="mt_kind" error={form.errors.kind}>
                                <NativeSelect id="mt_kind" value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                                    {Object.entries(kinds).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                                </NativeSelect>
                            </FormField>
                        </div>
                        {form.data.kind !== 'sms' && <FormField label="Subject" htmlFor="mt_subject" error={form.errors.subject} required hint={form.data.kind === 'follow_up' ? 'Follow-ups are sent as “Re: <first email’s subject>” so they stay in the same conversation.' : undefined}>
                            <Input id="mt_subject" value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} />
                        </FormField>}
                        <FormField label="Message" htmlFor="mt_body" error={form.errors.body} required hint={form.data.kind === 'sms' ? smsLength(fill(form.data.body, null, sender)) : `${lines} lines`}>
                            <Textarea id="mt_body" rows={10} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                        </FormField>
                        <label className="flex items-center gap-2 text-sm"><Checkbox checked={form.data.is_default} onCheckedChange={(c) => form.setData('is_default', c === true)} /> Default for {form.data.kind === 'sms' ? 'first SMS' : kinds[form.data.kind]?.toLowerCase()}</label>
                        <div className="text-xs text-muted-foreground">
                            {Object.entries(placeholders).map(([k, v]) => <span key={k} className="mr-3 inline-block"><code className="rounded bg-muted px-1">{k}</code> {v}</span>)}
                        </div>
                    </div>
                    <div className="rounded-lg border bg-muted/30 p-4 text-sm">
                        <p className="text-xs text-muted-foreground">Preview</p>
                        {form.data.kind !== 'sms' && <p className="mt-1 font-medium">{fill(form.data.subject, null, sender) || '—'}</p>}
                        <p className="mt-3 whitespace-pre-line">{fill(form.data.body, null, sender)}</p>
                    </div>
                    <DialogFooter className="lg:col-span-2">
                        <Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
                        <Button type="submit" loading={form.processing}>Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/* ------------------------------------------------------------------ Settings */

function SettingsTab({ settings, sending, smsSenders }: Props) {
    const form = useForm({ ...settings, sms_own: false });
    const phone = smsSenders.find((s) => s.id === form.data.sms_institution_id);
    const [checking, setChecking] = useState(false);
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put('/admin/marketing/settings', { preserveScroll: true });
    };
    return (
        <form onSubmit={save} className="grid gap-6 lg:grid-cols-2" noValidate>
            <SectionCard title={<span className="flex items-center gap-2"><Mail className="size-4 text-primary" /> Sending</span>} description={`Emails go from ${sending.from}. Slow and steady keeps it out of spam folders.`}>
                <div className="grid gap-4">
                    <FormField label="Your name in emails" htmlFor="ms_sender" error={form.errors.sender_name} hint={`Shown as “${form.data.sender_name || 'The TaleemERP team'}” and used for {sender}.`}>
                        <Input id="ms_sender" value={form.data.sender_name} onChange={(e) => form.setData('sender_name', e.target.value)} placeholder="e.g. Usman" />
                    </FormField>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <FormField label="Most per day" htmlFor="ms_limit" error={form.errors.daily_limit}><Input id="ms_limit" type="number" min={1} max={300} value={form.data.daily_limit} onChange={(e) => form.setData('daily_limit', Number(e.target.value))} /></FormField>
                        <FormField label="From" htmlFor="ms_from" error={form.errors.send_from}><Input id="ms_from" type="time" value={form.data.send_from} onChange={(e) => form.setData('send_from', e.target.value)} /></FormField>
                        <FormField label="Until" htmlFor="ms_to" error={form.errors.send_to}><Input id="ms_to" type="time" value={form.data.send_to} onChange={(e) => form.setData('send_to', e.target.value)} /></FormField>
                    </div>
                    <p className="text-xs text-muted-foreground">Monday to Saturday, Pakistan time. Replies you write in a conversation go out at once and do not count.</p>
                    <label className="flex items-center justify-between gap-4 text-sm">
                        <span><span className="font-medium">One follow-up if no reply</span><br /><span className="text-muted-foreground">Stops as soon as they reply or unsubscribe.</span></span>
                        <Switch checked={form.data.follow_up} onCheckedChange={(c) => form.setData('follow_up', c)} />
                    </label>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">Email style</legend>
                        {([
                            ['personal', 'Personal (recommended)', 'Plain text, like an email you typed yourself. Lands in Gmail’s main inbox more often. Shows delivered and replies, not opens or clicks.'],
                            ['tracked', 'Tracked', 'Adds an invisible image, a tracked website link and an unsubscribe button. Shows opens and clicks, but Gmail more often puts it under Promotions.'],
                        ] as const).map(([value, label, help]) => (
                            <label key={value} className={`flex cursor-pointer gap-3 rounded-lg border p-3 text-sm ${form.data.style === value ? 'border-primary bg-primary/5' : ''}`}>
                                <input type="radio" name="style" value={value} checked={form.data.style === value} onChange={() => form.setData('style', value)} className="mt-1 accent-[var(--color-primary)]" />
                                <span><span className="font-medium">{label}</span><br /><span className="text-muted-foreground">{help}</span></span>
                            </label>
                        ))}
                        {form.errors.style && <p className="text-sm text-destructive">{form.errors.style}</p>}
                    </fieldset>
                    {form.data.follow_up && (
                        <FormField label="After how many days" htmlFor="ms_days" error={form.errors.follow_up_days}><Input id="ms_days" type="number" min={1} max={30} value={form.data.follow_up_days} onChange={(e) => form.setData('follow_up_days', Number(e.target.value))} className="max-w-28" /></FormField>
                    )}
                </div>
            </SectionCard>
            <SectionCard title={<span className="flex items-center gap-2"><Inbox className="size-4 text-primary" /> Replies</span>} description={`Read from the ${sending.from} inbox every 5 minutes. Only replies to these emails are taken; the rest of the inbox is not touched or marked read.`}>
                <div className="grid gap-4">
                    <label className="flex items-center justify-between gap-4 text-sm">
                        <span className="font-medium">Read replies automatically</span>
                        <Switch checked={form.data.read_replies} onCheckedChange={(c) => form.setData('read_replies', c)} />
                    </label>
                    <div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_7rem]">
                        <FormField label="Mail server (IMAP)" htmlFor="ms_host" error={form.errors.imap_host}><Input id="ms_host" value={form.data.imap_host} onChange={(e) => form.setData('imap_host', e.target.value)} /></FormField>
                        <FormField label="Port" htmlFor="ms_port" error={form.errors.imap_port}><Input id="ms_port" type="number" value={form.data.imap_port} onChange={(e) => form.setData('imap_port', Number(e.target.value))} /></FormField>
                    </div>
                    <p className="text-xs text-muted-foreground">Uses the same login as sending (already on the server). Hostinger: imap.hostinger.com, port 993.</p>
                    <div className="flex flex-wrap items-center gap-3 rounded-lg border bg-muted/30 p-3 text-sm">
                        {sending.inbox ? (
                            <span className={`flex items-start gap-1.5 ${sending.inbox.ok ? '' : 'text-destructive'}`}>
                                {sending.inbox.ok ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-success" /> : <TriangleAlert className="mt-0.5 size-4 shrink-0" />}
                                {timeAgo(sending.inbox.at)}: {sending.inbox.message}
                            </span>
                        ) : (
                            <span className="text-muted-foreground">Not checked yet.</span>
                        )}
                        <Button type="button" size="sm" variant="outline" className="ml-auto" loading={checking} disabled={!sending.inbox_ready} onClick={() => router.post('/admin/marketing/inbox/check', {}, { preserveScroll: true, onStart: () => setChecking(true), onFinish: () => setChecking(false) })}>
                            <RefreshCw /> Check now
                        </Button>
                    </div>
                </div>
            </SectionCard>
            <SectionCard className="lg:col-span-2" title={<span className="flex items-center gap-2"><MessageSquareText className="size-4 text-primary" /> SMS</span>} description="For schools that gave you a mobile number but no email. They go out through your own phone, one by one.">
                <div className="grid gap-4">
                    {smsSenders.length === 0 && <p className="rounded-lg border bg-muted/30 p-3 text-sm text-muted-foreground">No school account has a working SMS connection yet. Use a school account of your own and connect your phone there: Communication → SMS settings → School phone. Until then you can open a school here and use “Open in WhatsApp”.</p>}
                    <div className="grid items-start gap-4 sm:grid-cols-[minmax(0,1fr)_9rem]">
                        <FormField label="Send through the phone of" htmlFor="ms_sms" error={form.errors.sms_institution_id} hint="Only an account of your own, never a customer’s. The SMS are also listed there under Communication.">
                            <NativeSelect id="ms_sms" value={form.data.sms_institution_id ?? ''} onChange={(e) => form.setData((d) => ({ ...d, sms_institution_id: e.target.value ? Number(e.target.value) : null, sms_own: false }))}>
                                <option value="">Do not send SMS</option>
                                {smsSenders.map((s) => <option key={s.id} value={s.id}>{s.name} · {s.via}{s.ready ? '' : ' (phone not reachable)'}</option>)}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Most per day" htmlFor="ms_smslimit" error={form.errors.sms_daily_limit}><Input id="ms_smslimit" type="number" min={1} max={50} value={form.data.sms_daily_limit} onChange={(e) => form.setData('sms_daily_limit', Number(e.target.value))} /></FormField>
                    </div>
                    {phone && phone.id !== settings.sms_institution_id && (
                        <div>
                            <label className="flex items-start gap-2.5 text-sm"><Checkbox className="mt-0.5" checked={form.data.sms_own} onCheckedChange={(c) => form.setData('sms_own', c === true)} /> <span className="font-medium">This is my own phone and SIM, not a customer’s.</span></label>
                            {form.errors.sms_own && <p className="mt-1 text-sm text-destructive">{form.errors.sms_own}</p>}
                        </div>
                    )}
                    {phone && !phone.ready && <p className="text-sm text-destructive">This phone cannot be reached now. Open the TaleemERP SMS app on it.</p>}
                    <p className="text-xs text-muted-foreground">Same hours as the emails. If the network blocks this SIM for too many SMS, SMS to the parents of this account stop as well, so keep the number low.</p>
                </div>
            </SectionCard>
            <div className="lg:col-span-2">
                <Button type="submit" loading={form.processing}>Save settings</Button>
            </div>
        </form>
    );
}
