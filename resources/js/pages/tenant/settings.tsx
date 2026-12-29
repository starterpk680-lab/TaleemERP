import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Lock, Plus, Trash2 } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { Switch } from '@/components/ui/switch';
import { useHashTab } from '@/hooks/use-hash-tab';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Settings = {
    academic: { working_days: number[]; school_starts: string; school_ends: string; week_starts: number };
    payroll: { absent_deduction: boolean; deduct_on: 'basic' | 'gross'; day_basis: 'month_days' | 'working_days' | 'thirty'; late_as_absent: number };
    students: { admission_prefix: string; require_b_form: boolean; require_photo: boolean; readmit_days: number };
    receipts: { prefix: string; footer: string; paper_size: 'a4' | 'a5' | 'thermal'; show_balance: boolean };
    fees: { due_day: number; late_fee_type: 'none' | 'fixed' | 'per_day'; late_fee_amount: number; late_fee_max: number; grace_days: number; invoice_prefix: string; expense_approval: boolean; message_template: string };
    grading: { pass_percentage: number; scale: { grade: string; min: number }[]; fail_rule: 'any_subject' | 'percentage'; position_pass_only: boolean; reexam_max_subjects: number };
    locking: Record<'student_attendance' | 'staff_attendance' | 'exam_marks' | 'homework' | 'diary', 'open' | 'same_day' | 'on_save'>;
    attendance: { allow_late: boolean; notify_absent: boolean; mode: 'daily' | 'period' | 'both'; auto_absent_students: boolean; auto_absent_staff: boolean; auto_absent_at: string; auto_absent_since: string | null };
    chat: { enabled: boolean; parent_scope: 'all' | 'class_teacher'; parents_can_start: boolean; admin_can_read: boolean; quiet_hours: boolean; quiet_from: string; quiet_to: string };
    reminders: { evening: boolean; evening_time: string; morning: boolean; morning_time: string; teachers: boolean };
    notifications: { sms_enabled: boolean; whatsapp_enabled: boolean; fee_reminders: boolean; fee_reminder_day: number; sms_language: 'en' | 'ur'; result_sms: boolean; result_sms_delay: number };
};
/** The short name in front of admission numbers. old = numbers were given before a prefix of their own was chosen. */
type AdmissionPrefix = { code: string; prefix: string; chosen: boolean; locked: boolean; old: string | null };
type Props = {
    profile: { name: string; type: string; email: string | null; phone: string | null; city: string | null; address: string | null; logo: string | null; slug: string };
    settings: Settings;
    admissionPrefix: AdmissionPrefix;
    types: Record<string, string>;
    days: Record<string, string>;
    canEdit: boolean;
    canEditAttendance?: boolean;
    reminderRuns: { kind: 'evening' | 'morning'; for_date: string; sent: number; ran_at: string | null }[];
};

type GroupForm<T> = { data: T; setData: <F extends keyof T>(key: F, value: T[F]) => void; errors: Record<string, string>; processing: boolean; put: (url: string, options?: object) => void };

function useGroup<K extends keyof Settings>(slug: string, group: K, initial: Settings[K]) {
    const form = useForm(initial as never) as unknown as GroupForm<Settings[K]>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(tenantUrl(slug, `settings/${group}`), { preserveScroll: true });
    };
    return { form, submit };
}

function Toggle({ label, hint, checked, onChange, disabled }: { label: string; hint?: string; checked: boolean; onChange: (v: boolean) => void; disabled?: boolean }) {
    return (
        <label className={cn('flex items-center justify-between gap-4 rounded-lg border p-3 text-small', disabled && 'opacity-60')}>
            <span><span className="font-medium">{label}</span>{hint && <span className="block text-muted-foreground">{hint}</span>}</span>
            <Switch checked={checked} onCheckedChange={onChange} disabled={disabled} />
        </label>
    );
}

const SETTINGS_TABS = ['profile', 'academic', 'students', 'receipts', 'fees', 'payroll', 'grading', 'attendance', 'locking', 'notifications', 'chat'] as const satisfies readonly string[];

function Save({ processing, canEdit }: { processing: boolean; canEdit: boolean }): ReactNode {
    return canEdit ? <div className="flex justify-end pt-2"><Button type="submit" loading={processing}>Save</Button></div> : null;
}

