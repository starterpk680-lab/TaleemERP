import { router, usePage } from '@inertiajs/react';
import { CheckCircle2, CloudUpload, Eye, EyeOff, Send, TriangleAlert } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type Offsite = {
    email: string | null;
    configured: boolean;
    last: { at: string; ok: boolean; file: string | null; bytes: number | null; message: string } | null;
    max_mb: number;
    min_password: number;
};

/** OK when set up and the last copy (if any) went out within two days. */
export function offsiteOk(o: Offsite): boolean {
    if (!o.configured) return false;
    if (!o.last) return true;
    return o.last.ok && Date.now() - new Date(o.last.at).getTime() < 48 * 3600 * 1000;
}

const when = (iso: string) => new Date(iso).toLocaleString('en-PK', { dateStyle: 'medium', timeStyle: 'short' });

/** System status → Off-server copy: nightly encrypted backup by email. The password is never shown again. */
export function OffsiteCard({ offsite }: { offsite: Offsite }) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const confirm = useConfirm();
    const [editing, setEditing] = useState(false);
    const [email, setEmail] = useState(offsite.email ?? '');
    const [password, setPassword] = useState('');
    const [show, setShow] = useState(false);
    const [busy, setBusy] = useState<'' | 'save' | 'send'>('');
    const formOpen = editing || !offsite.configured;

    const save = (e: FormEvent) => {
        e.preventDefault();
        router.put('/admin/system/offsite', { email, password }, {
            preserveScroll: true,
            onStart: () => setBusy('save'),
            onFinish: () => setBusy(''),
            onSuccess: () => {
                setEditing(false);
                setPassword('');
            },
        });
    };
    const send = () => router.post('/admin/system/offsite/send', {}, { preserveScroll: true, onStart: () => setBusy('send'), onFinish: () => setBusy('') });
    const disable = async () => {
        if (await confirm({ title: 'Switch off the off-server copy?', description: 'Backups will stay on this server only. Copies already emailed are not affected.', confirmText: 'Switch off' }))
            router.delete('/admin/system/offsite', { preserveScroll: true });
    };

    return (
        <SectionCard
            id="offsite"
            title={<span className="flex items-center gap-2"><CloudUpload className="size-4 text-primary" /> Off-server copy</span>}
            description="Every night after the backup, an encrypted copy (.zip) is emailed to you, so your data survives even if this hosting account is lost."
        >
            {offsite.configured && !formOpen && (
                <div className="space-y-4 text-sm">
                    <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2">
                        <dt className="text-muted-foreground">Sent to</dt>
                        <dd className="truncate font-medium">{offsite.email}</dd>
                        <dt className="text-muted-foreground">Last copy</dt>
                        <dd>
                            {offsite.last ? (
                                <span className={`flex items-start gap-1.5 ${offsite.last.ok ? '' : 'text-destructive'}`}>
                                    {offsite.last.ok ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-success" /> : <TriangleAlert className="mt-0.5 size-4 shrink-0" />}
                                    <span>{when(offsite.last.at)}: {offsite.last.message}</span>
                                </span>
                            ) : (
                                'None yet. The first one goes tonight, or send one now.'
                            )}
                        </dd>
                    </dl>
                    <div className="flex flex-wrap gap-2">
                        <Button size="sm" loading={busy === 'send'} onClick={send}><Send className="size-4" /> Send a copy now</Button>
                        <Button size="sm" variant="outline" onClick={() => setEditing(true)}>Change email or password</Button>
                        <Button size="sm" variant="ghost" className="text-destructive" onClick={disable}>Switch off</Button>
                    </div>
                </div>
            )}

            {formOpen && (
                <form onSubmit={save} className="space-y-4">
                    {!offsite.configured && (
                        <p className="rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm">
                            Not set up: all backups are on this server only.
                        </p>
                    )}
                    <FormField label="Send copies to" htmlFor="off_email" error={errors.email} hint="Best: a personal Gmail, not an address on this hosting. If the hosting is lost, its mailboxes go with it." required>
                        <Input id="off_email" type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder="you@gmail.com" />
                    </FormField>
                    <FormField
                        label={offsite.configured ? 'New backup password (leave empty to keep the current one)' : 'Backup password'}
                        htmlFor="off_pass"
                        error={errors.password}
                        hint={`At least ${offsite.min_password} characters. Write it down somewhere safe: it is needed to open the copies (with 7-Zip or WinRAR) and cannot be shown again.`}
                        required={!offsite.configured}
                    >
                        <div className="flex gap-2">
                            <Input id="off_pass" type={show ? 'text' : 'password'} autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} />
                            <Button type="button" variant="outline" size="icon" onClick={() => setShow((v) => !v)} aria-label={show ? 'Hide password' : 'Show password'}>
                                {show ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                            </Button>
                        </div>
                    </FormField>
                    <p className="text-xs text-muted-foreground">Copies larger than {offsite.max_mb} MB are not attached; you get an email asking you to download that night’s backup instead.</p>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" loading={busy === 'save'}>Save</Button>
                        {offsite.configured && <Button type="button" variant="ghost" onClick={() => { setEditing(false); setPassword(''); }}>Cancel</Button>}
                    </div>
                </form>
            )}
        </SectionCard>
    );
}
