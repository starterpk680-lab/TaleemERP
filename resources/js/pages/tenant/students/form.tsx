import { localToday } from '@/lib/dates';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, Link2, Search, Users, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { SuggestInput } from '@/components/form/suggest-input';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { PhotoPicker } from '@/components/students/photo-cropper';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { UsageMeter } from '@/components/usage-meter';
import { useCan } from '@/hooks/use-can';
import { formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import { BLOOD_GROUPS, fmtCnic, GENDERS, relationLabel, RELIGIONS, STUDENT_STATUSES, type ClassOption, type Family, type FamilyGuardian, type FeeHeadOption, type Usage } from '@/types/students';

type Person = { name: string; phone: string; cnic: string; occupation: string; not_available: boolean };
type GuardianP = { name: string; relation_detail: string; phone: string; cnic: string; occupation: string };
type FeeRow = { fee_head_id: number; charge: boolean; amount: string; discount_type: 'none' | 'percent' | 'fixed'; discount_value: string; discount_reason: string };
type StudentProp = {
    id: number; admission_no: string; name: string; gender: string; b_form_no: string | null; religion: string | null; blood_group: string | null; email: string | null; address: string | null; city: string | null;
    previous_school: string | null; emergency_contact_name: string | null; emergency_contact_phone: string; medical_notes: string | null; phone: string; date_of_birth: string | null; admission_date: string; photo: string | null;
    father: Person; mother: Person; guardian: GuardianP | null; primary_contact: string | null; family_guardian_ids: number[];
};
type Props = {
    student: StudentProp | null; session: { id: number; name: string } | null; classes: ClassOption[]; feeHeads: FeeHeadOption[]; classDefaults: Record<string, Record<string, number>>;
    family: Family | null; settings: { admission_prefix: string; require_b_form: boolean; require_photo: boolean }; admissionPrefix?: { chosen: boolean; old: string | null }; usage: Usage | null; canSeeMedical: boolean;
};

const blankPerson: Person = { name: '', phone: '', cnic: '', occupation: '', not_available: false };
const blankGuardian: GuardianP = { name: '', relation_detail: '', phone: '', cnic: '', occupation: '' };
const today = localToday;
const net = (r: FeeRow) => {
    const a = Number(r.amount) || 0;
    const v = Number(r.discount_value) || 0;
    return Math.max(0, r.discount_type === 'percent' ? a - (a * Math.min(v, 100)) / 100 : r.discount_type === 'fixed' ? a - v : a);
};

export default function StudentForm({ student, session, classes, feeHeads, classDefaults, family: initialFamily, settings, admissionPrefix, usage, canSeeMedical }: Props) {
    const editing = student !== null;
    const slug = usePage().props.tenant?.slug ?? '';
    const can = useCan();
    const base = tenantUrl(slug, 'students');
    useBreadcrumbs([{ title: 'Students', href: base }, { title: editing ? student.name : 'New admission' }]);

    const [family, setFamily] = useState<Family | null>(initialFamily);
    const [photo, setPhoto] = useState<string | null>(student?.photo ?? null);
    const [hasGuardian, setHasGuardian] = useState<boolean>(!!student?.guardian || !!initialFamily?.guardians.some((g) => g.relation === 'guardian'));
    const [roll, setRoll] = useState<{ roll_no: number | null; strength: number | null; capacity: number | null } | null>(null);
    const [classId, setClassId] = useState<number | null>(null);

    const fromFamily = (f: Family | null) => {
        const by = (rel: string) => f?.guardians.find((g) => g.relation === rel);
        const p = (g?: FamilyGuardian): Person => (g ? { name: g.name, phone: g.phone ?? '', cnic: fmtCnic(g.cnic), occupation: g.occupation ?? '', not_available: false } : { ...blankPerson });
        const g = by('guardian');
        return { father: p(by('father')), mother: p(by('mother')), guardian: g ? { name: g.name, relation_detail: g.relation_detail ?? '', phone: g.phone ?? '', cnic: fmtCnic(g.cnic), occupation: g.occupation ?? '' } : { ...blankGuardian }, family_guardian_ids: f?.guardian_ids ?? [] };
    };

    const form = useForm({
        name: student?.name ?? '', gender: student?.gender ?? '', date_of_birth: student?.date_of_birth ?? '', b_form_no: fmtCnic(student?.b_form_no), religion: student?.religion ?? 'Islam', blood_group: student?.blood_group ?? '',
        phone: student?.phone ?? '', email: student?.email ?? '', previous_school: student?.previous_school ?? '', admission_date: student?.admission_date ?? today(), admission_no: '',
        address: student?.address ?? initialFamily?.address ?? '', city: student?.city ?? initialFamily?.city ?? '',
        emergency_contact_name: student?.emergency_contact_name ?? '', emergency_contact_phone: student?.emergency_contact_phone ?? '', medical_notes: student?.medical_notes ?? '',
        ...(editing ? { father: student.father, mother: student.mother, guardian: student.guardian ?? { ...blankGuardian }, family_guardian_ids: student.family_guardian_ids } : fromFamily(initialFamily)),
        primary_contact: student?.primary_contact ?? '',
        session_id: session?.id ?? null, section_id: '' as number | '', roll_no: '' as number | '',
        fees: [] as FeeRow[],
        photo: null as File | null,
        add_another: false, add_sibling: false,
    });
    const { data, setData, errors } = form;
    const err = errors as Record<string, string | undefined>;

    // Placement: class → section → next roll number.
    const cls = classes.find((c) => c.id === classId);
    useEffect(() => {
        if (!data.section_id) return setRoll(null);
        let live = true;
        fetch(`${base}/next-roll?section=${data.section_id}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => r.json())
            .then((j) => { if (live) { setRoll(j); setData('roll_no', j.roll_no ?? ''); } })
            .catch(() => undefined);
        return () => { live = false; };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data.section_id]);

    // Fees: pre-fill from the class defaults whenever the class changes.
    useEffect(() => {
        if (editing || feeHeads.length === 0) return;
        const defaults = (classId && classDefaults[String(classId)]) || {};
        setData('fees', feeHeads.map((h) => {
            const amount = defaults[String(h.id)];
            return { fee_head_id: h.id, charge: amount !== undefined && amount > 0, amount: amount !== undefined ? String(amount) : '', discount_type: 'none', discount_value: '', discount_reason: '' };
        }));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [classId]);

    const needsGuardian = data.father.not_available || data.mother.not_available;
    const showGuardian = needsGuardian || hasGuardian;
    const monthlyTotal = useMemo(() => data.fees.filter((f) => f.charge && feeHeads.find((h) => h.id === f.fee_head_id)?.frequency === 'monthly').reduce((s, f) => s + net(f), 0), [data.fees, feeHeads]);
    const atLimit = usage && usage.limit !== null && usage.used >= usage.limit;

    const pickFamily = (f: Family | null) => {
        setFamily(f);
        const v = fromFamily(f);
        setData((d) => ({ ...d, ...v, address: f ? (d.address || f.address || '') : d.address, city: f ? (d.city || f.city || '') : d.city }));
        setHasGuardian(!!f?.guardians.some((g) => g.relation === 'guardian'));
    };

    const lastMode = useRef<'view' | 'another' | 'sibling'>('view');
    const submit = (e: FormEvent | null, mode: 'view' | 'another' | 'sibling' = 'view', confirmDuplicate = false) => {
        e?.preventDefault();
        lastMode.current = mode;
        form.transform((d) => ({
            ...d,
            confirm_duplicate: confirmDuplicate || undefined,
            add_another: mode !== 'view', add_sibling: mode === 'sibling',
            guardian: showGuardian ? d.guardian : { ...blankGuardian },
            fees: d.fees.filter((f) => f.charge).map(({ charge: _c, ...f }) => ({ ...f, amount: f.amount || 0, discount_value: f.discount_value || 0 })),
            primary_contact: d.primary_contact || null,
            date_of_birth: d.date_of_birth || null,
            ...(editing ? { session_id: undefined, section_id: undefined, roll_no: undefined, fees: undefined, admission_no: undefined, photo: undefined, add_another: undefined, add_sibling: undefined } : {}),
        }));
        const opts = { preserveScroll: true, onError: showFirstProblem };
        editing ? form.put(`${base}/${student.id}`, opts) : form.post(base, opts);
    };

    // The message at the top first, else the first marked field. (Not .text-destructive alone: the star of a required field has it too.)
    function showFirstProblem() {
        setTimeout(() => (document.querySelector('form [role="alert"]') ?? document.querySelector('[aria-invalid="true"]') ?? document.querySelector('form p.text-destructive'))?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 60);
    }

    const uploadPhoto = (file: File, preview: string) => {
        setPhoto(preview);
        if (editing) router.post(`${base}/${student.id}/photo`, { photo: file }, { preserveScroll: true, forceFormData: true });
        else setData('photo', file);
    };

    const person = (key: 'father' | 'mother', label: string) => {
        const p = data[key];
        const set = (field: keyof Person, value: string | boolean) => setData(key, { ...p, [field]: value });
        return (
            <div className="space-y-3 rounded-lg border p-4">
                <div className="flex items-center justify-between gap-2">
                    <h3 className="font-medium">{label}</h3>
                    <label className="flex items-center gap-2 text-small text-muted-foreground"><Checkbox checked={p.not_available} onCheckedChange={(c) => set('not_available', c === true)} /> Not available</label>
                </div>
                {p.not_available ? (
                    <p className="text-small text-muted-foreground">Add a guardian below (e.g. uncle or grandfather) who is responsible for the child.</p>
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Name" htmlFor={`${key}_name`} error={err[`${key}.name`]} required><Input id={`${key}_name`} value={p.name} onChange={(e) => set('name', e.target.value)} autoComplete="off" /></FormField>
                        <FormField label="Mobile" htmlFor={`${key}_phone`} error={err[`${key}.phone`]} hint="03XX XXXXXXX"><Input id={`${key}_phone`} type="tel" inputMode="tel" value={p.phone} onChange={(e) => set('phone', e.target.value)} /></FormField>
                        <FormField label="CNIC" htmlFor={`${key}_cnic`} error={err[`${key}.cnic`]}><Input id={`${key}_cnic`} inputMode="numeric" placeholder="35202-1234567-1" value={p.cnic} onChange={(e) => set('cnic', e.target.value)} /></FormField>
                        <FormField label="Occupation" htmlFor={`${key}_occ`} error={err[`${key}.occupation`]}><Input id={`${key}_occ`} value={p.occupation} onChange={(e) => set('occupation', e.target.value)} /></FormField>
                    </div>
                )}
            </div>
        );
    };

    return (
        <>
            <Head title={editing ? `Edit ${student.name}` : 'New admission'} />
            <form onSubmit={(e) => submit(e)} className="form-columns mx-auto max-w-4xl space-y-6" noValidate>
                <PageHeader
                    title={editing ? `Edit ${student.name}` : 'New admission'}
                    description={editing ? `Admission no. ${student.admission_no}. Class, fees and status are changed from the profile.` : session ? `Admitting into session ${session.name}. Fields marked * are required.` : undefined}
                />

                {!editing && !session && <Alert variant="destructive"><AlertDescription>There is no current academic session. Create one under Academics → Sessions before admitting students.</AlertDescription></Alert>}
                {!editing && usage && usage.limit !== null && (
                    <div className="rounded-xl border bg-card p-4"><UsageMeter label="Students on your plan" used={usage.used} limit={usage.limit} />{atLimit && <p className="mt-2 text-small text-destructive">Your plan’s student limit is reached. Withdraw students who have left, or upgrade the plan from Subscription.</p>}</div>
                )}

                {!editing && err.left_student && (
                    <Alert variant="destructive">
                        <AlertDescription>
                            <span className="block">{err.duplicate ?? err.b_form_no}</span>
                            <span className="mt-2 flex flex-wrap gap-2">
                                <Button type="button" size="sm" asChild><Link href={`${base}/${err.left_student}?readmit=1`}>Open and re-admit</Link></Button>
                                {err.duplicate && <Button type="button" size="sm" variant="outline" onClick={() => submit(null, lastMode.current, true)}>Another child: admit as new</Button>}
                            </span>
                        </AlertDescription>
                    </Alert>
                )}
                {!editing && err.duplicate && !err.left_student && (
                    <Alert variant="destructive">
                        <AlertDescription>
                            <span className="block">{err.duplicate}</span>
                            <span className="mt-2 flex flex-wrap gap-2">
                                <Button type="button" size="sm" variant="outline" onClick={() => submit(null, lastMode.current, true)}>Admit anyway</Button>
                                <Button type="button" size="sm" variant="ghost" asChild><Link href={`${base}?search=${encodeURIComponent(data.name)}`}>Find the existing student</Link></Button>
                            </span>
                        </AlertDescription>
                    </Alert>
                )}

                {!editing && <FamilyFinder base={base} family={family} onPick={pickFamily} />}

                <SectionCard title="Student" description="As written on the B-Form / birth certificate.">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2"><PhotoPicker value={photo} onChange={uploadPhoto} label={settings.require_photo ? 'Photo (required)' : 'Photo'} />{err.photo && <p className="mt-1 text-small text-destructive">{err.photo}</p>}</div>
                        <FormField label="Full name" htmlFor="s_name" error={err.name} required><Input id="s_name" value={data.name} onChange={(e) => setData('name', e.target.value)} autoComplete="off" /></FormField>
                        <FormField label="Gender" htmlFor="s_gender" error={err.gender} required>
                            <div id="s_gender" className="flex gap-2" role="radiogroup" aria-label="Gender">
                                {Object.entries(GENDERS).map(([v, l]) => (
                                    <button key={v} type="button" role="radio" aria-checked={data.gender === v} onClick={() => setData('gender', v)} className={cn('flex-1 rounded-md border px-3 py-2 text-small transition-colors', data.gender === v ? 'border-primary bg-primary/10 font-medium text-primary' : 'hover:bg-muted')}>{v === 'male' ? 'Boy' : v === 'female' ? 'Girl' : l}</button>
                                ))}
                            </div>
                        </FormField>
                        <FormField label="Date of birth" htmlFor="s_dob" error={err.date_of_birth}><Input id="s_dob" type="date" max={today()} value={data.date_of_birth} onChange={(e) => setData('date_of_birth', e.target.value)} /></FormField>
                        <FormField label="B-Form / Form-B no." htmlFor="s_bform" error={err.b_form_no} required={settings.require_b_form}><Input id="s_bform" inputMode="numeric" placeholder="35202-1234567-1" value={data.b_form_no} onChange={(e) => setData('b_form_no', e.target.value)} /></FormField>
                        <FormField label="Religion" htmlFor="s_rel" error={err.religion}><NativeSelect id="s_rel" value={data.religion} onChange={(e) => setData('religion', e.target.value)}><option value="">—</option>{RELIGIONS.map((r) => <option key={r}>{r}</option>)}</NativeSelect></FormField>
                        <FormField label="Blood group" htmlFor="s_blood" error={err.blood_group}><NativeSelect id="s_blood" value={data.blood_group} onChange={(e) => setData('blood_group', e.target.value)}><option value="">Not known</option>{BLOOD_GROUPS.map((b) => <option key={b}>{b}</option>)}</NativeSelect></FormField>
                        <FormField label="Admission date" htmlFor="s_adate" error={err.admission_date} required><Input id="s_adate" type="date" value={data.admission_date} onChange={(e) => setData('admission_date', e.target.value)} /></FormField>
                        {!editing && <FormField label="Admission no." htmlFor="s_adm" error={err.admission_no} hint={<>Leave empty for the next number ({settings.admission_prefix}…).{admissionPrefix && !admissionPrefix.chosen && !admissionPrefix.old && <> With your first student, {settings.admission_prefix} is set for good. {can('settings.edit') && <Link href={`${tenantUrl(slug, 'settings')}#students`} className="font-medium text-primary hover:underline">Change it first</Link>}</>}</>}><Input id="s_adm" value={data.admission_no} onChange={(e) => setData('admission_no', e.target.value)} /></FormField>}
                        <FormField label="Previous school" htmlFor="s_prev" error={err.previous_school}><Input id="s_prev" value={data.previous_school} onChange={(e) => setData('previous_school', e.target.value)} /></FormField>
                        <FormField label="Student’s own mobile" htmlFor="s_phone" error={err.phone} hint="Usually only for older students"><Input id="s_phone" type="tel" inputMode="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} /></FormField>
                    </div>
                </SectionCard>

                <SectionCard title="Parents & guardian" description={family ? 'Linked to an existing family — changes here update the parents’ record for all their children.' : 'If a parent already has a child here, use “Brother or sister already studying here?” above so the family is shared.'}>
                    <div className="space-y-4">
                        {person('father', 'Father')}
                        {person('mother', 'Mother')}
                        {showGuardian ? (
                            <div className="space-y-3 rounded-lg border border-primary/30 bg-primary/5 p-4">
                                <div className="flex items-center justify-between gap-2">
                                    <h3 className="font-medium">Guardian{needsGuardian && <span className="text-destructive"> *</span>}</h3>
                                    {!needsGuardian && <Button type="button" variant="ghost" size="sm" onClick={() => { setHasGuardian(false); setData('guardian', { ...blankGuardian }); }}><X /> Remove</Button>}
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField label="Name" htmlFor="g_name" error={err['guardian.name']} required={needsGuardian}><Input id="g_name" value={data.guardian.name} onChange={(e) => setData('guardian', { ...data.guardian, name: e.target.value })} /></FormField>
                                    <FormField label="Relation to child" htmlFor="g_rel" error={err['guardian.relation_detail']} required={needsGuardian}>
                                        <SuggestInput id="g_rel" placeholder="e.g. Uncle" suggestions={['Grandfather', 'Grandmother', 'Uncle', 'Aunt', 'Elder brother', 'Elder sister', 'Step-father', 'Step-mother']} value={data.guardian.relation_detail} onValueChange={(v) => setData('guardian', { ...data.guardian, relation_detail: v })} />
                                    </FormField>
                                    <FormField label="Mobile" htmlFor="g_phone" error={err['guardian.phone']} required={needsGuardian}><Input id="g_phone" type="tel" inputMode="tel" value={data.guardian.phone} onChange={(e) => setData('guardian', { ...data.guardian, phone: e.target.value })} /></FormField>
                                    <FormField label="CNIC" htmlFor="g_cnic" error={err['guardian.cnic']}><Input id="g_cnic" inputMode="numeric" value={data.guardian.cnic} onChange={(e) => setData('guardian', { ...data.guardian, cnic: e.target.value })} /></FormField>
                                </div>
                            </div>
                        ) : (
                            <Button type="button" variant="outline" size="sm" className="h-auto min-h-9 py-1.5 text-left whitespace-normal" onClick={() => setHasGuardian(true)}>+ Add a guardian (someone other than the parents)</Button>
                        )}
                        <FormField label="Main contact for school messages" htmlFor="primary" error={err.primary_contact}>
                            <NativeSelect id="primary" value={data.primary_contact} onChange={(e) => setData('primary_contact', e.target.value)} className="sm:w-64">
                                <option value="">Automatic (father, else guardian)</option>
                                {!data.father.not_available && <option value="father">Father</option>}
                                {!data.mother.not_available && <option value="mother">Mother</option>}
                                {showGuardian && <option value="guardian">Guardian</option>}
                            </NativeSelect>
                        </FormField>
                    </div>
                </SectionCard>

                <SectionCard title="Address & emergency">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Home address" htmlFor="s_addr" error={err.address} className="sm:col-span-2"><Textarea id="s_addr" className="min-h-16" value={data.address} onChange={(e) => setData('address', e.target.value)} /></FormField>
                        <FormField label="City" htmlFor="s_city" error={err.city}><Input id="s_city" value={data.city} onChange={(e) => setData('city', e.target.value)} /></FormField>
                        <div className="hidden sm:block" />
                        <FormField label="Emergency contact name" htmlFor="s_ecn" error={err.emergency_contact_name} hint="If parents cannot be reached"><Input id="s_ecn" value={data.emergency_contact_name} onChange={(e) => setData('emergency_contact_name', e.target.value)} /></FormField>
                        <FormField label="Emergency contact mobile" htmlFor="s_ecp" error={err.emergency_contact_phone}><Input id="s_ecp" type="tel" inputMode="tel" value={data.emergency_contact_phone} onChange={(e) => setData('emergency_contact_phone', e.target.value)} /></FormField>
                        {canSeeMedical && <FormField label="Medical notes" htmlFor="s_med" error={err.medical_notes} hint="Allergies, conditions, medicines. Only staff with medical permission can see this." className="sm:col-span-2"><Textarea id="s_med" className="min-h-16" value={data.medical_notes} onChange={(e) => setData('medical_notes', e.target.value)} /></FormField>}
                    </div>
                </SectionCard>

                {!editing && (
                    <SectionCard title="Class & roll number">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <FormField label="Class" htmlFor="p_class" error={err.section_id ? ' ' : undefined} required>
                                <NativeSelect id="p_class" value={classId ?? ''} onChange={(e) => { const id = e.target.value ? Number(e.target.value) : null; setClassId(id); const c = classes.find((x) => x.id === id); setData('section_id', c && c.sections.length === 1 ? c.sections[0].id : ''); }}>
                                    <option value="">Choose class</option>
                                    {classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </NativeSelect>
                            </FormField>
                            <FormField label="Section" htmlFor="p_section" error={err.section_id} required>
                                <NativeSelect id="p_section" value={data.section_id} disabled={!cls} onChange={(e) => setData('section_id', e.target.value ? Number(e.target.value) : '')}>
                                    <option value="">{cls ? 'Choose section' : '—'}</option>
                                    {cls?.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </NativeSelect>
                            </FormField>
                            <FormField label="Roll no." htmlFor="p_roll" error={err.roll_no} hint={roll ? `Next free number. ${roll.strength ?? 0}${roll.capacity ? ` / ${roll.capacity}` : ''} students in this section` : 'Filled automatically'}>
                                <Input id="p_roll" type="number" min={1} value={data.roll_no} onChange={(e) => setData('roll_no', e.target.value ? Number(e.target.value) : '')} />
                            </FormField>
                        </div>
                        {classes.length === 0 && <p className="mt-3 text-small text-muted-foreground">No classes yet. <Link className="text-primary hover:underline" href={tenantUrl(slug, 'academics/classes')}>Add classes and sections</Link> first.</p>}
                        {roll?.capacity && (roll.strength ?? 0) >= roll.capacity && <p className="mt-3 text-small text-amber-700 dark:text-warning">This section is full ({roll.strength}/{roll.capacity}). You can still admit; consider another section.</p>}
                    </SectionCard>
                )}

                {!editing && feeHeads.length > 0 && (
                    <SectionCard title="Fees for this student" description={classId ? 'Filled from the class fee structure. Change any amount or give a discount — this becomes the student’s own fee; class changes later do not affect it.' : 'Choose a class first to fill in its fees.'}>
                        <div className="divide-y rounded-lg border">
                            {data.fees.map((f, i) => {
                                const head = feeHeads.find((h) => h.id === f.fee_head_id)!;
                                const set = (patch: Partial<FeeRow>) => setData('fees', data.fees.map((x, j) => (j === i ? { ...x, ...patch } : x)));
                                return (
                                    <div key={f.fee_head_id} className="grid gap-3 p-3 sm:grid-cols-[minmax(0,1.3fr)_8rem_minmax(0,1.6fr)_6rem] sm:items-start">
                                        <label className="flex items-center gap-2 pt-2 text-small font-medium"><Checkbox checked={f.charge} onCheckedChange={(c) => set({ charge: c === true })} />{head.name}<span className="font-normal text-muted-foreground">· {head.frequency.replace('_', ' ')}</span></label>
                                        <FormField label="Amount (Rs)" htmlFor={`fee_${i}`} error={err[`fees.${i}.amount`]} className={cn(!f.charge && 'opacity-50')}><Input id={`fee_${i}`} type="number" min={0} inputMode="numeric" disabled={!f.charge} value={f.amount} onChange={(e) => set({ amount: e.target.value })} /></FormField>
                                        <div className={cn('grid grid-cols-[7rem_1fr] gap-2', !f.charge && 'opacity-50')}>
                                            <FormField label="Discount" htmlFor={`fd_${i}`}><NativeSelect id={`fd_${i}`} disabled={!f.charge} value={f.discount_type} onChange={(e) => set({ discount_type: e.target.value as FeeRow['discount_type'] })}><option value="none">None</option><option value="percent">%</option><option value="fixed">Rs</option></NativeSelect></FormField>
                                            {f.discount_type !== 'none' && <FormField label={f.discount_type === 'percent' ? 'Percent' : 'Amount off'} htmlFor={`fv_${i}`} error={err[`fees.${i}.discount_value`]}><Input id={`fv_${i}`} type="number" min={0} value={f.discount_value} onChange={(e) => set({ discount_value: e.target.value })} /></FormField>}
                                            {f.discount_type !== 'none' && <Input aria-label="Discount reason" placeholder="Reason (e.g. sibling, staff child)" className="col-span-2" value={f.discount_reason} onChange={(e) => set({ discount_reason: e.target.value })} />}
                                        </div>
                                        <div className="pt-7 text-right text-small font-medium tabular-nums">{f.charge ? formatMoney(net(f)) : '—'}</div>
                                    </div>
                                );
                            })}
                        </div>
                        {monthlyTotal > 0 && <p className="mt-3 text-right text-small">Monthly fee: <b className="tabular-nums">{formatMoney(monthlyTotal)}</b></p>}
                        {family && family.children.length > 0 && <p className="mt-2 text-small text-muted-foreground">Tip: this family already has {family.children.length} {family.children.length === 1 ? 'child' : 'children'} here — you can give a sibling discount above.</p>}
                    </SectionCard>
                )}

                <div className="sticky bottom-0 z-20 -mx-1 rounded-t-xl border bg-background/95 shadow-lg backdrop-blur supports-[backdrop-filter]:bg-background/85">
                    <div className="flex flex-wrap items-center justify-end gap-2 px-3 py-3">
                        <Button type="button" variant="ghost" asChild><Link href={editing ? `${base}/${student.id}` : base}>Cancel</Link></Button>
                        {!editing && <Button type="button" variant="outline" disabled={form.processing || !session || !!atLimit} onClick={() => submit(null, 'sibling')} title="Save, then start a new admission with the same parents"><Users /> Save & add brother/sister</Button>}
                        {!editing && <Button type="button" variant="outline" disabled={form.processing || !session || !!atLimit} onClick={() => submit(null, 'another')}>Save & new</Button>}
                        <Button type="submit" loading={form.processing} disabled={!editing && (!session || !!atLimit)}><Check /> {editing ? 'Save changes' : 'Admit student'}</Button>
                    </div>
                </div>
            </form>
        </>
    );
}

/** “Brother or sister already studying here?” — search a parent's mobile/CNIC/name or a child's name/admission no. */
function FamilyFinder({ base, family, onPick }: { base: string; family: Family | null; onPick: (f: Family | null) => void }) {
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Family[] | null>(null);
    const [loading, setLoading] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => {
        clearTimeout(timer.current);
        if (q.trim().length < 3) return setResults(null);
        timer.current = setTimeout(() => {
            setLoading(true);
            fetch(`${base}/family-search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((r) => r.json()).then((j) => setResults(j.families ?? [])).catch(() => setResults([])).finally(() => setLoading(false));
        }, 300);
        return () => clearTimeout(timer.current);
    }, [q, base]);

    if (family) {
        return (
            <div className="rounded-xl border border-primary/40 bg-primary/5 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex gap-3">
                        <Link2 className="mt-0.5 size-5 shrink-0 text-primary" />
                        <div>
                            <p className="font-medium">Linked to an existing family</p>
                            <p className="text-small text-muted-foreground">{family.guardians.map((g) => `${g.name} (${relationLabel(g)})`).join(' · ')}</p>
                            <ul className="mt-2 flex flex-wrap gap-2">
                                {family.children.map((c) => <li key={c.id} className="rounded-full border bg-background px-2.5 py-0.5 text-small">{c.name}{c.class ? ` · ${c.class}` : ''}</li>)}
                            </ul>
                            <p className="mt-2 text-small text-muted-foreground">The parents are shared. One parent login will show all their children.</p>
                        </div>
                    </div>
                    <Button type="button" variant="ghost" size="sm" onClick={() => onPick(null)}><X /> Not this family</Button>
                </div>
            </div>
        );
    }

    return (
        <SectionCard title="Brother or sister already studying here?" description="Search by a parent’s mobile, CNIC or name, or the other child’s name or admission no. Linking shares the parents instead of entering them again.">
            <div className="relative">
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="e.g. 0300 1234567 or Ahmed Raza" className="pl-9" aria-label="Search families" />
            </div>
            {loading && <p className="mt-3 text-small text-muted-foreground">Searching…</p>}
            {results && !loading && results.length === 0 && <p className="mt-3 text-small text-muted-foreground">No family found. Enter the parents below as new.</p>}
            {results && results.length > 0 && (
                <ul className="mt-3 divide-y rounded-lg border">
                    {results.map((f, i) => (
                        <li key={i} className="flex flex-wrap items-center justify-between gap-3 p-3">
                            <div className="min-w-0">
                                <p className="font-medium">{f.guardians.map((g) => g.name).join(' & ')}</p>
                                <p className="text-small text-muted-foreground">{f.guardians.map((g) => [relationLabel(g), g.phone].filter(Boolean).join(' ')).join(' · ')}</p>
                                <p className="mt-1 flex flex-wrap gap-1.5 text-small">{f.children.map((c) => <span key={c.id} className="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5">{c.name}{c.class ? ` · ${c.class}` : ''}{c.status !== 'active' && <StatusBadge status={c.status} label={STUDENT_STATUSES[c.status]} />}</span>)}</p>
                            </div>
                            <Button type="button" size="sm" onClick={() => onPick(f)}><Link2 /> Same family</Button>
                        </li>
                    ))}
                </ul>
            )}
        </SectionCard>
    );
}
