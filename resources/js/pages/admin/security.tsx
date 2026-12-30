import { Head, router } from '@inertiajs/react';
import { KeyRound, LockKeyhole, LockOpen, Mail, ShieldAlert, ShieldCheck } from 'lucide-react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useBreadcrumbs } from '@/lib/page-meta';

type Try = { at: string; ip: string | null; device: string; via: string };
type Account = {
    id: number;
    name: string;
    login: string | null;
    has_email: boolean;
    school: string | null;
    role: string;
    locked_at: string | null;
    failed: number;
    assessment: { level: 'attack' | 'suspicious' | 'forgot'; summary: string };
    tries: Try[];
};
type Props = { locked: Account[]; watch: Account[]; rules: { warn: number; lock: number; hours: number; recipients: string[] } };

const when = (iso: string) => new Date(iso).toLocaleString('en-PK', { dateStyle: 'medium', timeStyle: 'medium' });
const LEVEL: Record<Account['assessment']['level'], [string, string]> = {
    attack: ['overdue', 'Looks like an attack'],
    suspicious: ['pending', 'Suspicious'],
    forgot: ['inactive', 'Probably forgot'],
};

function AccountRow({ a, locked }: { a: Account; locked: boolean }) {
    const confirm = useConfirm();
    const unlock = async () => {
        if (await confirm({ title: `Unlock ${a.name}?`, description: 'They can sign in with their current password again. Prefer “Send reset link” if you are not sure it was them.', confirmText: 'Unlock' }))
            router.post(`/admin/security/${a.id}/unlock`, {}, { preserveScroll: true });
    };

    return (
        <li className="space-y-3 py-4 first:pt-0 last:pb-0">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-medium">{a.name} <span className="font-normal text-muted-foreground">· {a.role}</span></p>
                    <p className="text-small text-muted-foreground">{a.login ?? '—'} · {a.school ?? 'Platform'}</p>
                    <p className="mt-1 text-small">{locked && a.locked_at ? `Locked ${when(a.locked_at)}` : `${a.failed} wrong passwords in the last day`}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" disabled={!a.has_email} title={a.has_email ? undefined : 'No email on this account: ask the school to reset it, or unlock.'} onClick={() => router.post(`/admin/security/${a.id}/reset-link`, {}, { preserveScroll: true })}>
                        <Mail className="size-4" /> Send reset link
                    </Button>
                    {(locked || a.failed > 0) && (
                        <Button size="sm" variant={locked ? 'default' : 'ghost'} onClick={unlock}>
                            <LockOpen className="size-4" /> {locked ? 'Unlock' : 'Clear count'}
                        </Button>
                    )}
                </div>
            </div>
            <div className="rounded-lg border bg-muted/40 p-3 text-small">
                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge status={LEVEL[a.assessment.level][0]} label={LEVEL[a.assessment.level][1]} />
                    <span>{a.assessment.summary}</span>
                </div>
                {a.tries.length > 0 && (
                    <ul className="mt-2 space-y-1 font-mono text-[12px] text-muted-foreground">
                        {a.tries.map((t, i) => (
                            <li key={i} className="flex flex-wrap gap-x-3">
                                <span>{when(t.at)}</span>
                                <span className={t.device === 'Script or tool' ? 'font-semibold text-destructive' : ''}>{t.device}</span>
                                <span>{t.ip ?? '—'}</span>
                                <span>{t.via}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </li>
    );
}

export default function Security({ locked, watch, rules }: Props) {
    useBreadcrumbs([{ title: 'System' }, { title: 'Security' }]);

    return (
        <>
            <Head title="Security" />
            <div className="space-y-6">
                <PageHeader title="Security" description={`After ${rules.warn} wrong passwords the person and you get an email. After ${rules.lock} the account is locked until the password is reset. Tries older than ${rules.hours} hours are forgotten.`} />

                <div className="flex flex-wrap items-start gap-3 rounded-xl border bg-card p-4 text-small">
                    <ShieldCheck className="mt-0.5 size-5 shrink-0 text-primary" />
                    <div className="min-w-0">
                        <p>
                            Alerts go to <span className="font-medium">{rules.recipients.length ? rules.recipients.join(', ') : 'nobody (no super admin has an email)'}</span>.{' '}
                            <a href="/admin/settings#security" className="font-medium text-primary underline-offset-2 hover:underline">Change</a>
                        </p>
                        <p className="text-muted-foreground">A locked person can unlock their own account with “Forgot password”. A school’s principal can also reset it, and is told in the bell when one of their accounts is locked.</p>
                    </div>
                </div>

                <SectionCard id="locked" title={<span className="flex items-center gap-2"><LockKeyhole className="size-4 text-destructive" /> Locked accounts ({locked.length})</span>}>
                    {locked.length === 0 ? <p className="text-sm text-muted-foreground">No locked accounts.</p> : <ul className="divide-y">{locked.map((a) => <AccountRow key={a.id} a={a} locked />)}</ul>}
                </SectionCard>

                <SectionCard id="watch" title={<span className="flex items-center gap-2"><ShieldAlert className="size-4 text-warning" /> Being tried ({watch.length})</span>} description={`Accounts with ${rules.warn} or more wrong passwords in the last day, not locked yet.`}>
                    {watch.length === 0 ? <p className="text-sm text-muted-foreground">Nothing to watch.</p> : <ul className="divide-y">{watch.map((a) => <AccountRow key={a.id} a={a} locked={false} />)}</ul>}
                </SectionCard>

                <p className="flex items-center gap-2 text-xs text-muted-foreground"><KeyRound className="size-3.5" /> Every lock, unlock and reset link is recorded in the audit log.</p>
            </div>
        </>
    );
}
