import { Head } from '@inertiajs/react';
import { Download, MessageSquareText, RefreshCw, ShieldCheck, Smartphone } from 'lucide-react';
import { Button } from '@/components/ui/button';

type App = { app: 'main' | 'sms'; name: string; for: string; version_code: number | null; version_name?: string; size?: number; released_at?: string; min_android?: string; notes?: string; url?: string };

const mb = (b?: number) => (b ? `${(b / 1048576).toFixed(1)} MB` : '');
const date = (iso?: string) => (iso ? new Date(iso).toLocaleDateString('en-PK', { day: 'numeric', month: 'short', year: 'numeric' }) : '');

export default function DownloadPage({ apps, qr }: { apps: App[]; pageUrl: string; qr: string }) {
    return (
        <>
            <Head title="Download the TaleemERP app" />
            <div className="mx-auto max-w-5xl space-y-10 px-4 py-12">
                <div className="grid grid-cols-[minmax(0,1fr)] items-center gap-8 md:grid-cols-[1fr_auto]">
                    <div className="space-y-3">
                        <h1 className="text-h1 font-heading text-balance">Get the TaleemERP app</h1>
                        <p className="text-lg text-muted-foreground text-pretty">For Android phones. Download it here, straight from TaleemERP — once installed, the app updates itself.</p>
                    </div>
                    <div className="hidden text-center md:block">
                        <div className="mx-auto size-40 rounded-xl border bg-white p-2 [&_svg]:size-full" role="img" aria-label="QR code to open this page on a phone" dangerouslySetInnerHTML={{ __html: qr }} />
                        <p className="mt-2 text-xs text-muted-foreground">Scan with your phone’s camera</p>
                    </div>
                </div>

                <div className="grid grid-cols-[minmax(0,1fr)] gap-5 md:grid-cols-2">
                    {apps.map((a) => (
                        <div key={a.app} className="surface-card flex flex-col gap-4 p-6">
                            <div className="flex items-start gap-3">
                                <span className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary">{a.app === 'main' ? <Smartphone className="size-6" /> : <MessageSquareText className="size-6" />}</span>
                                <div className="min-w-0">
                                    <h2 className="text-h3 font-heading">{a.name}</h2>
                                    <p className="text-small text-muted-foreground">{a.for}</p>
                                </div>
                            </div>
                            {a.version_code ? (
                                <>
                                    <p className="text-small text-muted-foreground">Version {a.version_name} · {mb(a.size)} · {date(a.released_at)}{a.min_android ? ` · Android ${a.min_android}+` : ''}</p>
                                    {a.notes && <p className="text-small whitespace-pre-line">{a.notes}</p>}
                                    <Button asChild size="lg" className="mt-auto w-full"><a href={a.url} download><Download className="size-4" /> Download for Android</a></Button>
                                </>
                            ) : (
                                <p className="mt-auto rounded-lg border border-dashed p-4 text-small text-muted-foreground">Not available yet. It will appear here as soon as it is released.</p>
                            )}
                        </div>
                    ))}
                </div>

                <div className="grid grid-cols-[minmax(0,1fr)] gap-5 md:grid-cols-3">
                    {[
                        { icon: Download, title: '1. Download', text: 'Tap Download on your phone. If Chrome asks, choose “Download anyway” — the file comes straight from TaleemERP.' },
                        { icon: ShieldCheck, title: '2. Allow and install', text: 'Open the file. Android asks once to allow installing apps from Chrome or Files: tap Settings, switch it on, go back and tap Install.' },
                        { icon: RefreshCw, title: '3. Updates by itself', text: 'When a new version is out, the app tells you and downloads it. Tap Update — your sign-in and data stay as they are.' },
                    ].map((s) => (
                        <div key={s.title} className="rounded-xl border p-5">
                            <s.icon className="size-5 text-primary" />
                            <h3 className="mt-2 font-semibold">{s.title}</h3>
                            <p className="mt-1 text-small text-muted-foreground">{s.text}</p>
                        </div>
                    ))}
                </div>
            </div>
        </>
    );
}
