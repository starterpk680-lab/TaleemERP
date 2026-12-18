import { Head, router } from '@inertiajs/react';
import { Activity, BellRing, CloudUpload, Database, Download, HardDrive, ListChecks, ServerCog, TimerReset } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { OffsiteCard, offsiteOk, type Offsite } from '@/components/admin/offsite-card';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useBreadcrumbs } from '@/lib/page-meta';

type Backup = { file: string; bytes: number; at: string; kind?: 'regular' | 'update' };
type Checks = {
    database: { ok: boolean; latency_ms: number | null; error: string | null };
    scheduler: { ok: boolean; last_run: string | null; age_seconds: number | null };
    queue: { ok: boolean; pending: number | null; failed: number | null };
    backup: { ok: boolean; last: Backup | null; count: number; age_hours: number | null };
    storage: { ok: boolean; free_mb: number | null; used_mb: number };
    push: { ok: boolean; configured: boolean; phones: number; waiting: number; sent_today: number };
    audit_db: { ok: boolean; connect_ms: number | null; separate: boolean; host: string; error: string | null; last_failure: { at: string; error: string } | null };
};
type AppInfo = { php: string; laravel: string; environment: string; debug: boolean; release: string | null; timezone: string; mail: string; health_configured: boolean };

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('en-PK', { dateStyle: 'medium', timeStyle: 'short' }) : 'Never');
const kb = (b: number) => (b > 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${(b / 1024).toFixed(1)} KB`);

function Check({ icon, title, ok, children }: { icon: ReactNode; title: string; ok: boolean; children: ReactNode }) {
    return (
        <div className="rounded-xl border bg-card p-4">
            <div className="flex items-center justify-between gap-2">
                <span className="flex items-center gap-2 text-sm font-medium">{icon}{title}</span>
                <StatusBadge status={ok ? 'active' : 'overdue'} label={ok ? 'OK' : 'Attention'} />
            </div>
            <div className="mt-2 text-sm text-muted-foreground">{children}</div>
        </div>
    );
}

type Slow = { at: string; method: string; path: string; status: number; ms: number; db_ms: number; queries: number; slowest?: { ms: number; connection: string; sql: string } | null };

export default function SystemStatus({ checks, backups, logErrors: errors, slow, app, offsite }: { checks: Checks; backups: Backup[]; offsite: Offsite; logErrors: { at: string; level: string; message: string; type: string | null; where: string | null }[]; slow: Slow[]; app: AppInfo }) {
    useBreadcrumbs([{ title: 'Platform' }, { title: 'System status' }]);
    const [busy, setBusy] = useState(false);
    const s = checks.scheduler.age_seconds;

    return (
        <>
            <Head title="System status" />
            <div className="space-y-6">
                <PageHeader
                    title="System status"
                    description="Health of the server, cron, queue and backups. Refresh the page to re-check."
                    actions={<Button loading={busy} onClick={() => router.post('/admin/system/backup', {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}><Database className="size-4" /> Back up now</Button>}
                />

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Check icon={<Database className="size-4 text-primary" />} title="Database" ok={checks.database.ok}>
                        {checks.database.ok ? `Responding in ${checks.database.latency_ms} ms` : checks.database.error}
                    </Check>
                    <Check icon={<TimerReset className="size-4 text-primary" />} title="Cron / scheduler" ok={checks.scheduler.ok}>
                        {s === null ? 'Has never run. Add the every-minute cron job (see Deployment guide).' : `Last run ${s < 120 ? `${s}s` : `${Math.round(s / 60)} min`} ago`}
                    </Check>
                    <Check icon={<ListChecks className="size-4 text-primary" />} title="Queue" ok={checks.queue.ok}>
                        {checks.queue.pending ?? '—'} waiting · {checks.queue.failed ?? '—'} failed
                    </Check>
                    <Check icon={<Download className="size-4 text-primary" />} title="Backups" ok={checks.backup.ok}>
                        {checks.backup.last ? `Last ${when(checks.backup.last.at)} · ${checks.backup.count} kept` : 'No backup yet'}
                    </Check>
                    <Check icon={<HardDrive className="size-4 text-primary" />} title="Storage" ok={checks.storage.ok}>
                        {checks.storage.used_mb} MB used{checks.storage.free_mb !== null ? ` · ${checks.storage.free_mb.toLocaleString()} MB free` : ''}
                    </Check>
                    <Check icon={<Database className="size-4 text-primary" />} title="Audit log database" ok={checks.audit_db.ok && !checks.audit_db.last_failure}>
                        {checks.audit_db.error ?? `Connects in ${checks.audit_db.connect_ms} ms${checks.audit_db.separate ? ` (separate: ${checks.audit_db.host})` : ' (same as main database)'}.`}
                        {checks.audit_db.ok === false && !checks.audit_db.error && ' Slow: check LOG_DB_HOST in .env (use the same host as DB_HOST, or remove the LOG_DB_* lines).'}
                        {checks.audit_db.last_failure && <span className="block text-destructive">Last failed write {when(checks.audit_db.last_failure.at)}: {checks.audit_db.last_failure.error}</span>}
                    </Check>
                    <Check icon={<CloudUpload className="size-4 text-primary" />} title="Off-server copy" ok={offsiteOk(offsite)}>
                        {!offsite.configured ? 'Not set up. Backups are only on this server.' : offsite.last ? `${offsite.last.ok ? 'Last sent' : 'Last try failed'} ${when(offsite.last.at)}` : 'Set up. First copy tonight after the backup.'}
                    </Check>
                    <Check icon={<BellRing className="size-4 text-primary" />} title="Phone notifications" ok={checks.push.ok}>
                        {checks.push.configured ? `${checks.push.phones} phones · ${checks.push.sent_today} sent today · ${checks.push.waiting} waiting` : 'Not configured. Add FCM_PROJECT_ID and FCM_CREDENTIALS to .env (see Deployment guide). The bell still works.'}
                    </Check>
                </div>

                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-2">
                    <SectionCard id="backups" title={<span className="flex items-center gap-2"><Download className="size-4 text-primary" /> Database backups</span>} description="Nightly at 02:00 (Pakistan time), plus a safety copy before every update (the last 5 are kept separately). Set up the off-server copy so one also leaves the server.">
                        {backups.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No backups yet. Use “Back up now” or wait for the nightly run.</p>
                        ) : (
                            <ul className="divide-y text-sm">
                                {backups.map((b) => (
                                    <li key={b.file} className="flex items-center justify-between gap-3 py-2">
                                        <span className="min-w-0">
                                            <span className="block truncate font-medium">{b.file}</span>
                                            <span className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                                                {when(b.at)} · {kb(b.bytes)}
                                                {b.kind === 'update' && <Badge variant="secondary" className="px-1.5 py-0 text-[11px]">Before update</Badge>}
                                            </span>
                                        </span>
                                        <Button variant="outline" size="sm" asChild><a href={`/admin/system/backups/${b.file}`}><Download className="size-4" /> Download</a></Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>

                    <div className="space-y-6">
                    <OffsiteCard offsite={offsite} />
                    <SectionCard id="application" title={<span className="flex items-center gap-2"><ServerCog className="size-4 text-primary" /> Application</span>}>
                        <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                            <dt className="text-muted-foreground">Release</dt><dd className="font-mono text-xs">{app.release ?? 'Not recorded'}</dd>
                            <dt className="text-muted-foreground">Environment</dt><dd>{app.environment}</dd>
                            <dt className="text-muted-foreground">Debug mode</dt><dd>{app.debug ? <Badge variant="destructive">ON — turn off in production</Badge> : 'Off'}</dd>
                            <dt className="text-muted-foreground">PHP / Laravel</dt><dd>{app.php} / {app.laravel}</dd>
                            <dt className="text-muted-foreground">Timezone</dt><dd>{app.timezone}</dd>
                            <dt className="text-muted-foreground">Mail driver</dt><dd>{['log', 'array'].includes(app.mail) ? <StatusBadge status="pending" label={`${app.mail} — emails are not sent`} /> : app.mail}</dd>
                            <dt className="text-muted-foreground">Uptime check</dt><dd>{app.health_configured ? 'Configured (/health/…)' : 'Not configured (set HEALTH_TOKEN)'}</dd>
                        </dl>
                    </SectionCard>
                    </div>
                </div>

                <SectionCard id="slow" title={<span className="flex items-center gap-2"><TimerReset className="size-4 text-primary" /> Slow pages</span>} description="Requests that took longer than 1.5 seconds on this server. “Database” is the part spent in queries; the rest is PHP and the hosting itself.">
                    {slow.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No slow requests recorded. If pages feel slow but nothing shows here, the delay is in the network or the browser, not the server.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-left text-xs text-muted-foreground">
                                    <tr><th className="py-1.5 pr-3 font-medium">When</th><th className="pr-3 font-medium">Page</th><th className="pr-3 text-right font-medium">Total</th><th className="pr-3 text-right font-medium">Database</th><th className="pr-3 text-right font-medium">Queries</th><th className="font-medium">Slowest query</th></tr>
                                </thead>
                                <tbody className="divide-y">
                                    {slow.map((r, i) => (
                                        <tr key={i}>
                                            <td className="py-1.5 pr-3 whitespace-nowrap text-muted-foreground">{when(r.at)}</td>
                                            <td className="pr-3 font-mono text-xs break-all">{r.method} {r.path} <span className="text-muted-foreground">({r.status})</span></td>
                                            <td className="pr-3 text-right tabular-nums">{(r.ms / 1000).toFixed(1)} s</td>
                                            <td className="pr-3 text-right tabular-nums">{(r.db_ms / 1000).toFixed(1)} s</td>
                                            <td className="pr-3 text-right tabular-nums">{r.queries}</td>
                                            <td className="max-w-72 font-mono text-xs break-all text-muted-foreground">{r.slowest ? `${(r.slowest.ms / 1000).toFixed(1)} s · ${r.slowest.connection} · ${r.slowest.sql}` : '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </SectionCard>

                <SectionCard id="errors" title={<span className="flex items-center gap-2"><Activity className="size-4 text-primary" /> Recent errors</span>} description="Latest errors from the application log: the message, the kind of error and where in the code it happened. A screenshot of this is enough to fix it.">
                    {errors.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No errors in the latest log.</p>
                    ) : (
                        <ul className="divide-y text-sm">
                            {errors.map((e, i) => (
                                <li key={i} className="py-2"><span className="mr-2 text-xs text-muted-foreground">{e.at}</span><Badge variant="destructive" className="mr-2">{e.level}</Badge><span className="break-words">{e.message}</span>{(e.type || e.where) && <span className="mt-0.5 block font-mono text-xs break-all text-muted-foreground">{[e.type, e.where].filter(Boolean).join(' · ')}</span>}</li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </>
    );
}
