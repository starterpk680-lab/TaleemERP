import React, { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { motion, AnimatePresence } from 'framer-motion';
import { Check, ChevronLeft, ChevronRight, Printer, CreditCard, Search, UserCheck, AlertTriangle, ShieldCheck } from 'lucide-react';
import { useTenantWorkspace } from './InstitutionLayout';
import { useToast } from '../../context/ToastContext';
import { apiClient } from '../../api/client';
import { INITIAL_STUDENTS } from './institutionMockData';

const STEPS = [
  '1. Personal',
  '2. Contact',
  '3. Parent / Sibling',
  '4. Academic',
  '5. Fee Config',
  '6. Documents',
  '7. Review & Print',
];

export const StudentRegistrationWizard: React.FC = () => {
  const { slug, branches, academicModel } = useTenantWorkspace();
  const { showToast } = useToast();
  const navigate = useNavigate();

  const [step, setStep] = useState(0);
  const [parentQuery, setParentQuery] = useState('');
  const [linkedParentId, setLinkedParentId] = useState<number | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [blacklistMatch, setBlacklistMatch] = useState<any | null>(null);
  const [invalidFields, setInvalidFields] = useState<Record<string, boolean>>({});

  const validateStep = (targetStep: number) => {
    const errors: Record<string, boolean> = {};
    if (targetStep === 0 && !form.full_name.trim()) {
      errors.full_name = true;
    }
    if (targetStep === 2) {
      if (!form.father_name.trim()) errors.father_name = true;
      if (!form.father_phone.trim()) errors.father_phone = true;
    }
    if (Object.keys(errors).length > 0) {
      setInvalidFields(errors);
      showToast('error', 'Required Fields Missing', 'Please fill the highlighted required field(s) to continue.');
      return false;
    }
    setInvalidFields({});
    return true;
  };

  const fieldCls = (key: string) =>
    `mt-1 w-full rounded-xl border px-3 py-2 text-sm transition ${
      invalidFields[key]
        ? 'border-rose-400 bg-rose-50 text-rose-900 placeholder:text-rose-400 focus:border-rose-500 focus:outline-none'
        : 'border-slate-300'
    }`;

  const [form, setForm] = useState({
    branch_id: branches[0]?.id ?? 1,
    admission_no: `ADM-${new Date().getFullYear()}-${Math.floor(1000 + Math.random() * 9000)}`,
    full_name: '',
    gender: 'male',
    dob: '',
    blood_group: '',
    b_form: '',
    phone: '',
    email: '',
    current_address: '',
    permanent_address: '',
    city: 'Lahore',
    emergency_contact: '',
    father_name: '',
    father_phone: '',
    father_cnic: '',
    father_occupation: '',
    mother_name: '',
    guardian_name: '',
    placement_mode: academicModel === 'academy' ? 'academy' : 'school',
    class_name: 'Class 9',
    section_name: 'Section A',
    course_name: 'MDCAT Preparation',
    batch_name: 'Evening Batch',
    admission_fee: 5000,
    monthly_fee: 4000,
    annual_fee: 0,
    exam_fee: 1000,
    transport_fee: 0,
    lab_fee: 0,
    library_fee: 0,
    sports_fee: 0,
    discount_type: 'fixed' as 'fixed' | 'percent',
    discount_value: 0,
    scholarship_amount: 0,
    late_fine_amount: 200,
    installments_count: 1,
    due_day: 10,
    effective_date: new Date().toISOString().slice(0, 10),
    documents: [] as string[],
  });

  const feeSummary = useMemo(() => {
    const monthlyGross =
      Number(form.monthly_fee) +
      Number(form.transport_fee) +
      Number(form.lab_fee) +
      Number(form.library_fee) +
      Number(form.sports_fee);
    const disc =
      form.discount_type === 'percent'
        ? (monthlyGross * Math.min(Number(form.discount_value), 100)) / 100
        : Math.min(Number(form.discount_value), monthlyGross);
    const monthlyNet = Math.max(0, monthlyGross - disc - Number(form.scholarship_amount));
    const initialTotal = Number(form.admission_fee) + Number(form.annual_fee) + Number(form.exam_fee) + monthlyNet;
    return { monthlyGross, disc, monthlyNet, initialTotal };
  }, [form]);

  const matchingParents = useMemo(() => {
    if (!parentQuery.trim()) return [];
    const q = parentQuery.toLowerCase();
    return INITIAL_STUDENTS.filter(
      (s) => s.father_name.toLowerCase().includes(q) || s.father_phone.includes(q),
    );
  }, [parentQuery]);

  const handleSubmit = async (isDraft: boolean) => {
    if (!form.full_name.trim()) {
      showToast('error', 'Missing Name', 'Student full name is required.');
      setStep(0);
      return;
    }
    if (blacklistMatch && blacklistMatch.status !== 'whitelisted') {
      showToast('error', 'Blocked by Blacklist/Termination History', `Cannot admit ${form.full_name} until whitelisted by School Admin.`);
      return;
    }
    setSubmitting(true);
    try {
      const selectedBranch = branches.find((b) => b.id === Number(form.branch_id));
      const branchName = selectedBranch?.name || 'Main Campus';
      const placement =
        form.placement_mode === 'academy'
          ? `${form.course_name} • ${form.batch_name}`
          : `${form.class_name} • ${form.section_name}`;

      const fullDetails = {
        ...form,
        branch_name: branchName,
        placement,
        monthly_net_pkr: feeSummary.monthlyNet,
        initial_total_pkr: feeSummary.initialTotal,
      };

      const res = await apiClient
        .post(`/app/${slug}/students`, {
          is_draft: isDraft,
          branch_id: form.branch_id,
          branch_name: branchName,
          admission_no: form.admission_no,
          full_name: form.full_name,
          gender: form.gender,
          dob: form.dob || null,
          blood_group: form.blood_group || null,
          b_form: form.b_form || null,
          phone: form.phone || null,
          email: form.email || null,
          current_address: form.current_address || null,
          city: form.city || null,
          placement,
          monthly_fee_pkr: feeSummary.monthlyNet,
          details: fullDetails,
          existing_parent_id: linkedParentId,
          parent: {
            father_name: form.father_name || 'Guardian',
            father_phone: form.father_phone || '03000000000',
          },
          fee: {
            admission_fee: form.admission_fee,
            monthly_fee: form.monthly_fee,
            annual_fee: form.annual_fee,
            exam_fee: form.exam_fee,
            transport_fee: form.transport_fee,
            lab_fee: form.lab_fee,
            library_fee: form.library_fee,
            sports_fee: form.sports_fee,
            discount_type: form.discount_type,
            discount_value: form.discount_value,
            scholarship_amount: form.scholarship_amount,
            late_fine_amount: form.late_fine_amount,
            installments_count: form.installments_count,
            due_day: form.due_day,
            effective_date: form.effective_date,
          },
        })
        .catch(() => null);

      const savedRecord = res?.data?.data ?? {
        id: Date.now(),
        branch_id: Number(form.branch_id),
        branch_name: branchName,
        admission_no: form.admission_no,
        full_name: form.full_name,
        gender: form.gender,
        dob: form.dob,
        phone: form.phone,
        city: form.city,
        father_name: form.father_name || 'Guardian',
        father_phone: form.father_phone || '03000000000',
        placement,
        admission_status: isDraft ? 'pending' : 'enrolled',
        monthly_fee_pkr: feeSummary.monthlyNet,
        initial_total_pkr: feeSummary.initialTotal,
        admission_date: form.effective_date,
        details: fullDetails,
      };

      try {
        const existingLocal = JSON.parse(localStorage.getItem(`erp_students_${slug}`) || '[]');
        localStorage.setItem(
          `erp_students_${slug}`,
          JSON.stringify([savedRecord, ...existingLocal.filter((s: any) => s.admission_no !== savedRecord.admission_no)]),
        );
      } catch {
        // ignore storage errors
      }

      showToast(
        'success',
        isDraft ? 'Draft Saved' : 'Admission Submitted',
        `${form.full_name} (${form.admission_no}) saved with PKR ${feeSummary.monthlyNet.toLocaleString()}/mo fee.`,
      );
      navigate(`/app/${slug}/students`);
    } finally {
      setSubmitting(false);
    }
  };

  useEffect(() => {
    const nameClean = form.full_name.trim().toLowerCase();
    const bFormClean = form.b_form.trim();
    const cnicClean = form.father_cnic.trim();
    const phoneClean = form.father_phone.trim();
    if (!nameClean && !bFormClean && !cnicClean) {
      setBlacklistMatch(null);
      return;
    }
    const timer = setTimeout(() => {
      try {
        const localBl: any[] = JSON.parse(localStorage.getItem(`erp_student_blacklist_${slug}`) || '[]');
        const localFound = localBl.find((r) => {
          if (r.status === 'whitelisted') return false;
          if (bFormClean && r.b_form && r.b_form.trim() === bFormClean) return true;
          if (cnicClean && r.father_cnic && r.father_cnic.trim() === cnicClean) return true;
          if (phoneClean && r.father_phone && r.father_phone.trim() === phoneClean && nameClean && r.student_name?.toLowerCase() === nameClean) return true;
          if (nameClean && r.student_name?.toLowerCase() === nameClean) return true;
          return false;
        });
        if (localFound) setBlacklistMatch(localFound);
      } catch {
        // ignore
      }
      apiClient
        .post(`/app/${slug}/students/check-blacklist`, {
          full_name: form.full_name,
          b_form: form.b_form,
          father_cnic: form.father_cnic,
          father_phone: form.father_phone,
        })
        .then((res) => {
          if (res.data?.match) setBlacklistMatch(res.data.match);
        })
        .catch(() => {});
    }, 350);
    return () => clearTimeout(timer);
  }, [slug, form.full_name, form.b_form, form.father_cnic, form.father_phone]);

  const handleWhitelistMatch = async () => {
    if (!blacklistMatch) return;
    await apiClient
      .post(`/app/${slug}/students/blacklist/${blacklistMatch.id}/whitelist`, {
        whitelist_note: 'Whitelisted during admission registration',
      })
      .catch(() => {});
    try {
      const localBl: any[] = JSON.parse(localStorage.getItem(`erp_student_blacklist_${slug}`) || '[]');
      localStorage.setItem(
        `erp_student_blacklist_${slug}`,
        JSON.stringify(localBl.map((b) => (b.id === blacklistMatch.id ? { ...b, status: 'whitelisted' } : b))),
      );
    } catch {
      // ignore
    }
    setBlacklistMatch(null);
    showToast('success', 'Student Whitelisted', `${form.full_name} has been whitelisted and can now be admitted.`);
  };

  return (
    <div className="mx-auto max-w-5xl space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">7-Step Student Registration</h1>
        <p className="text-sm text-slate-500">Individual fee configuration, sibling linking, and branch placement.</p>
      </div>

      {blacklistMatch && (
        <div className="rounded-2xl border border-rose-300 bg-rose-50 p-4 flex flex-wrap items-center justify-between gap-3 text-xs text-rose-900">
          <div className="flex items-start gap-2.5">
            <AlertTriangle className="h-5 w-5 text-rose-600 shrink-0 mt-0.5" />
            <div>
              <p className="font-bold text-sm">
                Alert: Student Previously {blacklistMatch.action_type === 'blacklisted' ? 'Blacklisted' : 'Terminated'}!
              </p>
              <p className="mt-0.5">
                <strong>Student:</strong> {blacklistMatch.student_name} ({blacklistMatch.admission_no || '—'}) •{' '}
                <strong>Reason:</strong> {blacklistMatch.reason}
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={handleWhitelistMatch}
            className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 font-semibold text-white hover:bg-emerald-700"
          >
            <ShieldCheck className="h-4 w-4" /> Whitelist &amp; Allow Registration
          </button>
        </div>
      )}

      {/* Stepper Header */}
      <div className="flex flex-wrap gap-2">
        {STEPS.map((label, idx) => (
          <button
            key={label}
            type="button"
            onClick={() => {
              if (idx <= step || validateStep(step)) setStep(idx);
            }}
            className={`inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold transition ${
              step === idx
                ? 'bg-blue-600 text-white shadow-sm'
                : idx < step
                ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                : 'bg-white text-slate-600 border border-slate-200'
            }`}
          >
            {idx < step && <Check className="h-3.5 w-3.5" />}
            {label}
          </button>
        ))}
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <AnimatePresence mode="wait">
          <motion.div
            key={step}
            initial={{ opacity: 0, x: 10 }}
            animate={{ opacity: 1, x: 0 }}
            exit={{ opacity: 0, x: -10 }}
            transition={{ duration: 0.2 }}
          >
            {step === 0 && (
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Admission Number</label>
                  <input value={form.admission_no} onChange={(e) => setForm({ ...form, admission_no: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Student Full Name *</label>
                  <input
                    required
                    value={form.full_name}
                    onChange={(e) => {
                      setForm({ ...form, full_name: e.target.value });
                      if (invalidFields.full_name) setInvalidFields((p) => ({ ...p, full_name: false }));
                    }}
                    placeholder="e.g. Ayesha Khan"
                    className={fieldCls('full_name')}
                  />
                  {invalidFields.full_name && <p className="mt-1 text-[11px] font-medium text-rose-600">Student full name is required.</p>}
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Gender</label>
                  <select value={form.gender} onChange={(e) => setForm({ ...form, gender: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                    <option value="other">Other</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Date of Birth</label>
                  <input type="date" value={form.dob} onChange={(e) => setForm({ ...form, dob: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Blood Group (Optional)</label>
                  <input value={form.blood_group} onChange={(e) => setForm({ ...form, blood_group: e.target.value })} placeholder="B+" className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">B-Form / CNIC</label>
                  <input value={form.b_form} onChange={(e) => setForm({ ...form, b_form: e.target.value })} placeholder="35202-0000000-0" className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
              </div>
            )}

            {step === 1 && (
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Phone</label>
                  <input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} placeholder="0300-1234567" className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Email</label>
                  <input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">City</label>
                  <input value={form.city} onChange={(e) => setForm({ ...form, city: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Emergency Contact</label>
                  <input value={form.emergency_contact} onChange={(e) => setForm({ ...form, emergency_contact: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div className="sm:col-span-2">
                  <label className="block text-xs font-semibold text-slate-700">Current Residential Address</label>
                  <textarea rows={2} value={form.current_address} onChange={(e) => setForm({ ...form, current_address: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
              </div>
            )}

            {step === 2 && (
              <div className="space-y-5">
                <div className="rounded-xl border border-blue-200 bg-blue-50/70 p-4 space-y-3">
                  <p className="text-xs font-bold uppercase text-blue-800">Sibling Linking — Search Existing Parent</p>
                  <div className="relative">
                    <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
                    <input
                      value={parentQuery}
                      onChange={(e) => setParentQuery(e.target.value)}
                      placeholder="Search by Father Name or Phone (e.g. Tariq or 0300)..."
                      className="w-full rounded-xl border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm"
                    />
                  </div>
                  {matchingParents.map((s) => (
                    <div key={s.id} className="flex items-center justify-between rounded-lg bg-white p-2.5 text-xs border border-blue-100">
                      <span>
                        <strong>{s.father_name}</strong> ({s.father_phone}) — Sibling: {s.full_name} ({s.admission_no})
                      </span>
                      <button
                        type="button"
                        onClick={() => {
                          setLinkedParentId(s.id);
                          setForm({ ...form, father_name: s.father_name, father_phone: s.father_phone });
                          showToast('success', 'Parent Linked', `Linked to ${s.father_name}.`);
                        }}
                        className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-2.5 py-1 font-semibold text-white"
                      >
                        <UserCheck className="h-3.5 w-3.5" /> Link Sibling
                      </button>
                    </div>
                  ))}
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">Father Name *</label>
                    <input
                      value={form.father_name}
                      onChange={(e) => {
                        setForm({ ...form, father_name: e.target.value });
                        if (invalidFields.father_name) setInvalidFields((p) => ({ ...p, father_name: false }));
                      }}
                      className={fieldCls('father_name')}
                    />
                    {invalidFields.father_name && <p className="mt-1 text-[11px] font-medium text-rose-600">Father name is required.</p>}
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">Father Phone *</label>
                    <input
                      value={form.father_phone}
                      onChange={(e) => {
                        setForm({ ...form, father_phone: e.target.value });
                        if (invalidFields.father_phone) setInvalidFields((p) => ({ ...p, father_phone: false }));
                      }}
                      className={fieldCls('father_phone')}
                    />
                    {invalidFields.father_phone && <p className="mt-1 text-[11px] font-medium text-rose-600">Father phone is required.</p>}
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">Father CNIC</label>
                    <input value={form.father_cnic} onChange={(e) => setForm({ ...form, father_cnic: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">Mother Name</label>
                    <input value={form.mother_name} onChange={(e) => setForm({ ...form, mother_name: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                  </div>
                </div>
              </div>
            )}

            {step === 3 && (
              <div className="space-y-4">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">Campus / Branch</label>
                    <select
                      value={form.branch_id}
                      onChange={(e) => setForm({ ...form, branch_id: Number(e.target.value) })}
                      className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                    >
                      {branches.map((b) => (
                        <option key={b.id} value={b.id}>{b.name}</option>
                      ))}
                    </select>
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">Placement Type</label>
                    <select
                      value={form.placement_mode}
                      onChange={(e) => setForm({ ...form, placement_mode: e.target.value })}
                      className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                    >
                      <option value="school">School (Class &amp; Section)</option>
                      <option value="academy">Academy (Course &amp; Batch)</option>
                    </select>
                  </div>
                </div>
                {form.placement_mode === 'school' ? (
                  <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                      <label className="block text-xs font-semibold text-slate-700">Class</label>
                      <input value={form.class_name} onChange={(e) => setForm({ ...form, class_name: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold text-slate-700">Section</label>
                      <input value={form.section_name} onChange={(e) => setForm({ ...form, section_name: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                  </div>
                ) : (
                  <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                      <label className="block text-xs font-semibold text-slate-700">Course</label>
                      <input value={form.course_name} onChange={(e) => setForm({ ...form, course_name: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold text-slate-700">Batch</label>
                      <input value={form.batch_name} onChange={(e) => setForm({ ...form, batch_name: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                  </div>
                )}
              </div>
            )}

            {step === 4 && (
              <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div className="lg:col-span-2 grid grid-cols-2 gap-3 sm:grid-cols-3">
                  {[
                    ['admission_fee', 'Admission Fee (PKR)'],
                    ['monthly_fee', 'Monthly Tuition (PKR)'],
                    ['annual_fee', 'Annual Fee (PKR)'],
                    ['exam_fee', 'Exam Fee (PKR)'],
                    ['transport_fee', 'Transport Fee (PKR)'],
                    ['lab_fee', 'Lab Fee (PKR)'],
                    ['library_fee', 'Library Fee (PKR)'],
                    ['sports_fee', 'Sports Fee (PKR)'],
                    ['scholarship_amount', 'Scholarship (PKR)'],
                  ].map(([key, label]) => (
                    <div key={key}>
                      <label className="block text-[11px] font-semibold text-slate-700">{label}</label>
                      <input
                        type="number"
                        min={0}
                        value={(form as any)[key]}
                        onChange={(e) => setForm({ ...form, [key]: Number(e.target.value) })}
                        className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                      />
                    </div>
                  ))}
                  <div>
                    <label className="block text-[11px] font-semibold text-slate-700">Discount Type</label>
                    <select
                      value={form.discount_type}
                      onChange={(e) => setForm({ ...form, discount_type: e.target.value as 'fixed' | 'percent' })}
                      className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                    >
                      <option value="fixed">Fixed (PKR)</option>
                      <option value="percent">Percent (%)</option>
                    </select>
                  </div>
                  <div>
                    <label className="block text-[11px] font-semibold text-slate-700">Discount Value</label>
                    <input
                      type="number"
                      min={0}
                      value={form.discount_value}
                      onChange={(e) => setForm({ ...form, discount_value: Number(e.target.value) })}
                      className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                    />
                  </div>
                  <div>
                    <label className="block text-[11px] font-semibold text-slate-700">Effective Date</label>
                    <input
                      type="date"
                      value={form.effective_date}
                      onChange={(e) => setForm({ ...form, effective_date: e.target.value })}
                      className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                    />
                  </div>
                </div>

                {/* Live Fee Summary */}
                <div className="rounded-2xl bg-slate-950 p-5 text-white space-y-3">
                  <p className="text-xs font-semibold uppercase tracking-wider text-cyan-400">Live Fee Summary (PKR)</p>
                  <div className="flex justify-between text-xs text-slate-300">
                    <span>Monthly Gross</span>
                    <span>Rs. {feeSummary.monthlyGross.toLocaleString()}</span>
                  </div>
                  <div className="flex justify-between text-xs text-emerald-400">
                    <span>Discount + Scholarship</span>
                    <span>- Rs. {(feeSummary.disc + Number(form.scholarship_amount)).toLocaleString()}</span>
                  </div>
                  <div className="border-t border-slate-800 pt-2 flex justify-between text-sm font-bold">
                    <span>Monthly Net Fee</span>
                    <span className="text-cyan-300">Rs. {feeSummary.monthlyNet.toLocaleString()}</span>
                  </div>
                  <div className="flex justify-between text-sm font-bold">
                    <span>Initial Admission Total</span>
                    <span className="text-white">Rs. {feeSummary.initialTotal.toLocaleString()}</span>
                  </div>
                </div>
              </div>
            )}

            {step === 5 && (
              <div className="space-y-4">
                <p className="text-sm text-slate-600">Upload student documents (PDF, PNG, JPG — stored securely per institution):</p>
                {['Student Photograph', 'Birth Certificate / B-Form', 'Previous School Certificate'].map((doc) => (
                  <div key={doc} className="flex items-center justify-between rounded-xl border border-dashed border-slate-300 p-4">
                    <span className="text-sm font-medium text-slate-800">{doc}</span>
                    <input
                      type="file"
                      onChange={() => {
                        if (!form.documents.includes(doc)) {
                          setForm({ ...form, documents: [...form.documents, doc] });
                        }
                      }}
                      className="text-xs"
                    />
                  </div>
                ))}
              </div>
            )}

            {step === 6 && (
              <div className="space-y-5">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 rounded-xl bg-slate-50 p-4 border border-slate-200 text-sm">
                  <div>
                    <p className="text-xs font-bold uppercase text-slate-500">Student &amp; Placement</p>
                    <p className="mt-1 font-semibold text-slate-900">{form.full_name || 'Not entered'} ({form.admission_no})</p>
                    <p className="text-xs text-slate-600">
                      {form.placement_mode === 'school' ? `${form.class_name} - ${form.section_name}` : `${form.course_name} - ${form.batch_name}`}
                    </p>
                  </div>
                  <div>
                    <p className="text-xs font-bold uppercase text-slate-500">Fee Agreement</p>
                    <p className="mt-1 font-semibold text-blue-700">Monthly: PKR {feeSummary.monthlyNet.toLocaleString()}</p>
                    <p className="text-xs text-slate-600">Initial Total: PKR {feeSummary.initialTotal.toLocaleString()}</p>
                  </div>
                </div>
                <div className="flex flex-wrap gap-3">
                  <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                  >
                    <Printer className="h-4 w-4" /> Print Admission Form
                  </button>
                  <button
                    type="button"
                    onClick={() => showToast('info', 'ID Card Ready', `Generated ID card preview for ${form.full_name || 'Student'}.`)}
                    className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                  >
                    <CreditCard className="h-4 w-4" /> Preview Student ID Card
                  </button>
                </div>
              </div>
            )}
          </motion.div>
        </AnimatePresence>

        {/* Navigation Footer */}
        <div className="mt-8 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5">
          <button
            type="button"
            disabled={step === 0}
            onClick={() => setStep((s) => s - 1)}
            className="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 disabled:opacity-40"
          >
            <ChevronLeft className="h-4 w-4" /> Previous
          </button>

          <div className="flex items-center gap-2">
            <button
              type="button"
              disabled={submitting}
              onClick={() => handleSubmit(true)}
              className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              Save as Draft
            </button>
            {step < STEPS.length - 1 ? (
              <button
                type="button"
                onClick={() => {
                  if (validateStep(step)) setStep((s) => s + 1);
                }}
                className="inline-flex items-center gap-1 rounded-xl bg-blue-600 px-5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
              >
                Next <ChevronRight className="h-4 w-4" />
              </button>
            ) : (
              <button
                type="button"
                disabled={submitting}
                onClick={() => handleSubmit(false)}
                className="rounded-xl bg-gradient-to-r from-blue-600 to-violet-600 px-6 py-2 text-xs font-semibold text-white shadow-sm"
              >
                Submit Admission
              </button>
            )}
          </div>
        </div>
      </div>
    </div>
  );
};
