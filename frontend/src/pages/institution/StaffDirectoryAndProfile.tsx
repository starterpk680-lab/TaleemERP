import React, { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { UserCheck, Eye, RefreshCw, FileText, Upload, Download, Printer, Ban, Trash2, ShieldCheck } from 'lucide-react';
import { DataTable, Column } from '../../components/ui/DataTable';
import { AnimatedModal } from '../../components/ui/MotionPrimitives';
import { useTenantWorkspace } from './InstitutionLayout';
import { EmployeeRecord, INITIAL_EMPLOYEES } from './institutionMockData';
import { useToast } from '../../context/ToastContext';
import { apiClient } from '../../api/client';

const mergeEmployees = (primary: EmployeeRecord[], secondary: EmployeeRecord[]): EmployeeRecord[] => {
  const seen = new Set<string>();
  const out: EmployeeRecord[] = [];
  for (const item of [...primary, ...secondary]) {
    const key = item.employee_code || String(item.id);
    if (!seen.has(key)) {
      seen.add(key);
      out.push(item);
    }
  }
  return out;
};

const STAFF_HEADERS = [
  'Employee Code',
  'Full Name',
  'Father Name',
  'Gender',
  'DOB',
  'CNIC',
  'Phone',
  'Email',
  'City',
  'Current Address',
  'Category',
  'Department',
  'Designation',
  'Employment Type',
  'Lifecycle Status',
  'Joining Date',
  'Branch',
  'Highest Qualification',
  'Degree',
  'Institution Name',
  'Experience Years',
  'Basic Salary PKR',
  'House Allowance PKR',
  'Medical Allowance PKR',
  'Transport Allowance PKR',
  'Tax Deduction PKR',
  'Net Salary PKR',
];

export const StaffDirectoryPage: React.FC = () => {
  const { slug, activeBranchId } = useTenantWorkspace();
  const { showToast } = useToast();
  const [employees, setEmployees] = useState<EmployeeRecord[]>(() => {
    try {
      const local: EmployeeRecord[] = JSON.parse(localStorage.getItem(`erp_employees_${slug}`) || '[]');
      return mergeEmployees(local, INITIAL_EMPLOYEES);
    } catch {
      return INITIAL_EMPLOYEES;
    }
  });
  const [categoryFilter, setCategoryFilter] = useState('all');
  const [lifecycleTarget, setLifecycleTarget] = useState<EmployeeRecord | null>(null);
  const [nextStatus, setNextStatus] = useState<EmployeeRecord['lifecycle_status']>('confirmation');
  const [detailTarget, setDetailTarget] = useState<EmployeeRecord | null>(null);
  const [importOpen, setImportOpen] = useState(false);
  const [importFile, setImportFile] = useState<File | null>(null);
  const [terminateTarget, setTerminateTarget] = useState<EmployeeRecord | null>(null);
  const [termType, setTermType] = useState<'terminated' | 'blacklisted'>('terminated');
  const [termReason, setTermReason] = useState('');
  const [blacklist, setBlacklist] = useState<any[]>(() => {
    try {
      return JSON.parse(localStorage.getItem(`erp_staff_blacklist_${slug}`) || '[]');
    } catch {
      return [];
    }
  });

  useEffect(() => {
    apiClient
      .get(`/app/${slug}/employees`)
      .then((res) => {
        const rows: EmployeeRecord[] = res.data?.data;
        if (Array.isArray(rows) && rows.length > 0) {
          setEmployees((prev) => {
            const merged = mergeEmployees(rows, prev);
            localStorage.setItem(`erp_employees_${slug}`, JSON.stringify(rows));
            return merged;
          });
        }
      })
      .catch(() => {});

    apiClient
      .get(`/app/${slug}/employees/blacklist`)
      .then((res) => {
        if (Array.isArray(res.data?.data)) {
          setBlacklist(res.data.data);
          localStorage.setItem(`erp_staff_blacklist_${slug}`, JSON.stringify(res.data.data));
        }
      })
      .catch(() => {});
  }, [slug]);

  const scoped = employees.filter((e) => {
    if (activeBranchId !== 'all' && e.branch_id !== activeBranchId) return false;
    if (categoryFilter !== 'all' && e.category !== categoryFilter) return false;
    return true;
  });

  const csvCell = (val: unknown) => `"${String(val ?? '').replace(/"/g, '""')}"`;

  const downloadTemplateCsv = () => {
    const sample = [
      'EMP-2026-9001',
      'Dr. Sana Tariq',
      'Tariq Mahmood',
      'female',
      '1990-08-12',
      '35202-1112223-4',
      '0300-5556677',
      'sana@example.com',
      'Lahore',
      'Gulberg III, Lahore',
      'teaching',
      'Science',
      'Senior Lecturer',
      'permanent',
      'confirmation',
      '2026-12-01',
      'Main Campus',
      'M.Phil',
      'M.Phil Chemistry',
      'Punjab University',
      '5',
      '55000',
      '5000',
      '2500',
      '2500',
      '1000',
      '64000',
    ];
    const csv = `${STAFF_HEADERS.map(csvCell).join(',')}\n${sample.map(csvCell).join(',')}\n`;
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${slug}-staff-template.csv`;
    a.click();
    URL.revokeObjectURL(url);
    showToast('success', 'Template Downloaded', 'Fill in your staff rows and upload via Bulk Import.');
  };

  const exportCsv = () => {
    const rows = scoped.map((e) => {
      const d = e.details || {};
      return [
        e.employee_code,
        e.full_name,
        d.father_name || '',
        d.gender || '',
        d.dob || '',
        d.cnic || '',
        e.phone,
        d.email || '',
        d.city || '',
        d.current_address || '',
        e.category,
        d.department || '',
        e.designation,
        e.employment_type,
        e.lifecycle_status,
        e.joining_date,
        e.branch_name,
        d.highest_qualification || '',
        d.degree || '',
        d.institution_name || '',
        d.experience_years ?? 0,
        e.basic_salary_pkr,
        d.house_allowance ?? 0,
        d.medical_allowance ?? 0,
        d.transport_allowance ?? 0,
        d.tax_deduction ?? 0,
        e.net_salary_pkr,
      ]
        .map(csvCell)
        .join(',');
    });
    const blob = new Blob([`${STAFF_HEADERS.map(csvCell).join(',')}\n${rows.join('\n')}`], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${slug}-staff-export.csv`;
    a.click();
    URL.revokeObjectURL(url);
    showToast('success', 'Exported', `Exported ${scoped.length} staff member(s) with all fields.`);
  };

  const printStaffPdf = (e: EmployeeRecord) => {
    const d = e.details || {};
    const win = window.open('', '_blank', 'width=850,height=950');
    if (!win) {
      showToast('info', 'Popup Blocked', 'Please allow popups to download/print the PDF staff record.');
      return;
    }
    const row = (label: string, val: unknown) =>
      `<div class="item"><span>${label}</span><strong>${String(val || '—')}</strong></div>`;
    win.document.write(`<!doctype html><html><head><title>${e.full_name} - Staff Record</title><style>
      body{font-family:Arial,sans-serif;padding:32px;color:#0f172a;line-height:1.45}
      h1{margin:0;font-size:22px} .sub{color:#475569;font-size:13px;margin-bottom:20px}
      h2{font-size:14px;text-transform:uppercase;color:#1d4ed8;border-bottom:1px solid #cbd5e1;padding-bottom:4px;margin-top:20px}
      .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:8px}
      .item{background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:8px}
      .item span{display:block;font-size:11px;color:#64748b} .item strong{font-size:13px}
      @media print{body{padding:16px}}
    </style></head><body>
      <h1>Staff Onboarding &amp; HR Record</h1>
      <div class="sub">Institution: /app/${slug} &bull; Code: <strong>${e.employee_code}</strong> &bull; Status: <strong style="text-transform:uppercase">${e.lifecycle_status}</strong></div>
      <h2>1. Personal &amp; Contact</h2>
      <div class="grid">
        ${row('Full Name', e.full_name)} ${row('Father Name', d.father_name)} ${row('CNIC', d.cnic)}
        ${row('Phone', e.phone)} ${row('Email', d.email)} ${row('City / Address', d.current_address || d.city)}
      </div>
      <h2>2. Employment &amp; Qualifications</h2>
      <div class="grid">
        ${row('Branch', e.branch_name)} ${row('Category', e.category)} ${row('Designation', e.designation)}
        ${row('Employment Type', e.employment_type)} ${row('Joining Date', e.joining_date)} ${row('Qualification', d.degree || d.highest_qualification)}
      </div>
      <h2>3. Salary Structure (PKR)</h2>
      <div class="grid">
        ${row('Basic Salary', 'PKR ' + Number(e.basic_salary_pkr || 0).toLocaleString())} ${row('Gross Salary', 'PKR ' + Number(e.gross_salary_pkr || 0).toLocaleString())} ${row('Net Salary', 'PKR ' + Number(e.net_salary_pkr || 0).toLocaleString())}
        ${row('House / Medical / Transport', `${d.house_allowance || 0} / ${d.medical_allowance || 0} / ${d.transport_allowance || 0}`)} ${row('Tax Deduction', 'PKR ' + Number(d.tax_deduction || 0).toLocaleString())} ${row('Payment Method', d.payment_method || 'bank_transfer')}
      </div>
      <script>window.onload=function(){window.print();};</script>
    </body></html>`);
    win.document.close();
  };

  const handleTerminateStaff = async () => {
    if (!terminateTarget) return;
    if (!termReason.trim()) {
      showToast('error', 'Reason Required', 'Please enter a reason before terminating or blacklisting.');
      return;
    }
    const d = terminateTarget.details || {};
    const res = await apiClient
      .post(`/app/${slug}/employees/${terminateTarget.id}/terminate`, {
        action_type: termType,
        reason: termReason.trim(),
        staff_name: terminateTarget.full_name,
        employee_code: terminateTarget.employee_code,
        cnic: d.cnic || null,
        phone: terminateTarget.phone || d.phone || null,
      })
      .catch(() => null);

    const entry = res?.data?.data ?? {
      id: Date.now(),
      staff_name: terminateTarget.full_name,
      employee_code: terminateTarget.employee_code,
      cnic: d.cnic || null,
      phone: terminateTarget.phone || d.phone || null,
      action_type: termType,
      reason: termReason.trim(),
      status: 'active',
      created_at: new Date().toISOString().slice(0, 10),
    };
    const nextBl = [entry, ...blacklist];
    setBlacklist(nextBl);
    localStorage.setItem(`erp_staff_blacklist_${slug}`, JSON.stringify(nextBl));

    setEmployees((prev) => {
      const next = prev.map((e) => (e.id === terminateTarget.id ? { ...e, lifecycle_status: 'termination' as const } : e));
      localStorage.setItem(`erp_employees_${slug}`, JSON.stringify(next));
      return next;
    });
    showToast('info', `Staff ${termType === 'blacklisted' ? 'Blacklisted' : 'Terminated'}`, `${terminateTarget.full_name} archived in Blacklist/Termination history.`);
    setTerminateTarget(null);
  };

  const handleDeleteStaff = async () => {
    if (!terminateTarget) return;
    await apiClient.delete(`/app/${slug}/employees/${terminateTarget.id}`).catch(() => {});
    setEmployees((prev) => {
      const next = prev.filter((e) => e.id !== terminateTarget.id);
      localStorage.setItem(`erp_employees_${slug}`, JSON.stringify(next));
      return next;
    });
    showToast('info', 'Staff Removed', `${terminateTarget.full_name} removed from directory.`);
    setTerminateTarget(null);
  };

  const handleWhitelist = async (item: any) => {
    await apiClient
      .post(`/app/${slug}/employees/blacklist/${item.id}/whitelist`, { whitelist_note: 'Whitelisted by School Admin' })
      .catch(() => {});
    const next = blacklist.map((b) => (b.id === item.id ? { ...b, status: 'whitelisted' } : b));
    setBlacklist(next);
    localStorage.setItem(`erp_staff_blacklist_${slug}`, JSON.stringify(next));
    showToast('success', 'Staff Whitelisted', `${item.staff_name} can now be onboarded again.`);
  };

  const columns: Column<EmployeeRecord>[] = [
    {
      key: 'full_name',
      header: 'Employee',
      sortable: true,
      sortValue: (r) => r.full_name,
      render: (r) => (
        <button type="button" onClick={() => setDetailTarget(r)} className="text-left group">
          <p className="font-semibold text-slate-900 group-hover:text-blue-600">{r.full_name}</p>
          <p className="text-xs text-slate-500">{r.employee_code} • {r.branch_name}</p>
        </button>
      ),
    },
    { key: 'designation', header: 'Designation', render: (r) => <span>{r.designation} ({r.category})</span> },
    { key: 'net_salary_pkr', header: 'Net Salary', sortable: true, sortValue: (r) => r.net_salary_pkr, render: (r) => <span className="font-semibold">PKR {r.net_salary_pkr.toLocaleString()}</span> },
    {
      key: 'lifecycle_status',
      header: 'Lifecycle',
      render: (r) => (
        <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${r.lifecycle_status === 'termination' ? 'bg-rose-100 text-rose-700' : 'bg-blue-50 text-blue-700'}`}>
          {r.lifecycle_status}
        </span>
      ),
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (r) => (
        <div className="flex items-center gap-1.5 whitespace-nowrap">
          <button
            type="button"
            onClick={() => setDetailTarget(r)}
            className="inline-flex items-center gap-1 rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-100"
          >
            <Eye className="h-3.5 w-3.5" /> Full Info
          </button>
          <button
            type="button"
            onClick={() => printStaffPdf(r)}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <Printer className="h-3.5 w-3.5" /> PDF
          </button>
          <Link to={`/app/${slug}/staff/${r.id}`} className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">
            Form
          </Link>
          <button
            type="button"
            onClick={() => {
              setLifecycleTarget(r);
              setNextStatus(r.lifecycle_status);
            }}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <RefreshCw className="h-3.5 w-3.5" /> Lifecycle
          </button>
          <button
            type="button"
            onClick={() => {
              setTerminateTarget(r);
              setTermReason('');
            }}
            className="inline-flex items-center gap-1 rounded-lg bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-100"
          >
            <Ban className="h-3.5 w-3.5" /> Terminate / Remove
          </button>
        </div>
      ),
    },
  ];

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Staff &amp; Employee Directory</h1>
          <p className="text-sm text-slate-500">Manage teaching &amp; non-teaching staff, full records, PDF exports, and termination history.</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <button type="button" onClick={downloadTemplateCsv} className="inline-flex items-center gap-1.5 rounded-xl border border-blue-200 bg-blue-50 px-3.5 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100">
            <FileText className="h-4 w-4" /> Template
          </button>
          <button type="button" onClick={() => setImportOpen(true)} className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
            <Upload className="h-4 w-4" /> Bulk Import
          </button>
          <button type="button" onClick={exportCsv} className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
            <Download className="h-4 w-4" /> Export CSV
          </button>
          <Link to={`/app/${slug}/staff/register`} className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700">
            <UserCheck className="h-4 w-4" /> Onboard Employee
          </Link>
        </div>
      </div>

      <DataTable
        data={scoped}
        columns={columns}
        searchPlaceholder="Search employee name, code, or designation..."
        searchFilter={(r, q) => r.full_name.toLowerCase().includes(q) || r.employee_code.toLowerCase().includes(q)}
        toolbarExtra={
          <select value={categoryFilter} onChange={(e) => setCategoryFilter(e.target.value)} className="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700">
            <option value="all">All Categories</option>
            <option value="teaching">Teaching</option>
            <option value="administrative">Administrative</option>
            <option value="accounting">Accounting</option>
            <option value="reception">Reception</option>
          </select>
        }
      />

      <AnimatedModal open={!!lifecycleTarget} onClose={() => setLifecycleTarget(null)} title="Update Employee Lifecycle Status">
        {lifecycleTarget && (
          <div className="space-y-4 text-sm">
            <p>Updating status for <strong>{lifecycleTarget.full_name}</strong></p>
            <select
              value={nextStatus}
              onChange={(e) => setNextStatus(e.target.value as EmployeeRecord['lifecycle_status'])}
              className="w-full rounded-xl border border-slate-300 px-3 py-2"
            >
              <option value="joining">Joining</option>
              <option value="probation">Probation</option>
              <option value="confirmation">Confirmation</option>
              <option value="resignation">Resignation</option>
              <option value="termination">Termination</option>
              <option value="rejoining">Rejoining</option>
            </select>
            <button
              type="button"
              onClick={async () => {
                const updated = { ...lifecycleTarget, lifecycle_status: nextStatus };
                await apiClient.put(`/app/${slug}/employees/${lifecycleTarget.id}`, updated).catch(() => {});
                setEmployees((prev) => {
                  const next = prev.map((e) => (e.id === lifecycleTarget.id ? updated : e));
                  localStorage.setItem(`erp_employees_${slug}`, JSON.stringify(next));
                  return next;
                });
                showToast('success', 'Lifecycle Updated', `${lifecycleTarget.full_name} moved to ${nextStatus}.`);
                setLifecycleTarget(null);
              }}
              className="w-full rounded-xl bg-blue-600 py-2.5 font-semibold text-white"
            >
              Save Lifecycle Status
            </button>
          </div>
        )}
      </AnimatedModal>

      <AnimatedModal open={importOpen} onClose={() => setImportOpen(false)} title="Bulk CSV Staff Import">
        <div className="space-y-4 text-sm">
          <p className="text-xs text-slate-600">
            Download the template with all 27 staff header fields, fill in your staff data, and upload the CSV to import into MySQL.
          </p>
          <button
            type="button"
            onClick={downloadTemplateCsv}
            className="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100"
          >
            <Download className="h-3.5 w-3.5" /> Download Full CSV Template
          </button>
          <input
            type="file"
            accept=".csv,text/csv"
            onChange={(e) => setImportFile(e.target.files?.[0] ?? null)}
            className="w-full rounded-xl border border-dashed border-slate-300 p-4 text-xs"
          />
          <button
            type="button"
            onClick={async () => {
              if (!importFile) {
                showToast('error', 'No File Selected', 'Please choose a CSV file first.');
                return;
              }
              const text = await importFile.text();
              const lines = text.split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
              if (lines.length < 2) {
                showToast('error', 'Empty CSV', 'CSV must have a header row and at least one staff row.');
                return;
              }
              const parsedRows: any[] = lines.slice(1).map((line, idx) => {
                const c = line.split(/,(?=(?:(?:[^"]*"){2})*[^"]*$)/).map((v) => v.replace(/^"|"$/g, '').replace(/""/g, '"').trim());
                const details = {
                  employee_code: c[0] || `EMP-${Date.now()}-${idx}`,
                  full_name: c[1] || '',
                  father_name: c[2] || '',
                  gender: c[3] || 'male',
                  dob: c[4] || '',
                  cnic: c[5] || '',
                  phone: c[6] || '',
                  email: c[7] || '',
                  city: c[8] || 'Lahore',
                  current_address: c[9] || '',
                  category: c[10] || 'teaching',
                  department: c[11] || 'Science',
                  designation: c[12] || 'Lecturer',
                  employment_type: c[13] || 'permanent',
                  lifecycle_status: c[14] || 'joining',
                  joining_date: c[15] || new Date().toISOString().slice(0, 10),
                  branch_name: c[16] || 'Main Campus',
                  highest_qualification: c[17] || '',
                  degree: c[18] || '',
                  institution_name: c[19] || '',
                  experience_years: Number(c[20] || 0),
                  basic_salary: Number(c[21] || 0),
                  house_allowance: Number(c[22] || 0),
                  medical_allowance: Number(c[23] || 0),
                  transport_allowance: Number(c[24] || 0),
                  tax_deduction: Number(c[25] || 0),
                  net_salary_pkr: Number(c[26] || c[21] || 0),
                };
                return {
                  ...details,
                  branch_id: 1,
                  basic_salary_pkr: details.basic_salary,
                  gross_salary_pkr: details.basic_salary + details.house_allowance + details.medical_allowance + details.transport_allowance,
                  details,
                };
              }).filter((r) => r.full_name);

              const res = await apiClient.post(`/app/${slug}/employees/import`, { employees: parsedRows }).catch(() => null);
              const created: EmployeeRecord[] = res?.data?.data ?? parsedRows.map((r, i) => ({ id: Date.now() + i, ...r }));
              setEmployees((prev) => mergeEmployees(created, prev));
              const local = JSON.parse(localStorage.getItem(`erp_employees_${slug}`) || '[]');
              localStorage.setItem(`erp_employees_${slug}`, JSON.stringify(mergeEmployees(created, local)));
              showToast('success', 'Staff Imported', `Imported ${parsedRows.length} staff member(s) into ${slug}.`);
              setImportFile(null);
              setImportOpen(false);
            }}
            className="w-full rounded-xl bg-blue-600 py-2.5 font-semibold text-white hover:bg-blue-700"
          >
            Import Staff Now
          </button>
        </div>
      </AnimatedModal>

      <AnimatedModal open={!!detailTarget} onClose={() => setDetailTarget(null)} title="Complete Staff Onboarding Record">
        {detailTarget && (() => {
          const d = detailTarget.details || {};
          const items: [string, unknown][] = [
            ['Employee Code', detailTarget.employee_code],
            ['Full Name', detailTarget.full_name],
            ['Father Name', d.father_name],
            ['Gender', d.gender],
            ['CNIC', d.cnic],
            ['Phone', detailTarget.phone],
            ['Email', d.email],
            ['City / Address', d.current_address || d.city],
            ['Branch', detailTarget.branch_name],
            ['Category', detailTarget.category],
            ['Department', d.department],
            ['Designation', detailTarget.designation],
            ['Employment Type', detailTarget.employment_type],
            ['Lifecycle Status', detailTarget.lifecycle_status],
            ['Joining Date', detailTarget.joining_date],
            ['Qualification', d.degree || d.highest_qualification],
            ['University / Institute', d.institution_name],
            ['Basic Salary', `PKR ${Number(detailTarget.basic_salary_pkr || 0).toLocaleString()}`],
            ['Gross Salary', `PKR ${Number(detailTarget.gross_salary_pkr || 0).toLocaleString()}`],
            ['Net Salary', `PKR ${Number(detailTarget.net_salary_pkr || 0).toLocaleString()}`],
          ];
          return (
            <div className="space-y-4 text-xs">
              <div className="grid grid-cols-2 sm:grid-cols-3 gap-2.5 max-h-[60vh] overflow-y-auto pr-1">
                {items.map(([label, val]) => (
                  <div key={label} className="rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                    <span className="block text-[11px] text-slate-500">{label}</span>
                    <strong className="text-slate-900 break-words">{String(val || '—')}</strong>
                  </div>
                ))}
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => printStaffPdf(detailTarget)}
                  className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 font-semibold text-white hover:bg-blue-700"
                >
                  <Printer className="h-4 w-4" /> Download / Print PDF
                </button>
              </div>
            </div>
          );
        })()}
      </AnimatedModal>

      <AnimatedModal open={!!terminateTarget} onClose={() => setTerminateTarget(null)} title="Terminate, Blacklist, or Remove Staff">
        {terminateTarget && (
          <div className="space-y-4 text-xs">
            <div className="rounded-xl bg-slate-50 p-3 border border-slate-200">
              <p className="font-bold text-slate-900">{terminateTarget.full_name}</p>
              <p className="text-slate-500">{terminateTarget.employee_code} • {terminateTarget.designation}</p>
            </div>
            <div>
              <label className="block font-semibold text-slate-700">Action Type</label>
              <select
                value={termType}
                onChange={(e) => setTermType(e.target.value as 'terminated' | 'blacklisted')}
                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2"
              >
                <option value="terminated">Terminate (Keep in History &amp; Alert on Re-Hiring)</option>
                <option value="blacklisted">Blacklist (Keep in History &amp; Block Until Whitelisted)</option>
              </select>
            </div>
            <div>
              <label className="block font-semibold text-slate-700">Reason (Required for Terminate/Blacklist)</label>
              <textarea
                rows={3}
                value={termReason}
                onChange={(e) => setTermReason(e.target.value)}
                placeholder="e.g. Misconduct, contract violation, or resignation without notice..."
                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2"
              />
            </div>
            <div className="flex flex-wrap gap-2 pt-2">
              <button
                type="button"
                onClick={handleTerminateStaff}
                className="flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl bg-amber-500 py-2.5 font-semibold text-white hover:bg-amber-600"
              >
                <Ban className="h-4 w-4" /> {termType === 'blacklisted' ? 'Blacklist Staff' : 'Terminate Staff'}
              </button>
              <button
                type="button"
                onClick={handleDeleteStaff}
                className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-rose-600 px-4 py-2.5 font-semibold text-white hover:bg-rose-700"
              >
                <Trash2 className="h-4 w-4" /> Delete Permanently
              </button>
            </div>
          </div>
        )}
      </AnimatedModal>

      {/* Terminated & Blacklisted Staff History */}
      <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
        <div>
          <h2 className="font-display text-base font-bold text-slate-900">
            Terminated &amp; Blacklisted Staff History ({blacklist.length})
          </h2>
          <p className="text-xs text-slate-500">
            If a terminated or blacklisted staff member applies again, onboarding will catch them and show the reason. School Admin can whitelist them here.
          </p>
        </div>
        {blacklist.length === 0 ? (
          <p className="text-xs text-slate-400">No terminated or blacklisted staff recorded.</p>
        ) : (
          <div className="space-y-2">
            {blacklist.map((item) => (
              <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs">
                <div>
                  <p className="font-bold text-slate-900">
                    {item.staff_name} <span className="font-normal text-slate-500">({item.employee_code || '—'})</span>
                  </p>
                  <p className="text-slate-600">
                    <span className="font-semibold capitalize">{item.action_type}:</span> {item.reason}
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  <span
                    className={`rounded-full px-2.5 py-0.5 font-semibold capitalize ${
                      item.status === 'whitelisted' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'
                    }`}
                  >
                    {item.status === 'whitelisted' ? 'Whitelisted' : 'Active Block'}
                  </span>
                  {item.status !== 'whitelisted' && (
                    <button
                      type="button"
                      onClick={() => handleWhitelist(item)}
                      className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1 font-semibold text-white hover:bg-emerald-700"
                    >
                      <ShieldCheck className="h-3.5 w-3.5" /> Whitelist for Onboarding
                    </button>
                  )}
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
};

export const EmployeeProfilePage: React.FC = () => {
  const { id, slug = 'demo-school' } = useParams();
  const { showToast } = useToast();
  const [employee, setEmployee] = useState<EmployeeRecord>(() => {
    try {
      const local: EmployeeRecord[] = JSON.parse(localStorage.getItem(`erp_employees_${slug}`) || '[]');
      return [...local, ...INITIAL_EMPLOYEES].find((e) => e.id === Number(id)) ?? INITIAL_EMPLOYEES[0];
    } catch {
      return INITIAL_EMPLOYEES[0];
    }
  });

  useEffect(() => {
    apiClient
      .get(`/app/${slug}/employees`)
      .then((res) => {
        const rows: EmployeeRecord[] = res.data?.data;
        if (Array.isArray(rows)) {
          const found = rows.find((e) => Number(e.id) === Number(id));
          if (found) setEmployee(found);
        }
      })
      .catch(() => {});
  }, [slug, id]);

  const d = employee.details || {};
  const [formState, setFormState] = useState<Record<string, any>>({
    full_name: employee.full_name,
    employee_code: employee.employee_code,
    father_name: d.father_name || '',
    gender: d.gender || 'male',
    dob: d.dob || '',
    cnic: d.cnic || '',
    phone: employee.phone,
    email: d.email || '',
    city: d.city || '',
    current_address: d.current_address || '',
    category: employee.category,
    department: d.department || '',
    designation: employee.designation,
    employment_type: employee.employment_type,
    lifecycle_status: employee.lifecycle_status,
    joining_date: employee.joining_date,
    highest_qualification: d.highest_qualification || '',
    degree: d.degree || '',
    institution_name: d.institution_name || '',
    basic_salary_pkr: employee.basic_salary_pkr,
    gross_salary_pkr: employee.gross_salary_pkr,
    net_salary_pkr: employee.net_salary_pkr,
  });

  useEffect(() => {
    const det = employee.details || {};
    setFormState({
      full_name: employee.full_name,
      employee_code: employee.employee_code,
      father_name: det.father_name || '',
      gender: det.gender || 'male',
      dob: det.dob || '',
      cnic: det.cnic || '',
      phone: employee.phone,
      email: det.email || '',
      city: det.city || '',
      current_address: det.current_address || '',
      category: employee.category,
      department: det.department || '',
      designation: employee.designation,
      employment_type: employee.employment_type,
      lifecycle_status: employee.lifecycle_status,
      joining_date: employee.joining_date,
      highest_qualification: det.highest_qualification || '',
      degree: det.degree || '',
      institution_name: det.institution_name || '',
      basic_salary_pkr: employee.basic_salary_pkr,
      gross_salary_pkr: employee.gross_salary_pkr,
      net_salary_pkr: employee.net_salary_pkr,
    });
  }, [employee]);

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    const updated: EmployeeRecord = {
      ...employee,
      ...formState,
      basic_salary_pkr: Number(formState.basic_salary_pkr || 0),
      gross_salary_pkr: Number(formState.gross_salary_pkr || 0),
      net_salary_pkr: Number(formState.net_salary_pkr || 0),
      details: { ...(employee.details || {}), ...formState },
    };
    await apiClient.put(`/app/${slug}/employees/${employee.id}`, updated).catch(() => {});
    setEmployee(updated);
    const local: EmployeeRecord[] = JSON.parse(localStorage.getItem(`erp_employees_${slug}`) || '[]');
    localStorage.setItem(
      `erp_employees_${slug}`,
      JSON.stringify([updated, ...local.filter((item) => item.id !== updated.id)]),
    );
    showToast('success', 'Staff Record Saved', `${updated.full_name} updated in database.`);
  };

  const field = (label: string, key: string, type = 'text') => (
    <div key={key}>
      <label className="block text-xs font-semibold text-slate-600">{label}</label>
      <input
        type={type}
        value={formState[key] ?? ''}
        onChange={(e) => setFormState((p) => ({ ...p, [key]: e.target.value }))}
        className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
      />
    </div>
  );

  return (
    <form onSubmit={handleSave} className="space-y-6">
      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm flex flex-wrap items-center justify-between gap-4">
        <div>
          <span className="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold capitalize text-blue-700">
            {formState.lifecycle_status}
          </span>
          <h1 className="mt-2 font-display text-2xl font-bold text-slate-900">{formState.full_name}</h1>
          <p className="text-sm text-slate-500">
            {formState.employee_code} • {employee.branch_name} • {formState.designation}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={() => window.print()}
            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <Printer className="h-4 w-4" /> Print / Save PDF
          </button>
          <button
            type="submit"
            className="rounded-xl bg-blue-600 px-5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
          >
            Save Staff Form
          </button>
        </div>
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-6">
        <div>
          <h2 className="font-display text-base font-bold text-slate-900 border-b border-slate-100 pb-2">1. Personal &amp; Contact Information</h2>
          <div className="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-3">
            {field('Full Name', 'full_name')}
            {field('Employee Code', 'employee_code')}
            {field('Father Name', 'father_name')}
            {field('Gender', 'gender')}
            {field('Date of Birth', 'dob', 'date')}
            {field('CNIC', 'cnic')}
            {field('Phone', 'phone')}
            {field('Email', 'email')}
            {field('Current Address / City', 'current_address')}
          </div>
        </div>

        <div>
          <h2 className="font-display text-base font-bold text-slate-900 border-b border-slate-100 pb-2">2. Employment &amp; Qualifications</h2>
          <div className="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-3">
            {field('Category', 'category')}
            {field('Department', 'department')}
            {field('Designation', 'designation')}
            {field('Employment Type', 'employment_type')}
            {field('Lifecycle Status', 'lifecycle_status')}
            {field('Joining Date', 'joining_date', 'date')}
            {field('Highest Qualification', 'highest_qualification')}
            {field('Degree', 'degree')}
            {field('University / Institute', 'institution_name')}
          </div>
        </div>

        <div>
          <h2 className="font-display text-base font-bold text-slate-900 border-b border-slate-100 pb-2">3. Salary Structure (PKR)</h2>
          <div className="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-3">
            {field('Basic Salary (PKR)', 'basic_salary_pkr', 'number')}
            {field('Gross Salary (PKR)', 'gross_salary_pkr', 'number')}
            {field('Net Salary (PKR)', 'net_salary_pkr', 'number')}
          </div>
        </div>
      </div>
    </form>
  );
};