/** Set once: correctable until the first student has a number, then only shown. */
function AdmissionPrefixCard({ slug, value, canEdit }: { slug: string; value: AdmissionPrefix; canEdit: boolean }) {
    const form = useForm({ code: value.code });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(tenantUrl(slug, 'settings/admission-prefix'), { preserveScroll: true });
    };
    const code = form.data.code || value.code;

    return (
        <SectionCard title="Admission numbers" description="Your school's short name in front of every admission number. No other school can have the same one.">
            {value.locked ? (
                <div className="flex items-center gap-3 rounded-lg border bg-muted/40 p-3">
                    <Lock className="size-4 shrink-0 text-muted-foreground" />
                    <p className="text-small"><span className="font-mono font-semibold">{value.prefix}</span> is set for your school. It cannot be changed, because students already have numbers with it.</p>
                </div>
            ) : (
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <fieldset disabled={!canEdit}>
                        <FormField
                            label="Short name"
                            htmlFor="st_p"
                            error={form.errors.code}
                            className="sm:max-w-md"
                            hint={<>{value.old ? 'New numbers will start with' : 'New students get'} <span className="font-mono text-foreground">{value.old ? `${code}-` : `${code}-00001`}</span>. {value.old ? `Until you save, they start with ${value.old}, as now. Old numbers do not change.` : value.chosen ? 'You can still correct it until the first student is admitted.' : 'Suggested from your school\'s name. You can change it.'}</>}
                        >
                            <Input id="st_p" className="max-w-40 font-mono uppercase" value={form.data.code} maxLength={6} autoCapitalize="characters" autoCorrect="off" spellCheck={false} onChange={(e) => form.setData('code', e.target.value.toUpperCase().replace(/[^A-Z]/g, ''))} />
                        </FormField>
                    </fieldset>
                    <p className="rounded-lg border border-warning/40 bg-warning/10 p-3 text-small">This is set only once. After the first student gets a number with it, nobody can change it.</p>
                    {canEdit && <div className="flex justify-end"><Button type="submit" loading={form.processing}>{value.chosen ? 'Save correction' : 'Set this short name'}</Button></div>}
                </form>
            )}
        </SectionCard>
    );
}

