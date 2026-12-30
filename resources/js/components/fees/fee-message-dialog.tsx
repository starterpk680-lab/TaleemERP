import { router } from '@inertiajs/react';
import { Copy, MessageCircle, Send } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { toast } from 'sonner';

type Msg = { text: string; phone: string | null; whatsapp: string | null; sms_available: boolean; sms_url: string | null; phone_e164: string | null; student_id: number; balance: number };

/** Fee reminder for one student: send via WhatsApp (wa.me), SMS when configured, or copy. */
export function FeeMessageDialog({ url, open, onClose, name }: { url: string; open: boolean; onClose: () => void; name: string }) {
    const [msg, setMsg] = useState<Msg | null>(null);
    const [text, setText] = useState('');
    const [sending, setSending] = useState(false);
    const sendSms = () => msg?.sms_url && msg.phone_e164 && router.post(msg.sms_url, { to: msg.phone_e164, body: text, student_id: msg.student_id, channel: 'sms' }, { preserveScroll: true, preserveState: true, onStart: () => setSending(true), onFinish: () => setSending(false), onSuccess: onClose });
    useEffect(() => {
        if (!open) return;
        setMsg(null);
        fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).then((m: Msg) => { setMsg(m); setText(m.text); }).catch(() => toast.error('Could not load the message.'));
    }, [open, url]);
    const wa = msg?.whatsapp ? `${msg.whatsapp.split('?')[0]}?text=${encodeURIComponent(text)}` : null;

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Fee message · {name}</DialogTitle>
                    <DialogDescription>{msg ? (msg.phone ? `To ${msg.phone} (main contact). Edit the text if needed.` : 'No mobile number for the main contact — copy the text instead.') : 'Loading…'}</DialogDescription>
                </DialogHeader>
                <Textarea className="min-h-32" value={text} onChange={(e) => setText(e.target.value)} disabled={!msg} />
                {msg && !msg.sms_available && msg.phone && <p className="text-small text-muted-foreground">SMS is not set up (Communication → SMS settings). Use WhatsApp or copy the text.</p>}
                <DialogFooter className="gap-2 sm:justify-between">
                    <Button type="button" variant="outline" disabled={!msg} onClick={() => navigator.clipboard.writeText(text).then(() => toast.success('Message copied.'))}><Copy /> Copy</Button>
                    <div className="flex gap-2">
                        <Button type="button" variant="outline" disabled={!msg?.sms_available || !text.trim()} loading={sending} onClick={sendSms} title={msg?.sms_available ? undefined : 'SMS gateway not set up'}><Send /> Send SMS</Button>
                        <Button type="button" asChild={!!wa} disabled={!wa}>{wa ? <a href={wa} target="_blank" rel="noopener"><MessageCircle /> Open WhatsApp</a> : <span><MessageCircle /> Open WhatsApp</span>}</Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
