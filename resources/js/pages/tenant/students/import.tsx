import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Download, FileSpreadsheet, Link2, Upload } from 'lucide-react';
import { type FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { FilePicker } from '@/components/form/file-picker';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Report = { token: string; file: string; total: number; valid: number; errorCount: number; errors: { row: number; name: string; errors: string[] }[]; preview: { row: number; name: string; class: string; father: string; sibling: boolean }[] };
type Props = { columns: Record<string, string>; report: Report | null; session: { id: number; name: string } | null };

export default function StudentImport({ columns, report, session }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'students');
    useBreadcrumbs([{ title: 'Students', href: base }, { title: 'Import' }]);
    const upload = useForm({ file: null as File | null });
    const confirmForm = useForm({ token: report?.token ?? '' });
    const send = (e: FormEvent) => { e.preventDefault(); upload.post(`${base}/import`, { forceFormData: true }); };

    return (
        <>
            <Head title="Import students" />
            <div className="mx-auto max-w-4xl space-y-6">
                <PageHeader title="Import students" description={session ? `Students are admitted into session ${session.name}. Nothing is saved until you confirm.` : undefined} />
                {!session && <Alert variant="destructive"><AlertDescription>Create the current academic session first.</AlertDescription></Alert>}

                {!report ? (
                    <>
                        <SectionCard title="1. Download the template" description="Fill one row per student. Class and section must match the names in this branch exactly (e.g. “Class 3” and “A”).">
                            <div className="flex flex-wrap gap-2">
                                <Button variant="outline" asChild><a href={`${base}/import/template`}><Download /> Excel template (.xlsx)</a></Button>
                                <Button variant="ghost" asChild><a href={`${base}/import/template?format=csv`}><Download /> CSV template</a></Button>
                            </div>
                            <details className="mt-4 text-small"><summary className="cursor-pointer text-muted-foreground">Columns</summary><ul className="mt-2 grid gap-1 sm:grid-cols-2">{Object.values(columns).map((c) => <li key={c}>{c}</li>)}</ul></details>
                            <ul className="mt-4 list-disc space-y-1 pl-5 text-small text-muted-foreground">
                                <li>Brothers and sisters: give the same father mobile or CNIC — they are linked to one family automatically.</li>
                                <li>Leave admission no. and roll no. empty: every student gets the next free one. Numbers you give are kept, and you can mix both.</li>
                                <li>A student who is already here, or who left earlier, is shown as a problem and not brought in twice.</li>
                                <li>Monthly tuition fee becomes the student’s own fee. Other fees can be set on each profile.</li>
                                <li>Up to 2,000 students per file.</li>
                            </ul>
                        </SectionCard>
                        <SectionCard title="2. Upload the filled file">
                            <form onSubmit={send} className="flex flex-col gap-3 sm:flex-row sm:items-end" noValidate>
                                <FormField label="File" htmlFor="imp_file" error={upload.errors.file} className="flex-1"><FilePicker id="imp_file" accept=".xlsx,.csv" files={upload.data.file ? [upload.data.file] : []} onFilesChange={(fs) => upload.setData('file', fs[0] ?? null)} /></FormField>
                                <Button type="submit" loading={upload.processing} disabled={!upload.data.file || !session}><Upload /> Check file</Button>
                            </form>
                        </SectionCard>
                    </>
                ) : (
                    <>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="rounded-xl border bg-card p-4"><p className="text-small text-muted-foreground">Rows in {report.file}</p><p className="text-h2 font-semibold tabular-nums">{report.total}</p></div>
                            <div className="rounded-xl border border-success/30 bg-success/5 p-4"><p className="flex items-center gap-1.5 text-small text-success"><CheckCircle2 className="size-4" /> Ready to import</p><p className="text-h2 font-semibold tabular-nums">{report.valid}</p></div>
                            <div className="rounded-xl border border-destructive/30 bg-destructive/5 p-4"><p className="flex items-center gap-1.5 text-small text-destructive"><AlertTriangle className="size-4" /> Rows with problems</p><p className="text-h2 font-semibold tabular-nums">{report.errorCount}</p></div>
                        </div>

                        {report.errorCount > 0 && (
                            <SectionCard title="Rows with problems" description="These rows will be skipped. Fix them in your file and import them again later, or fix them first and re-upload the whole file.">
                                <ul className="max-h-96 divide-y overflow-y-auto">
                                    {report.errors.map((e) => (
                                        <li key={e.row} className="py-2 text-small"><p className="font-medium">Row {e.row}: {e.name}</p><ul className="list-disc pl-5 text-destructive">{e.errors.map((m) => <li key={m}>{m}</li>)}</ul></li>
                                    ))}
                                </ul>
                                {report.errorCount > report.errors.length && <p className="mt-2 text-small text-muted-foreground">…and {report.errorCount - report.errors.length} more.</p>}
                            </SectionCard>
                        )}

                        {report.valid > 0 && (
                            <SectionCard title="Preview" description={`First ${report.preview.length} of ${report.valid} students to be admitted.`}>
                                <ul className="divide-y text-small">
                                    {report.preview.map((p) => (
                                        <li key={p.row} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                            <span><span className="font-medium">{p.name}</span>{p.father ? <span className="text-muted-foreground"> · {p.father}</span> : null}</span>
                                            <span className="flex items-center gap-2 text-muted-foreground">{p.sibling && <span className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-primary"><Link2 className="size-3" /> joins existing family</span>}{p.class}</span>
                                        </li>
                                    ))}
                                </ul>
                            </SectionCard>
                        )}

                        <div className="flex flex-wrap justify-end gap-2">
                            <Button variant="outline" asChild><Link href={`${base}/import`}><FileSpreadsheet /> Upload a different file</Link></Button>
                            {report.valid > 0 && <Button loading={confirmForm.processing} onClick={() => confirmForm.post(`${base}/import/confirm`)}><CheckCircle2 /> Import {report.valid} students</Button>}
                        </div>
                        {(confirmForm.errors as Record<string, string>).file && <Alert variant="destructive"><AlertDescription>{(confirmForm.errors as Record<string, string>).file}</AlertDescription></Alert>}
                    </>
                )}
            </div>
        </>
    );
}
