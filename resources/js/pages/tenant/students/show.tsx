import { localToday } from '@/lib/dates';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { HandCoins, MessageCircle, Printer, ArrowRightLeft, CalendarCheck, Download, FileText, IdCard, KeyRound, Link2, MoreHorizontal, Pencil, Phone, Plus, Star, Trash2, Upload, UserMinus, UserPlus, Users } from 'lucide-react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { DescriptionList } from '@/components/data/description-list';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { FilePicker } from '@/components/form/file-picker';
import { NativeSelect } from '@/components/form/native-select';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { PhotoPicker } from '@/components/students/photo-cropper';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { FeeMessageDialog } from '@/components/fees/fee-message-dialog';
import { CredentialsCard } from '@/components/users/credentials-card';
import { formatDate, formatMoney, humanize } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import { fmtCnic, GENDERS, relationLabel, STUDENT_STATUSES, type ClassOption, type Family, type FamilyChild, type FamilyGuardian, type FeeHeadOption } from '@/types/students';

type Student = {
    id: number; admission_no: string; name: string; father_name: string | null; mother_name: string | null; gender: string; b_form_no: string | null; religion: string | null; blood_group: string | null; email: string | null;
    address: string | null; city: string | null; previous_school: string | null; emergency_contact_name: string | null; emergency_contact_phone: string | null; status: string; medical_notes: string | null; phone: string | null;
    date_of_birth: string | null; age: number | null; admission_date: string; left_on: string | null; photo: string | null; branch: string | null; login: { username: string; status: string } | null;
};
type G = FamilyGuardian & { link_relation: string; is_primary: boolean; email: string | null; alt_phone: string | null; children: number };
type Fee = { id: number; fee_head_id: number; head: string; frequency: string; amount: number; discount_type: 'none' | 'percent' | 'fixed'; discount_value: number; discount_reason: string | null; discount: string | null; net: number; effective_from: string | null };
type FeeHist = { id: number; head: string; old_amount: number | null; new_amount: number; old_discount: string | null; new_discount: string | null; effective_from: string | null; reason: string; by: string | null; created_at: string };
type Doc = { id: number; title: string; type: string; url: string | null; mime: string | null; size: number | null; created_at: string };
type Hist = { id: number; action: string; details: string | null; reason: string | null; effective_on: string | null; by: string | null };
type Props = {
    student: Student; current: { id: number; session: string; class: string; section: string; class_id: number; section_id: number; roll_no: number | null } | null;
    enrollments: { id: number; session: string; class: string; roll_no: number | null; status: string; enrolled_on: string | null; left_on: string | null }[];
    guardians: G[]; siblings: FamilyChild[]; documents: Doc[]; documentTypes: Record<string, string>; fees: Fee[] | null; feeHistory: FeeHist[]; feeHeads: FeeHeadOption[]; history: Hist[];
    results: { exam_id: number; exam: string; session: string | null; date: string | null; published: boolean; obtained: number; total: number; percentage: number; grade: string; result: string; position: number | null }[] | null;
    attendance: { session: string | null; totals: AttTotals; months: (AttTotals & { month: string })[]; recent: { date: string; status: string; remark: string | null }[] } | null;
    ledger: Ledger | null;
    readmit: ReadmitInfo | null;
    classes: ClassOption[]; transferBranches: { id: number; name: string; classes: ClassOption[] }[];
    can: { edit: boolean; delete: boolean; documents: boolean; withdraw: boolean; transfer: boolean; fees: boolean; idCard: boolean; logins: boolean; resetLogins?: boolean; create: boolean };
};
/** He left (or has no class): what the re-admit box needs. balance is null for people who may not see fees. */
type ReadmitInfo = {
    left: boolean; left_on: string | null; days: number | null; limit: number; suggested: 'same' | 'new';
    last: { label: string; class_id: number; section_id: number; roll_no: number | null; this_session: boolean } | null; owes: boolean; balance: number | null;
};
type Ledger = {
    balance: number;
    invoices: { id: number; invoice_no: string; title: string; due_date: string; total: number; paid: number; balance: number; status: string; overdue: boolean }[];
    payments: { receipt_no: string; receipt_group: string; paid_on: string; amount: number; discount: number; method: string; status: string }[];
    scholarships: { id: number; name: string; label: string }[]; availableScholarships: { id: number; name: string; label: string }[];
    can: { collect: boolean; generate: boolean; message: boolean; scholarship: boolean };
};
type AttTotals = { present: number; absent: number; late: number; leave: number; total: number; percent: number | null };
type StatusAction = 'inactive' | 'reactivate' | 'withdraw' | 'transfer_out' | 'transfer_branch';

const today = localToday;
const ACTION_TEXT: Record<StatusAction, { title: string; button: string; help: string }> = {
    inactive: { title: 'Mark inactive', button: 'Mark inactive', help: 'For long absence or unpaid fees. The student keeps their seat, roll number and fee profile, and still counts on your plan.' },
    reactivate: { title: 'Make active again', button: 'Reactivate', help: 'The student returns to their class list.' },
    withdraw: { title: 'Withdraw student', button: 'Withdraw', help: 'The student leaves the school. Their record, results and fee history are kept; they no longer count on your plan. If they come back, use Re-admit.' },
    transfer_out: { title: 'Transfer to another school', button: 'Transfer out', help: 'Use when the student leaves for another school (e.g. for a leaving certificate). The record is kept.' },
    transfer_branch: { title: 'Move to another branch', button: 'Move student', help: 'The student, family and fees move to the chosen branch and class.' },
};

