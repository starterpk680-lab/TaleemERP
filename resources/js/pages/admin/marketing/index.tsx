import { Head, Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Eye, FileUp, Inbox, Mail, Megaphone, MessageCircle, MessageSquareText, MousePointerClick, Pencil, Plus, RefreshCw, Send, Smartphone, Trash2, TriangleAlert } from 'lucide-react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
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
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/pagination';
import { WhatsAppDialog, WhatsAppMark, type ToCheck } from './whatsapp';

export type Prospect = {
    id: number; school_name: string; contact_name: string | null; email: string | null; phone: string | null; city: string | null; status: string; notes: string | null;
    unread_replies: number; followed_up: boolean; last_contacted_at: string | null; replied_at: string | null; follow_up_at: string | null;
    opened_at?: string | null; clicked_at?: string | null; sms_ok?: boolean; sms_to?: string | null; whatsapp?: boolean | null; can_email?: boolean; can_sms?: boolean;
    /** Languages of a first message it may still get, and those it got. */
    send?: { email: Lang[]; sms: Lang[] }; got?: Lang[];
};
type Lang = 'en' | 'ur';
type Template = { id: number; name: string; kind: string; subject: string; body: string; subject_ur: string | null; body_ur: string | null; is_default: boolean };
type Settings = { sender_name: string; daily_limit: number; follow_up: boolean; follow_up_days: number; send_from: string; send_to: string; read_replies: boolean; style: 'personal' | 'tracked'; imap_host: string; imap_port: number; sms_daily_limit: number };
type Sending = { sent_today: number; waiting: number; from: string; sender: string; inbox: { at: string; ok: boolean; found: number; message: string } | null; inbox_ready: boolean; mail_password_set: boolean; sms_today: number; sms_waiting: number; sms_ready: boolean };
type Phone = { id: number; name: string; sims: { slot: number; carrier?: string | null; number?: string | null }[] | null; sim_slot: number | null; paused: boolean; battery: number | null; last_seen_at: string | null; status: string; status_label: string; sms_allowed: boolean | null };
type Pairing = { code: string; qr: string };
type Props = {
    items: Paginated<Prospect>; filters: { status: string; search: string }; statuses: Record<string, string>; counts: Record<string, number>;
    templates: Template[]; kinds: Record<string, string>; placeholders: Record<string, string>; settings: Settings; sending: Sending;
    stats: { sent: number; delivered: number; opened: number; clicked: number; replied: number; bounced: number; texted: number };
    toCheck: { total: number; schools: ToCheck[] };
    phones: Phone[]; smsAppUrl: string | null; pairing: Pairing | null;
};

/** Badge colours for the school's stage. */
export const STAGE: Record<string, string> = {
    new: 'inactive', queued: 'pending', contacted: 'submitted', replied: 'new', interested: 'approved', converted: 'active',
    not_interested: 'withdrawn', unsubscribed: 'cancelled', bounced: 'rejected',
};
const TABS = ['schools', 'templates', 'settings'] as const;

/** A text in Urdu, from right to left. */
export function Urdu({ children, className }: { children: ReactNode; className?: string }) {
    return <p dir="rtl" lang="ur" className={cn('font-urdu text-base leading-loose whitespace-pre-line', className)}>{children}</p>;
}

