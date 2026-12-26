import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Copy, Loader2, Pencil, Plus, Send, Smartphone, Trash2, Webhook } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import { getJson, sendJson, type HttpError } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Driver = 'http' | 'android_gateway' | 'taleem_phone';
type PhoneStatus = 'connected' | 'ready' | 'unconfirmed' | 'not_answering' | 'blocked' | 'paused';
/** One day of the daily self-test (a wake-up without an SMS). */
type Check = { day: string; state: 'ok' | 'late' | 'missed' | 'none'; seconds: number | null };
type Phone = { id: number; name: string; device: { brand?: string; model?: string; android?: string; app_version?: string } | null; sims: { slot: number; carrier?: string | null; number?: string | null }[]; sim_slot: number | null; battery: number | null; charging: boolean; network: string | null; sms_allowed: boolean | null; online: boolean; sleeping?: boolean; last_seen_at: string | null; sent_today: number; daily_limit: number; paused: boolean; wake_ready?: boolean; bg_data?: boolean | null; last_wake?: string | null; pace: number; limited_until: string | null; rate_count: number | null; rate_unit: 'hour' | 'minute' | null; status: PhoneStatus; status_label: string; wakes_delayed: boolean; checks: Check[] };
type Provider = { id: number; name: string; driver: Driver; driver_label: string; is_active: boolean; cost_per_sms: number; config: Record<string, string | boolean | string[] | null>; webhook_url: string; last_tested_at: string | null; last_test_result: string | null; phones: Phone[]; waiting: number; silent: string | null; slow: string | null; slow_why: string | null; can_wake?: boolean };
type Pairing = { provider: number; code: string; school: string; link: string; qr: string; expires: string };
type Props = { providers: Provider[]; drivers: Record<string, string>; cloudUrl: string; smsEnabled: boolean; smsAppUrl: string | null; pairing: Pairing | null };

/** Badge colour of each status. */
const TONE: Record<PhoneStatus, string> = { connected: 'active', ready: 'active', unconfirmed: 'pending', not_answering: 'overdue', blocked: 'overdue', paused: 'inactive' };