export default function StudentShow(props: Props) {
    const { student, current, guardians, siblings, can, readmit } = props;
    const mayReadmit = can.create || can.withdraw;
    const [readmitting, setReadmitting] = useState(() => mayReadmit && readmit !== null && new URLSearchParams(window.location.search).has('readmit'));
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'students');
    const url = `${base}/${student.id}`;
    useBreadcrumbs([{ title: 'Students', href: base }, { title: student.name }]);
    const confirm = useConfirm();
    const [status, setStatus] = useState<StatusAction | null>(null);
    const [changeClass, setChangeClass] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const left = !['active', 'inactive'].includes(student.status);

    const studentLogin = async () => {
        if (await confirm({ title: `Create a login for ${student.name}?`, description: `Username will be the admission number. A one-time password is shown once — give it to the student.`, confirmText: 'Create login' })) router.post(`${url}/login`, {}, { preserveScroll: true });
    };

    const resetStudentLogin = async () => {
        if (await confirm({ title: `Reset ${student.name}’s password?`, description: 'They get the school’s default password (or a new temporary one) and must choose their own at next sign-in. Their phone app is signed out.', confirmText: 'Reset password' })) router.post(`${url}/login/reset`, {}, { preserveScroll: true });
    };

    return (
        <>
            <Head title={student.name} />
            <div className="space-y-6">
                <CredentialsCard />
                <div className="flex flex-col gap-4 rounded-xl border bg-card p-4 sm:flex-row sm:items-start sm:p-5">
                    {can.edit ? (
                        <PhotoPicker compact value={student.photo} onChange={(file) => router.post(`${url}/photo`, { photo: file }, { preserveScroll: true, forceFormData: true })} />
                    ) : student.photo ? (
                        <img src={student.photo} alt="" className="h-25 w-20 rounded-lg border object-cover" />
                    ) : null}
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-h2 font-semibold">{student.name}</h1>
                            <StatusBadge status={student.status} label={STUDENT_STATUSES[student.status]} />
                        </div>
                        <p className="mt-1 text-muted-foreground">
                            {student.admission_no}
                            {current ? ` · ${current.class} ${current.section}${current.roll_no ? ` · Roll ${current.roll_no}` : ''}` : ''}
                            {student.father_name ? ` · ${student.gender === 'female' ? 'd/o' : 's/o'} ${student.father_name}` : ''}
                        </p>
                        {siblings.length > 0 && <p className="mt-2 inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-0.5 text-small text-primary"><Users className="size-3.5" /> {siblings.length} {siblings.length === 1 ? 'sibling' : 'siblings'} in this school</p>}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {can.edit && <Button variant="outline" asChild><Link href={`${url}/edit`}><Pencil /> Edit</Link></Button>}
                        {can.idCard && !left && <Button variant="outline" asChild><a href={`${base}/id-cards?ids[]=${student.id}`} target="_blank" rel="noopener"><IdCard /> ID card</a></Button>}
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild><Button variant="outline" size="icon" aria-label="More actions"><MoreHorizontal /></Button></DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-60">
                                {can.edit && current && <DropdownMenuItem onSelect={() => setChangeClass(true)}><ArrowRightLeft /> Change class / section / roll</DropdownMenuItem>}
                                {can.create && <DropdownMenuItem asChild><Link href={`${base}/create?sibling=${student.id}`}><UserPlus /> Admit a brother/sister</Link></DropdownMenuItem>}
                                {can.withdraw && student.status === 'active' && <DropdownMenuItem onSelect={() => setStatus('inactive')}><UserMinus /> Mark inactive</DropdownMenuItem>}
                                {mayReadmit && readmit && <DropdownMenuItem onSelect={() => setReadmitting(true)}><CalendarCheck /> Re-admit</DropdownMenuItem>}
                                {can.withdraw && student.status === 'inactive' && !readmit && <DropdownMenuItem onSelect={() => setStatus('reactivate')}><CalendarCheck /> Make active again</DropdownMenuItem>}
                                {can.withdraw && !left && <DropdownMenuItem onSelect={() => setStatus('withdraw')}><UserMinus /> Withdraw (left school)</DropdownMenuItem>}
                                {can.transfer && !left && <DropdownMenuItem onSelect={() => setStatus('transfer_out')}><ArrowRightLeft /> Transfer to another school</DropdownMenuItem>}
                                {can.transfer && !left && props.transferBranches.length > 0 && <DropdownMenuItem onSelect={() => setStatus('transfer_branch')}><ArrowRightLeft /> Move to another branch</DropdownMenuItem>}
                                {can.logins && !student.login && <DropdownMenuItem onSelect={studentLogin}><KeyRound /> Create student login</DropdownMenuItem>}
                                {can.resetLogins && student.login && <DropdownMenuItem onSelect={resetStudentLogin}><KeyRound /> Reset student password</DropdownMenuItem>}
                                {can.delete && <><DropdownMenuSeparator /><DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={() => setDeleting(true)}><Trash2 /> Delete record</DropdownMenuItem></>}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                {readmit && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-warning/40 bg-warning/10 p-4">
                        <div className="min-w-0 flex-1 basis-64 text-small">
                            <p className="font-medium">{readmit.left ? `${student.status === 'graduated' ? 'Passed out' : 'Left the school'}${readmit.left_on ? ` on ${formatDate(readmit.left_on)}` : ''}` : 'Not in any class'}</p>
                            <p className="text-muted-foreground">{readmit.left ? 'If the student comes back, use Re-admit. Results, fee history and login stay.' : 'This student is missing from attendance, fees and exams. Choose a class.'}</p>
                            {readmit.owes && <p className="mt-1 font-medium text-warning">{readmit.balance !== null ? `Old unpaid fee: ${formatMoney(readmit.balance)}` : 'An old fee is still unpaid.'}</p>}
                        </div>
                        {mayReadmit && <Button onClick={() => setReadmitting(true)}><CalendarCheck /> {readmit.left ? 'Re-admit' : 'Choose a class'}</Button>}
                    </div>
                )}

                <Tabs defaultValue={typeof window !== 'undefined' && window.location.hash ? window.location.hash.slice(1) : 'overview'} onValueChange={(v) => history.replaceState(history.state, '', `#${v}`)}>
                    <div className="-mx-1 overflow-x-auto px-1"><TabsList>
                        <TabsTrigger value="overview">Overview</TabsTrigger>
                        <TabsTrigger value="family">Family{siblings.length > 0 ? ` (${siblings.length + 1})` : ''}</TabsTrigger>
                        <TabsTrigger value="academics">Academics</TabsTrigger>
                        {props.fees !== null && <TabsTrigger value="fees">Fees</TabsTrigger>}
                        <TabsTrigger value="attendance">Attendance</TabsTrigger>
                        <TabsTrigger value="documents">Documents{props.documents.length ? ` (${props.documents.length})` : ''}</TabsTrigger>
                        <TabsTrigger value="history">History</TabsTrigger>
                    </TabsList></div>

                    <TabsContent value="overview" className="mt-4 space-y-4">
                        <SectionCard title="Personal details">
                            <DescriptionList columns={3} items={[
                                ['Gender', GENDERS[student.gender] ?? '—'],
                                ['Date of birth', student.date_of_birth ? `${formatDate(student.date_of_birth)}${student.age !== null ? ` (${student.age} yrs)` : ''}` : '—'],
                                ['B-Form no.', fmtCnic(student.b_form_no) || '—'],
                                ['Religion', student.religion ?? '—'],
                                ['Blood group', student.blood_group ?? '—'],
                                ['Admission date', formatDate(student.admission_date)],
                                ['Previous school', student.previous_school ?? '—'],
                                ['Branch', student.branch ?? '—'],
                                ['Student mobile', student.phone ?? '—'],
                                ...(student.left_on ? [['Left on', formatDate(student.left_on)] as [string, ReactNode]] : []),
                                ['Student login', student.login ? `${student.login.username}${student.login.status !== 'active' ? ' (disabled)' : ''}` : 'None'],
                            ]} />
                        </SectionCard>
                        <SectionCard title="Address & emergency">
                            <DescriptionList items={[
                                ['Address', [student.address, student.city].filter(Boolean).join(', ') || '—'],
                                ['Emergency contact', student.emergency_contact_name ? `${student.emergency_contact_name}${student.emergency_contact_phone ? ` · ${student.emergency_contact_phone}` : ''}` : '—'],
                                ...(student.medical_notes !== null ? [['Medical notes', <span className="whitespace-pre-line">{student.medical_notes || '—'}</span>] as [string, ReactNode]] : []),
                            ]} />
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="family" className="mt-4">
                        <FamilyTab url={url} base={base} guardians={guardians} siblings={siblings} student={student} can={can} />
                    </TabsContent>

                    <TabsContent value="academics" className="mt-4">
                        <SectionCard title="Class history" description="Every session the student was enrolled in.">
                            {props.enrollments.length === 0 ? <p className="text-small text-muted-foreground">Not enrolled in any session.</p> : (
                                <ul className="divide-y">
                                    {props.enrollments.map((e) => (
                                        <li key={e.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                            <span><span className="font-medium">{e.session}</span> · {e.class}{e.roll_no ? ` · Roll ${e.roll_no}` : ''}</span>
                                            <span className="flex items-center gap-2 text-small text-muted-foreground">{formatDate(e.enrolled_on)}{e.left_on ? ` – ${formatDate(e.left_on)}` : ''}<StatusBadge status={e.status === 'active' ? 'active' : 'inactive'} label={humanize(e.status)} /></span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </SectionCard>
                        {props.results !== null && (
                            <SectionCard title="Exam results" description="Results from every exam, newest first." className="mt-4">
                                {props.results.length === 0 ? <p className="text-small text-muted-foreground">No exam results yet.</p> : (
                                    <ul className="divide-y">
                                        {props.results.map((r) => (
                                            <li key={r.exam_id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                                <span><Link href={tenantUrl(slug, `exams/${r.exam_id}/results`)} className="font-medium hover:underline">{r.exam}</Link><span className="block text-small text-muted-foreground">{r.session}{r.date ? ` · ${formatDate(r.date)}` : ''}{r.published ? '' : ' · not published'}</span></span>
                                                <span className="flex items-center gap-3 text-small tabular-nums">
                                                    <span>{Number(r.obtained)}/{Number(r.total)} · {Number(r.percentage)}%</span>
                                                    <span className="font-semibold">{r.grade}</span>
                                                    {r.position && <span className="text-muted-foreground">Pos. {r.position}</span>}
                                                    <StatusBadge status={r.result} />
                                                    <a href={tenantUrl(slug, `exams/${r.exam_id}/report-cards?student=${student.id}`)} target="_blank" rel="noopener" className="text-primary hover:underline">Report card</a>
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </SectionCard>
                        )}
                    </TabsContent>

                    {props.fees !== null && (
                        <TabsContent value="fees" className="mt-4">
                            {props.ledger && <LedgerCard ledger={props.ledger} student={student} slug={slug} />}
                            <FeesTab url={url} fees={props.fees} heads={props.feeHeads} history={props.feeHistory} canEdit={can.fees} />
                        </TabsContent>
                    )}

                    <TabsContent value="attendance" className="mt-4">
                        <AttendanceTab data={props.attendance} />
                    </TabsContent>

                    <TabsContent value="documents" className="mt-4">
                        <DocumentsTab url={url} documents={props.documents} types={props.documentTypes} canEdit={can.documents} />
                    </TabsContent>

                    <TabsContent value="history" className="mt-4">
                        <SectionCard title="Record history" description="Admission, class changes, status changes and transfers.">
                            {props.history.length === 0 ? <p className="text-small text-muted-foreground">No changes recorded.</p> : (
                                <ol className="relative space-y-4 border-l pl-5">
                                    {props.history.map((h) => (
                                        <li key={h.id} className="relative">
                                            <span className="absolute top-1.5 -left-[25px] size-2.5 rounded-full border-2 border-background bg-primary" />
                                            <p className="font-medium">{humanize(h.action)}{h.details ? <span className="font-normal text-muted-foreground"> — {h.details}</span> : null}</p>
                                            {h.reason && <p className="text-small">Reason: {h.reason}</p>}
                                            <p className="text-small text-muted-foreground">{formatDate(h.effective_on)}{h.by ? ` · by ${h.by}` : ''}</p>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </SectionCard>
                    </TabsContent>
                </Tabs>
            </div>

            <StatusDialog url={url} action={status} onClose={() => setStatus(null)} name={student.name} branches={props.transferBranches} />
            {readmit && <ReadmitDialog key={student.admission_no} open={readmitting} onClose={() => setReadmitting(false)} url={url} base={base} student={student} info={readmit} classes={props.classes} />}
            {current && <ChangeClassDialog open={changeClass} onClose={() => setChangeClass(false)} url={url} base={base} classes={props.classes} current={current} />}
            <DeleteDialog open={deleting} onClose={() => setDeleting(false)} url={url} student={student} />
        </>
    );
}

// ---------------------------------------------------------------- Fee ledger

function LedgerCard({ ledger, student, slug }: { ledger: Ledger; student: Student; slug: string }) {
    const fees = tenantUrl(slug, 'fees');
    const [msg, setMsg] = useState(false);
    const [granting, setGranting] = useState(false);
    const grant = useForm({ scholarship_id: ledger.availableScholarships[0]?.id ?? 0 });
    const confirm = useConfirm();
    const revoke = async (s: { id: number; name: string }) => {
        if (await confirm({ title: `Remove ${s.name}?`, description: 'The discount is removed from the student’s fees (invoices already generated are not changed).', confirmText: 'Remove', tone: 'danger' })) router.delete(`${fees}/students/${student.id}/scholarships/${s.id}`, { data: { reason: 'Removed from profile' }, preserveScroll: true });
    };
    const STATUS: Record<string, string> = { unpaid: 'Unpaid', partial: 'Partly paid', paid: 'Paid', cancelled: 'Cancelled' };
    return (
        <div className="mb-4 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4">
                <div><p className="text-small text-muted-foreground">Balance due</p><p className={cn('text-h2 font-semibold tabular-nums', ledger.balance > 0 ? 'text-destructive' : 'text-success')}>{formatMoney(ledger.balance)}</p></div>
                <div className="flex flex-wrap gap-2">
                    {ledger.can.message && ledger.balance > 0 && <Button variant="outline" onClick={() => setMsg(true)}><MessageCircle /> Fee message</Button>}
                    {ledger.can.generate && <Button variant="outline" asChild><Link href={`${fees}/generate?student=${student.id}`}>New invoice</Link></Button>}
                    {ledger.can.collect && ledger.balance > 0 && <Button asChild><Link href={`${fees}/collect?student=${student.id}`}><HandCoins /> Collect</Link></Button>}
                </div>
            </div>
            <SectionCard title="Invoices">
                {ledger.invoices.length === 0 ? <p className="text-small text-muted-foreground">No invoices yet.</p> : (
                    <ul className="divide-y text-small">
                        {ledger.invoices.map((i) => (
                            <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <Link href={`${fees}/invoices/${i.id}`} className="min-w-0 hover:underline"><span className="block font-medium">{i.title}</span><span className={cn('text-muted-foreground', i.overdue && 'text-destructive')}>{i.invoice_no} · due {formatDate(i.due_date)}</span></Link>
                                <span className="flex items-center gap-2"><span className="tabular-nums">{formatMoney(i.total)}</span>{i.balance > 0 && i.status !== 'cancelled' && <b className="tabular-nums">{formatMoney(i.balance)} due</b>}<StatusBadge status={i.overdue ? 'overdue' : i.status} label={i.overdue ? 'Overdue' : STATUS[i.status]} /></span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
            {ledger.payments.length > 0 && (
                <SectionCard title="Receipts">
                    <ul className="divide-y text-small">
                        {ledger.payments.map((p) => (
                            <li key={p.receipt_no} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span><b>{p.receipt_no}</b> · {formatDate(p.paid_on)} · {p.method}</span>
                                <span className="flex items-center gap-2"><span className={cn('tabular-nums', p.status === 'reversed' && 'text-muted-foreground line-through')}>{formatMoney(p.amount)}</span>{p.status === 'reversed' && <StatusBadge status="reversed" />}<Button size="icon-sm" variant="ghost" asChild><a href={`${fees}/receipts/${p.receipt_group}`} target="_blank" rel="noopener" aria-label="Print receipt"><Printer /></a></Button></span>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            {(ledger.scholarships.length > 0 || (ledger.can.scholarship && ledger.availableScholarships.length > 0)) && (
                <SectionCard title="Scholarships" actions={ledger.can.scholarship && ledger.availableScholarships.length > 0 && <Button size="sm" variant="outline" onClick={() => setGranting(true)}><Plus /> Grant</Button>}>
                    {ledger.scholarships.length === 0 ? <p className="text-small text-muted-foreground">None.</p> : (
                        <ul className="divide-y text-small">{ledger.scholarships.map((s) => <li key={s.id} className="flex items-center justify-between py-2"><span>{s.name} · {s.label}</span>{ledger.can.scholarship && <Button size="sm" variant="ghost" onClick={() => revoke(s)}>Remove</Button>}</li>)}</ul>
                    )}
                </SectionCard>
            )}
            {msg && <FeeMessageDialog open url={`${fees}/students/${student.id}/message`} name={student.name} onClose={() => setMsg(false)} />}
            <Dialog open={granting} onOpenChange={setGranting}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>Grant a scholarship</DialogTitle><DialogDescription>Sets the discount on {student.name}’s fees (recorded in fee history). It applies to invoices generated from now on.</DialogDescription></DialogHeader>
                    <form onSubmit={(e) => { e.preventDefault(); grant.post(`${fees}/students/${student.id}/scholarships`, { preserveScroll: true, onSuccess: () => setGranting(false) }); }} className="grid gap-3" noValidate>
                        <FormField label="Scholarship" htmlFor="sch" error={grant.errors.scholarship_id}><NativeSelect id="sch" value={grant.data.scholarship_id} onChange={(e) => grant.setData('scholarship_id', Number(e.target.value))}>{ledger.availableScholarships.map((s) => <option key={s.id} value={s.id}>{s.name} · {s.label}</option>)}</NativeSelect></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setGranting(false)}>Cancel</Button><Button type="submit" loading={grant.processing}>Grant</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

// ---------------------------------------------------------------- Attendance

function AttendanceTab({ data }: { data: Props['attendance'] }) {
    if (!data) return <EmptyState icon={CalendarCheck} title="Attendance is not available" description="Your plan or permissions do not include student attendance." />;
    const t = data.totals;
    if (t.total === 0) return <EmptyState icon={CalendarCheck} title="No attendance recorded yet" description={`Nothing has been marked for this student${data.session ? ` in session ${data.session}` : ''}.`} />;
    const STAT: Record<string, string> = { absent: 'Absent', leave: 'Leave', late: 'Late' };
    return (
        <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                {[['Attendance', t.percent !== null ? `${t.percent}%` : '—'], ['Present', t.present], ['Absent', t.absent], ['Late', t.late], ['Leave', t.leave]].map(([l, v]) => (
                    <div key={l} className="rounded-xl border bg-card p-3"><p className="text-small text-muted-foreground">{l}</p><p className={cn('text-h3 font-semibold tabular-nums', l === 'Attendance' && t.percent !== null && t.percent < 75 && 'text-destructive', l === 'Absent' && t.absent > 0 && 'text-destructive')}>{v}</p></div>
                ))}
            </div>
            <SectionCard title={`By month${data.session ? ` · ${data.session}` : ''}`} description="Present and late count as attended.">
                <ul className="divide-y">
                    {data.months.map((m) => (
                        <li key={m.month} className="grid grid-cols-[6rem_1fr_auto] items-center gap-3 py-2 text-small">
                            <span className="font-medium">{new Date(`${m.month}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' })}</span>
                            <span className="flex h-2 overflow-hidden rounded-full bg-muted">{(['present', 'late', 'leave', 'absent'] as const).map((k) => m[k] > 0 && <span key={k} className={{ present: 'bg-success', late: 'bg-warning', leave: 'bg-info', absent: 'bg-destructive' }[k]} style={{ width: `${(m[k] * 100) / m.total}%` }} />)}</span>
                            <span className="text-right tabular-nums"><b className={cn(m.percent !== null && m.percent < 75 && 'text-destructive')}>{m.percent ?? 0}%</b> <span className="text-muted-foreground">· {m.absent} A of {m.total}</span></span>
                        </li>
                    ))}
                </ul>
            </SectionCard>
            {data.recent.length > 0 && (
                <SectionCard title="Recent absences, leave and late">
                    <ul className="divide-y text-small">{data.recent.map((r) => <li key={r.date} className="flex justify-between gap-3 py-2"><span>{formatDate(r.date)}{r.remark ? <span className="text-muted-foreground"> · {r.remark}</span> : null}</span><span className={cn(r.status === 'absent' && 'font-medium text-destructive')}>{STAT[r.status]}</span></li>)}</ul>
                </SectionCard>
            )}
        </div>
    );
}

// ---------------------------------------------------------------- Family

function FamilyTab({ url, base, guardians, siblings, student, can }: { url: string; base: string; guardians: G[]; siblings: FamilyChild[]; student: Student; can: Props['can'] }) {
    const confirm = useConfirm();
    const [editing, setEditing] = useState<G | null>(null);
    const [linking, setLinking] = useState(false);

    const parentLogin = async (g: G) => {
        const kids = g.children;
        if (await confirm({ title: `Create a parent login for ${g.name}?`, description: `${g.name} will sign in with ${g.phone ?? 'their mobile number'} and see ${kids > 1 ? `all ${kids} children` : 'this child'}. A one-time password is shown once.`, confirmText: 'Create login' })) router.post(`${url}/guardians/${g.id}/login`, {}, { preserveScroll: true });
    };
    const resetParent = async (g: G) => {
        if (await confirm({ title: `Reset ${g.name}’s password?`, description: 'They get the school’s default password (or a new temporary one) and must choose their own at next sign-in. Their phone app is signed out.', confirmText: 'Reset password' })) router.post(`${url}/guardians/${g.id}/login/reset`, {}, { preserveScroll: true });
    };
    const unlink = async (g: G) => {
        if (await confirm({ title: `Remove ${g.name} from ${student.name}?`, description: 'The parent record stays for any brothers or sisters. Only this child is unlinked.', confirmText: 'Remove', tone: 'danger' })) router.delete(`${url}/guardians/${g.id}`, { preserveScroll: true });
    };

    return (
        <div className="space-y-4">
            <SectionCard title="Parents & guardians" description="Shared by brothers and sisters — a correction here shows on every sibling’s profile." actions={can.edit && <Button variant="outline" size="sm" onClick={() => setLinking(true)}><Link2 /> Link to existing family</Button>}>
                {guardians.length === 0 ? <p className="text-small text-muted-foreground">No parent or guardian is linked.</p> : (
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-3 md:grid-cols-2">
                        {guardians.map((g) => (
                            <div key={g.id} className="rounded-lg border p-4">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <p className="font-medium">{g.name}{g.is_primary && <span className="ml-2 inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary"><Star className="size-3" /> Main contact</span>}</p>
                                        <p className="text-small text-muted-foreground">{relationLabel(g)}{g.occupation ? ` · ${g.occupation}` : ''}</p>
                                    </div>
                                    {can.edit && (
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild><Button variant="ghost" size="icon-sm" aria-label={`Actions for ${g.name}`}><MoreHorizontal /></Button></DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem onSelect={() => setEditing(g)}><Pencil /> Edit details</DropdownMenuItem>
                                                {!g.is_primary && <DropdownMenuItem onSelect={() => router.post(`${url}/guardians/${g.id}/primary`, {}, { preserveScroll: true })}><Star /> Make main contact</DropdownMenuItem>}
                                                {can.logins && !g.has_login && <DropdownMenuItem onSelect={() => parentLogin(g)}><KeyRound /> Create parent login</DropdownMenuItem>}
                                                {can.resetLogins && g.has_login && <DropdownMenuItem onSelect={() => resetParent(g)}><KeyRound /> Reset parent password</DropdownMenuItem>}
                                                {guardians.length > 1 && <DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={() => unlink(g)}><UserMinus /> Remove from this student</DropdownMenuItem>}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    )}
                                </div>
                                <dl className="mt-3 grid gap-1 text-small">
                                    {g.phone && <div className="flex gap-2"><dt className="w-16 text-muted-foreground">Mobile</dt><dd><a className="inline-flex items-center gap-1 hover:underline" href={`tel:${g.phone.replace(/\s/g, '')}`}><Phone className="size-3.5" />{g.phone}</a></dd></div>}
                                    {g.alt_phone && <div className="flex gap-2"><dt className="w-16 text-muted-foreground">Other</dt><dd>{g.alt_phone}</dd></div>}
                                    {g.cnic && <div className="flex gap-2"><dt className="w-16 text-muted-foreground">CNIC</dt><dd>{fmtCnic(g.cnic)}</dd></div>}
                                    {g.email && <div className="flex gap-2"><dt className="w-16 text-muted-foreground">Email</dt><dd>{g.email}</dd></div>}
                                    <div className="flex gap-2"><dt className="w-16 text-muted-foreground">Login</dt><dd>{g.has_login ? 'Has a parent login (sees all their children)' : 'None'}</dd></div>
                                </dl>
                                {can.logins && !g.has_login && (g.phone || g.cnic) && (
                                    <div className="mt-3 flex flex-wrap items-center gap-2 rounded-lg bg-primary/5 p-2.5">
                                        <Button type="button" size="sm" onClick={() => parentLogin(g)}><KeyRound /> Create parent login</Button>
                                        <span className="text-xs text-muted-foreground">Signs in with {g.phone ? 'this mobile number' : 'this CNIC'} and sees attendance, fees and results of all their children.</span>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </SectionCard>

            <SectionCard title="Brothers & sisters" description="Students who share a parent or guardian with this student." actions={can.create && <Button size="sm" variant="outline" asChild><Link href={`${base}/create?sibling=${student.id}`}><Plus /> Admit sibling</Link></Button>}>
                {siblings.length === 0 ? (
                    <p className="text-small text-muted-foreground">No siblings found. If a brother or sister was admitted separately, use “Link to existing family”.</p>
                ) : (
                    <ul className="divide-y">
                        {siblings.map((s) => (
                            <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                <Link href={`${base}/${s.id}`} className="font-medium hover:underline">{s.name}</Link>
                                <span className="flex items-center gap-2 text-small text-muted-foreground">{s.admission_no}{s.class ? ` · ${s.class}` : ''}<StatusBadge status={s.status} label={STUDENT_STATUSES[s.status]} /></span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>

            {editing && <GuardianDialog url={url} guardian={editing} onClose={() => setEditing(null)} />}
            <LinkFamilyDialog open={linking} onClose={() => setLinking(false)} url={url} base={base} studentId={student.id} />
        </div>
    );
}

function GuardianDialog({ url, guardian, onClose }: { url: string; guardian: G; onClose: () => void }) {
    const form = useForm({ name: guardian.name, relation_detail: guardian.relation_detail ?? '', phone: guardian.phone ?? '', alt_phone: guardian.alt_phone ?? '', cnic: fmtCnic(guardian.cnic), email: guardian.email ?? '', occupation: guardian.occupation ?? '', address: guardian.address ?? '' });
    const save = (e: FormEvent) => { e.preventDefault(); form.put(`${url}/guardians/${guardian.id}`, { preserveScroll: true, onSuccess: onClose }); };
    const f = (k: keyof typeof form.data, label: string, extra: Record<string, unknown> = {}) => <FormField label={label} htmlFor={`gd_${k}`} error={form.errors[k]}><Input id={`gd_${k}`} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} {...extra} /></FormField>;
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader><DialogTitle>Edit {relationLabel(guardian).toLowerCase()}</DialogTitle><DialogDescription>{guardian.children > 1 ? `Saved for all ${guardian.children} children of ${guardian.name}.` : 'Saved on this parent’s record.'}</DialogDescription></DialogHeader>
                <form onSubmit={save} className="grid gap-3 sm:grid-cols-2" noValidate>
                    {f('name', 'Name')}
                    {guardian.relation === 'guardian' ? f('relation_detail', 'Relation to child') : f('occupation', 'Occupation')}
                    {f('phone', 'Mobile', { type: 'tel', inputMode: 'tel' })}
                    {f('alt_phone', 'Other mobile', { type: 'tel', inputMode: 'tel' })}
                    {f('cnic', 'CNIC', { inputMode: 'numeric' })}
                    {f('email', 'Email', { type: 'email' })}
                    <DialogFooter className="sm:col-span-2"><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function LinkFamilyDialog({ open, onClose, url, base, studentId }: { open: boolean; onClose: () => void; url: string; base: string; studentId: number }) {
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Family[] | null>(null);
    const [busy, setBusy] = useState(false);
    const search = (e: FormEvent) => {
        e.preventDefault();
        if (q.trim().length < 3) return;
        setBusy(true);
        fetch(`${base}/family-search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).then((j) => setResults((j.families ?? []).filter((f: Family) => !f.children.some((c) => c.id === studentId)))).finally(() => setBusy(false));
    };
    const link = (f: Family) => router.post(`${url}/family/link`, { guardian_ids: f.guardian_ids }, { preserveScroll: true, onSuccess: () => { onClose(); setResults(null); setQ(''); } });
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader><DialogTitle>Link to an existing family</DialogTitle><DialogDescription>For a brother or sister admitted separately. This student will share that family’s parents; a duplicate parent record on this student is replaced.</DialogDescription></DialogHeader>
                <form onSubmit={search} className="flex gap-2"><Input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Parent mobile, CNIC or name, or sibling’s name" aria-label="Search families" /><Button type="submit" loading={busy}>Search</Button></form>
                {results && results.length === 0 && <p className="text-small text-muted-foreground">No other family found.</p>}
                {results && results.length > 0 && (
                    <ul className="max-h-80 divide-y overflow-y-auto rounded-lg border">
                        {results.map((f, i) => (
                            <li key={i} className="flex items-center justify-between gap-3 p-3">
                                <div className="min-w-0"><p className="font-medium">{f.guardians.map((g) => g.name).join(' & ')}</p><p className="text-small text-muted-foreground">{f.children.map((c) => c.name).join(', ')}</p></div>
                                <Button size="sm" onClick={() => link(f)}>Link</Button>
                            </li>
                        ))}
                    </ul>
                )}
            </DialogContent>
        </Dialog>
    );
}

// ---------------------------------------------------------------- Fees

function FeesTab({ url, fees, heads, history, canEdit }: { url: string; fees: Fee[]; heads: FeeHeadOption[]; history: FeeHist[]; canEdit: boolean }) {
    const [editing, setEditing] = useState<Fee | 'new' | null>(null);
    const [stopping, setStopping] = useState<Fee | null>(null);
    const stopForm = useForm({ reason: '' });
    const monthly = fees.filter((f) => f.frequency === 'monthly').reduce((s, f) => s + f.net, 0);
    const unused = heads.filter((h) => !fees.some((f) => f.fee_head_id === h.id));
    const stop = (e: FormEvent) => {
        e.preventDefault();
        if (stopping) stopForm.delete(`${url}/fees/${stopping.id}`, { preserveScroll: true, onSuccess: () => { stopForm.reset(); setStopping(null); } });
    };
    return (
        <div className="space-y-4">
            <SectionCard title="This student’s fees" description="The student’s own fee. Changing the class fee structure does not change it." actions={canEdit && unused.length > 0 && <Button size="sm" variant="outline" onClick={() => setEditing('new')}><Plus /> Add fee</Button>}>
                {fees.length === 0 ? <p className="text-small text-muted-foreground">No fees set for this student.</p> : (
                    <div className="overflow-x-auto"><table className="w-full text-small">
                        <thead className="text-left text-muted-foreground"><tr><th className="py-2 font-medium">Fee</th><th className="py-2 text-right font-medium">Amount</th><th className="py-2 font-medium">Discount</th><th className="py-2 text-right font-medium">Payable</th><th /></tr></thead>
                        <tbody className="divide-y">
                            {fees.map((f) => (
                                <tr key={f.id}>
                                    <td className="py-2.5"><span className="font-medium">{f.head}</span><span className="block text-muted-foreground">{humanize(f.frequency)}{f.effective_from ? ` · from ${formatDate(f.effective_from)}` : ''}</span></td>
                                    <td className="py-2.5 text-right tabular-nums">{formatMoney(f.amount)}</td>
                                    <td className="py-2.5">{f.discount ? <span>{f.discount}{f.discount_reason ? <span className="block text-muted-foreground">{f.discount_reason}</span> : null}</span> : '—'}</td>
                                    <td className="py-2.5 text-right font-medium tabular-nums">{formatMoney(f.net)}</td>
                                    <td className="py-2.5 text-right">{canEdit && <div className="flex justify-end gap-1"><Button variant="ghost" size="icon-sm" onClick={() => setEditing(f)} aria-label={`Change ${f.head}`}><Pencil /></Button><Button variant="ghost" size="icon-sm" onClick={() => setStopping(f)} aria-label={`Stop ${f.head}`}><Trash2 /></Button></div>}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table></div>
                )}
                {monthly > 0 && <p className="mt-3 text-right text-small">Monthly total: <b className="tabular-nums">{formatMoney(monthly)}</b></p>}
                <p className="mt-3 text-small text-muted-foreground">Invoices, payments and receipts are added with the Fee collection module.</p>
            </SectionCard>
            {history.length > 0 && (
                <SectionCard title="Fee change history" description="Every change, with who made it and why. This list cannot be edited.">
                    <ul className="divide-y">
                        {history.map((h) => (
                            <li key={h.id} className="py-2.5 text-small">
                                <p><span className="font-medium">{h.head}</span>: {h.old_amount === null ? 'set to' : <>{formatMoney(h.old_amount)}{h.old_discount ? ` (${h.old_discount})` : ''} →</>} <b>{formatMoney(h.new_amount)}</b>{h.new_discount ? ` (${h.new_discount})` : ''}</p>
                                <p className="text-muted-foreground">{h.reason} · from {formatDate(h.effective_from)} · {h.by ?? 'System'}, {formatDate(h.created_at)}</p>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            <Dialog open={stopping !== null} onOpenChange={(o) => !o && setStopping(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>Stop charging {stopping?.head}?</DialogTitle><DialogDescription>The student will no longer be charged this fee. The change and your reason are kept in the fee history.</DialogDescription></DialogHeader>
                    <form onSubmit={stop} className="grid gap-3" noValidate>
                        <FormField label="Reason" htmlFor="stop_reason" error={stopForm.errors.reason} required><Input id="stop_reason" value={stopForm.data.reason} onChange={(e) => stopForm.setData('reason', e.target.value)} placeholder="e.g. Uses own transport now" /></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setStopping(null)}>Cancel</Button><Button type="submit" variant="destructive" loading={stopForm.processing}>Stop charging</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            {editing && <FeeDialog url={url} fee={editing === 'new' ? null : editing} heads={editing === 'new' ? unused : heads} onClose={() => setEditing(null)} />}
        </div>
    );
}

function FeeDialog({ url, fee, heads, onClose }: { url: string; fee: Fee | null; heads: FeeHeadOption[]; onClose: () => void }) {
    const form = useForm({ fee_head_id: fee?.fee_head_id ?? heads[0]?.id ?? 0, amount: fee ? String(fee.amount) : '', discount_type: fee?.discount_type ?? 'none', discount_value: fee && fee.discount_type !== 'none' ? String(fee.discount_value) : '', discount_reason: fee?.discount_reason ?? '', effective_from: today(), reason: '' });
    const save = (e: FormEvent) => { e.preventDefault(); form.transform((d) => ({ ...d, discount_value: d.discount_value || 0 })); form.put(`${url}/fees`, { preserveScroll: true, onSuccess: onClose }); };
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader><DialogTitle>{fee ? `Change ${fee.head}` : 'Add a fee'}</DialogTitle><DialogDescription>Applies from the date you choose. The old amount and your reason are kept in the history.</DialogDescription></DialogHeader>
                <form onSubmit={save} className="grid gap-3" noValidate>
                    {!fee && <FormField label="Fee" htmlFor="fd_head" error={form.errors.fee_head_id}><NativeSelect id="fd_head" value={form.data.fee_head_id} onChange={(e) => form.setData('fee_head_id', Number(e.target.value))}>{heads.map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}</NativeSelect></FormField>}
                    <FormField label="Amount (Rs)" htmlFor="fd_amount" error={form.errors.amount} required><Input id="fd_amount" type="number" min={0} value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></FormField>
                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="Discount" htmlFor="fd_dt"><NativeSelect id="fd_dt" value={form.data.discount_type} onChange={(e) => form.setData('discount_type', e.target.value as Fee['discount_type'])}><option value="none">None</option><option value="percent">Percent</option><option value="fixed">Fixed (Rs)</option></NativeSelect></FormField>
                        {form.data.discount_type !== 'none' && <FormField label={form.data.discount_type === 'percent' ? 'Percent' : 'Rs off'} htmlFor="fd_dv" error={form.errors.discount_value}><Input id="fd_dv" type="number" min={0} value={form.data.discount_value} onChange={(e) => form.setData('discount_value', e.target.value)} /></FormField>}
                    </div>
                    {form.data.discount_type !== 'none' && <FormField label="Discount reason" htmlFor="fd_dr" error={form.errors.discount_reason}><Input id="fd_dr" placeholder="e.g. Sibling discount" value={form.data.discount_reason} onChange={(e) => form.setData('discount_reason', e.target.value)} /></FormField>}
                    <FormField label="Effective from" htmlFor="fd_eff" error={form.errors.effective_from} required><Input id="fd_eff" type="date" value={form.data.effective_from} onChange={(e) => form.setData('effective_from', e.target.value)} /></FormField>
                    <FormField label="Reason for change" htmlFor="fd_reason" error={form.errors.reason} required><Input id="fd_reason" placeholder="e.g. Annual increase, financial hardship" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></FormField>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

// ---------------------------------------------------------------- Documents

function DocumentsTab({ url, documents, types, canEdit }: { url: string; documents: Doc[]; types: Record<string, string>; canEdit: boolean }) {
    const confirm = useConfirm();
    const form = useForm({ title: '', type: 'b_form', file: null as File | null });
    const [open, setOpen] = useState(false);
    const upload = (e: FormEvent) => { e.preventDefault(); form.post(`${url}/documents`, { preserveScroll: true, forceFormData: true, onSuccess: () => { form.reset(); setOpen(false); } }); };
    const remove = async (d: Doc) => { if (await confirm({ title: `Delete “${d.title}”?`, confirmText: 'Delete', tone: 'danger' })) router.delete(`${url}/documents/${d.id}`, { preserveScroll: true }); };
    return (
        <SectionCard title="Documents" description="B-Form, previous results, leaving certificate and other papers (PDF or photo, up to 5 MB)." actions={canEdit && <Button size="sm" onClick={() => setOpen(true)}><Upload /> Upload</Button>}>
            {documents.length === 0 ? <p className="text-small text-muted-foreground">No documents uploaded.</p> : (
                <ul className="divide-y">
                    {documents.map((d) => (
                        <li key={d.id} className="flex items-center justify-between gap-3 py-2.5">
                            <span className="flex min-w-0 items-center gap-3"><FileText className="size-5 shrink-0 text-muted-foreground" /><span className="min-w-0"><span className="block truncate font-medium">{d.title}</span><span className="text-small text-muted-foreground">{types[d.type] ?? d.type} · {formatDate(d.created_at)}{d.size ? ` · ${Math.max(1, Math.round(d.size / 1024))} KB` : ''}</span></span></span>
                            <span className="flex gap-1">{d.url && <Button variant="ghost" size="icon-sm" asChild><a href={d.url} target="_blank" rel="noopener" aria-label={`Open ${d.title}`}><Download /></a></Button>}{canEdit && <Button variant="ghost" size="icon-sm" onClick={() => remove(d)} aria-label={`Delete ${d.title}`}><Trash2 /></Button>}</span>
                        </li>
                    ))}
                </ul>
            )}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader><DialogTitle>Upload document</DialogTitle></DialogHeader>
                    <form onSubmit={upload} className="grid gap-3" noValidate>
                        <FormField label="Type" htmlFor="doc_type" error={form.errors.type}><NativeSelect id="doc_type" value={form.data.type} onChange={(e) => { form.setData((d) => ({ ...d, type: e.target.value, title: d.title || types[e.target.value] })); }}>{Object.entries(types).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                        <FormField label="Title" htmlFor="doc_title" error={form.errors.title} required><Input id="doc_title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} placeholder={types[form.data.type]} /></FormField>
                        <FormField label="File" htmlFor="doc_file" error={form.errors.file} required><FilePicker id="doc_file" accept=".pdf,image/*" files={form.data.file ? [form.data.file] : []} onFilesChange={(fs) => { const f = fs[0] ?? null; form.setData((d) => ({ ...d, file: f, title: d.title || (f ? types[d.type] : d.title) })); }} /></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setOpen(false)}>Cancel</Button><Button type="submit" loading={form.processing} disabled={!form.data.file}>Upload</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </SectionCard>
    );
}

// ---------------------------------------------------------------- Dialogs

function StatusDialog({ url, action, onClose, name, branches }: { url: string; action: StatusAction | null; onClose: () => void; name: string; branches: Props['transferBranches'] }) {
    const form = useForm({ reason: '', date: today(), school: '', branch_id: '' as number | '', class_id: '' as number | '', section_id: '' as number | '' });
    const text = action ? ACTION_TEXT[action] : null;
    const branch = branches.find((b) => b.id === form.data.branch_id);
    const cls = branch?.classes.find((c) => c.id === form.data.class_id);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ action, reason: d.reason, date: d.date, school: d.school || null, section_id: d.section_id || null }));
        form.post(`${url}/status`, { preserveScroll: true, onSuccess: () => { form.reset(); onClose(); } });
    };
    return (
        <Dialog open={action !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader><DialogTitle>{text?.title}: {name}</DialogTitle><DialogDescription>{text?.help}</DialogDescription></DialogHeader>
                <form onSubmit={submit} className="grid gap-3" noValidate>
                    {action === 'transfer_out' && <FormField label="New school" htmlFor="st_school" error={form.errors.school} required><Input id="st_school" value={form.data.school} onChange={(e) => form.setData('school', e.target.value)} /></FormField>}
                    {action === 'transfer_branch' && (
                        <>
                            <FormField label="Branch" htmlFor="st_branch" required><NativeSelect id="st_branch" value={form.data.branch_id} onChange={(e) => form.setData((d) => ({ ...d, branch_id: e.target.value ? Number(e.target.value) : '', class_id: '', section_id: '' }))}><option value="">Choose branch</option>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</NativeSelect></FormField>
                            <div className="grid grid-cols-2 gap-3">
                                <FormField label="Class" htmlFor="st_class" required><NativeSelect id="st_class" disabled={!branch} value={form.data.class_id} onChange={(e) => { const c = branch?.classes.find((x) => x.id === Number(e.target.value)); form.setData((d) => ({ ...d, class_id: c?.id ?? '', section_id: c && c.sections.length === 1 ? c.sections[0].id : '' })); }}><option value="">—</option>{branch?.classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                                <FormField label="Section" htmlFor="st_section" error={form.errors.section_id} required><NativeSelect id="st_section" disabled={!cls} value={form.data.section_id} onChange={(e) => form.setData('section_id', e.target.value ? Number(e.target.value) : '')}><option value="">—</option>{cls?.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                            </div>
                        </>
                    )}
                    <FormField label="Date" htmlFor="st_date" error={form.errors.date} required><Input id="st_date" type="date" max={today()} value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} /></FormField>
                    <FormField label="Reason" htmlFor="st_reason" error={form.errors.reason ?? (form.errors as Record<string, string>).action} required><Textarea id="st_reason" className="min-h-16" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="Kept in the student’s history" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" variant={action === 'reactivate' ? 'default' : 'destructive'} loading={form.processing}>{text?.button}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ReadmitDialog({ open, onClose, url, base, student, info, classes }: { open: boolean; onClose: () => void; url: string; base: string; student: Student; info: ReadmitInfo; classes: ClassOption[] }) {
    // The last class, when it is one of this branch's.
    const lastClass = classes.find((c) => c.id === info.last?.class_id);
    const lastSection = lastClass?.sections.find((s) => s.id === info.last?.section_id);
    const form = useForm({ number: info.suggested, class_id: (lastClass?.id ?? '') as number | '', section_id: (lastSection?.id ?? '') as number | '', roll_no: '' as number | '', date: today(), reason: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const cls = classes.find((c) => c.id === form.data.class_id);
    const [nextRoll, setNextRoll] = useState<number | null>(null);
    const isNew = form.data.number === 'new';
    const keepsRoll = !isNew && !!info.last?.this_session && info.last.section_id === form.data.section_id && info.last.roll_no !== null;

    useEffect(() => {
        if (!open || !form.data.section_id) return setNextRoll(null);
        const abort = new AbortController();
        fetch(`${base}/next-roll?section=${form.data.section_id}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: abort.signal })
            .then((r) => r.json()).then((j: { roll_no: number | null }) => setNextRoll(j.roll_no)).catch(() => undefined);
        return () => abort.abort();
    }, [open, base, form.data.section_id]);

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ number: d.number, section_id: d.section_id || null, roll_no: d.roll_no || null, date: d.date, reason: d.reason }));
        form.post(`${url}/readmit`, { preserveScroll: true, onSuccess: onClose });
    };
    const options = [
        { value: 'same' as const, title: `Same admission number: ${student.admission_no}`, text: `Back soon (within ${info.limit} days).` },
        { value: 'new' as const, title: 'New admission number', text: `Back after a long time. ${student.admission_no} stays in the history.` },
    ];

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[92dvh] overflow-y-auto sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{info.left ? 'Re-admit' : 'Choose a class for'} {student.name}</DialogTitle>
                    <DialogDescription>{info.left && info.left_on ? `Left on ${formatDate(info.left_on)}${info.days !== null ? ` (${info.days} ${info.days === 1 ? 'day' : 'days'} ago)` : ''}${info.last ? `, from ${info.last.label}` : ''}.` : 'He or she was not on any class list.'}</DialogDescription>
                </DialogHeader>
                <form onSubmit={save} className="grid gap-3" noValidate>
                    {info.owes && <p className="rounded-lg border border-warning/40 bg-warning/10 p-3 text-small"><b>{info.balance !== null ? `Old unpaid fee: ${formatMoney(info.balance)}.` : 'An old fee is still unpaid.'}</b> It stays in the fee history. If they pay it, receive it under Collect fee.</p>}
                    {info.left && (
                        <div role="radiogroup" aria-label="Admission number" className="grid gap-2">
                            {options.map((o) => (
                                <label key={o.value} className={cn('flex cursor-pointer gap-3 rounded-lg border p-3 text-small', form.data.number === o.value && 'border-primary bg-primary/5')}>
                                    <input type="radio" name="number" value={o.value} checked={form.data.number === o.value} onChange={() => form.setData('number', o.value)} className="mt-0.5 size-4 shrink-0 accent-primary" />
                                    <span className="min-w-0"><span className="block font-medium break-words">{o.title}</span><span className="text-muted-foreground">{o.text}</span></span>
                                </label>
                            ))}
                        </div>
                    )}
                    <div className="grid grid-cols-2 items-start gap-3">
                        <FormField label="Class" htmlFor="ra_class" required><NativeSelect id="ra_class" value={form.data.class_id} onChange={(e) => { const c = classes.find((x) => x.id === Number(e.target.value)); form.setData((d) => ({ ...d, class_id: c?.id ?? '', section_id: c && c.sections.length === 1 ? c.sections[0].id : '', roll_no: '' })); }}><option value="">—</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                        <FormField label="Section" htmlFor="ra_section" error={errors.section_id} required><NativeSelect id="ra_section" disabled={!cls} value={form.data.section_id} onChange={(e) => form.setData((d) => ({ ...d, section_id: e.target.value ? Number(e.target.value) : '', roll_no: '' }))}><option value="">—</option>{cls?.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                        <FormField label="Roll no." htmlFor="ra_roll" error={errors.roll_no} hint={keepsRoll ? `Empty: the old one, ${info.last?.roll_no}` : nextRoll ? `Empty: the next one, ${nextRoll}` : 'Empty: automatic'}><Input id="ra_roll" type="number" min={1} value={form.data.roll_no} onChange={(e) => form.setData('roll_no', e.target.value ? Number(e.target.value) : '')} /></FormField>
                        <FormField label="Date" htmlFor="ra_date" error={errors.date} required><Input id="ra_date" type="date" min={info.left_on ?? undefined} max={today()} value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} /></FormField>
                    </div>
                    <FormField label="Reason" htmlFor="ra_reason" error={errors.reason ?? errors.student ?? errors.students} required><Input id="ra_reason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="e.g. Family moved back" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>{info.left ? 'Re-admit' : 'Save class'}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ChangeClassDialog({ open, onClose, url, base, classes, current }: { open: boolean; onClose: () => void; url: string; base: string; classes: ClassOption[]; current: NonNullable<Props['current']> }) {
    const form = useForm({ class_id: current.class_id as number | '', section_id: current.section_id as number | '', roll_no: (current.roll_no ?? '') as number | '' });
    const cls = classes.find((c) => c.id === form.data.class_id);
    const pickSection = (id: number | '') => {
        form.setData('section_id', id);
        if (id && id !== current.section_id) fetch(`${base}/next-roll?section=${id}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).then((j) => form.setData((d) => ({ ...d, section_id: id, roll_no: j.roll_no ?? '' }))).catch(() => undefined);
    };
    const save = (e: FormEvent) => { e.preventDefault(); form.transform((d) => ({ section_id: d.section_id, roll_no: d.roll_no || null })); form.post(`${url}/class`, { preserveScroll: true, onSuccess: onClose }); };
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader><DialogTitle>Change class, section or roll no.</DialogTitle><DialogDescription>For corrections during {current.session}. To move students up at the end of the year, use Promotion.</DialogDescription></DialogHeader>
                <form onSubmit={save} className="grid gap-3" noValidate>
                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="Class" htmlFor="cc_class"><NativeSelect id="cc_class" value={form.data.class_id} onChange={(e) => { const c = classes.find((x) => x.id === Number(e.target.value)); form.setData('class_id', c?.id ?? ''); pickSection(c && c.sections.length === 1 ? c.sections[0].id : ''); }}>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                        <FormField label="Section" htmlFor="cc_section" error={form.errors.section_id}><NativeSelect id="cc_section" value={form.data.section_id} onChange={(e) => pickSection(e.target.value ? Number(e.target.value) : '')}><option value="">—</option>{cls?.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</NativeSelect></FormField>
                    </div>
                    <FormField label="Roll no." htmlFor="cc_roll" error={form.errors.roll_no} hint="Leave empty for the next free number"><Input id="cc_roll" type="number" min={1} value={form.data.roll_no} onChange={(e) => form.setData('roll_no', e.target.value ? Number(e.target.value) : '')} /></FormField>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing} disabled={!form.data.section_id}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function DeleteDialog({ open, onClose, url, student }: { open: boolean; onClose: () => void; url: string; student: Student }) {
    const form = useForm({ confirm: '' });
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader><DialogTitle>Delete {student.name}’s record?</DialogTitle><DialogDescription>Only for a record added by mistake. If the student left, use Withdraw instead — that keeps their history. Type the admission number <b>{student.admission_no}</b> to confirm.</DialogDescription></DialogHeader>
                <form onSubmit={(e) => { e.preventDefault(); form.delete(url); }} className="grid gap-3" noValidate>
                    <FormField label="Admission number" htmlFor="del_confirm" error={form.errors.confirm}><Input id="del_confirm" autoComplete="off" value={form.data.confirm} onChange={(e) => form.setData('confirm', e.target.value)} /></FormField>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" variant="destructive" loading={form.processing} disabled={form.data.confirm !== student.admission_no}>Delete</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