/** The same filling the server does, for the preview. */
export function fill(text: string, p: Pick<Prospect, 'school_name' | 'contact_name' | 'city'> | null, sender: string, lang: Lang = 'en'): string {
    const site = typeof window !== 'undefined' ? window.location.host : '';
    return text
        .replaceAll('{school}', p?.school_name ?? 'Al-Noor School')
        .replaceAll('{name}', p?.contact_name?.trim() || (lang === 'ur' ? 'جناب' : 'Sir/Madam'))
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

function Schools({ items, filters, statuses, counts, templates, sending, toCheck }: Props) {
    const [checking, setChecking] = useState(false);
    const [picked, setPicked] = useState<Prospect[]>([]);
    const selected = picked.map((p) => p.id);
    const [adding, setAdding] = useState(false);
    const [importing, setImporting] = useState(false);
    const [sendBy, setSendBy] = useState<'email' | 'sms' | null>(null);
    const byEmail = picked.filter((p) => p.send?.email.length);
    const bySms = picked.filter((p) => p.send?.sms.length);
    const sendTo = sendBy === 'sms' ? bySms : byEmail;
    const free = (p: Prospect) => Boolean(p.send?.email.length || p.send?.sms.length);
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
                {toCheck.total > 0 && <Button variant="outline" onClick={() => setChecking(true)}><MessageCircle /> Check WhatsApp ({toCheck.total})</Button>}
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
                                        <Checkbox aria-label="Select all on this page that can get a first message" checked={allOnPage} disabled={sendable.length === 0}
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
                                            {p.sms_to && p.whatsapp != null && <WhatsAppMark on={p.whatsapp} />}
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
                                            {p.got && p.got.length > 0 && <p className="mt-0.5 text-xs text-muted-foreground">{p.got.length === 2 ? 'English and Urdu' : p.got[0] === 'ur' ? 'Urdu only' : 'English only'}</p>}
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
            <WhatsAppDialog open={checking} onClose={() => setChecking(false)} schools={toCheck.schools} total={toCheck.total} />
            <ImportDialog open={importing} onClose={() => setImporting(false)} />
            {sendBy && <SendDialog key={sendBy} sms={sendBy === 'sms'} smsReady={sending.sms_ready} onClose={() => setSendBy(null)} to={sendTo} intros={templates.filter((t) => t.kind === (sendBy === 'sms' ? 'sms' : 'intro'))} sender={sending.sender} onSent={() => setPicked([])} />}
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

function SendDialog({ sms, smsReady, onClose, to, intros, sender, onSent }: { sms: boolean; smsReady: boolean; onClose: () => void; to: Prospect[]; intros: Template[]; sender: string; onSent: () => void }) {
    const [templateId, setTemplateId] = useState<number | ''>(intros.find((t) => t.is_default)?.id ?? intros[0]?.id ?? '');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [picked, setPicked] = useState<Lang | 'both'>('both');
    const t = intros.find((x) => x.id === templateId);
    const lang = t?.body_ur ? picked : 'en';
    const wanted: Lang[] = lang === 'both' ? ['en', 'ur'] : [lang];
    // What each school still gets: a school that has one language gets only the other.
    const gets = to.map((p) => ({ p, langs: wanted.filter((l) => (sms ? p.send?.sms : p.send?.email)?.includes(l)) })).filter((x) => x.langs.length > 0);
    const groups = [['en,ur', 'English and Urdu'], ['en', 'English'], ['ur', 'Urdu']].map(([k, label]) => ({ label, n: gets.filter((x) => x.langs.join() === k).length })).filter((x) => x.n > 0);
    const first = gets[0]?.p ?? to[0] ?? null;
    const shows = gets[0]?.langs ?? wanted;
    const schools = (n: number) => `${n} school${n === 1 ? '' : 's'}`;
    const send = () =>
        router.post('/admin/marketing/send', { ids: gets.map((x) => x.p.id), template_id: templateId, lang }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (e) => setError(Object.values(e)[0] ?? null), onSuccess: () => { onSent(); onClose(); } });
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Send the intro {sms ? 'SMS' : 'email'} to {schools(gets.length)}</DialogTitle>
                    <DialogDescription>They go out one by one, a few minutes apart, in working hours, within your daily limit.</DialogDescription>
                </DialogHeader>
                {sms && !smsReady && <p className="flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm"><TriangleAlert className="mt-0.5 size-4 shrink-0" /> Connect your phone first: Marketing → Settings → SMS. Without it, open a school and use “Open in WhatsApp”.</p>}
                <FormField label="Template" htmlFor="ms_tpl" error={error ?? undefined}>
                    <NativeSelect id="ms_tpl" value={templateId} onChange={(e) => setTemplateId(Number(e.target.value))}>
                        {intros.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
                    </NativeSelect>
                </FormField>
                {t?.body_ur ? (
                    <div>
                        <p className="mb-1.5 text-sm font-medium">Language</p>
                        <div className="flex flex-wrap gap-2" role="group" aria-label="Language">
                            {([['both', 'English and Urdu'], ['en', 'English'], ['ur', 'Urdu']] as const).map(([v, label]) => <Button key={v} type="button" size="sm" variant={lang === v ? 'default' : 'outline'} aria-pressed={lang === v} onClick={() => setPicked(v)}>{label}</Button>)}
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">
                            {groups.length === 0 ? 'The schools you ticked got this language already.' : `${groups.map((g) => `${g.label}: ${schools(g.n)}`).join(' · ')}.`}
                            {lang === 'both' && groups.length > 0 && (sms ? ' Two SMS, a minute apart; each counts for the daily limit.' : ' One email with both texts.')}
                            {' '}A school that got one language gets only the other.
                        </p>
                    </div>
                ) : <p className="text-xs text-muted-foreground">This template has no Urdu text yet. Add it under Templates.</p>}
                {t && gets.length > 0 && (
                    <div className="rounded-lg border bg-muted/30 p-4 text-sm">
                        <p className="text-xs text-muted-foreground">Preview{first ? ` for ${first.school_name}` : ''}</p>
                        {shows.includes('en') && <>
                            {!sms && <p className="mt-1 font-medium">{fill(t.subject, first, sender)}</p>}
                            <p className="mt-3 whitespace-pre-line">{fill(t.body, first, sender)}</p>
                        </>}
                        {shows.includes('ur') && t.body_ur && <>
                            {!sms && <Urdu className="mt-3 font-medium">{fill(t.subject_ur || t.subject, first, sender, 'ur')}</Urdu>}
                            <Urdu className="mt-2">{fill(t.body_ur, first, sender, 'ur')}</Urdu>
                        </>}
                        <p className="mt-3 border-t pt-2 text-xs text-muted-foreground">{sms ? `${shows.map((l) => `${l === 'ur' ? 'Urdu' : 'English'}: ${smsLength(fill((l === 'ur' ? t.body_ur : t.body) ?? '', first, sender, l))}`).join(' · ')}. Answers come to that phone as SMS, not here.` : '+ one line at the bottom saying they can reply “stop” to get no more emails.'}</p>
                    </div>
                )}
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
                    <Button onClick={send} loading={busy} disabled={!t || gets.length === 0 || (sms && !smsReady)}><Send /> Send</Button>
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
                                <p className="text-xs text-muted-foreground">{kinds[t.kind]}{t.is_default ? ' · default' : ''} · {t.body_ur ? 'English and Urdu' : <span className="font-medium text-warning">no Urdu yet</span>}</p>
                            </div>
                            <div className="flex gap-1">
                                <Button size="icon" variant="ghost" aria-label={`Edit ${t.name}`} onClick={() => setEditing(t)}><Pencil /></Button>
                                <Button size="icon" variant="ghost" aria-label={`Delete ${t.name}`} onClick={async () => { if (await confirm({ title: `Delete “${t.name}”?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`/admin/marketing/templates/${t.id}`, { preserveScroll: true }); }}><Trash2 /></Button>
                            </div>
                        </div>
                        {t.kind !== 'sms' && <p className="mt-3 text-sm font-medium">{fill(t.subject, null, sending.sender)}</p>}
                        <p className="mt-2 text-sm whitespace-pre-line text-muted-foreground">{fill(t.body, null, sending.sender)}</p>
                        {t.body_ur && <div className="mt-3 border-t pt-3">
                            {t.kind !== 'sms' && t.subject_ur && <Urdu className="font-medium">{fill(t.subject_ur, null, sending.sender, 'ur')}</Urdu>}
                            <Urdu className="text-muted-foreground">{fill(t.body_ur, null, sending.sender, 'ur')}</Urdu>
                        </div>}
                    </article>
                ))}
            </div>
            {editing && <TemplateDialog template={editing === 'new' ? null : editing} kinds={kinds} placeholders={placeholders} sender={sending.sender} onClose={() => setEditing(null)} />}
        </div>
    );
}

function TemplateDialog({ template, kinds, placeholders, sender, onClose }: { template: Template | null; kinds: Record<string, string>; placeholders: Record<string, string>; sender: string; onClose: () => void }) {
    const form = useForm({ name: template?.name ?? '', kind: template?.kind ?? 'intro', subject: template?.subject ?? '', body: template?.body ?? '', subject_ur: template?.subject_ur ?? '', body_ur: template?.body_ur ?? '', is_default: template?.is_default ?? false });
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
                            <Textarea id="mt_body" rows={form.data.kind === 'sms' ? 4 : 8} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                        </FormField>
                        {form.data.kind !== 'sms' && <FormField label="Subject in Urdu" htmlFor="mt_subject_ur" error={form.errors.subject_ur}>
                            <Input id="mt_subject_ur" dir="rtl" lang="ur" className="font-urdu" value={form.data.subject_ur} onChange={(e) => form.setData('subject_ur', e.target.value)} />
                        </FormField>}
                        <FormField label="Message in Urdu" htmlFor="mt_body_ur" error={form.errors.body_ur} hint={form.data.kind === 'sms' && form.data.body_ur ? smsLength(fill(form.data.body_ur, null, sender, 'ur')) : 'The same message in Urdu. The placeholders work here too.'}>
                            <Textarea id="mt_body_ur" dir="rtl" lang="ur" className="font-urdu text-base leading-loose" rows={form.data.kind === 'sms' ? 3 : 7} value={form.data.body_ur} onChange={(e) => form.setData('body_ur', e.target.value)} />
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
                        {form.data.body_ur.trim() && <div className="mt-4 border-t pt-3">
                            {form.data.kind !== 'sms' && form.data.subject_ur && <Urdu className="font-medium">{fill(form.data.subject_ur, null, sender, 'ur')}</Urdu>}
                            <Urdu>{fill(form.data.body_ur, null, sender, 'ur')}</Urdu>
                        </div>}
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

function SettingsTab({ settings, sending, phones, smsAppUrl }: Props) {
    const form = useForm(settings);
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
                    <MyPhone phones={phones} appUrl={smsAppUrl} />
                    <FormField label="Most per day" htmlFor="ms_smslimit" error={form.errors.sms_daily_limit} hint="Same hours as the emails. Keep it low, so the network does not block your SIM."><Input id="ms_smslimit" type="number" min={1} max={50} className="max-w-28" value={form.data.sms_daily_limit} onChange={(e) => form.setData('sms_daily_limit', Number(e.target.value))} /></FormField>
                </div>
            </SectionCard>
            <div className="lg:col-span-2">
                <Button type="submit" loading={form.processing}>Save settings</Button>
            </div>
        </form>
    );
}

const PHONE_TONE: Record<string, string> = { connected: 'active', ready: 'active', unconfirmed: 'pending', not_answering: 'overdue', blocked: 'overdue', paused: 'inactive' };

/** The Super Admin's own phone: connect with a code, choose the SIM, try it, remove it. */
function MyPhone({ phones, appUrl }: { phones: Phone[]; appUrl: string | null }) {
    const confirm = useConfirm();
    const [code, setCode] = useState<Pairing | null>(null);
    const [to, setTo] = useState('');
    const [error, setError] = useState<string | null>(null);
    const url = '/admin/marketing/phone';
    const app = appUrl ? <a href={appUrl} target="_blank" rel="noreferrer" className="font-medium text-primary underline">TaleemERP SMS app</a> : <b>TaleemERP SMS app</b>;
    const pair = () => router.post(`${url}/pair`, {}, { preserveScroll: true, onSuccess: (page) => setCode((page.props as unknown as Props).pairing) });
    const put = (p: Phone, data: Record<string, number | boolean | null>) => router.put(`${url}/${p.id}`, data, { preserveScroll: true });
    const test = () => router.post(`${url}/test`, { phone: to }, { preserveScroll: true, onError: (e) => setError(Object.values(e)[0] ?? null), onSuccess: () => { setError(null); setTo(''); } });
    return (
        <div className="grid gap-3">
            {phones.length === 0 && (
                <div className="rounded-lg border bg-muted/30 p-4 text-sm">
                    <p className="font-medium">Connect your own Android phone</p>
                    <ol className="mt-2 list-decimal space-y-1 pl-5 text-muted-foreground">
                        <li>Install the {app} on the phone with your SIM.</li>
                        <li>Press “Connect my phone” here.</li>
                        <li>In the app, scan the QR code or type the code.</li>
                    </ol>
                    <p className="mt-2 text-xs text-muted-foreground">The app works for one account at a time. If this phone sends SMS for a school, disconnect it there first or use another phone.</p>
                </div>
            )}
            {phones.map((p) => (
                <div key={p.id} className="rounded-lg border p-4 text-sm">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <p className="flex flex-wrap items-center gap-2 font-medium"><Smartphone className="size-4 text-primary" /> {p.name} <StatusBadge status={PHONE_TONE[p.status] ?? 'inactive'} label={p.status_label} /></p>
                            <p className="mt-0.5 text-xs text-muted-foreground">{[p.battery !== null && `Battery ${p.battery}%`, p.last_seen_at && `seen ${timeAgo(p.last_seen_at)}`].filter(Boolean).join(' · ')}</p>
                            {p.sms_allowed === false && <p className="mt-1 text-xs text-destructive">SMS permission is off. Open the TaleemERP SMS app on the phone; it shows how to allow it.</p>}
                        </div>
                        <div className="flex gap-1.5">
                            <Button type="button" size="sm" variant="outline" onClick={() => put(p, { paused: !p.paused })}>{p.paused ? 'Resume' : 'Pause'}</Button>
                            <Button type="button" size="icon" variant="ghost" aria-label={`Remove ${p.name}`} onClick={async () => { if (await confirm({ title: `Remove ${p.name}?`, description: 'It sends no more marketing SMS. You can connect it again with a new code.', confirmText: 'Remove', tone: 'danger' })) router.delete(`${url}/${p.id}`, { preserveScroll: true }); }}><Trash2 /></Button>
                        </div>
                    </div>
                    <FormField label="Send from" htmlFor={`mk_sim_${p.id}`} className="mt-3 max-w-xs">
                        <NativeSelect id={`mk_sim_${p.id}`} value={p.sim_slot ?? ''} onChange={(e) => put(p, { sim_slot: e.target.value === '' ? null : Number(e.target.value) })}>
                            <option value="">Phone’s default SIM</option>
                            {(p.sims ?? []).map((s) => <option key={s.slot} value={s.slot}>SIM {s.slot + 1}{s.carrier ? ` · ${s.carrier}` : ''}</option>)}
                        </NativeSelect>
                    </FormField>
                </div>
            ))}
            <div className="flex flex-wrap items-end gap-2">
                <Button type="button" variant={phones.length ? 'outline' : 'default'} onClick={pair}><Smartphone /> {phones.length ? 'Connect another phone' : 'Connect my phone'}</Button>
                {phones.length > 0 && <>
                    <Input aria-label="Number for a test SMS" type="tel" className="w-44" placeholder="0300-1234567" value={to} onChange={(e) => setTo(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); test(); } }} />
                    <Button type="button" variant="outline" disabled={!to.trim()} onClick={test}><Send /> Send test SMS</Button>
                </>}
            </div>
            {error && <p className="text-sm text-destructive">{error}</p>}
            <p className="text-xs text-muted-foreground">Only your phone is shown here. No school sees it, and the phones of schools are never used for marketing.</p>
            <Dialog open={code !== null} onOpenChange={(o) => { if (!o) { setCode(null); router.reload({ only: ['phones', 'sending'] }); } }}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Connect my phone</DialogTitle><DialogDescription>On the phone with your SIM, open the {app} and tap <b>Scan QR code</b>.</DialogDescription></DialogHeader>
                    {/* Server-made SVG of our own link (no user content). */}
                    {code && <div className="mx-auto size-[220px] rounded-lg bg-white p-1 [&_svg]:size-full" role="img" aria-label="QR code to connect the phone" dangerouslySetInnerHTML={{ __html: code.qr }} />}
                    <p className="text-center text-sm text-muted-foreground">Is it this same phone? Tap <b>Type the code</b> in the app and enter:</p>
                    <p className="text-center font-mono text-3xl font-bold tracking-[0.2em]">{code ? `${code.code.slice(0, 4)} ${code.code.slice(4)}` : ''}</p>
                    <p className="text-center text-xs text-muted-foreground">Works once, for 10 minutes.</p>
                    <DialogFooter><Button type="button" onClick={() => { setCode(null); router.reload({ only: ['phones', 'sending'] }); }}>Done</Button></DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