/** The last 14 daily self-tests as dots, with the words for people who cannot see the colours. */
function SelfTests({ checks }: { checks: Check[] }) {
    const done = checks.filter((c) => c.state !== 'none');
    if (!done.length) return <p className="mt-1 text-xs text-muted-foreground">Daily self-test: not run yet. A wake-up without an SMS goes out each afternoon.</p>;
    const text = (c: Check) => `${c.day}: ${c.state === 'ok' ? `answered in ${c.seconds} s` : c.state === 'late' ? `answered late, after ${Math.round((c.seconds ?? 0) / 60)} min` : c.state === 'missed' ? 'no answer' : 'no test'}`;
    const last = done[done.length - 1];
    return (
        <div className="mt-1.5 text-xs text-muted-foreground">
            <p>Daily self-test: {done.filter((c) => c.state === 'ok').length} of {done.length} answered in time. Last: {text(last)}.</p>
            <ul className="mt-1.5 flex gap-1.5" aria-label="Daily self-tests of the last 14 days">
                {checks.map((c) => (
                    <li key={c.day} title={text(c)} className={cn('grid size-3 place-items-center rounded-full text-[9px] font-bold leading-none text-white', c.state === 'ok' ? 'bg-emerald-600' : c.state === 'late' ? 'bg-amber-500' : c.state === 'missed' ? 'bg-destructive' : 'border border-border bg-muted')}>
                        <span className="sr-only">{text(c)}</span>{c.state === 'missed' && <span aria-hidden>×</span>}
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** The school's own phone: status, SIM choice, daily limit, pause and remove. */
function PhoneCard({ ph, base, canWake }: { ph: Phone; base: string; canWake: boolean }) {
    const confirm = useConfirm();
    // Wake-up test: send a wake-up, then watch for the phone to check in, for 60 s by the clock.
    // Counting by the clock (not by tries) means it always finishes, even if this browser tab was
    // in the background for a while (phones pause background tabs).
    const [test, setTest] = useState<{ state: 'waiting' | 'ok' | 'none' | 'error'; text: string } | null>(null);
    const wakeTest = async () => {
        setTest({ state: 'waiting', text: 'Wake-up sent. Waiting for the phone to answer…' });
        try {
            const { sent_at } = await sendJson<{ sent_at: string }>(`${base}/${ph.id}/wake-test`, 'POST', {});
            const start = Date.parse(sent_at);
            const began = Date.now();
            const until = began + 60_000;
            for (;;) {
                await new Promise((r) => setTimeout(r, 3000));
                const r = await getJson<{ last_seen_at: string | null; last_wake?: string | null }>(`${base}/${ph.id}/seen`);
                if (r.last_seen_at && Date.parse(r.last_seen_at) >= start - 1000) {
                    setTest({ state: 'ok', text: `The phone woke up and answered in ${Math.max(1, Math.round((Date.parse(r.last_seen_at) - start) / 1000))} seconds. SMS will go out even while it sleeps.` });
                    return;
                }
                if (Date.now() >= until) {
                    setTest({
                        state: 'none',
                        text: 'No answer in 60 seconds. If a test SMS still arrives, wake-ups work but the phone blocks the app\'s internet in the background, so it cannot report back: on the phone open TaleemERP SMS → Keep this phone ready → Background internet → Allow. Otherwise do every step under “Keep this phone ready”, then test again.',
                    });
                    return;
                }
                setTest({ state: 'waiting', text: `Wake-up sent. Waiting for the phone to answer… ${Math.round((Date.now() - began) / 1000)} s` });
            }
        } catch (e) {
            setTest({ state: 'error', text: (e as HttpError).message });
        }
    };
    const put = (data: Record<string, string | number | boolean | null>) => router.put(`${base}/${ph.id}`, data, { preserveScroll: true });
    return (
        <div className="rounded-md border p-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="flex flex-wrap items-center gap-2 font-medium">{ph.name} <StatusBadge status={TONE[ph.status]} label={ph.status_label} /></p>
                    <p className="text-xs text-muted-foreground">
                        {[ph.device?.android && `Android ${ph.device.android}`, ph.battery !== null && `Battery ${ph.battery}%${ph.charging ? ' (charging)' : ''}`, ph.network, ph.last_seen_at && `seen ${formatDate(ph.last_seen_at, true)}`, ph.device?.app_version && `app ${ph.device.app_version}`].filter(Boolean).join(' · ')}
                    </p>
                    <p className="text-xs text-muted-foreground">Sent today: {ph.sent_today} of {ph.daily_limit} · Speed: {ph.rate_count ? `up to ${ph.rate_count} SMS ${ph.rate_unit === 'minute' ? 'a minute' : 'an hour'}` : `up to ${ph.pace} SMS parts in 30 minutes (Android’s limit)`}</p>
                    {ph.limited_until && !ph.paused && <p className="text-xs text-muted-foreground">Android’s SMS limit is reached. The phone sends again from {formatDate(ph.limited_until, true)}.</p>}
                    {!ph.paused && (
                        <>
                        <p className="mt-1 text-xs text-muted-foreground">Wake-ups: {!canWake ? <span className="font-medium text-amber-700">not set up on this website, so the phone must stay on all the time</span> : ph.wake_ready ? 'set up' : <span className="font-medium text-amber-700">phone not signed up yet (open the SMS app once)</span>}</p>
                        {canWake && ph.wake_ready && <SelfTests checks={ph.checks} />}
                        {ph.wakes_delayed && (
                            <p className="mt-2 rounded-md border border-amber-300 bg-amber-50 px-2.5 py-2 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
                                Wake-ups are being delayed by Android, so SMS can go out late. In the TaleemERP SMS app choose <span className="font-medium">Always on</span> and keep the phone on charge.
                            </p>
                        )}
                        {ph.last_wake && <p className="mt-1 text-xs text-muted-foreground">Last wake-up: {ph.last_wake}</p>}
                        {ph.bg_data === false && (
                            <p className="mt-2 rounded-md border border-amber-300 bg-amber-50 px-2.5 py-2 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
                                The phone is blocking the SMS app’s internet in the background (Data Saver or data settings), so it wakes up but cannot collect SMS until the app is opened. On the phone: open TaleemERP SMS → <span className="font-medium">Keep this phone ready</span> → <span className="font-medium">Background internet</span> → Allow.
                            </p>
                        )}
                        </>
                    )}
                    {test && <p role="status" className={cn('mt-1.5 rounded-md px-2.5 py-1.5 text-xs', test.state === 'ok' ? 'bg-emerald-50 text-emerald-800' : test.state === 'waiting' ? 'bg-muted text-muted-foreground' : 'bg-amber-50 text-amber-900')}>{test.state === 'waiting' && <Loader2 className="mr-1 inline size-3 animate-spin" />}{test.text}</p>}
                    {ph.sms_allowed === false && <p className="mt-1 text-xs font-medium text-destructive">SMS permission is off on this phone, so nothing can be sent. Open the TaleemERP SMS app on the phone — it shows how to allow it.</p>}
                </div>
                <div className="flex flex-wrap gap-1.5">
                    {!ph.paused && <Button size="sm" variant="outline" disabled={test?.state === 'waiting'} onClick={() => void wakeTest()} title="Check that the phone wakes up for SMS while it sleeps">Test wake-up</Button>}
                    <Button size="sm" variant="outline" onClick={() => put({ paused: !ph.paused })}>{ph.paused ? 'Resume' : 'Pause'}</Button>
                    <Button size="icon" variant="ghost" aria-label="Remove phone" onClick={async () => { if (await confirm({ title: `Remove ${ph.name}?`, description: 'It stops sending for this school. You can connect it again with a new code.', tone: 'danger', confirmText: 'Remove' })) router.delete(`${base}/${ph.id}`, { preserveScroll: true }); }}><Trash2 /></Button>
                </div>
            </div>
            <div className="mt-2 grid items-start gap-2 sm:grid-cols-2">
                <FormField label="Send from" htmlFor={`sim_${ph.id}`}>
                    <NativeSelect id={`sim_${ph.id}`} value={ph.sim_slot === null ? '' : String(ph.sim_slot)} onChange={(e) => put({ sim_slot: e.target.value === '' ? null : Number(e.target.value) })}>
                        <option value="">Phone's default SIM</option>
                        {ph.sims.map((s) => <option key={s.slot} value={s.slot}>SIM {s.slot + 1}{s.carrier ? ` · ${s.carrier}` : ''}{s.number ? ` · ${s.number}` : ''}</option>)}
                    </NativeSelect>
                </FormField>
                <FormField label="Most SMS per day" htmlFor={`lim_${ph.id}`} hint="Stay inside your SIM package so the network does not block the SIM.">
                    <Input id={`lim_${ph.id}`} type="number" min={10} max={5000} defaultValue={ph.daily_limit} onBlur={(e) => Number(e.target.value) !== ph.daily_limit && put({ daily_limit: Number(e.target.value) })} />
                </FormField>
                <SpeedField ph={ph} url={`${base}/${ph.id}`} />
            </div>
        </div>
    );
}

/** How many people may get an SMS from this phone in an hour or a minute. Only slower than Android's limit, never faster. */
function SpeedField({ ph, url }: { ph: Phone; url: string }) {
    const form = useForm({ rate_count: ph.rate_count ? String(ph.rate_count) : '', rate_unit: ph.rate_unit ?? 'hour' });
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put(url, { preserveScroll: true, onSuccess: () => form.setDefaults() });
    };
    return (
        <form onSubmit={save} noValidate className="sm:col-span-2">
            <FormField label="Sending speed" htmlFor={`rate_${ph.id}`} error={form.errors.rate_count ?? form.errors.rate_unit}
                hint="How many people get an SMS from this phone. Leave empty to send as fast as Android allows: 28 SMS parts in 30 minutes, so at most 56 an hour. A long or Urdu SMS has several parts.">
                <div className="flex flex-wrap gap-2">
                    <Input id={`rate_${ph.id}`} type="number" inputMode="numeric" min={1} max={form.data.rate_unit === 'minute' ? 28 : 56} className="w-28 flex-none" placeholder="No limit" value={form.data.rate_count} onChange={(e) => form.setData('rate_count', e.target.value)} />
                    <NativeSelect aria-label="Per hour or per minute" className="w-40 flex-none" value={form.data.rate_unit} onChange={(e) => form.setData('rate_unit', e.target.value as 'hour' | 'minute')}>
                        <option value="hour">SMS an hour</option>
                        <option value="minute">SMS a minute</option>
                    </NativeSelect>
                    <Button type="submit" variant="outline" loading={form.processing} disabled={!form.isDirty}>Save speed</Button>
                </div>
            </FormField>
        </form>
    );
}

function ProviderForm({ p, driver, url, cloudUrl, onClose }: { p: Provider | null; driver: Driver; url: string; cloudUrl: string; onClose: () => void }) {
    const c = p?.config ?? {};
    const s = (k: string, d = '') => (typeof c[k] === 'string' ? (c[k] as string) : d);
    const form = useForm({
        driver, name: p?.name ?? (driver === 'http' ? 'SMS gateway' : driver === 'taleem_phone' ? 'School phone' : 'Android phone'), cost_per_sms: p ? String(p.cost_per_sms) : '',
        url: s('url'), method: s('method', 'GET'), body_format: s('body_format', 'form'), params: '', headers: '', sender: s('sender'), phone_format: s('phone_format', 'intl'),
        success_contains: s('success_contains'), id_path: s('id_path'), id_field: s('id_field'), status_field: s('status_field'),
        base_url: s('base_url'), username: s('username'), password: '', sim_number: s('sim_number'), signing_key: '',
        quiet_from: s('quiet_from'), quiet_to: s('quiet_to'),
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform(({ driver: d, ...rest }) => (p ? rest : { driver: d, ...rest }));
        if (p) form.put(`${url}/${p.id}`, { preserveScroll: true, onSuccess: onClose });
        else form.post(url, { preserveScroll: true, onSuccess: onClose });
    };
    const err = form.errors as Record<string, string>;
    const keep = (k: string) => (p && c[`has_${k}`] ? 'Saved — leave empty to keep' : undefined);
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{p ? `Edit ${p.name}` : driver === 'http' ? 'Add an SMS gateway' : driver === 'taleem_phone' ? 'Send SMS from the school’s phone' : 'Use an Android phone'}</DialogTitle>
                        <DialogDescription>{driver === 'taleem_phone' ? 'Any Android phone with a SIM and an SMS package. After saving, click “Connect a phone” and type the code in the TaleemERP SMS Phone app. No passwords needed.' : driver === 'http' ? 'Copy the API details from your SMS provider’s panel (most Pakistani bulk-SMS companies give a URL with your API key, sender ID, number and message).' : 'Install “SMS Gateway for Android” on a phone with a SIM, open Settings → Cloud server, switch it on, and copy the username and password shown on the Home tab.'}</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Name" htmlFor="pv_n" error={err.name} required><Input id="pv_n" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                        <FormField label="Price per SMS (Rs)" htmlFor="pv_c" error={err.cost_per_sms} hint="For cost estimates only"><Input id="pv_c" type="number" step="0.01" min={0} value={form.data.cost_per_sms} onChange={(e) => form.setData('cost_per_sms', e.target.value)} /></FormField>
                        {driver === 'taleem_phone' ? (
                            <div className="space-y-1.5">
                                <p className="text-sm font-medium">Do not send at night (optional)</p>
                                <div className="grid grid-cols-2 gap-3">
                                    <FormField label="From" htmlFor="pv_qf" error={err.quiet_from}><Input id="pv_qf" type="time" value={form.data.quiet_from} onChange={(e) => form.setData('quiet_from', e.target.value)} /></FormField>
                                    <FormField label="Until" htmlFor="pv_qt" error={err.quiet_to}><Input id="pv_qt" type="time" value={form.data.quiet_to} onChange={(e) => form.setData('quiet_to', e.target.value)} /></FormField>
                                </div>
                                <p className="text-xs text-muted-foreground">For example 21:00 until 07:00 (Pakistan time). SMS made in these hours wait and go out when sending hours start. Leave empty to send any time.</p>
                            </div>
                        ) : driver === 'http' ? <>
                            <FormField label="API URL" htmlFor="pv_u" error={err.url} required className="sm:col-span-2"><Input id="pv_u" value={form.data.url} onChange={(e) => form.setData('url', e.target.value)} placeholder="https://api.yourprovider.pk/sendsms" /></FormField>
                            <FormField label="Method" htmlFor="pv_m"><NativeSelect id="pv_m" value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}><option>GET</option><option>POST</option></NativeSelect></FormField>
                            {form.data.method === 'POST' ? <FormField label="POST body" htmlFor="pv_bf"><NativeSelect id="pv_bf" value={form.data.body_format} onChange={(e) => form.setData('body_format', e.target.value)}><option value="form">Form fields</option><option value="json">JSON</option></NativeSelect></FormField> : <div />}
                            <FormField label="Fields" htmlFor="pv_p" error={err.params} required={!p} className="sm:col-span-2" hint={p && c.params_keys ? `Saved fields: ${(c.params_keys as string[]).join(', ')}. Leave empty to keep them (values such as API keys are hidden).` : 'One per line: name=value. Use {to}, {message} and {sender}.'}>
                                <Textarea id="pv_p" className="min-h-28 font-mono text-small" value={form.data.params} onChange={(e) => form.setData('params', e.target.value)} placeholder={'api_key=YOUR-KEY\nsender={sender}\nto={to}\nmessage={message}'} />
                            </FormField>
                            <FormField label="Sender ID / mask" htmlFor="pv_s" error={err.sender}><Input id="pv_s" value={form.data.sender} onChange={(e) => form.setData('sender', e.target.value)} placeholder="e.g. ALNOOR" /></FormField>
                            <FormField label="Number format" htmlFor="pv_f"><NativeSelect id="pv_f" value={form.data.phone_format} onChange={(e) => form.setData('phone_format', e.target.value)}><option value="intl">923001234567</option><option value="plus">+923001234567</option><option value="local">03001234567</option></NativeSelect></FormField>
                            <FormField label="Extra headers" htmlFor="pv_h" error={err.headers} className="sm:col-span-2" hint={keep('headers') ?? 'Optional, one per line: Name: value (e.g. Authorization: Bearer …)'}><Textarea id="pv_h" className="min-h-16 font-mono text-small" value={form.data.headers} onChange={(e) => form.setData('headers', e.target.value)} /></FormField>
                            <FormField label="Success text in reply" htmlFor="pv_ok" hint="Optional, e.g. “OK” or “success”"><Input id="pv_ok" value={form.data.success_contains} onChange={(e) => form.setData('success_contains', e.target.value)} /></FormField>
                            <FormField label="Message id in JSON reply" htmlFor="pv_id" hint="Optional, e.g. data.id — needed for delivery reports"><Input id="pv_id" value={form.data.id_path} onChange={(e) => form.setData('id_path', e.target.value)} /></FormField>
                            <FormField label="Delivery report: id field" htmlFor="pv_if" hint="Optional (default: message_id / id)"><Input id="pv_if" value={form.data.id_field} onChange={(e) => form.setData('id_field', e.target.value)} /></FormField>
                            <FormField label="Delivery report: status field" htmlFor="pv_sf" hint="Optional (default: status)"><Input id="pv_sf" value={form.data.status_field} onChange={(e) => form.setData('status_field', e.target.value)} /></FormField>
                        </> : <>
                            <FormField label="Server" htmlFor="pv_b" error={err.base_url} className="sm:col-span-2" hint={`Leave empty for the app’s Cloud server (${cloudUrl}). For a private server, enter its …/3rdparty/v1 address.`}><Input id="pv_b" value={form.data.base_url} onChange={(e) => form.setData('base_url', e.target.value)} placeholder={cloudUrl} /></FormField>
                            <FormField label="Username" htmlFor="pv_us" error={err.username} required><Input id="pv_us" autoComplete="off" value={form.data.username} onChange={(e) => form.setData('username', e.target.value)} /></FormField>
                            <FormField label="Password" htmlFor="pv_pw" error={err.password} required={!p} hint={keep('password')}><Input id="pv_pw" type="password" autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} /></FormField>
                            <FormField label="SIM slot" htmlFor="pv_sim" error={err.sim_number} hint="Optional, for dual-SIM phones"><NativeSelect id="pv_sim" value={form.data.sim_number} onChange={(e) => form.setData('sim_number', e.target.value)}><option value="">Phone default</option><option value="1">SIM 1</option><option value="2">SIM 2</option></NativeSelect></FormField>
                            <FormField label="Webhook signing key" htmlFor="pv_sk" error={err.signing_key} hint={keep('signing_key') ?? 'Optional: from the app’s Settings → Webhooks. Makes delivery reports tamper-proof.'}><Input id="pv_sk" type="password" autoComplete="off" value={form.data.signing_key} onChange={(e) => form.setData('signing_key', e.target.value)} /></FormField>
                        </>}
                    </div>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function SmsSettings({ providers, cloudUrl, smsEnabled, smsAppUrl, pairing }: Props) {
    useBreadcrumbs([{ title: 'SMS settings' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'communication/providers');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<{ p: Provider | null; driver: Driver } | null>(null);
    const [showPair, setShowPair] = useState<Pairing | null>(pairing);
    const phonesUrl = tenantUrl(slug, 'communication/sms-phones');
    const [testing, setTesting] = useState<Provider | null>(null);
    const [phone, setPhone] = useState('');

    return (
        <>
            <Head title="SMS settings" />
            <div className="space-y-6">
                <PageHeader title="SMS settings" description="Connect your own SMS gateway or an Android phone. Passwords and API keys are stored encrypted and never shown again."
                    actions={<><Button onClick={() => setEditing({ p: null, driver: 'taleem_phone' })}><Smartphone /> School phone</Button><Button variant="outline" onClick={() => setEditing({ p: null, driver: 'http' })}><Plus /> SMS company</Button><Button variant="ghost" onClick={() => setEditing({ p: null, driver: 'android_gateway' })}>Other Android app</Button></>} />
                {!smsEnabled && <Alert><AlertDescription><span>Automatic messages (absence alerts, monthly fee reminders) are off. Switch on <b>SMS messages</b> in <Link href={tenantUrl(slug, 'settings#notifications')} className="font-medium underline">Settings → Notifications</Link> when the gateway works. Messages you send yourself work either way.</span></AlertDescription></Alert>}
                {providers.length === 0 ? <EmptyState icon={Smartphone} title="No SMS gateway yet" description="Add the API details from your SMS company, or turn a spare Android phone with a SIM package into your gateway." /> : providers.map((p) => (
                    <div key={p.id} className="rounded-lg border bg-card p-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 className="flex items-center gap-2 font-semibold">{p.name} {p.is_active ? <StatusBadge status="active" label="In use" /> : <StatusBadge status="inactive" label="Not in use" />}</h2>
                                <p className="text-small text-muted-foreground">{p.driver_label}{p.cost_per_sms ? ` · Rs ${p.cost_per_sms} per SMS` : ''}{p.driver === 'http' && p.config.url ? ` · ${String(p.config.url).replace(/^https?:\/\//, '').split('/')[0]}` : ''}{p.driver === 'android_gateway' ? ` · ${p.config.base_url || 'Cloud server'}` : ''}{p.driver === 'taleem_phone' && p.config.quiet_from && p.config.quiet_to ? ` · no SMS ${p.config.quiet_from}–${p.config.quiet_to}` : ''}</p>
                                {p.last_test_result && <p className="mt-1 flex items-center gap-1 text-xs text-muted-foreground"><CheckCircle2 className="size-3.5" /> {p.last_test_result} ({formatDate(p.last_tested_at, true)})</p>}
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                <Button size="sm" variant="outline" onClick={() => setTesting(p)}><Send /> Test</Button>
                                {p.driver === 'taleem_phone' && <Button size="sm" onClick={() => router.post(`${url}/${p.id}/pair`, {}, { preserveScroll: true, onSuccess: (pg) => setShowPair((pg.props as unknown as Props).pairing) })}><Smartphone /> Connect a phone</Button>}
                                {p.driver === 'android_gateway' && <Button size="sm" variant="outline" onClick={() => router.post(`${url}/${p.id}/webhooks`, {}, { preserveScroll: true })}><Webhook /> Turn on delivery reports</Button>}
                                {!p.is_active && <Button size="sm" onClick={() => router.post(`${url}/${p.id}/activate`, {}, { preserveScroll: true })}>Use this</Button>}
                                <Button size="icon" variant="ghost" aria-label="Edit" onClick={() => setEditing({ p, driver: p.driver })}><Pencil /></Button>
                                <Button size="icon" variant="ghost" aria-label="Remove" onClick={async () => { if (await confirm({ title: `Remove ${p.name}?`, description: 'Messages already sent stay in the outbox.', tone: 'danger', confirmText: 'Remove' })) router.delete(`${url}/${p.id}`, { preserveScroll: true }); }}><Trash2 /></Button>
                            </div>
                        </div>
                        {p.driver === 'taleem_phone' && (
                            <div className="mt-3 space-y-2">
                                {p.silent && <Alert variant="destructive"><AlertDescription><span><b>SMS are waiting and no phone answers.</b> {p.silent}</span></AlertDescription></Alert>}
                                {p.waiting > 0 && <p className="text-small">{p.slow ?? `${p.waiting} SMS waiting for the phone`}.{p.slow && <span className="block text-xs text-muted-foreground">{p.slow_why}</span>}</p>}
                                {p.phones.length === 0 ? <p className="text-small text-muted-foreground">No phone connected yet. Install the TaleemERP SMS Phone app on a phone with a SIM, then click “Connect a phone”.</p> : p.phones.map((ph) => <PhoneCard key={ph.id} ph={ph} base={phonesUrl} canWake={!!p.can_wake} />)}
                            </div>
                        )}
                        {p.driver !== 'taleem_phone' && <div className="mt-3 rounded-md bg-muted/40 p-2.5 text-xs">
                            <span className="font-medium">Delivery report URL</span> <span className="text-muted-foreground">{p.driver === 'android_gateway' ? '(set automatically by “Turn on delivery reports”)' : '(give this to your SMS provider if they offer delivery reports)'}</span>
                            <div className="mt-1 flex items-center gap-2"><code className="min-w-0 flex-1 truncate">{p.webhook_url}</code><Button size="icon" variant="ghost" className="size-7" aria-label="Copy URL" onClick={() => void navigator.clipboard?.writeText(p.webhook_url)}><Copy className="size-3.5" /></Button></div>
                        </div>}
                    </div>
                ))}
                <p className="text-small text-muted-foreground">WhatsApp: messages open in WhatsApp on your phone or WhatsApp Web, ready to send (“click to send”). Sending automatically through the official WhatsApp Business API is not available yet.</p>
            </div>
            <Dialog open={!!showPair} onOpenChange={(v) => !v && setShowPair(null)}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Connect a phone</DialogTitle><DialogDescription>On the phone that has the SIM, open the <b>TaleemERP SMS</b> app{smsAppUrl ? <> (<a href={smsAppUrl} className="font-medium text-primary underline">download</a>)</> : ''} and tap <b>Scan QR code</b>.</DialogDescription></DialogHeader>
                    {showPair?.qr && (
                        // Server-made SVG of our own link (no user content), sized to scan easily.
                        <div className="mx-auto size-[220px] rounded-lg bg-white p-1 [&_svg]:size-full" role="img" aria-label="QR code to connect the phone" dangerouslySetInnerHTML={{ __html: showPair.qr }} />
                    )}
                    <p className="text-center text-small text-muted-foreground">Camera not working? Tap <b>Type the code</b> in the app and enter:</p>
                    <p className="text-center font-mono text-3xl font-bold tracking-[0.2em] sm:text-4xl" aria-label={`Code ${showPair?.code.split('').join(' ')}`}>{showPair ? `${showPair.code.slice(0, 4)} ${showPair.code.slice(4)}` : ''}</p>
                    <p className="text-center text-xs text-muted-foreground">Works once, for 10 minutes. The app finds {showPair?.school ?? 'the school'}, the phone’s model and its SIM cards by itself.</p>
                    <DialogFooter><Button onClick={() => { setShowPair(null); router.reload({ only: ['providers'] }); }}>Done</Button></DialogFooter>
                </DialogContent>
            </Dialog>
            {editing && <ProviderForm p={editing.p} driver={editing.driver} url={url} cloudUrl={cloudUrl} onClose={() => setEditing(null)} />}
            <Dialog open={!!testing} onOpenChange={(v) => !v && setTesting(null)}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Test {testing?.name}</DialogTitle><DialogDescription>Send a real test SMS to your own number{testing?.driver === 'android_gateway' ? ', or just check the connection' : ''}.</DialogDescription></DialogHeader>
                    <FormField label="Your mobile number" htmlFor="pv_tp"><Input id="pv_tp" inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="0300-1234567" /></FormField>
                    <DialogFooter>
                        {testing && testing.driver !== 'http' && <Button variant="outline" onClick={() => { router.post(`${url}/${testing.id}/test`, {}, { preserveScroll: true }); setTesting(null); }}>Check connection</Button>}
                        <Button disabled={!phone} onClick={() => { router.post(`${url}/${testing!.id}/test`, { phone }, { preserveScroll: true }); setTesting(null); }}><Send /> Send test SMS</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
