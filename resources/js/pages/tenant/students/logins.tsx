import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, KeyRound, MessageCircle, Printer } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { sendJson } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import type { ClassOption } from '@/types/students';

type Child = { name: string; class: string | null };
type Row = { id: number; student_id: number; name: string; children: Child[]; reason?: string };
type Slip = { id: number; name: string; phone: string | null; login: string; password: string; children: Child[] };
type Skipped = { id: number; name: string; reason: string };
type Who = 'parents' | 'students';
type Props = {
    classes: ClassOption[];
    filters: { who: Who; class: string | null; section: number | null };
    plan: { ready: Row[]; unused: Row[]; in_use: number; blocked: Row[] } | null;
    perCall: number;
    hasDefault: boolean;
    canRenew: boolean;
    school: { name: string; logo: string | null };
    links: { login: string; app: string };
};

const childText = (children: Child[]) => children.map((c) => (c.class ? `${c.name} (${c.class})` : c.name)).join(', ');
const plain = (url: string) => url.replace(/^https?:\/\//, '');

/** Slips to cut and hand out: 8 on an A4 page. Drawn outside the app's layout, and only when printing. */
function PrintSlips({ slips, who, school, links }: { slips: Slip[]; who: Who; school: Props['school']; links: Props['links'] }) {
    return createPortal(
        <div id="login-slips">
            <style>{`
                #login-slips { display: none; }
                @media print {
                    @page { size: A4 portrait; margin: 8mm; }
                    body > *:not(#login-slips) { display: none !important; }
                    html, body { background: #fff !important; height: auto !important; }
                    #login-slips { display: grid; grid-template-columns: repeat(2, 1fr); color: #000; font: 9.5pt/1.35 Inter, system-ui, sans-serif; }
                    #login-slips .slip { height: 69mm; padding: 4mm 5mm; border: 0.3mm dashed #94a3b8; break-inside: avoid; display: flex; flex-direction: column; overflow: hidden; }
                    #login-slips .head { display: flex; align-items: center; gap: 2.5mm; font-weight: 700; font-size: 11pt; border-bottom: 0.3mm solid #cbd5e1; padding-bottom: 1.5mm; }
                    #login-slips .head img { height: 8mm; width: 8mm; object-fit: contain; }
                    #login-slips .for { margin: 1.5mm 0; font-size: 9pt; }
                    #login-slips .key { font: 700 13pt/1.3 ui-monospace, 'Courier New', monospace; overflow-wrap: anywhere; }
                    #login-slips .lbl { font-size: 8pt; color: #475569; }
                    #login-slips .foot { margin-top: auto; font-size: 8pt; }
                    #login-slips .ur { font-size: 9pt; line-height: 1.9; }
                }
            `}</style>
            {slips.map((s) => (
                <div className="slip" key={s.id}>
                    <div className="head">{school.logo && <img src={school.logo} alt="" />}<span>{school.name}</span></div>
                    <div className="for">{who === 'parents' ? <><b>{s.name}</b>, parent of {childText(s.children)}</> : <><b>{s.name}</b>{s.children[0]?.class ? `, ${s.children[0].class}` : ''}</>}</div>
                    <div><span className="lbl">Login</span><div className="key">{s.login}</div></div>
                    <div><span className="lbl">Password (first time only)</span><div className="key">{s.password}</div></div>
                    <div className="foot">
                        <div>Website: <b>{plain(links.login)}</b> · App: <b>{plain(links.app)}</b></div>
                        <div dir="rtl" lang="ur" className="ur font-urdu">پہلی بار لاگ اِن کر کے اپنا نیا پاس ورڈ بنائیں۔ یہ پرچی کسی اور کو نہ دیں۔</div>
                    </div>
                </div>
            ))}
        </div>,
        document.body,
    );
}

export default function ClassLogins({ classes, filters, plan, perCall, hasDefault, canRenew, school, links }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const confirm = useConfirm();
    const base = tenantUrl(slug, 'students/logins');
    useBreadcrumbs([{ title: 'Students', href: tenantUrl(slug, 'students') }, { title: 'Parent & student logins' }]);

    const [slips, setSlips] = useState<Slip[]>([]);
    const [skipped, setSkipped] = useState<Skipped[]>([]);
    const [password, setPassword] = useState<'own' | 'default'>('own');
    const [progress, setProgress] = useState<{ done: number; total: number } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [saved, setSaved] = useState(true); // printed (or nothing to print yet)
    const unsaved = slips.length > 0 && !saved;
    const busy = progress !== null;
    const leaving = useRef(false);
    leaving.current = unsaved || busy;

    // The passwords exist only on this page: ask before it is left without printing.
    useEffect(() => {
        const onUnload = (e: BeforeUnloadEvent) => {
            if (leaving.current) e.preventDefault();
        };
        window.addEventListener('beforeunload', onUnload);
        const off = router.on('before', (event) => {
            if (!leaving.current || event.detail.visit.only.length > 0) return;
            if (!window.confirm('You have not printed the slips yet. The passwords cannot be shown again. Leave this page?')) event.preventDefault();
        });
        return () => {
            window.removeEventListener('beforeunload', onUnload);
            off();
        };
    }, []);

    const go = (next: Partial<Props['filters']>) => router.get(base, Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v !== null)) as Record<string, string | number>, { preserveScroll: true, replace: true });

    const run = async (rows: Row[], renew: boolean) => {
        setError(null);
        setSlips([]);
        setSkipped([]);
        const ids = rows.map((r) => r.id);
        setProgress({ done: 0, total: ids.length });
        try {
            for (let i = 0; i < ids.length; i += perCall) {
                const res = await sendJson<{ slips: Slip[]; skipped: Skipped[] }>(base, 'POST', { who: filters.who, ids: ids.slice(i, i + perCall), password, renew });
                if (res.slips.length) setSaved(false);
                setSlips((s) => [...s, ...res.slips]);
                setSkipped((s) => [...s, ...res.skipped]);
                setProgress({ done: Math.min(i + perCall, ids.length), total: ids.length });
            }
        } catch (e) {
            setError(`${e instanceof Error ? e.message : 'The connection was lost.'} The slips below are ready. Print them first, then press the button again for the others.`);
        }
        setProgress(null);
        router.reload({ only: ['plan'] });
    };

    const renew = async () => {
        if (plan && (await confirm({ title: `Make new slips for ${people(plan.unused.length)}?`, description: 'They get a new password. Slips you already gave them stop working.', confirmText: 'Make new slips' }))) await run(plan.unused, true);
    };

    const print = () => {
        setSaved(true);
        window.print();
    };

    const cls = classes.find((c) => String(c.id) === filters.class);
    const people = (n: number) => (filters.who === 'parents' ? `${n} ${n === 1 ? 'family' : 'families'}` : `${n} ${n === 1 ? 'student' : 'students'}`);
    const whatsapp = (s: Slip) => `https://wa.me/${s.phone!.replace(/\D/g, '')}?text=${encodeURIComponent(`${school.name}\nLogin for ${childText(s.children)}\nLogin: ${s.login}\nPassword: ${s.password}\nWebsite: ${links.login}\nApp: ${links.app}\nPlease choose your own password when you first sign in.`)}`;

    return (
        <>
            <Head title="Parent & student logins" />
            <div className="mx-auto max-w-4xl space-y-6">
                <PageHeader title="Parent & student logins" description="Make the logins of a whole class at once, then print slips to hand out." />

                <SectionCard title="1. Who">
                    <fieldset disabled={busy} className="grid gap-4 sm:grid-cols-3">
                        <div>
                            <Label htmlFor="l_who" className="mb-1.5">Logins for</Label>
                            <NativeSelect id="l_who" value={filters.who} onChange={(e) => go({ who: e.target.value as Who })}>
                                <option value="parents">Parents</option>
                                <option value="students">Students</option>
                            </NativeSelect>
                        </div>
                        <div>
                            <Label htmlFor="l_class" className="mb-1.5">Class</Label>
                            <NativeSelect id="l_class" value={filters.class ?? ''} onChange={(e) => go({ class: e.target.value || null, section: null })}>
                                <option value="">Choose a class</option>
                                {classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                                <option value="all">All classes</option>
                            </NativeSelect>
                        </div>
                        {cls && cls.sections.length > 1 && (
                            <div>
                                <Label htmlFor="l_section" className="mb-1.5">Section</Label>
                                <NativeSelect id="l_section" value={filters.section ?? ''} onChange={(e) => go({ section: e.target.value ? Number(e.target.value) : null })}>
                                    <option value="">All sections</option>
                                    {cls.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </NativeSelect>
                            </div>
                        )}
                    </fieldset>
                    <p className="mt-3 text-small text-muted-foreground">{filters.who === 'parents' ? 'One login for each family. It shows all of their children, so brothers and sisters get one slip.' : 'Students sign in with their admission number. For small children, a parent login is enough.'}</p>
                </SectionCard>

                {plan && (
                    <SectionCard title="2. Make the logins">
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            {[
                                { n: plan.ready.length, label: 'no login yet', strong: plan.ready.length > 0 },
                                { n: plan.unused.length, label: 'never signed in' },
                                { n: plan.in_use, label: 'already using it' },
                                { n: plan.blocked.length, label: 'need a correction', warn: plan.blocked.length > 0 },
                            ].map((x) => (
                                <div key={x.label} className="rounded-lg border p-3">
                                    <p className={cn('text-h3 font-heading tabular-nums', x.strong && 'text-primary', x.warn && 'text-warning')}>{x.n}</p>
                                    <p className="text-small text-muted-foreground">{x.label}</p>
                                </div>
                            ))}
                        </div>

                        {hasDefault && (plan.ready.length > 0 || plan.unused.length > 0) && (
                            <div className="mt-4 sm:max-w-md">
                                <Label htmlFor="l_pw" className="mb-1.5">Password</Label>
                                <NativeSelect id="l_pw" value={password} disabled={busy} onChange={(e) => setPassword(e.target.value as 'own' | 'default')}>
                                    <option value="own">A different one for each (safer)</option>
                                    <option value="default">The school's default password for all</option>
                                </NativeSelect>
                                {password === 'default' && <p className="mt-1.5 text-small text-warning">Everyone gets the same password. Until they change it, one parent could open another's account.</p>}
                            </div>
                        )}

                        <div className="mt-4 flex flex-wrap gap-2">
                            {plan.ready.length > 0 && <Button disabled={busy || unsaved} onClick={() => void run(plan.ready, false)}><KeyRound /> Create logins for {people(plan.ready.length)}</Button>}
                            {canRenew && plan.unused.length > 0 && <Button variant="outline" disabled={busy || unsaved} onClick={() => void renew()} className="h-auto min-h-10 max-w-full whitespace-normal">New slips for the {plan.unused.length} who never signed in</Button>}
                        </div>
                        {plan.ready.length === 0 && plan.unused.length === 0 && plan.blocked.length === 0 && <p className="mt-4 text-small text-muted-foreground">{plan.in_use > 0 ? 'Everyone here has a login and uses it.' : 'There are no active students here.'}</p>}
                        {canRenew && plan.unused.length > 0 && !unsaved && <p className="mt-2 text-small text-muted-foreground">New slips have a new password. The old slips stop working.</p>}

                        {busy && (
                            <div className="mt-4" role="status">
                                <div className="h-2 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary transition-[width]" style={{ width: `${(progress.done / Math.max(1, progress.total)) * 100}%` }} /></div>
                                <p className="mt-1.5 text-small text-muted-foreground">{progress.done} of {progress.total} done. Keep this page open.</p>
                            </div>
                        )}
                        {error && <p role="alert" className="mt-4 rounded-lg bg-destructive/10 p-3 text-small text-destructive">{error}</p>}
                    </SectionCard>
                )}

                {slips.length > 0 && (
                    <SectionCard title={`3. Hand them out (${people(slips.length)})`}>
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warning/40 bg-warning/10 p-3">
                            <p className="flex min-w-0 flex-1 basis-60 gap-2 text-small">{saved ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-success" /> : <AlertTriangle className="mt-0.5 size-4 shrink-0 text-warning" />} Print or save the slips now. The passwords are shown only here, and only until you leave this page.</p>
                            <Button onClick={print} disabled={busy}><Printer /> Print slips</Button>
                        </div>
                        <ul className="max-h-[36rem] divide-y overflow-y-auto rounded-lg border">
                            {slips.map((s) => (
                                <li key={s.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 p-3 text-small">
                                    <span className="min-w-0 flex-1 basis-52"><span className="font-medium">{s.name}</span><span className="block text-muted-foreground">{childText(s.children)}</span></span>
                                    <span className="min-w-0 font-mono text-[13px]"><span className="block break-all">{s.login}</span><span className="block font-semibold">{s.password}</span></span>
                                    {s.phone && <Button size="sm" variant="ghost" asChild><a href={whatsapp(s)} target="_blank" rel="noreferrer" aria-label={`Send to ${s.name} on WhatsApp`}><MessageCircle /> WhatsApp</a></Button>}
                                </li>
                            ))}
                        </ul>
                        <PrintSlips slips={slips} who={filters.who} school={school} links={links} />
                    </SectionCard>
                )}

                {skipped.length > 0 && (
                    <SectionCard title="Not made">
                        <ul className="max-h-96 divide-y overflow-y-auto rounded-lg border">
                            {skipped.map((s) => <li key={s.id} className="p-3 text-small"><span className="font-medium">{s.name}</span><span className="block text-muted-foreground">{s.reason}</span></li>)}
                        </ul>
                    </SectionCard>
                )}

                {plan && plan.blocked.length > 0 && (
                    <SectionCard title="Need a correction first" description="Open the student, correct it, then come back to this page.">
                        <ul className="max-h-96 divide-y overflow-y-auto rounded-lg border">
                            {plan.blocked.map((b) => (
                                <li key={b.student_id} className="flex flex-wrap items-center justify-between gap-2 p-3 text-small">
                                    <span className="min-w-0 flex-1 basis-52"><span className="font-medium">{childText(b.children)}</span><span className="block text-muted-foreground">{b.reason}</span></span>
                                    <Button size="sm" variant="ghost" asChild><Link href={tenantUrl(slug, `students/${b.student_id}`)}>Open</Link></Button>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
            </div>
        </>
    );
}
