import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertCircle, Clock, MessageCircle, Send, Smartphone, Users } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatMoney } from '@/lib/format';
import { sendJson, type HttpError } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Template = { id: number; key: string | null; name: string; body_en: string | null; body_ur: string | null };
type Props = {
    classes: { id: number; name: string; sections: { id: number; name: string }[] }[];
    templates: Template[];
    placeholders: string[];
    sms: { name: string; cost: number } | null;
    hasFees: boolean;
    preset: { type: string | null; template: string | null };
};
type Audience = { type: 'parents' | 'defaulters' | 'staff' | 'custom'; class_ids: number[]; section_ids: number[]; min_due: string; overdue_only: boolean; teachers_only: boolean; one_per_phone: boolean; numbers: string };
type Preview = { count: number; parts: number; cost: number | null; slow: string | null; samples: { to: string; name: string | null; body: string; parts: number }[]; unknown: string[] };

export default function Compose({ classes, templates, placeholders, sms, hasFees, preset }: Props) {
    useBreadcrumbs([{ title: 'Send messages' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'communication');
    const confirm = useConfirm();
    const initialType = (['parents', 'defaulters', 'staff', 'custom'].includes(preset.type ?? '') ? preset.type : 'parents') as Audience['type'];
    const [a, setA] = useState<Audience>({ type: initialType === 'defaulters' && !hasFees ? 'parents' : initialType, class_ids: [], section_ids: [], min_due: '1', overdue_only: false, teachers_only: false, one_per_phone: true, numbers: '' });
    const first = templates.find((t) => t.key === (preset.template ?? (initialType === 'defaulters' ? 'fee_reminder' : 'general'))) ?? templates[0];
    const [templateId, setTemplateId] = useState<number | ''>(first?.id ?? '');
    const [lang, setLang] = useState<'en' | 'ur'>('en');
    const [body, setBody] = useState(first?.body_en ?? '');
    const [title, setTitle] = useState('');
    const [channel, setChannel] = useState<'sms' | 'whatsapp'>(sms ? 'sms' : 'whatsapp');
    const [preview, setPreview] = useState<Preview | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const [sending, setSending] = useState(false);
    const area = useRef<HTMLTextAreaElement>(null);

    const pickTemplate = (id: number | '', l = lang) => {
        setTemplateId(id);
        const t = templates.find((x) => x.id === id);
        if (t) setBody((l === 'ur' ? t.body_ur : t.body_en) || t.body_en || t.body_ur || '');
    };
    const insert = (p: string) => {
        const el = area.current;
        if (!el) return setBody((b) => b + p);
        const s = el.selectionStart, e = el.selectionEnd;
        setBody((b) => b.slice(0, s) + p + b.slice(e));
        requestAnimationFrame(() => { el.focus(); el.selectionStart = el.selectionEnd = s + p.length; });
    };
    const payload = () => ({ audience: { ...a, min_due: Number(a.min_due) || 0 }, body, channel, title });

    useEffect(() => {
        if (!body.trim()) { setPreview(null); return; }
        const t = window.setTimeout(async () => {
            setLoading(true);
            try { setPreview(await sendJson<Preview>(`${base}/preview`, 'POST', payload())); setError(null); }
            catch (e) { setError((e as HttpError).message); }
            finally { setLoading(false); }
        }, 500);
        return () => window.clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [a, body]);

    const send = async () => {
        if (!preview?.count) return;
        const what = channel === 'sms' ? `${preview.count} SMS (${preview.parts} parts${preview.cost ? `, about ${formatMoney(preview.cost)}` : ''})` : `${preview.count} WhatsApp messages`;
        if (!(await confirm({ title: `Send ${what}?`, description: channel === 'sms' ? `${preview.slow ?? 'Messages are queued and sent through your SMS gateway within a minute or two.'} This cannot be undone.` : 'You will get a list of WhatsApp links to open and send one by one.', confirmText: 'Send' }))) return;
        router.post(`${base}/send`, payload(), { onStart: () => setSending(true), onFinish: () => setSending(false), onError: (e) => setError(Object.values(e)[0] as string) });
    };
    const toggle = (key: 'class_ids' | 'section_ids', id: number) => setA((x) => ({ ...x, [key]: x[key].includes(id) ? x[key].filter((i) => i !== id) : [...x[key], id] }));
    const types: [Audience['type'], string][] = [['parents', 'Parents'], ...(hasFees ? [['defaulters', 'Fee defaulters'] as [Audience['type'], string]] : []), ['staff', 'Staff'], ['custom', 'Type numbers']];
    const isUrdu = /[؀-ۿ]/.test(body);

    return (
        <>
            <Head title="Send messages" />
            <div className="space-y-6">
                <PageHeader title="Send messages" description="SMS through your gateway, or WhatsApp click-to-send. Parents with more than one child can get a single message." actions={<Button variant="outline" asChild><Link href={`${base}/outbox`}>Outbox</Link></Button>} />
                {!sms && <Alert><Smartphone /><AlertDescription><span>No SMS gateway is set up, so only WhatsApp click-to-send is available. <Link href={`${base}/sms-settings`} className="font-medium underline">Set up SMS</Link></span></AlertDescription></Alert>}
                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,0.8fr)]">
                    <div className="space-y-6">
                        <SectionCard title="1. Who">
                            <div className="flex flex-wrap gap-2">
                                {types.map(([k, l]) => <button key={k} type="button" onClick={() => setA((x) => ({ ...x, type: k }))} className={cn('rounded-full border px-3 py-1.5 text-small font-medium', a.type === k ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted')}>{l}</button>)}
                            </div>
                            {(a.type === 'parents' || a.type === 'defaulters') && (
                                <div className="mt-4 space-y-3">
                                    <p className="text-small text-muted-foreground">Choose classes, or leave all unticked for the whole branch.</p>
                                    <div className="grid max-h-60 gap-1.5 overflow-y-auto sm:grid-cols-2">
                                        {classes.map((c) => (
                                            <div key={c.id} className="rounded border px-2 py-1.5">
                                                <label className="flex items-center gap-2 text-small font-medium"><Checkbox checked={a.class_ids.includes(c.id)} onCheckedChange={() => toggle('class_ids', c.id)} />{c.name}</label>
                                                {a.class_ids.includes(c.id) && c.sections.length > 1 && <div className="mt-1 flex flex-wrap gap-2 pl-6">{c.sections.map((s) => <label key={s.id} className="flex items-center gap-1 text-xs"><Checkbox checked={a.section_ids.includes(s.id)} onCheckedChange={() => toggle('section_ids', s.id)} />{s.name}</label>)}</div>}
                                            </div>
                                        ))}
                                    </div>
                                    {a.type === 'defaulters' && <div className="flex flex-wrap items-end gap-4">
                                        <FormField label="Minimum due (Rs)" htmlFor="c_min"><Input id="c_min" type="number" min={0} className="w-36" value={a.min_due} onChange={(e) => setA((x) => ({ ...x, min_due: e.target.value }))} /></FormField>
                                        <label className="flex items-center gap-2 pb-2 text-small"><Switch checked={a.overdue_only} onCheckedChange={(v) => setA((x) => ({ ...x, overdue_only: v }))} /> Only past the due date</label>
                                    </div>}
                                    <label className="flex items-center gap-2 text-small"><Switch checked={a.one_per_phone} onCheckedChange={(v) => setA((x) => ({ ...x, one_per_phone: v }))} /> One message per parent (siblings combined)</label>
                                </div>
                            )}
                            {a.type === 'staff' && <label className="mt-4 flex items-center gap-2 text-small"><Switch checked={a.teachers_only} onCheckedChange={(v) => setA((x) => ({ ...x, teachers_only: v }))} /> Teachers only</label>}
                            {a.type === 'custom' && <FormField label="Mobile numbers" htmlFor="c_nums" hint="One per line or separated by commas." className="mt-4"><Textarea id="c_nums" className="min-h-24 font-mono text-small" value={a.numbers} onChange={(e) => setA((x) => ({ ...x, numbers: e.target.value }))} placeholder={'0300-1234567\n0321-7654321'} /></FormField>}
                        </SectionCard>

                        <SectionCard title="2. Message">
                            <div className="grid gap-3 sm:grid-cols-[1fr_auto]">
                                <FormField label="Template" htmlFor="c_tpl"><NativeSelect id="c_tpl" value={templateId} onChange={(e) => pickTemplate(e.target.value ? Number(e.target.value) : '')}><option value="">— Write my own —</option>{templates.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</NativeSelect></FormField>
                                <FormField label="Language" htmlFor="c_lang"><NativeSelect id="c_lang" value={lang} onChange={(e) => { const l = e.target.value as 'en' | 'ur'; setLang(l); pickTemplate(templateId, l); }}><option value="en">English</option><option value="ur">اردو</option></NativeSelect></FormField>
                            </div>
                            <Textarea ref={area} aria-label="Message" dir="auto" className={cn('mt-3 min-h-32', isUrdu && 'font-urdu text-base')} value={body} maxLength={1000} onChange={(e) => setBody(e.target.value)} />
                            <div className="mt-2 flex flex-wrap gap-1">{placeholders.map((p) => <button key={p} type="button" onClick={() => insert(p)} className="rounded border bg-muted/40 px-1.5 py-0.5 font-mono text-[11px] hover:bg-muted">{p}</button>)}</div>
                            <p className="mt-2 text-xs text-muted-foreground">Urdu SMS use 70 characters per part (English 160), so they cost more. Placeholders are filled in for each person.</p>
                            <FormField label="Label for the outbox (optional)" htmlFor="c_title" className="mt-3"><Input id="c_title" value={title} maxLength={150} onChange={(e) => setTitle(e.target.value)} placeholder="e.g. PTM reminder — March" /></FormField>
                        </SectionCard>
                    </div>

                    <div className="space-y-4 lg:sticky lg:top-20 lg:self-start">
                        <SectionCard title="3. Check and send">
                            <div className="mb-4 grid grid-cols-2 gap-2">
                                <button type="button" disabled={!sms} onClick={() => setChannel('sms')} className={cn('flex items-center justify-center gap-2 rounded-lg border p-3 text-small font-medium disabled:opacity-50', channel === 'sms' && 'border-primary bg-primary/10 text-primary')}><Smartphone className="size-4" /> SMS</button>
                                <button type="button" onClick={() => setChannel('whatsapp')} className={cn('flex items-center justify-center gap-2 rounded-lg border p-3 text-small font-medium', channel === 'whatsapp' && 'border-primary bg-primary/10 text-primary')}><MessageCircle className="size-4" /> WhatsApp</button>
                            </div>
                            {error && <Alert variant="destructive" className="mb-3"><AlertCircle /><AlertDescription>{error}</AlertDescription></Alert>}
                            {!preview ? <p className="text-small text-muted-foreground">{loading ? 'Counting…' : 'Write a message to see who gets it.'}</p> : (
                                <div className="space-y-3">
                                    <div className="grid grid-cols-3 gap-2 text-center">
                                        <div className="rounded-lg bg-muted/50 p-2"><div className="text-h3 font-semibold tabular-nums">{preview.count}</div><div className="text-xs text-muted-foreground">recipients</div></div>
                                        <div className="rounded-lg bg-muted/50 p-2"><div className="text-h3 font-semibold tabular-nums">{channel === 'sms' ? preview.parts : '—'}</div><div className="text-xs text-muted-foreground">SMS parts</div></div>
                                        <div className="rounded-lg bg-muted/50 p-2"><div className="text-h3 font-semibold tabular-nums">{channel === 'sms' && preview.cost !== null && preview.cost > 0 ? formatMoney(preview.cost) : '—'}</div><div className="text-xs text-muted-foreground">est. cost</div></div>
                                    </div>
                                    {channel === 'sms' && sms && !sms.cost && <p className="text-xs text-muted-foreground">Set the price per SMS in SMS settings to see a cost estimate.</p>}
                                    {channel === 'sms' && preview.slow && <Alert><Clock /><AlertDescription>{preview.slow}</AlertDescription></Alert>}
                                    {preview.unknown.length > 0 && <Alert variant="destructive"><AlertDescription>Unknown placeholder {preview.unknown.join(', ')} will be sent as typed.</AlertDescription></Alert>}
                                    {preview.samples.map((s, i) => (
                                        <div key={i} className="rounded-lg border bg-muted/20 p-3">
                                            <div className="mb-1 flex justify-between text-xs text-muted-foreground"><span><Users className="mr-1 inline size-3" />{s.name ?? 'Recipient'} · {s.to}</span>{channel === 'sms' && <span>{s.parts} part{s.parts > 1 ? 's' : ''}</span>}</div>
                                            <p dir="auto" className={cn('text-small whitespace-pre-line', /[؀-ۿ]/.test(s.body) && 'font-urdu')}>{s.body}</p>
                                        </div>
                                    ))}
                                    <Button className="w-full" onClick={() => void send()} loading={sending} disabled={!preview.count || loading}><Send /> Send to {preview.count}</Button>
                                </div>
                            )}
                        </SectionCard>
                    </div>
                </div>
            </div>
        </>
    );
}