export default function InstitutionSettings({ profile, settings, admissionPrefix, types, days, canEdit, canEditAttendance = false, reminderRuns = [] }: Props) {
    useBreadcrumbs([{ title: 'Institution' }, { title: 'Settings' }]);
    const { tenant } = usePage().props;
    const slug = tenant?.slug ?? profile.slug;

    const prof = useForm({ name: profile.name, type: profile.type, email: profile.email ?? '', phone: profile.phone ?? '', city: profile.city ?? '', address: profile.address ?? '' });
    const academic = useGroup(slug, 'academic', settings.academic);
    const students = useGroup(slug, 'students', settings.students);
    const payroll = useGroup(slug, 'payroll', settings.payroll);
    const receipts = useGroup(slug, 'receipts', settings.receipts);
    const fees = useGroup(slug, 'fees', settings.fees);
    const grading = useGroup(slug, 'grading', settings.grading);
    const attendance = useGroup(slug, 'attendance', settings.attendance);
    const locking = useGroup(slug, 'locking', settings.locking);
    const notifications = useGroup(slug, 'notifications', settings.notifications);
    const reminders = useGroup(slug, 'reminders', settings.reminders);
    const chat = useGroup(slug, 'chat', settings.chat);
    const err = (f: { errors: Record<string, string> }, k: string) => f.errors[k];
    const [tab, setTab] = useHashTab(SETTINGS_TABS, 'profile');

    return (
        <>
            <Head title="Settings" />
            <div className="space-y-6">
                <PageHeader title="Institution settings" description={canEdit ? 'These settings apply to your whole institution.' : 'You can view these settings. Ask an administrator to change them.'} />
                <Tabs value={tab} onValueChange={setTab}>
                    <TabsList className="h-auto flex-wrap justify-start">
                        {SETTINGS_TABS.map((t) => (
                            <TabsTrigger key={t} value={t} className="capitalize">{t === 'academic' ? 'School day' : t === 'locking' ? 'Record locking' : t}</TabsTrigger>
                        ))}
                    </TabsList>

                    <TabsContent value="profile">
                        <SectionCard title="Profile" description="Shown on receipts, report cards, timetables and your sign-in page.">
                            <form onSubmit={(e) => { e.preventDefault(); prof.put(tenantUrl(slug, 'settings/profile'), { preserveScroll: true }); }} className="grid gap-4" noValidate>
                                <fieldset disabled={!canEdit} className="grid gap-4 sm:grid-cols-2">
                                    <FormField label="Institution name" htmlFor="s_name" error={prof.errors.name} required><Input id="s_name" value={prof.data.name} onChange={(e) => prof.setData('name', e.target.value)} /></FormField>
                                    <FormField label="Type" htmlFor="s_type" error={prof.errors.type}>
                                        <NativeSelect id="s_type" value={prof.data.type} onChange={(e) => prof.setData('type', e.target.value)}>{Object.entries(types).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect>
                                    </FormField>
                                    <FormField label="Phone" htmlFor="s_phone" error={prof.errors.phone} hint="03XX XXXXXXX or +92 3XX XXXXXXX"><Input id="s_phone" type="tel" value={prof.data.phone} onChange={(e) => prof.setData('phone', e.target.value)} /></FormField>
                                    <FormField label="Email" htmlFor="s_email" error={prof.errors.email}><Input id="s_email" type="email" value={prof.data.email} onChange={(e) => prof.setData('email', e.target.value)} /></FormField>
                                    <FormField label="City" htmlFor="s_city" error={prof.errors.city}><Input id="s_city" value={prof.data.city} onChange={(e) => prof.setData('city', e.target.value)} /></FormField>
                                    <FormField label="Address" htmlFor="s_addr" error={prof.errors.address} className="sm:col-span-2"><Textarea id="s_addr" value={prof.data.address} onChange={(e) => prof.setData('address', e.target.value)} className="min-h-16" /></FormField>
                                </fieldset>
                                <div className="flex items-center justify-between gap-3">
                                    <Link href={tenantUrl(slug, 'settings/branding')} className="flex items-center gap-3 text-small text-primary hover:underline">
                                        {profile.logo ? <img src={profile.logo} alt="" className="size-9 rounded-lg border bg-white object-contain" /> : null} Change logo
                                    </Link>
                                    {canEdit && <Button type="submit" loading={prof.processing}>Save</Button>}
                                </div>
                            </form>
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="academic">
                        <SectionCard title="School day" description="Working days are used by the timetable and attendance.">
                            <form onSubmit={academic.submit} className="grid gap-5" noValidate>
                                <fieldset disabled={!canEdit} className="grid gap-5">
                                    <div>
                                        <p className="mb-2 text-small font-medium">Working days</p>
                                        <div className="flex flex-wrap gap-2">
                                            {Object.entries(days).map(([d, label]) => {
                                                const on = academic.form.data.working_days.includes(Number(d));
                                                return (
                                                    <button key={d} type="button" aria-pressed={on} onClick={() => academic.form.setData('working_days', on ? academic.form.data.working_days.filter((x) => x !== Number(d)) : [...academic.form.data.working_days, Number(d)])} className={cn('h-10 w-14 rounded-lg border text-small font-medium transition-colors', on ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted')}>
                                                        {label}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                        {err(academic.form, 'working_days') && <p className="mt-1 text-small text-destructive">{err(academic.form, 'working_days')}</p>}
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-3">
                                        <FormField label="School starts" htmlFor="a_s" error={err(academic.form, 'school_starts')}><Input id="a_s" type="time" value={academic.form.data.school_starts} onChange={(e) => academic.form.setData('school_starts', e.target.value)} /></FormField>
                                        <FormField label="School ends" htmlFor="a_e" error={err(academic.form, 'school_ends')}><Input id="a_e" type="time" value={academic.form.data.school_ends} onChange={(e) => academic.form.setData('school_ends', e.target.value)} /></FormField>
                                        <FormField label="Week starts on" htmlFor="a_w">
                                            <NativeSelect id="a_w" value={String(academic.form.data.week_starts)} onChange={(e) => academic.form.setData('week_starts', Number(e.target.value))}><option value="1">Monday</option><option value="6">Saturday</option><option value="7">Sunday</option></NativeSelect>
                                        </FormField>
                                    </div>
                                </fieldset>
                                <Save processing={academic.form.processing} canEdit={canEdit} />
                            </form>
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="receipts">
                        <SectionCard title="Fee receipts" description="Used when fee collection starts (Fees module).">
                            <form onSubmit={receipts.submit} className="grid gap-4" noValidate>
                                <fieldset disabled={!canEdit} className="grid gap-4 sm:grid-cols-2">
                                    <FormField label="Receipt number prefix" htmlFor="r_p" error={err(receipts.form, 'prefix')} hint={`Receipts will look like ${receipts.form.data.prefix}00001`}><Input id="r_p" value={receipts.form.data.prefix} onChange={(e) => receipts.form.setData('prefix', e.target.value.toUpperCase())} /></FormField>
                                    <FormField label="Paper size" htmlFor="r_s" error={err(receipts.form, 'paper_size')}>
                                        <NativeSelect id="r_s" value={receipts.form.data.paper_size} onChange={(e) => receipts.form.setData('paper_size', e.target.value as Settings['receipts']['paper_size'])}><option value="a4">A4</option><option value="a5">A5 (half page)</option><option value="thermal">Thermal (80 mm)</option></NativeSelect>
                                    </FormField>
                                    <FormField label="Footer text" htmlFor="r_f" error={err(receipts.form, 'footer')} className="sm:col-span-2"><Textarea id="r_f" value={receipts.form.data.footer} maxLength={300} onChange={(e) => receipts.form.setData('footer', e.target.value)} className="min-h-16" /></FormField>
                                    <div className="sm:col-span-2"><Toggle label="Show remaining balance on receipts" checked={receipts.form.data.show_balance} onChange={(v) => receipts.form.setData('show_balance', v)} /></div>
                                </fieldset>
                                <Save processing={receipts.form.processing} canEdit={canEdit} />
                            </form>
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="students" className="space-y-6">
                        <AdmissionPrefixCard slug={slug} value={admissionPrefix} canEdit={canEdit} />
                        <SectionCard title="Admissions" description="What the admission form requires.">
                            <form onSubmit={students.submit} className="grid gap-4" noValidate>
                                <fieldset disabled={!canEdit} className="grid gap-4">
                                    <FormField label="Same admission number if a student comes back within" htmlFor="st_back" error={err(students.form, 'readmit_days')} hint="Days after leaving. Later than this, Re-admit suggests a new admission number." className="sm:max-w-md">
                                        <Input id="st_back" type="number" min={0} max={365} className="max-w-28" value={students.form.data.readmit_days} onChange={(e) => students.form.setData('readmit_days', Number(e.target.value))} />
                                    </FormField>
                                    <Toggle label="B-Form number is required" hint="Turn on if every student must give a B-Form / Form-B number at admission." checked={students.form.data.require_b_form} onChange={(v) => students.form.setData('require_b_form', v)} />
                                    <Toggle label="Photo is required" hint="The admission form will not save without a photo." checked={students.form.data.require_photo} onChange={(v) => students.form.setData('require_photo', v)} />
                                </fieldset>
                                <Save processing={students.form.processing} canEdit={canEdit} />
                            </form>
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="fees">
                        <SectionCard title="Fee rules" description="Defaults for monthly fees. Each student's own fee is set on their profile.">
                            <form onSubmit={fees.submit} className="grid gap-4" noValidate>
                                <fieldset disabled={!canEdit} className="grid gap-4 sm:grid-cols-2">
                                    <FormField label="Monthly due day" htmlFor="f_d" error={err(fees.form, 'due_day')} hint="Fees are due on this day each month (1–28)."><Input id="f_d" type="number" min={1} max={28} value={fees.form.data.due_day} onChange={(e) => fees.form.setData('due_day', Number(e.target.value))} /></FormField>
                                    <FormField label="Late fee" htmlFor="f_t" error={err(fees.form, 'late_fee_type')}>
                                        <NativeSelect id="f_t" value={fees.form.data.late_fee_type} onChange={(e) => fees.form.setData('late_fee_type', e.target.value as Settings['fees']['late_fee_type'])}><option value="none">No late fee</option><option value="fixed">Fixed amount once</option><option value="per_day">Amount per day late</option></NativeSelect>
                                    </FormField>
                                    {fees.form.data.late_fee_type !== 'none' && (
                                        <>
                                            <FormField label={fees.form.data.late_fee_type === 'fixed' ? 'Late fee (PKR)' : 'Per day (PKR)'} htmlFor="f_a" error={err(fees.form, 'late_fee_amount')}><Input id="f_a" type="number" min={0} value={fees.form.data.late_fee_amount} onChange={(e) => fees.form.setData('late_fee_amount', Number(e.target.value))} /></FormField>
                                            {fees.form.data.late_fee_type === 'per_day' && <FormField label="Maximum late fee (PKR, 0 = no limit)" htmlFor="f_m" error={err(fees.form, 'late_fee_max')}><Input id="f_m" type="number" min={0} value={fees.form.data.late_fee_max} onChange={(e) => fees.form.setData('late_fee_max', Number(e.target.value))} /></FormField>}
                                            <FormField label="Grace days after due date" htmlFor="f_g" error={err(fees.form, 'grace_days')} hint="Late fee starts after these days. Applied every night."><Input id="f_g" type="number" min={0} max={60} value={fees.form.data.grace_days} onChange={(e) => fees.form.setData('grace_days', Number(e.target.value))} /></FormField>
                                        </>
                                    )}
                                    <FormField label="Invoice number prefix" htmlFor="f_ip" error={err(fees.form, 'invoice_prefix')} hint={`Invoices look like ${fees.form.data.invoice_prefix}000001`}><Input id="f_ip" maxLength={10} value={fees.form.data.invoice_prefix} onChange={(e) => fees.form.setData('invoice_prefix', e.target.value.toUpperCase())} /></FormField>
                                    <div className="sm:col-span-2"><Toggle label="Expenses need approval" hint="Expenses added by staff without “Approve expenses” wait for approval before they count in the cashbook." checked={fees.form.data.expense_approval} onChange={(v) => fees.form.setData('expense_approval', v)} /></div>
                                    <FormField label="Fee reminder message" htmlFor="f_msg" error={err(fees.form, 'message_template')} className="sm:col-span-2" hint="Used by the “Fee message” button (WhatsApp / copy). Placeholders: {guardian} {student} {class} {months} {amount} {due_date} {school} {school_phone} {admission_no}">
                                        <Textarea id="f_msg" className="min-h-24" value={fees.form.data.message_template} onChange={(e) => fees.form.setData('message_template', e.target.value)} />
                                    </FormField>
                                </fieldset>
                                <Save processing={fees.form.processing} canEdit={canEdit} />
                            </form>
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="grading">
                        <SectionCard title="Default grading" description="Used for results and report cards. Grades are matched from the top: a student gets the first grade whose minimum they reach.">
                            <form onSubmit={grading.submit} className="grid gap-4" noValidate>
                                <fieldset disabled={!canEdit} className="grid gap-4">
                                    <FormField label="Pass percentage" htmlFor="g_p" error={err(grading.form, 'pass_percentage')} className="max-w-48"><Input id="g_p" type="number" min={1} max={100} value={grading.form.data.pass_percentage} onChange={(e) => grading.form.setData('pass_percentage', Number(e.target.value))} /></FormField>
                                    <FormField label="A student fails when" htmlFor="g_fr" error={err(grading.form, 'fail_rule')} className="max-w-md">
                                        <NativeSelect id="g_fr" value={grading.form.data.fail_rule} onChange={(e) => grading.form.setData('fail_rule', e.target.value as 'any_subject' | 'percentage')}>
                                            <option value="any_subject">They fail any subject, or the overall percentage is below the pass mark</option>
                                            <option value="percentage">Only the overall percentage is below the pass mark</option>
                                        </NativeSelect>
                                    </FormField>
                                    <FormField label="Re-exam after the final exam" htmlFor="g_re" error={err(grading.form, 'reexam_max_subjects')} className="max-w-md" hint="A second chance (supplementary) in the failed subjects only. Until it is decided, Promotion leaves these students where they are.">
                                        <NativeSelect id="g_re" value={grading.form.data.reexam_max_subjects} onChange={(e) => grading.form.setData('reexam_max_subjects', Number(e.target.value))}>
                                            <option value={0}>No, we do not hold a re-exam</option>
                                            {[1, 2, 3, 4, 5, 6, 7, 8, 9, 10].map((n) => <option key={n} value={n}>Yes, for students who failed {n === 1 ? '1 subject' : `up to ${n} subjects`}</option>)}
                                        </NativeSelect>
                                    </FormField>
                                    <Toggle label="Positions only for students who pass" hint="When off, failing students also get a class position." checked={grading.form.data.position_pass_only} onChange={(v) => grading.form.setData('position_pass_only', v)} disabled={!canEdit} />
                                    <div className="overflow-hidden rounded-lg border">
                                        <div className="grid grid-cols-[1fr_1fr_auto] gap-2 bg-muted/60 px-3 py-2 text-small font-medium"><span>Grade</span><span>Minimum %</span><span className="w-9" /></div>
                                        {grading.form.data.scale.map((row, i) => (
                                            <div key={i} className="grid grid-cols-[1fr_1fr_auto] items-center gap-2 border-t px-3 py-2">
                                                <Input aria-label={`Grade ${i + 1}`} value={row.grade} maxLength={5} onChange={(e) => grading.form.setData('scale', grading.form.data.scale.map((r, j) => (j === i ? { ...r, grade: e.target.value } : r)))} />
                                                <Input aria-label={`Minimum for grade ${i + 1}`} type="number" min={0} max={100} value={row.min} onChange={(e) => grading.form.setData('scale', grading.form.data.scale.map((r, j) => (j === i ? { ...r, min: Number(e.target.value) } : r)))} />
                                                <Button type="button" variant="ghost" size="icon" aria-label="Remove grade" disabled={grading.form.data.scale.length <= 2} onClick={() => grading.form.setData('scale', grading.form.data.scale.filter((_, j) => j !== i))}><Trash2 /></Button>
                                            </div>
                                        ))}
                                    </div>
                                    {Object.entries(grading.form.errors).filter(([k]) => k.startsWith('scale')).slice(0, 1).map(([k, v]) => <p key={k} className="text-small text-destructive">{v}</p>)}
                                    {canEdit && grading.form.data.scale.length < 15 && <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => grading.form.setData('scale', [...grading.form.data.scale, { grade: '', min: 0 }])}><Plus /> Add grade</Button>}
                                </fieldset>
                                <Save processing={grading.form.processing} canEdit={canEdit} />
                            </form>
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="payroll">
                        <SectionCard title="Payroll rules" description={settings.attendance.auto_absent_staff ? "Used when you prepare payroll. Staff not marked by the end of a working day are marked absent automatically (Attendance tab), so those days are deducted too." : "Used when you prepare payroll. Only days marked in staff attendance are deducted. Unmarked days are not, unless “Staff: mark unmarked staff absent” is on in the Attendance tab."}>
                            <form onSubmit={payroll.submit} className="grid gap-4" noValidate>
                                <fieldset disabled={!canEdit} className="grid gap-4 sm:grid-cols-2">
                                    <div className="sm:col-span-2"><Toggle label="Deduct salary for absent days" hint="Absent, half days (½), unpaid leave and — if set below — late marks." checked={payroll.form.data.absent_deduction} onChange={(v) => payroll.form.setData('absent_deduction', v)} /></div>
                                    {payroll.form.data.absent_deduction && (
                                        <>
                                            <FormField label="One day’s pay is" htmlFor="p_on" error={err(payroll.form, 'deduct_on')}><NativeSelect id="p_on" value={payroll.form.data.deduct_on} onChange={(e) => payroll.form.setData('deduct_on', e.target.value as 'basic' | 'gross')}><option value="basic">Basic salary ÷ days</option><option value="gross">Gross salary (with allowances) ÷ days</option></NativeSelect></FormField>
                                            <FormField label="Divide by" htmlFor="p_basis" error={err(payroll.form, 'day_basis')}><NativeSelect id="p_basis" value={payroll.form.data.day_basis} onChange={(e) => payroll.form.setData('day_basis', e.target.value as 'month_days')}><option value="month_days">Days in the month (28–31)</option><option value="thirty">30 days</option><option value="working_days">Working days in the month</option></NativeSelect></FormField>
                                            <FormField label="Late marks that count as one absent day" htmlFor="p_late" error={err(payroll.form, 'late_as_absent')} hint="0 = late marks are not deducted"><Input id="p_late" type="number" min={0} max={10} value={payroll.form.data.late_as_absent} onChange={(e) => payroll.form.setData('late_as_absent', Number(e.target.value))} /></FormField>
                                        </>
                                    )}
                                </fieldset>
                                <Save processing={payroll.form.processing} canEdit={canEdit} />
                            </form>
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="attendance">
                        <SectionCard title="Attendance">
                            <form onSubmit={attendance.submit} className="grid gap-3" noValidate>
                                <fieldset disabled={!canEditAttendance} className="grid gap-2">
                                    <legend className="mb-1 text-small font-medium">How is student attendance taken?</legend>
                                    {([
                                        ['daily', 'Once a day (overall)', 'The class teacher marks one register each morning.'],
                                        ['period', 'In every period (teacher-wise)', 'Each subject teacher marks their own period from the timetable. The day’s register is filled in automatically: present if the student was in any period.'],
                                        ['both', 'Both', 'The class teacher marks the day’s register and subject teachers mark their periods. Shows students who came to school but missed a class.'],
                                    ] as const).map(([v, l, h]) => (
                                        <label key={v} className={cn('flex cursor-pointer gap-3 rounded-lg border p-3 text-small', attendance.form.data.mode === v && 'border-primary bg-primary/5')}>
                                            <input type="radio" name="att_mode" className="mt-1 accent-[var(--color-primary)]" checked={attendance.form.data.mode === v} onChange={() => attendance.form.setData('mode', v)} />
                                            <span><span className="font-medium">{l}</span><span className="block text-muted-foreground">{h}</span></span>
                                        </label>
                                    ))}
                                    {attendance.form.data.mode !== 'daily' && <p className="text-xs text-muted-foreground">Period attendance needs the timetable (Academics → Timetable) with a teacher for each period.</p>}
                                </fieldset>
                                <Toggle disabled={!canEditAttendance} label="Allow “Late” as a status" checked={attendance.form.data.allow_late} onChange={(v) => attendance.form.setData('allow_late', v)} />
                                <Toggle disabled={!canEditAttendance} label="Message guardians when a student is absent" hint="Sends the “Absent alert” SMS template to the parent when attendance is saved on the day. Needs SMS switched on (Notifications) and a working SMS gateway (Communication → SMS settings)." checked={attendance.form.data.notify_absent} onChange={(v) => attendance.form.setData('notify_absent', v)} />
                                <fieldset disabled={!canEditAttendance} className="mt-2 grid gap-3 rounded-lg border border-dashed p-3">
                                    <legend className="px-1 text-small font-medium">Days nobody marked</legend>
                                    <p className="text-small text-muted-foreground">If a register is not taken by the time below on a working day, everyone in it is marked <strong>absent</strong> (“Not marked (absent automatically)”). Holidays in the Calendar, days off, staff on approved leave and people who had not joined yet are skipped. No absence SMS is sent for these, and they can be corrected like any other attendance. Counting starts from the day you switch this on.</p>
                                    <Toggle disabled={!canEditAttendance} label="Students: mark unmarked registers absent" hint="Every student of a section whose register was not taken that day." checked={attendance.form.data.auto_absent_students} onChange={(v) => attendance.form.setData('auto_absent_students', v)} />
                                    <Toggle disabled={!canEditAttendance} label="Staff: mark unmarked staff absent" hint="Affects salary: with “Deduct salary for absent days” on (Payroll tab), these days are deducted." checked={attendance.form.data.auto_absent_staff} onChange={(v) => attendance.form.setData('auto_absent_staff', v)} />
                                    {(attendance.form.data.auto_absent_students || attendance.form.data.auto_absent_staff) && (
                                        <FormField label="Mark absent at" htmlFor="att_at" hint="Choose a time after school, when attendance should be done." error={err(attendance.form, 'auto_absent_at')}>
                                            <Input id="att_at" type="time" className="max-w-40" value={attendance.form.data.auto_absent_at} onChange={(e) => attendance.form.setData('auto_absent_at', e.target.value)} />
                                        </FormField>
                                    )}
                                    {settings.attendance.auto_absent_since && <p className="text-xs text-muted-foreground">On since {formatDate(settings.attendance.auto_absent_since)}.</p>}
                                </fieldset>
                                {!canEditAttendance && <p className="text-small text-muted-foreground">Only the school admin can change attendance rules.</p>}
                                <Save processing={attendance.form.processing} canEdit={canEditAttendance} />
                            </form>
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="locking">
                        <SectionCard title="Record locking" description="Choose when saved records become read-only. A locked record can still be corrected by the principal or the school admin, always with a reason that is kept in the audit log.">
                            <form onSubmit={locking.submit} className="grid gap-3" noValidate>
                                <fieldset disabled={!canEditAttendance} className="grid gap-3">
                                    {([
                                        ['student_attendance', 'Student attendance', 'The daily register (website and app). Period attendance can always be changed only on the same day.'],
                                        ['staff_attendance', 'Staff attendance', 'Affects salary deductions.'],
                                        ['exam_marks', 'Exam marks', 'Before results are published. After publishing, marks are always locked and only the principal corrects them.'],
                                        ['homework', 'Homework', 'Editing or deleting homework after it is set.'],
                                        ['diary', 'Diary', 'Counts from when parents could see it. Drafts can always be changed.'],
                                    ] as const).map(([k, l, h]) => (
                                        <div key={k} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-[minmax(0,1fr)_16rem] sm:items-center">
                                            <div><p className="text-small font-medium">{l}</p><p className="text-small text-muted-foreground">{h}</p></div>
                                            <NativeSelect aria-label={l} value={locking.form.data[k]} onChange={(e) => locking.form.setData(k, e.target.value as 'open')}>
                                                <option value="open">Always editable</option>
                                                <option value="same_day">Editable the same day only</option>
                                                <option value="on_save">Read-only after saving</option>
                                            </NativeSelect>
                                        </div>
                                    ))}
                                </fieldset>
                                <p className="text-xs text-muted-foreground">“Read-only after saving” leaves 10 minutes to fix a typing mistake. “Same day” means until midnight (Pakistan time) of the day it was saved.</p>
                                {!canEditAttendance && <p className="text-small text-muted-foreground">Only the school admin can change record locking.</p>}
                                <Save processing={locking.form.processing} canEdit={canEditAttendance} />
                            </form>
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="chat">
                        <SectionCard title="Parent–teacher chat" description="Parents and teachers message each other on the website and in the TaleemERP app. Free — no SMS.">
                            <form onSubmit={chat.submit} className="grid gap-3" noValidate>
                                <Toggle disabled={!canEdit} label="Chat is on" hint="When off, nobody can see, read or send chats — not even old ones. Switch on again and everything comes back." checked={chat.form.data.enabled} onChange={(v) => chat.form.setData('enabled', v)} />
                                <fieldset disabled={!canEdit || !chat.form.data.enabled} className={cn('grid gap-3', !chat.form.data.enabled && 'opacity-60')}>
                                    <p className="text-small font-medium">Parents can message</p>
                                    {([
                                        ['all', 'All of their child’s teachers', 'The class teacher and every subject teacher of the child’s class.'],
                                        ['class_teacher', 'Only the class teacher', 'Subject teachers do not get messages from parents.'],
                                    ] as const).map(([v, l, h]) => (
                                        <label key={v} className={cn('flex cursor-pointer gap-3 rounded-lg border p-3 text-small', chat.form.data.parent_scope === v && 'border-primary bg-primary/5')}>
                                            <input type="radio" name="chat_scope" className="mt-1 accent-[var(--color-primary)]" checked={chat.form.data.parent_scope === v} onChange={() => chat.form.setData('parent_scope', v)} />
                                            <span><span className="font-medium">{l}</span><span className="block text-muted-foreground">{h}</span></span>
                                        </label>
                                    ))}
                                    <Toggle label="Parents can start a chat" hint="Off: only teachers start a chat; parents can reply." checked={chat.form.data.parents_can_start} onChange={(v) => chat.form.setData('parents_can_start', v)} />
                                    <Toggle label="Owner and principal can read all chats" hint="For safety and complaints. Parents and teachers see a note that the school can read chats." checked={chat.form.data.admin_can_read} onChange={(v) => chat.form.setData('admin_can_read', v)} />
                                    <div className="grid gap-3 sm:grid-cols-[1fr_8rem_8rem] sm:items-end">
                                        <Toggle label="Quiet hours" hint="Messages still arrive, but phones are not buzzed." checked={chat.form.data.quiet_hours} onChange={(v) => chat.form.setData('quiet_hours', v)} />
                                        <FormField label="From" htmlFor="c_qf" error={err(chat.form, 'quiet_from')}><Input id="c_qf" type="time" disabled={!chat.form.data.quiet_hours} value={chat.form.data.quiet_from} onChange={(e) => chat.form.setData('quiet_from', e.target.value)} /></FormField>
                                        <FormField label="To" htmlFor="c_qt" error={err(chat.form, 'quiet_to')}><Input id="c_qt" type="time" disabled={!chat.form.data.quiet_hours} value={chat.form.data.quiet_to} onChange={(e) => chat.form.setData('quiet_to', e.target.value)} /></FormField>
                                    </div>
                                    <p className="text-xs text-muted-foreground">Teachers need the “Chat with parents of own classes” permission (on by default for Teacher and Class Teacher). Parents need a portal login.</p>
                                </fieldset>
                                <Save processing={chat.form.processing} canEdit={canEdit} />
                            </form>
                        </SectionCard>
                    </TabsContent>

                    <TabsContent value="notifications" className="space-y-6">
                        <SectionCard title="Homework reminders" description="Sent to the TaleemERP app (and the bell on the website). Free — no SMS. Only unfinished homework is mentioned, and nothing is sent when there is none or the next day is not a working day.">
                            <form onSubmit={reminders.submit} className="grid gap-3" noValidate>
                                <div className="grid gap-3 sm:grid-cols-[1fr_9rem] sm:items-center">
                                    <Toggle disabled={!canEdit} label="Evening reminder" hint="Parents and students: homework due tomorrow, and work returned for correction." checked={reminders.form.data.evening} onChange={(v) => reminders.form.setData('evening', v)} />
                                    <FormField label="Time" htmlFor="r_et" error={err(reminders.form, 'evening_time')}><Input id="r_et" type="time" min="15:00" max="23:00" disabled={!canEdit || !reminders.form.data.evening} value={reminders.form.data.evening_time} onChange={(e) => reminders.form.setData('evening_time', e.target.value)} /></FormField>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-[1fr_9rem] sm:items-center">
                                    <Toggle disabled={!canEdit} label="Morning reminder" hint="Homework due today that is not handed in yet." checked={reminders.form.data.morning} onChange={(v) => reminders.form.setData('morning', v)} />
                                    <FormField label="Time" htmlFor="r_mt" error={err(reminders.form, 'morning_time')}><Input id="r_mt" type="time" min="04:00" max="09:00" disabled={!canEdit || !reminders.form.data.morning} value={reminders.form.data.morning_time} onChange={(e) => reminders.form.setData('morning_time', e.target.value)} /></FormField>
                                </div>
                                <Toggle disabled={!canEdit} label="Remind teachers to check hand-ins" hint="With the evening reminder: how many handed-in homework are waiting for them." checked={reminders.form.data.teachers} onChange={(v) => reminders.form.setData('teachers', v)} />
                                <p className="text-xs text-muted-foreground">Times are Pakistan time. Each parent can switch reminders off in their own account or app.</p>
                                {reminderRuns.length > 0 && (
                                    <div className="rounded-lg border p-3 text-small">
                                        <p className="mb-1 font-medium">Recent reminders</p>
                                        <ul className="space-y-0.5 text-muted-foreground">
                                            {reminderRuns.map((r) => <li key={`${r.kind}-${r.for_date}`}>{r.kind === 'evening' ? 'Evening' : 'Morning'} · homework due {r.for_date} · {r.sent} {r.sent === 1 ? 'person' : 'people'}</li>)}
                                        </ul>
                                    </div>
                                )}
                                <Save processing={reminders.form.processing} canEdit={canEdit} />
                            </form>
                        </SectionCard>
                        <SectionCard title="Notifications" description="Automatic SMS go out only when SMS is switched on here and a gateway works in Communication → SMS settings. Texts come from Communication → Message templates.">
                            <form onSubmit={notifications.submit} className="grid gap-3" noValidate>
                                <Toggle disabled={!canEdit} label="SMS messages" hint="Fee reminders, absence alerts and notices by SMS." checked={notifications.form.data.sms_enabled} onChange={(v) => notifications.form.setData('sms_enabled', v)} />
                                <Toggle disabled label="Automatic WhatsApp messages" hint="Not available yet. WhatsApp click-to-send works from Send messages." checked={false} onChange={() => undefined} />
                                <Toggle disabled={!canEdit} label="Monthly fee reminders by SMS" hint="Once a month, parents with fees past the due date get the “Fee reminder” template (one SMS per family)." checked={notifications.form.data.fee_reminders} onChange={(v) => notifications.form.setData('fee_reminders', v)} />
                                <Toggle disabled={!canEdit} label="Exam results by SMS" hint="After you publish results, each parent gets their child's result: marks, percentage, grade, and position for the top 3. One SMS per child, worded by result (top position, passed, did not pass)." checked={notifications.form.data.result_sms} onChange={(v) => notifications.form.setData('result_sms', v)} />
                                {notifications.form.data.result_sms && (
                                    <FormField label="Send result SMS" htmlFor="n_rdelay" hint="Waiting gives time to unpublish if something is wrong. It is sent by the server, so nobody needs to keep the website open.">
                                        <NativeSelect id="n_rdelay" disabled={!canEdit} value={notifications.form.data.result_sms_delay} onChange={(e) => notifications.form.setData('result_sms_delay', Number(e.target.value))}>
                                            <option value={0}>Straight away after publishing</option><option value={15}>15 minutes after publishing</option><option value={30}>30 minutes after publishing</option><option value={60}>1 hour after publishing</option><option value={120}>2 hours after publishing</option><option value={240}>4 hours after publishing</option>
                                        </NativeSelect>
                                    </FormField>
                                )}
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField label="Reminder day of the month" htmlFor="n_day" error={err(notifications.form, 'fee_reminder_day')}><Input id="n_day" type="number" min={1} max={28} disabled={!canEdit} value={notifications.form.data.fee_reminder_day} onChange={(e) => notifications.form.setData('fee_reminder_day', Number(e.target.value))} /></FormField>
                                    <FormField label="Language of automatic SMS" htmlFor="n_lang"><NativeSelect id="n_lang" disabled={!canEdit} value={notifications.form.data.sms_language} onChange={(e) => notifications.form.setData('sms_language', e.target.value as 'en' | 'ur')}><option value="en">English</option><option value="ur">Urdu (costs about twice as much)</option></NativeSelect></FormField>
                                </div>
                                <Save processing={notifications.form.processing} canEdit={canEdit} />
                            </form>
                        </SectionCard>
                    </TabsContent>
                </Tabs>
            </div>
        </>
    );
}
