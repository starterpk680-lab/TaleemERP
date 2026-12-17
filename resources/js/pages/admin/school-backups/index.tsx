import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArchiveRestore, CheckCircle2, Download, Loader2, Lock, Trash2, Upload } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { fileSize } from '@/components/admin/school-danger-zone';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { sendJson, type HttpError } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { adminUrl } from '@/lib/urls';

type ArchiveRow = {
    id: number; name: string; slug: string; kind: string; kind_label: string; status: string; error: string | null; bytes: number; encrypted: boolean;
    stats: { rows?: number; users?: number; students?: number; files?: number } | null; created_at: string | null; school_exists: boolean;
    restore_status: string | null; restore_error: string | null; restored_at: string | null; restore_slug: string | null;
};
type Closed = { id: number; name: string; slug: string; closed_at: string | null; purge_after: string | null; reason: string | null };

export default function SchoolBackups({ archives, closed, graceDays }: { archives: ArchiveRow[]; closed: Closed[]; graceDays: number }) {
    useBreadcrumbs([{ title: 'School backups' }]);
    const base = adminUrl('school-backups');
    const [restoring, setRestoring] = useState<ArchiveRow | null>(null);
    const [removing, setRemoving] = useState<ArchiveRow | null>(null);
    const upload = useForm<{ file: File | null }>({ file: null });

    // While something is being made or restored, refresh the list every few seconds.
    const busy = archives.some((a) => a.status === 'pending' || a.restore_status === 'queued' || a.restore_status === 'running');
    useEffect(() => {
        if (!busy) return;
        const t = window.setInterval(() => router.reload({ only: ['archives'] }), 5000);
        return () => window.clearInterval(t);
    }, [busy]);

    return (
        <>
            <Head title="School backups" />
            <div className="space-y-6">
                <PageHeader title="School backups" description={`Each backup holds everything of one school: users with their passwords, students, fees, exams, settings and uploaded files. Closed schools are deleted ${graceDays} days after closing, always after a checked backup. Restore brings a school back exactly as it was; everyone signs in with their old password.`} />

                <SectionCard title="Closed schools" description="Nobody can sign in. Open a school to reopen it in one click before its date.">
                    {closed.length === 0 ? <p className="text-small text-muted-foreground">No closed schools.</p> : (
                        <ul className="divide-y">
                            {closed.map((c) => {
                                const left = c.purge_after ? Math.max(0, Math.ceil((Date.parse(c.purge_after) - Date.now()) / 86_400_000)) : null;
                                return (
                                    <li key={c.id} className="flex flex-wrap items-center justify-between gap-3 py-2.5 text-small">
                                        <span className="min-w-0"><Link href={adminUrl(`institutions/${c.id}`)} className="font-medium hover:underline">{c.name}</Link>
                                            <span className="block text-xs text-muted-foreground">Closed {c.closed_at ? formatDate(c.closed_at) : ''}{c.reason ? ` · ${c.reason}` : ''}</span></span>
                                        <span className={left !== null && left <= 7 ? 'font-medium text-destructive' : 'text-muted-foreground'}>{c.purge_after ? `Deleted on ${formatDate(c.purge_after)} (${left} days)` : ''}</span>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="Backups" actions={
                    <form className="flex items-center gap-2" onSubmit={(e: FormEvent) => { e.preventDefault(); upload.post(`${base}/upload`, { forceFormData: true, onSuccess: () => upload.reset() }); }}>
                        <Input type="file" accept=".zip" aria-label="Backup file" className="h-9 w-56" onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)} />
                        <Button size="sm" variant="outline" type="submit" disabled={!upload.data.file} loading={upload.processing}><Upload /> Upload</Button>
                    </form>
                }>
                    {upload.errors.file && <Alert variant="destructive" className="mb-3"><AlertTriangle /><AlertDescription>{upload.errors.file}</AlertDescription></Alert>}
                    {archives.length === 0 ? <EmptyState icon={ArchiveRestore} title="No school backups yet" description="A backup is made when you close or delete a school, or with “Make a backup now” on a school's page." /> : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-small">
                                <thead className="bg-muted/40 text-left text-xs text-muted-foreground"><tr><th className="px-3 py-2">School</th><th className="px-3 py-2">Made</th><th className="px-3 py-2">Contents</th><th className="px-3 py-2">Status</th><th className="px-3 py-2 text-right">Actions</th></tr></thead>
                                <tbody className="divide-y">
                                    {archives.map((a) => (
                                        <tr key={a.id} className="align-top">
                                            <td className="px-3 py-2.5"><span className="font-medium">{a.name}</span><span className="block text-xs text-muted-foreground">{a.slug} · {a.kind_label}</span></td>
                                            <td className="px-3 py-2.5 whitespace-nowrap">{a.created_at ? formatDate(a.created_at, true) : '—'}<span className="block text-xs text-muted-foreground">{a.status === 'ready' ? fileSize(a.bytes) : ''}{a.encrypted && <Lock className="ml-1 inline size-3" aria-label="Encrypted" />}</span></td>
                                            <td className="px-3 py-2.5 text-xs text-muted-foreground">{a.stats ? `${a.stats.users ?? 0} users · ${a.stats.students ?? 0} students · ${a.stats.files ?? 0} files · ${(a.stats.rows ?? 0).toLocaleString()} records` : '—'}</td>
                                            <td className="px-3 py-2.5">
                                                {a.status === 'pending' ? <span className="inline-flex items-center gap-1 text-muted-foreground"><Loader2 className="size-3.5 animate-spin" /> Being made</span>
                                                    : a.status === 'failed' ? <span className="text-destructive">Failed: {a.error}</span>
                                                        : <StatusBadge status="active" label="Checked" />}
                                                {a.restore_status === 'done' && <span className="mt-1 flex items-center gap-1 text-xs text-emerald-700"><CheckCircle2 className="size-3.5" /> Restored {a.restored_at ? formatDate(a.restored_at) : ''}{a.restore_slug ? ` as ${a.restore_slug}` : ''}</span>}
                                                {(a.restore_status === 'queued' || a.restore_status === 'running') && <span className="mt-1 flex items-center gap-1 text-xs text-muted-foreground"><Loader2 className="size-3.5 animate-spin" /> Restoring…</span>}
                                                {a.restore_status === 'failed' && <span className="mt-1 block text-xs text-destructive">Restore failed: {a.restore_error}</span>}
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <span className="flex justify-end gap-1.5">
                                                    {a.status === 'ready' && <Button size="sm" variant="outline" asChild><a href={`${base}/${a.id}/download`}><Download /> Download</a></Button>}
                                                    {a.status === 'ready' && !a.school_exists && <Button size="sm" onClick={() => setRestoring(a)}><ArchiveRestore /> Restore</Button>}
                                                    <Button size="icon" variant="ghost" className="size-8" aria-label={`Delete backup of ${a.name}`} onClick={() => setRemoving(a)}><Trash2 /></Button>
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <p className="mt-3 text-xs text-muted-foreground">Backup files are encrypted with this website's APP_KEY. Keep APP_KEY safe: without it a backup cannot be opened, even here. Download important backups and keep a copy off the server.</p>
                </SectionCard>
            </div>
            {restoring && <RestoreDialog a={restoring} base={base} onClose={() => setRestoring(null)} />}
            {removing && <RemoveDialog a={removing} base={base} onClose={() => setRemoving(null)} />}
        </>
    );
}

function RestoreDialog({ a, base, onClose }: { a: ArchiveRow; base: string; onClose: () => void }) {
    const form = useForm({ slug: '', confirm: '' });
    const [problems, setProblems] = useState<string[] | null>(null);
    const [checking, setChecking] = useState(false);
    const check = async (slug: string) => {
        setChecking(true);
        try {
            const r = await sendJson<{ problems: string[] }>(`${base}/${a.id}/check`, 'POST', { slug: slug || null });
            setProblems(r.problems);
        } catch (e) {
            setProblems([(e as HttpError).message]);
        } finally {
            setChecking(false);
        }
    };
    useEffect(() => { void check(''); }, []); // eslint-disable-line react-hooks/exhaustive-deps
    const slugTaken = problems?.some((p) => p.includes('web address'));
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Restore {a.name}?</DialogTitle>
                    <DialogDescription>The school comes back exactly as it was in this backup: users and passwords, students, fees, exams, settings and files. It takes a minute or two.</DialogDescription>
                </DialogHeader>
                <form onSubmit={(e) => { e.preventDefault(); form.post(`${base}/${a.id}/restore`, { preserveScroll: true, onSuccess: onClose }); }} className="grid gap-3" noValidate>
                    {checking && problems === null ? <p className="flex items-center gap-2 text-small text-muted-foreground"><Loader2 className="size-4 animate-spin" /> Checking…</p>
                        : problems && problems.length > 0 ? (
                            <Alert variant="destructive"><AlertTriangle /><AlertDescription><ul className="list-disc space-y-1 pl-4">{problems.map((p) => <li key={p}>{p}</li>)}</ul></AlertDescription></Alert>
                        ) : <p className="flex items-center gap-2 text-small text-emerald-700"><CheckCircle2 className="size-4" /> Ready to restore. Nothing on the website clashes with it.</p>}
                    {slugTaken && (
                        <FormField label="New web address" htmlFor="rs_s" hint={`Instead of “${a.slug}”. Small letters, numbers and dashes.`} error={form.errors.slug}>
                            <div className="flex gap-2"><Input id="rs_s" value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value.toLowerCase())} placeholder={`${a.slug}-2`} /><Button type="button" variant="outline" onClick={() => void check(form.data.slug)}>Check</Button></div>
                        </FormField>
                    )}
                    <FormField label={`Type the school's name to confirm: ${a.name}`} htmlFor="rs_c" error={form.errors.confirm || (form.errors as Record<string, string>).restore} required><Input id="rs_c" autoComplete="off" value={form.data.confirm} onChange={(e) => form.setData('confirm', e.target.value)} /></FormField>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
                        <Button type="submit" loading={form.processing} disabled={!!problems?.length || form.data.confirm.trim().toLowerCase() !== a.name.trim().toLowerCase()}><ArchiveRestore /> Restore school</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function RemoveDialog({ a, base, onClose }: { a: ArchiveRow; base: string; onClose: () => void }) {
    const form = useForm({ confirm: '' });
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogHeader><DialogTitle>Delete this backup of {a.name}?</DialogTitle><DialogDescription>{a.school_exists ? 'The school itself is not affected.' : 'The school no longer exists on the website. Without this file it can never be restored.'}</DialogDescription></DialogHeader>
                <form onSubmit={(e) => { e.preventDefault(); form.delete(`${base}/${a.id}`, { preserveScroll: true, onSuccess: onClose }); }} className="grid gap-3" noValidate>
                    <FormField label={`Type the school's name to confirm: ${a.name}`} htmlFor="rm_c" error={form.errors.confirm} required><Input id="rm_c" autoComplete="off" value={form.data.confirm} onChange={(e) => form.setData('confirm', e.target.value)} /></FormField>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" variant="destructive" loading={form.processing} disabled={form.data.confirm.trim().toLowerCase() !== a.name.trim().toLowerCase()}>Delete backup</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
