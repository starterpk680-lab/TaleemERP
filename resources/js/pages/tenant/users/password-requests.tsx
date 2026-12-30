import { Head, router, usePage } from '@inertiajs/react';
import { KeyRound, Lock } from 'lucide-react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { CredentialsCard } from '@/components/users/credentials-card';
import { timeAgo } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Row = { id: number; name: string; role: string; children: string | null; login: string | null; phone: string | null; asked_at: string | null; locked: boolean };

export default function PasswordRequests({ requests }: { requests: Row[] }) {
    const slug = usePage().props.tenant?.slug ?? '';
    const confirm = useConfirm();
    const url = (id: number) => tenantUrl(slug, `users/password-requests/${id}`);
    useBreadcrumbs([{ title: 'People' }, { title: 'Password requests' }]);

    const reset = async (r: Row) => {
        if (await confirm({ title: `New password for ${r.name}?`, description: r.phone ? `The old password stops working. Give the new one only to ${r.name}, on ${r.phone}.` : `The old password stops working. Give the new one only to ${r.name}.`, confirmText: 'Reset password' }))
            router.post(url(r.id), {}, { preserveScroll: false });
    };

    return (
        <>
            <Head title="Password requests" />
            <div className="mx-auto max-w-4xl space-y-6">
                <PageHeader title="Password requests" description="People who tapped “Forgot password”, or are locked out after 5 wrong tries." />
                <CredentialsCard />
                {requests.length === 0 ? (
                    <EmptyState icon={KeyRound} title="Nobody is waiting" description="When someone asks for a new password, you get a notification and they appear here." />
                ) : (
                    <>
                        <p className="rounded-lg border border-warning/40 bg-warning/10 p-3 text-small">Anybody can type someone else's number under “Forgot password”. Give the new password only to the person, on the number shown here.</p>
                        <ul className="surface-card divide-y">
                            {requests.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center gap-x-4 gap-y-3 p-4">
                                    <div className="min-w-0 flex-1 basis-60">
                                        <p className="flex flex-wrap items-center gap-2 font-medium">{r.name} {r.locked && <StatusBadge status="locked" label="Locked" />}</p>
                                        <p className="text-small text-muted-foreground">{r.children ? `${r.role} of ${r.children}` : r.role}</p>
                                        <p className="text-small break-all text-muted-foreground">{r.login}</p>
                                    </div>
                                    <p className="flex items-center gap-1.5 text-small text-muted-foreground">{r.asked_at ? `Asked ${timeAgo(r.asked_at)}` : <><Lock className="size-3.5" /> Wrong passwords</>}</p>
                                    <div className="flex flex-wrap gap-2">
                                        <Button size="sm" onClick={() => void reset(r)}><KeyRound /> Reset password</Button>
                                        {r.asked_at && <Button size="sm" variant="ghost" onClick={() => router.delete(url(r.id), { preserveScroll: true })}>Not needed</Button>}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
        </>
    );
}
