import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Copy, Pencil, Plus, Send, Smartphone, Trash2, Webhook } from 'lucide-react';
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
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Provider = { id: number; name: string; driver: 'http' | 'android_gateway'; driver_label: string; is_active: boolean; cost_per_sms: number; config: Record<string, string | boolean | string[] | null>; webhook_url: string; last_tested_at: string | null; last_test_result: string | null };
type Props = { providers: Provider[]; drivers: Record<string, string>; cloudUrl: string; smsEnabled: boolean };

function ProviderForm({ p, driver, url, cloudUrl, onClose }: { p: Provider | null; driver: 'http' | 'android_gateway'; url: string; cloudUrl: string; onClose: () => void }) {
    const c = p?.config ?? {};
    const s = (k: string, d = '') => (typeof c[k] === 'string' ? (c[k] as string) : d);
    const form = useForm({
        driver, name: p?.name ?? (driver === 'http' ? 'SMS gateway' : 'School phone'), cost_per_sms: p ? String(p.cost_per_sms) : '',
        url: s('url'), method: s('method', 'GET'), body_format: s('body_format', 'form'), params: '', headers: '', sender: s('sender'), phone_format: s('phone_format', 'intl'),
        success_contains: s('success_contains'), id_path: s('id_path'), id_field: s('id_field'), status_field: s('status_field'),
        base_url: s('base_url'), username: s('username'), password: '', sim_number: s('sim_number'), signing_key: '',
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
                    <DialogHeader><DialogTitle>{p ? `Edit ${p.name}` : driver === 'http' ? 'Add an SMS gateway' : 'Use an Android phone'}</DialogTitle>
                        <DialogDescription>{driver === 'http' ? 'Copy the API details from your SMS provider’s panel (most Pakistani bulk-SMS companies give a URL with your API key, sender ID, number and message).' : 'Install “SMS Gateway for Android” on a phone with a SIM, open Settings → Cloud server, switch it on, and copy the username and password shown on the Home tab.'}</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Name" htmlFor="pv_n" error={err.name} required><Input id="pv_n" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                        <FormField label="Price per SMS (Rs)" htmlFor="pv_c" error={err.cost_per_sms} hint="For cost estimates only"><Input id="pv_c" type="number" step="0.01" min={0} value={form.data.cost_per_sms} onChange={(e) => form.setData('cost_per_sms', e.target.value)} /></FormField>
                        {driver === 'http' ? <>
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

export default function SmsSettings({ providers, cloudUrl, smsEnabled }: Props) {
    useBreadcrumbs([{ title: 'SMS settings' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const url = tenantUrl(slug, 'communication/providers');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<{ p: Provider | null; driver: 'http' | 'android_gateway' } | null>(null);
    const [testing, setTesting] = useState<Provider | null>(null);
    const [phone, setPhone] = useState('');

    return (
        <>
            <Head title="SMS settings" />
            <div className="space-y-6">
                <PageHeader title="SMS settings" description="Connect your own SMS gateway or an Android phone. Passwords and API keys are stored encrypted and never shown again."
                    actions={<><Button variant="outline" onClick={() => setEditing({ p: null, driver: 'android_gateway' })}><Smartphone /> Android phone</Button><Button onClick={() => setEditing({ p: null, driver: 'http' })}><Plus /> SMS gateway</Button></>} />
                {!smsEnabled && <Alert><AlertDescription><span>Automatic messages (absence alerts, monthly fee reminders) are off. Switch on <b>SMS messages</b> in <Link href={tenantUrl(slug, 'settings#notifications')} className="font-medium underline">Settings → Notifications</Link> when the gateway works. Messages you send yourself work either way.</span></AlertDescription></Alert>}
                {providers.length === 0 ? <EmptyState icon={Smartphone} title="No SMS gateway yet" description="Add the API details from your SMS company, or turn a spare Android phone with a SIM package into your gateway." /> : providers.map((p) => (
                    <div key={p.id} className="rounded-lg border bg-card p-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 className="flex items-center gap-2 font-semibold">{p.name} {p.is_active ? <StatusBadge status="active" label="In use" /> : <StatusBadge status="inactive" label="Not in use" />}</h2>
                                <p className="text-small text-muted-foreground">{p.driver_label}{p.cost_per_sms ? ` · Rs ${p.cost_per_sms} per SMS` : ''}{p.driver === 'http' && p.config.url ? ` · ${String(p.config.url).replace(/^https?:\/\//, '').split('/')[0]}` : ''}{p.driver === 'android_gateway' ? ` · ${p.config.base_url || 'Cloud server'}` : ''}</p>
                                {p.last_test_result && <p className="mt-1 flex items-center gap-1 text-xs text-muted-foreground"><CheckCircle2 className="size-3.5" /> {p.last_test_result} ({formatDate(p.last_tested_at, true)})</p>}
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                <Button size="sm" variant="outline" onClick={() => setTesting(p)}><Send /> Test</Button>
                                {p.driver === 'android_gateway' && <Button size="sm" variant="outline" onClick={() => router.post(`${url}/${p.id}/webhooks`, {}, { preserveScroll: true })}><Webhook /> Turn on delivery reports</Button>}
                                {!p.is_active && <Button size="sm" onClick={() => router.post(`${url}/${p.id}/activate`, {}, { preserveScroll: true })}>Use this</Button>}
                                <Button size="icon" variant="ghost" aria-label="Edit" onClick={() => setEditing({ p, driver: p.driver })}><Pencil /></Button>
                                <Button size="icon" variant="ghost" aria-label="Remove" onClick={async () => { if (await confirm({ title: `Remove ${p.name}?`, description: 'Messages already sent stay in the outbox.', tone: 'danger', confirmText: 'Remove' })) router.delete(`${url}/${p.id}`, { preserveScroll: true }); }}><Trash2 /></Button>
                            </div>
                        </div>
                        <div className="mt-3 rounded-md bg-muted/40 p-2.5 text-xs">
                            <span className="font-medium">Delivery report URL</span> <span className="text-muted-foreground">{p.driver === 'android_gateway' ? '(set automatically by “Turn on delivery reports”)' : '(give this to your SMS provider if they offer delivery reports)'}</span>
                            <div className="mt-1 flex items-center gap-2"><code className="min-w-0 flex-1 truncate">{p.webhook_url}</code><Button size="icon" variant="ghost" className="size-7" aria-label="Copy URL" onClick={() => void navigator.clipboard?.writeText(p.webhook_url)}><Copy className="size-3.5" /></Button></div>
                        </div>
                    </div>
                ))}
                <p className="text-small text-muted-foreground">WhatsApp: messages open in WhatsApp on your phone or WhatsApp Web, ready to send (“click to send”). Sending automatically through the official WhatsApp Business API is not available yet.</p>
            </div>
            {editing && <ProviderForm p={editing.p} driver={editing.driver} url={url} cloudUrl={cloudUrl} onClose={() => setEditing(null)} />}
            <Dialog open={!!testing} onOpenChange={(v) => !v && setTesting(null)}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Test {testing?.name}</DialogTitle><DialogDescription>Send a real test SMS to your own number{testing?.driver === 'android_gateway' ? ', or just check the connection' : ''}.</DialogDescription></DialogHeader>
                    <FormField label="Your mobile number" htmlFor="pv_tp"><Input id="pv_tp" inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="0300-1234567" /></FormField>
                    <DialogFooter>
                        {testing?.driver === 'android_gateway' && <Button variant="outline" onClick={() => { router.post(`${url}/${testing.id}/test`, {}, { preserveScroll: true }); setTesting(null); }}>Check connection</Button>}
                        <Button disabled={!phone} onClick={() => { router.post(`${url}/${testing!.id}/test`, { phone }, { preserveScroll: true }); setTesting(null); }}><Send /> Send test SMS</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
