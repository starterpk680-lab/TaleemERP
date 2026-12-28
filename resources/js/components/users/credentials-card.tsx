import { usePage } from '@inertiajs/react';
import { Copy, KeyRound, MessageCircle } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';

/** Shows a newly created or reset password once, with copy and WhatsApp sharing. */
export function CredentialsCard() {
    const c = usePage().props.flash?.credentials;
    if (!c) return null;
    const text = `TaleemERP sign-in for ${c.name}\nLink: ${c.url}\nLogin: ${c.login ?? ''}\nTemporary password: ${c.password}\nYou will be asked to choose a new password.`;
    const copy = () => navigator.clipboard.writeText(text).then(() => toast.success('Copied'));

    return (
        <div className="rounded-xl border border-success/30 bg-success/10 p-4" role="status">
            <p className="flex items-center gap-2 font-medium text-success"><KeyRound className="size-4" /> Sign-in details for {c.name}</p>
            <p className="mt-1 text-small text-muted-foreground">Shown only once. Share them privately — they will be asked to change the password on first sign-in.</p>
            <dl className="mt-3 grid gap-1 rounded-lg bg-card p-3 font-mono text-[13px] sm:grid-cols-[auto_1fr] sm:gap-x-4">
                <dt className="text-muted-foreground">Link</dt><dd className="break-all">{c.url}</dd>
                <dt className="text-muted-foreground">Login</dt><dd>{c.login}</dd>
                <dt className="text-muted-foreground">Password</dt><dd className="font-semibold">{c.password}{c.default && <span className="ml-2 font-sans text-xs font-normal text-muted-foreground">(school default)</span>}</dd>
            </dl>
            <div className="mt-3 flex flex-wrap gap-2">
                <Button size="sm" variant="outline" onClick={copy}><Copy /> Copy</Button>
                <Button size="sm" variant="outline" asChild><a href={`https://wa.me/${(c.phone ?? '').replace(/\D/g, '')}?text=${encodeURIComponent(text)}`} target="_blank" rel="noreferrer"><MessageCircle /> {c.phone ? 'Send to their WhatsApp' : 'Share on WhatsApp'}</a></Button>
            </div>
        </div>
    );
}
