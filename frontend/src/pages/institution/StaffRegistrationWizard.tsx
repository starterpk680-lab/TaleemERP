import React, { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { motion, AnimatePresence } from 'framer-motion';
import { Check, ChevronLeft, ChevronRight, Printer, CreditCard, AlertTriangle, ShieldCheck } from 'lucide-react';
import { useTenantWorkspace } from './InstitutionLayout';
import { useToast } from '../../context/ToastContext';
import { apiClient } from '../../api/client';
import { EmployeeRecord, INITIAL_EMPLOYEES } from './institutionMockData';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

const STEPS = [
  '1. Personal',
  '2. Contact',
  '3. Employment',
  '4. Qualifications',
  '5. Salary Config',
  '6. Documents',
  '7. Review & Print',
];

export const StaffRegistrationWizard: React.FC = () => {
  const { slug, branches } = useTenantWorkspace();
  const { showToast } = useToast();
  const navigate = useNavigate();
  const [, setEmployees] = useLiveModuleState<EmployeeRecord[]>(`tenant:${slug}`, 'staff', INITIAL_EMPLOYEES);

  const [step, setStep] = useState(0);
  const [submitting, setSubmitting] = useState(false);
  const [blacklistMatch, setBlacklistMatch] = useState<any | null>(null);
  const [invalidFields, setInvalidFields] = useState<Record<string, boolean>>({});

  const validateStep = (targetStep: number) => {
    const errors: Record<string, boolean> = {};
    if (targetStep === 0 && !form.full_name.trim()) {
      errors.full_name = true;
    }
    if (targetStep === 1 && !form.phone.trim()) {
      errors.phone = true;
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
    employee_code: `EMP-${Math.floor(1000 + Math.random() * 9000)}`,
    full_name: '',
    father_name: '',
    gender: 'male',
    dob: '',
    cnic: '',
    phone: '',
    alt_phone: '',
    email: '',
    current_address: '',
    city: 'Lahore',
    category: 'teaching',
    department: 'Science',
    designation: 'Lecturer',
    employment_type: 'permanent',
    lifecycle_status: 'joining',
    joining_date: new Date().toISOString().slice(0, 10),
    highest_qualification: 'M.Phil',
    degree: 'M.Phil Physics',
    institution_name: 'Punjab University',
    experience_years: 3,
    basic_salary: 45000,
    house_allowance: 5000,
    medical_allowance: 2500,
    transport_allowance: 2500,
    other_allowances: 0,
    bonuses: 0,
    tax_deduction: 1000,
    provident_fund: 0,
    advance_deduction: 0,
    loan_deduction: 0,
    other_deductions: 0,
    payment_frequency: 'monthly',
    payment_method: 'bank_transfer',
    effective_from: new Date().toISOString().slice(0, 10),
  });

  const salarySummary = useMemo(() => {
    const gross =
      Number(form.basic_salary) +
      Number(form.house_allowance) +
      Number(form.medical_allowance) +
      Number(form.transport_allowance) +
      Number(form.other_allowances) +
      Number(form.bonuses);
    const deductions =
      Number(form.tax_deduction) +
      Number(form.provident_fund) +
      Number(form.advance_deduction) +
      Number(form.loan_deduction) +
      Number(form.other_deductions);
    const net = Math.max(0, gross - deductions);
    return { gross, deductions, net };
  }, [form]);

  const handleSubmit = async (isDraft: boolean) => {
    if (!form.full_name.trim() || !form.phone.trim()) {
      showToast('error', 'Missing Required Fields', 'Full name and phone are required.');
      setStep(0);
      return;
    }
    if (blacklistMatch && blacklistMatch.status !== 'whitelisted') {
      showToast('error', 'Blocked by Staff Blacklist', `Cannot onboard ${form.full_name} until whitelisted by School Admin.`);
      return;
    }
    setSubmitting(true);
    try {
      const branchName = branches.find((b) => b.id === Number(form.branch_id))?.name || 'Main Campus';
      const fullDetails = {
        ...form,
        branch_name: branchName,
        gross_salary_pkr: salarySummary.gross,
        net_salary_pkr: salarySummary.net,
      };
      const res = await apiClient
        .post(`/app/${slug}/employees`, {
          is_draft: isDraft,
          branch_id: form.branch_id,
          branch_name: branchName,
          employee_code: form.employee_code,
          category: form.category,
          full_name: form.full_name,
          father_name: form.father_name || null,
          gender: form.gender,
          dob: form.dob || null,
          cnic: form.cnic || null,
          phone: form.phone,
          email: form.email || null,
          current_address: form.current_address || null,
          city: form.city || null,
          department: form.department || null,
          designation: form.designation,
          employment_type: form.employment_type,
          lifecycle_status: form.lifecycle_status,
          joining_date: form.joining_date,
          basic_salary_pkr: Number(form.basic_salary),
          gross_salary_pkr: salarySummary.gross,
          net_salary_pkr: salarySummary.net,
          details: fullDetails,
          qualification: {
            highest_qualification: form.highest_qualification,
            degree: form.degree,
            institution_name: form.institution_name,
            experience_years: form.experience_years,
          },
          salary: {
            basic_salary: form.basic_salary,
            house_allowance: form.house_allowance,
            medical_allowance: form.medical_allowance,
            transport_allowance: form.transport_allowance,
            other_allowances: form.other_allowances,
            bonuses: form.bonuses,
            tax_deduction: form.tax_deduction,
            provident_fund: form.provident_fund,
            advance_deduction: form.advance_deduction,
            loan_deduction: form.loan_deduction,
            other_deductions: form.other_deductions,
            payment_frequency: form.payment_frequency,
            payment_method: form.payment_method,
            effective_from: form.effective_from,
          },
        })
        .catch(() => null);

      const newEmp: EmployeeRecord = res?.data?.data ?? {
        id: Date.now(),
        branch_id: Number(form.branch_id),
        branch_name: branchName,
        employee_code: form.employee_code,
        full_name: form.full_name,
        category: form.category as EmployeeRecord['category'],
        designation: form.designation,
        employment_type: form.employment_type as EmployeeRecord['employment_type'],
        lifecycle_status: (isDraft ? 'joining' : form.lifecycle_status) as EmployeeRecord['lifecycle_status'],
        joining_date: form.joining_date,
        phone: form.phone,
        basic_salary_pkr: Number(form.basic_salary),
        gross_salary_pkr: salarySummary.gross,
        net_salary_pkr: salarySummary.net,
        details: fullDetails,
      };
      setEmployees((prev) => [newEmp, ...prev.filter((e) => e.employee_code !== newEmp.employee_code)]);
      try {
        const local = JSON.parse(localStorage.getItem(`erp_employees_${slug}`) || '[]');
        localStorage.setItem(`erp_employees_${slug}`, JSON.stringify([newEmp, ...local.filter((e: any) => e.employee_code !== newEmp.employee_code)]));
      } catch {
        // ignore
      }

      showToast(
        'success',
        isDraft ? 'Draft Saved' : 'Employee Registered',
        `${form.full_name} (${form.employee_code}) saved with Net Salary PKR ${salarySummary.net.toLocaleString()}.`,
      );
      navigate(`/app/${slug}/staff`);
    } finally {
      setSubmitting(false);
    }
  };

  useEffect(() => {
    const nameClean = form.full_name.trim().toLowerCase();
    const cnicClean = form.cnic.trim();
    const phoneClean = form.phone.trim();
    if (!nameClean && !cnicClean) {
      setBlacklistMatch(null);
      return;
    }
    const timer = setTimeout(() => {
      try {
        const localBl: any[] = JSON.parse(localStorage.getItem(`erp_staff_blacklist_${slug}`) || '[]');
        const found = localBl.find((r) => {
          if (r.status === 'whitelisted') return false;
          if (cnicClean && r.cnic && r.cnic.trim() === cnicClean) return true;
          if (phoneClean && r.phone && r.phone.trim() === phoneClean && nameClean && r.staff_name?.toLowerCase() === nameClean) return true;
          if (nameClean && r.staff_name?.toLowerCase() === nameClean) return true;
          return false;
        });
        if (found) setBlacklistMatch(found);
      } catch {
        // ignore
      }
      apiClient
        .post(`/app/${slug}/employees/check-blacklist`, {
          full_name: form.full_name,
          cnic: form.cnic,
          phone: form.phone,
        })
        .then((res) => {
          if (res.data?.match) setBlacklistMatch(res.data.match);
        })
        .catch(() => {});
    }, 350);
    return () => clearTimeout(timer);
  }, [slug, form.full_name, form.cnic, form.phone]);

  const handleWhitelistMatch = async () => {
    if (!blacklistMatch) return;
    await apiClient
      .post(`/app/${slug}/employees/blacklist/${blacklistMatch.id}/whitelist`, {
        whitelist_note: 'Whitelisted during staff onboarding',
      })
      .catch(() => {});
    try {
      const localBl: any[] = JSON.parse(localStorage.getItem(`erp_staff_blacklist_${slug}`) || '[]');
      localStorage.setItem(
        `erp_staff_blacklist_${slug}`,
        JSON.stringify(localBl.map((b) => (b.id === blacklistMatch.id ? { ...b, status: 'whitelisted' } : b))),
      );
    } catch {
      // ignore
    }
    setBlacklistMatch(null);
    showToast('success', 'Staff Whitelisted', `${form.full_name} has been whitelisted and can now be onboarded.`);
  };

  return (
    <div className="mx-auto max-w-5xl space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">7-Step Employee Onboarding</h1>
        <p className="text-sm text-slate-500">Individual salary configuration, lifecycle tracking, and branch assignment.</p>
      </div>

      {blacklistMatch && (
        <div className="rounded-2xl border border-rose-300 bg-rose-50 p-4 flex flex-wrap items-center justify-between gap-3 text-xs text-rose-900">
          <div className="flex items-start gap-2.5">
            <AlertTriangle className="h-5 w-5 text-rose-600 shrink-0 mt-0.5" />
            <div>
              <p className="font-bold text-sm">
                Alert: Staff Member Previously {blacklistMatch.action_type === 'blacklisted' ? 'Blacklisted' : 'Terminated'}!
              </p>
              <p className="mt-0.5">
                <strong>Staff:</strong> {blacklistMatch.staff_name} ({blacklistMatch.employee_code || '—'}) •{' '}
                <strong>Reason:</strong> {blacklistMatch.reason}
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={handleWhitelistMatch}
            className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 font-semibold text-white hover:bg-emerald-700"
          >
            <ShieldCheck className="h-4 w-4" /> Whitelist &amp; Allow Onboarding
          </button>
        </div>
      )}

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
          <motion.div key={step} initial={{ opacity: 0, x: 10 }} animate={{ opacity: 1, x: 0 }} exit={{ opacity: 0, x: -10 }} transition={{ duration: 0.2 }}>
            {step === 0 && (
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Employee Code</label>
                  <input value={form.employee_code} onChange={(e) => setForm({ ...form, employee_code: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Full Name *</label>
                  <input
                    required
                    value={form.full_name}
                    onChange={(e) => {
                      setForm({ ...form, full_name: e.target.value });
                      if (invalidFields.full_name) setInvalidFields((p) => ({ ...p, full_name: false }));
                    }}
                    placeholder="e.g. Usman Tariq"
                    className={fieldCls('full_name')}
                  />
                  {invalidFields.full_name && <p className="mt-1 text-[11px] font-medium text-rose-600">Full name is required.</p>}
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Father Name</label>
                  <input value={form.father_name} onChange={(e) => setForm({ ...form, father_name: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">CNIC</label>
                  <input value={form.cnic} onChange={(e) => setForm({ ...form, cnic: e.target.value })} placeholder="35202-0000000-0" className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
              </div>
            )}

            {step === 1 && (
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Mobile Phone *</label>
                  <input
                    required
                    value={form.phone}
                    onChange={(e) => {
                      setForm({ ...form, phone: e.target.value });
                      if (invalidFields.phone) setInvalidFields((p) => ({ ...p, phone: false }));
                    }}
                    placeholder="0300-1234567"
                    className={fieldCls('phone')}
                  />
                  {invalidFields.phone && <p className="mt-1 text-[11px] font-medium text-rose-600">Mobile phone is required.</p>}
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
                  <label className="block text-xs font-semibold text-slate-700">Current Address</label>
                  <input value={form.current_address} onChange={(e) => setForm({ ...form, current_address: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
              </div>
            )}

            {step === 2 && (
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Campus / Branch</label>
                  <select value={form.branch_id} onChange={(e) => setForm({ ...form, branch_id: Number(e.target.value) })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Category</label>
                  <select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="teaching">Teaching Staff</option>
                    <option value="administrative">Administrative</option>
                    <option value="accounting">Accounting</option>
                    <option value="reception">Reception</option>
                    <option value="security">Security</option>
                    <option value="support">Support</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Lifecycle Status</label>
                  <select value={form.lifecycle_status} onChange={(e) => setForm({ ...form, lifecycle_status: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="joining">Joining</option>
                    <option value="probation">Probation</option>
                    <option value="confirmation">Confirmation</option>
                    <option value="rejoining">Rejoining</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Designation *</label>
                  <input value={form.designation} onChange={(e) => setForm({ ...form, designation: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Employment Type</label>
                  <select value={form.employment_type} onChange={(e) => setForm({ ...form, employment_type: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="permanent">Permanent</option>
                    <option value="contract">Contract</option>
                    <option value="part_time">Part-Time</option>
                    <option value="hourly">Hourly</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Joining Date</label>
                  <input type="date" value={form.joining_date} onChange={(e) => setForm({ ...form, joining_date: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
              </div>
            )}

            {step === 3 && (
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Highest Qualification</label>
                  <input value={form.highest_qualification} onChange={(e) => setForm({ ...form, highest_qualification: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Degree / Specialization</label>
                  <input value={form.degree} onChange={(e) => setForm({ ...form, degree: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">University / Institution</label>
                  <input value={form.institution_name} onChange={(e) => setForm({ ...form, institution_name: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Experience (Years)</label>
                  <input type="number" min={0} value={form.experience_years} onChange={(e) => setForm({ ...form, experience_years: Number(e.target.value) })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </div>
              </div>
            )}

            {step === 4 && (
              <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div className="lg:col-span-2 grid grid-cols-2 gap-3 sm:grid-cols-3">
                  {[
                    ['basic_salary', 'Basic Salary (PKR)'],
                    ['house_allowance', 'House Allowance'],
                    ['medical_allowance', 'Medical Allowance'],
                    ['transport_allowance', 'Transport Allowance'],
                    ['other_allowances', 'Other Allowances'],
                    ['bonuses', 'Bonuses'],
                    ['tax_deduction', 'Tax Deduction'],
                    ['provident_fund', 'Provident Fund'],
                    ['advance_deduction', 'Advance Deduction'],
                    ['loan_deduction', 'Loan Deduction'],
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
                    <label className="block text-[11px] font-semibold text-slate-700">Effective From</label>
                    <input type="date" value={form.effective_from} onChange={(e) => setForm({ ...form, effective_from: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                  </div>
                </div>

                <div className="rounded-2xl bg-slate-950 p-5 text-white space-y-3">
                  <p className="text-xs font-semibold uppercase tracking-wider text-cyan-400">Live Salary Summary (PKR)</p>
                  <div className="flex justify-between text-xs text-slate-300">
                    <span>Gross Salary</span>
                    <span>Rs. {salarySummary.gross.toLocaleString()}</span>
                  </div>
                  <div className="flex justify-between text-xs text-rose-400">
                    <span>Total Deductions</span>
                    <span>- Rs. {salarySummary.deductions.toLocaleString()}</span>
                  </div>
                  <div className="border-t border-slate-800 pt-2 flex justify-between text-base font-bold">
                    <span>Net Salary</span>
                    <span className="text-emerald-400">Rs. {salarySummary.net.toLocaleString()}</span>
                  </div>
                </div>
              </div>
            )}

            {step === 5 && (
              <div className="space-y-3">
                <p className="text-sm text-slate-600">Upload employee documents (CNIC, CV, Degrees, Employment Contract):</p>
                {['CNIC Copy', 'CV / Resume', 'Educational Certificates', 'Signed Contract'].map((doc) => (
                  <div key={doc} className="flex items-center justify-between rounded-xl border border-dashed border-slate-300 p-3.5 text-sm">
                    <span className="font-medium text-slate-800">{doc}</span>
                    <input type="file" className="text-xs" />
                  </div>
                ))}
              </div>
            )}

            {step === 6 && (
              <div className="space-y-4">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 rounded-xl bg-slate-50 p-4 border border-slate-200 text-sm">
                  <div>
                    <p className="text-xs font-bold uppercase text-slate-500">Employee &amp; Role</p>
                    <p className="mt-1 font-semibold text-slate-900">{form.full_name || 'Not entered'} ({form.employee_code})</p>
                    <p className="text-xs text-slate-600">{form.designation} • {form.category} • {form.lifecycle_status}</p>
                  </div>
                  <div>
                    <p className="text-xs font-bold uppercase text-slate-500">Salary Package</p>
                    <p className="mt-1 font-semibold text-emerald-700">Net: PKR {salarySummary.net.toLocaleString()}/mo</p>
                    <p className="text-xs text-slate-600">Gross: PKR {salarySummary.gross.toLocaleString()}</p>
                  </div>
                </div>
                <div className="flex gap-3">
                  <button type="button" onClick={() => window.print()} className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700">
                    <Printer className="h-4 w-4" /> Print Employee Form
                  </button>
                  <button type="button" onClick={() => showToast('info', 'ID Card Ready', 'Employee ID card generated.')} className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700">
                    <CreditCard className="h-4 w-4" /> Employee ID Card
                  </button>
                </div>
              </div>
            )}
          </motion.div>
        </AnimatePresence>

        <div className="mt-8 flex items-center justify-between border-t border-slate-100 pt-5">
          <button type="button" disabled={step === 0} onClick={() => setStep((s) => s - 1)} className="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 disabled:opacity-40">
            <ChevronLeft className="h-4 w-4" /> Previous
          </button>
          <div className="flex gap-2">
            <button type="button" disabled={submitting} onClick={() => handleSubmit(true)} className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700">
              Save Draft
            </button>
            {step < STEPS.length - 1 ? (
              <button
                type="button"
                onClick={() => {
                  if (validateStep(step)) setStep((s) => s + 1);
                }}
                className="inline-flex items-center gap-1 rounded-xl bg-blue-600 px-5 py-2 text-xs font-semibold text-white"
              >
                Next <ChevronRight className="h-4 w-4" />
              </button>
            ) : (
              <button type="button" disabled={submitting} onClick={() => handleSubmit(false)} className="rounded-xl bg-gradient-to-r from-blue-600 to-violet-600 px-6 py-2 text-xs font-semibold text-white">
                Submit Employee
              </button>
            )}
          </div>
        </div>
      </div>
    </div>
  );
};
