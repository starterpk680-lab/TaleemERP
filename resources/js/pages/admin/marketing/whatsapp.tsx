import { router } from '@inertiajs/react';
import { Check, MessageCircle, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

export type ToCheck = { id: number; school_name: string; contact_name: string | null; phone: string; sms_to: string };

export const waLink = (to: string, text?: string) => `https://wa.me/${to.replace('+', '')}${text ? `?text=${encodeURIComponent(text)}` : ''}`;

/** On WhatsApp, not on WhatsApp, or not checked yet. */
export function WhatsAppMark({ on, className }: { on: boolean | null | undefined; className?: string }) {
    return (
        <span className={cn('inline-flex items-center gap-1 text-xs whitespace-nowrap', on ? 'text-success' : 'text-muted-foreground', className)}>
            <MessageCircle className="size-3" /> {on ? 'On WhatsApp' : on === false ? 'Not on WhatsApp' : 'WhatsApp not checked'}
        </span>
    );
}

/** WhatsApp gives no list to look numbers up in, so its own page is opened and the answer kept here. */
export function WhatsAppCheck({ school, onAnswered }: { school: Pick<ToCheck, 'id' | 'phone' | 'sms_to'>; onAnswered?: () => void }) {
    const [opened, setOpened] = useState(false);
    const [busy, setBusy] = useState<boolean | null>(null);
    const answer = (on: boolean) =>
        router.put(`/admin/marketing/prospects/${school.id}/whatsapp`, { on }, {
            preserveScroll: true, preserveState: true, onStart: () => setBusy(on), onFinish: () => setBusy(null), onSuccess: () => onAnswered?.(),
        });
    return (
        <div className="space-y-3">
            <Button variant={opened ? 'outline' : 'default'} className="w-full" asChild>
                <a href={waLink(school.sms_to)} target="_blank" rel="noreferrer" onClick={() => setOpened(true)}><MessageCircle /> Open {school.phone} in WhatsApp</a>
            </Button>
            <p className="text-sm text-muted-foreground">Nothing is sent. If a chat opens, the number is on WhatsApp. If not, WhatsApp says so. Then come back and press:</p>
            <div className="grid grid-cols-2 gap-2">
                <Button type="button" variant="outline" disabled={!opened || busy !== null} loading={busy === true} onClick={() => answer(true)}><Check /> Chat opened</Button>
                <Button type="button" variant="outline" disabled={!opened || busy !== null} loading={busy === false} onClick={() => answer(false)}><X /> Not on WhatsApp</Button>
            </div>
        </div>
    );
}

/** One unchecked school after the other. */
export function WhatsAppDialog({ open, onClose, schools, total }: { open: boolean; onClose: () => void; schools: ToCheck[]; total: number }) {
    const [skipped, setSkipped] = useState<number[]>([]);
    const next = schools.find((s) => !skipped.includes(s.id));
    const close = () => { setSkipped([]); onClose(); };
    return (
        <Dialog open={open} onOpenChange={(o) => !o && close()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Which schools are on WhatsApp?</DialogTitle>
                    <DialogDescription>{total === 0 ? 'Every number is checked.' : `${total} number${total === 1 ? '' : 's'} not checked yet.`}</DialogDescription>
                </DialogHeader>
                {next ? (
                    <div className="space-y-3">
                        <div className="rounded-lg border bg-muted/40 p-3">
                            <p className="font-medium">{next.school_name}</p>
                            <p className="text-sm text-muted-foreground">{[next.contact_name, next.phone].filter(Boolean).join(' · ')}</p>
                        </div>
                        <WhatsAppCheck key={next.id} school={next} />
                    </div>
                ) : total > 0 && <p className="text-sm text-muted-foreground">You skipped the rest. Open this again to see them.</p>}
                <DialogFooter>
                    {next && <Button type="button" variant="ghost" onClick={() => setSkipped((s) => [...s, next.id])}>Skip</Button>}
                    <Button type="button" variant="outline" onClick={close}>{next ? 'Close' : 'Done'}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
