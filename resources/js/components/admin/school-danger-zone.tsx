import { Link, router, useForm } from '@inertiajs/react';
import { Archive, DatabaseBackup, Download, RotateCcw, ShieldAlert, Trash2, XCircle } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import { adminUrl } from '@/lib/urls';

export type Closure = { grace_days: number; backups: { id: number; kind: string; status: string; bytes: number; created_at: string | null; error: string | null }[] };
type School = { id: number; name: string; status: string; closed_at?: string | null; purge_after?: string | null; close_reason?: string | null };

export const fileSize = (b: number) => (b > 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);

/** Close → 90 days → delete permanently (backup first); reopen any time while closed; erase on request. */
export function SchoolDangerZone({ school, closure }: { school: School; closure: Closure }) {
    const base = adminUrl(`institutions/${school.id}`);
    const [dialog, setDialog] = useState<null | 'close' | 'delete'>(null);
    const closeForm = useForm({ reason: '', confirm: '' });
    const delForm = useForm({ confirm: '', erase: false, erase_confirm: '' });
    const closed = school.status === 'closed';
    const daysLeft = school.purge_after ? Math.max(0, Math.ceil((Date.parse(school.purge_after) - Date.now()) / 86_400_000)) : null;
    const latest = closure.backups[0];

    const submitClose = (e: FormEvent) => { e.preventDefault(); closeForm.post(`${base}/close`, { preserveScroll: true, onSuccess: () => { setDialog(null); closeForm.reset(); } }); };
    const submitDelete = (e: FormEvent) => { e.preventDefault(); delForm.post(`${base}/delete`, { onSuccess: () => setDialog(null) }); };

    return (
        <SectionCard title={<span className="flex items-center gap-2 text-destructive"><ShieldAlert className="size-4" /> Close or delete this school</span>}
            description={`Closing locks everyone out but keeps all data for ${closure.grace_days} days, so it can be reopened in one click. After that it is deleted permanently, and a backup file with everything (users, passwords, files) is kept under School backups.`}>
            {closed && (
                <Alert variant="destructive" className="mb-3">
                    <Archive />
                    <AlertDescription>
                        Closed on {school.closed_at ? formatDate(school.closed_at) : '—'}{school.close_reason ? ` (${school.close_reason})` : ''}. Nobody can sign in.{' '}
                        {school.purge_after && <>Deleted permanently on <b>{formatDate(school.purge_after)}</b> ({daysLeft} {daysLeft === 1 ? 'day' : 'days'} left) unless reopened.</>}
                    </AlertDescription>
                </Alert>
            )}
            <div className="flex flex-wrap gap-2">
                {closed ? (
                    <Button onClick={() => router.post(`${base}/reopen`, {}, { preserveScroll: true })}><RotateCcw /> Reopen school</Button>
                ) : (
                    <Button variant="outline" className="border-destructive/40 text-destructive hover:bg-destructive/10" onClick={() => setDialog('close')}><XCircle /> Close school</Button>
                )}
                <Button variant="outline" onClick={() => router.post(`${base}/backup`, {}, { preserveScroll: true })}><DatabaseBackup /> Make a backup now</Button>
                <Button variant="destructive" onClick={() => setDialog('delete')}><Trash2 /> Delete permanently</Button>
            </div>
            <div className="mt-3 text-small text-muted-foreground">
                {latest ? (
                    <span className="flex flex-wrap items-center gap-2">
                        Latest backup: {latest.created_at ? formatDate(latest.created_at, true) : ''} · {latest.status === 'ready' ? fileSize(latest.bytes) : latest.status === 'pending' ? 'being made…' : <span className="text-destructive">failed: {latest.error}</span>}
                        {latest.status === 'ready' && <a className="inline-flex items-center gap-1 font-medium text-primary hover:underline" href={adminUrl(`school-backups/${latest.id}/download`)}><Download className="size-3.5" /> Download</a>}
                        <Link className="font-medium text-primary hover:underline" href={adminUrl('school-backups')}>All school backups</Link>
                    </span>
                ) : 'No backup of this school yet.'}
            </div>

            <Dialog open={dialog === 'close'} onOpenChange={(o) => !o && setDialog(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Close {school.name}?</DialogTitle>
                        <DialogDescription>Everyone is signed out and cannot sign in, the app stops working for them, and waiting SMS are cancelled. All data stays for {closure.grace_days} days; you can reopen it any time until then. A backup file is made now.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitClose} className="grid gap-3" noValidate>
                        <FormField label="Reason" htmlFor="cl_r" error={closeForm.errors.reason} required><Textarea id="cl_r" value={closeForm.data.reason} onChange={(e) => closeForm.setData('reason', e.target.value)} placeholder="e.g. Stopped using TaleemERP" /></FormField>
                        <FormField label={`Type the school's name to confirm: ${school.name}`} htmlFor="cl_c" error={closeForm.errors.confirm} required><Input id="cl_c" autoComplete="off" value={closeForm.data.confirm} onChange={(e) => closeForm.setData('confirm', e.target.value)} /></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setDialog(null)}>Cancel</Button><Button type="submit" variant="destructive" loading={closeForm.processing} disabled={closeForm.data.confirm.trim().toLowerCase() !== school.name.trim().toLowerCase()}>Close school</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={dialog === 'delete'} onOpenChange={(o) => !o && setDialog(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete {school.name} permanently?</DialogTitle>
                        <DialogDescription>{delForm.data.erase
                            ? 'Everything is deleted and NO backup is kept, including backups made earlier. Use this only when the school has asked for all its data to be removed. This cannot be undone.'
                            : 'A backup file with all data, users, passwords and files is made and checked first; only then is the school removed. You can restore it later from School backups.'}</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitDelete} className="grid gap-3" noValidate>
                        <FormField label={`Type the school's name to confirm: ${school.name}`} htmlFor="dl_c" error={delForm.errors.confirm} required><Input id="dl_c" autoComplete="off" value={delForm.data.confirm} onChange={(e) => delForm.setData('confirm', e.target.value)} /></FormField>
                        <label className="flex items-start gap-2.5 rounded-md border border-destructive/30 px-3 py-2.5 text-small">
                            <Checkbox className="mt-0.5" checked={delForm.data.erase} onCheckedChange={(v) => delForm.setData('erase', !!v)} />
                            <span><span className="font-medium">Erase on the school's request</span><span className="block text-muted-foreground">Keep no backup at all.</span></span>
                        </label>
                        {delForm.data.erase && <FormField label="Type ERASE" htmlFor="dl_e" error={delForm.errors.erase_confirm} required><Input id="dl_e" autoComplete="off" value={delForm.data.erase_confirm} onChange={(e) => delForm.setData('erase_confirm', e.target.value)} /></FormField>}
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setDialog(null)}>Cancel</Button>
                            <Button type="submit" variant="destructive" loading={delForm.processing} disabled={delForm.data.confirm.trim().toLowerCase() !== school.name.trim().toLowerCase() || (delForm.data.erase && delForm.data.erase_confirm !== 'ERASE')}>{delForm.data.erase ? 'Erase everything' : 'Back up and delete'}</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </SectionCard>
    );
}
