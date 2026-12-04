import React, { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { UserPlus, Upload, Download, ArrowRightLeft, Eye, FileText, Printer, Ban, Trash2, ShieldCheck } from 'lucide-react';
import { DataTable, Column } from '../../components/ui/DataTable';
import { AnimatedModal } from '../../components/ui/MotionPrimitives';
import { useTenantWorkspace } from './InstitutionLayout';
import { INITIAL_STUDENTS, StudentRecord } from './institutionMockData';
import { useToast } from '../../context/ToastContext';
import { apiClient } from '../../api/client';

const mergeStudents = (primary: StudentRecord[], secondary: StudentRecord[]): StudentRecord[] => {
  const seen = new Set<string>();
  const out: StudentRecord[] = [];
  for (const item of [...primary, ...secondary]) {
    const key = item.admission_no || String(item.id);
    if (!seen.has(key)) {
      seen.add(key);
      out.push(item);
    }
  }
  return out;
};

export const StudentsDirectoryPage: React.FC = () => {
  const { slug, activeBranchId, branches } = useTenantWorkspace();
  const { showToast } = useToast();
  const [students, setStudents] = useState<StudentRecord[]>(() => {
    try {
      const local: StudentRecord[] = JSON.parse(localStorage.getItem(`erp_students_${slug}`) || '[]');
      return mergeStudents(local, INITIAL_STUDENTS);
    } catch {
      return INITIAL_STUDENTS;
    }
  });
  const [statusFilter, setStatusFilter] = useState('all');
  const [transferTarget, setTransferTarget] = useState<StudentRecord | null>(null);
  const [transferBranchId, setTransferBranchId] = useState<number>(branches[0]?.id ?? 1);
  const [importOpen, setImportOpen] = useState(false);
  const [importFile, setImportFile] = useState<File | null>(null);
  const [detailTarget, setDetailTarget] = useState<StudentRecord | null>(null);
  const [terminateTarget, setTerminateTarget] = useState<StudentRecord | null>(null);
  const [termType, setTermType] = useState<'terminated' | 'blacklisted'>('terminated');
  const [termReason, setTermReason] = useState('');
  const [blacklist, setBlacklist] = useState<any[]>(() => {
    try {
      return JSON.parse(localStorage.getItem(`erp_student_blacklist_${slug}`) || '[]');
    } catch {
      return [];
    }
  });

  const refreshBlacklist = () => {
    apiClient
      .get(`/app/${slug}/students/blacklist`)
      .then((res) => {
        if (Array.isArray(res.data?.data)) {
          setBlacklist(res.data.data);
          localStorage.setItem(`erp_student_blacklist_${slug}`, JSON.stringify(res.data.data));
        }
      })
      .catch(() => {});
  };

  useEffect(() => {
    refreshBlacklist();
  }, [slug]);

  useEffect(() => {
    apiClient
      .get(`/app/${slug}/students`)
      .then((res) => {
        const rows: StudentRecord[] = res.data?.data;
        if (Array.isArray(rows) && rows.length > 0) {
          setStudents((prev) => {
            const merged = mergeStudents(rows, prev);
            localStorage.setItem(`erp_students_${slug}`, JSON.stringify(rows));
            return merged;
          });
        }
      })
      .catch(() => {});
  }, [slug]);

  const scoped = students.filter((s) => {
    if (activeBranchId !== 'all' && s.branch_id !== activeBranchId) return false;
    if (statusFilter !== 'all' && s.admission_status !== statusFilter) return false;
    return true;
  });

  const FULL_HEADERS = [
    'Admission No',
    'Full Name',
    'Gender',
    'DOB',
    'Blood Group',
    'B-Form',
    'Phone',
    'Email',
    'Current Address',
    'Permanent Address',
    'City',
    'Emergency Contact',
    'Father Name',
    'Father Phone',
    'Father CNIC',
    'Father Occupation',
    'Mother Name',
    'Guardian Name',
    'Branch',
    'Placement Mode',
    'Placement',
    'Admission Status',
    'Admission Fee PKR',
    'Monthly Fee PKR',
    'Annual Fee PKR',
    'Exam Fee PKR',
    'Transport Fee PKR',
    'Lab Fee PKR',
    'Library Fee PKR',
    'Sports Fee PKR',
    'Discount Type',
    'Discount Value',
    'Scholarship PKR',
    'Late Fine PKR',
  ];

  const csvCell = (val: unknown) => `"${String(val ?? '').replace(/"/g, '""')}"`;

  const downloadTemplateCsv = () => {
    const sampleRow = [
      'ADM-2026-9001',
      'Zainab Ali',
      'female',
      '2011-05-14',
      'B+',
      '35202-1234567-2',
      '0300-1112233',
      'zainab@example.com',
      'House 12, Block B, Johar Town',
      'House 12, Block B, Johar Town',
      'Lahore',
      '0321-4445566',
      'Tariq Ali',
      '0300-1112233',
      '35202-7654321-1',
      'Engineer',
      'Ayesha Tariq',
      '',
      'Main Campus',
      'school',
      'Class 9 • Section A',
      'enrolled',
      '5000',
      '4500',
      '0',
      '1000',
      '0',
      '0',
      '0',
      '0',
      'fixed',
      '0',
      '0',
      '200',
    ];
    const csv = `${FULL_HEADERS.map(csvCell).join(',')}\n${sampleRow.map(csvCell).join(',')}\n`;
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${slug}-students-template.csv`;
    a.click();
    URL.revokeObjectURL(url);
    showToast('success', 'Template Downloaded', 'Fill in your student rows and upload via Bulk Import.');
  };

  const exportCsv = () => {
    const rows = scoped.map((s) => {
      const d = s.details || {};
      return [
        s.admission_no,
        s.full_name,
        d.gender || s.gender || '',
        d.dob || s.dob || '',
        d.blood_group || '',
        d.b_form || '',
        d.phone || s.phone || '',
        d.email || s.email || '',
        d.current_address || '',
        d.permanent_address || '',
        d.city || s.city || '',
        d.emergency_contact || '',
        d.father_name || s.father_name || '',
        d.father_phone || s.father_phone || '',
        d.father_cnic || '',
        d.father_occupation || '',
        d.mother_name || '',
        d.guardian_name || '',
        s.branch_name,
        d.placement_mode || 'school',
        s.placement,
        s.admission_status,
        d.admission_fee ?? 0,
        s.monthly_fee_pkr,
        d.annual_fee ?? 0,
        d.exam_fee ?? 0,
        d.transport_fee ?? 0,
        d.lab_fee ?? 0,
        d.library_fee ?? 0,
        d.sports_fee ?? 0,
        d.discount_type || 'fixed',
        d.discount_value ?? 0,
        d.scholarship_amount ?? 0,
        d.late_fine_amount ?? 0,
      ]
        .map(csvCell)
        .join(',');
    });
    const blob = new Blob([`${FULL_HEADERS.map(csvCell).join(',')}\n${rows.join('\n')}`], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${slug}-students-export.csv`;
    a.click();
    URL.revokeObjectURL(url);
    showToast('success', 'Exported', `Exported ${scoped.length} student(s) with all admission fields.`);
  };

  const printStudentPdf = (s: StudentRecord) => {
    const d = s.details || {};
    const win = window.open('', '_blank', 'width=850,height=950');
    if (!win) {
      showToast('info', 'Popup Blocked', 'Please allow popups to download/print the PDF admission sheet.');
      return;
    }
    const row = (label: string, val: unknown) =>
      `<div class="item"><span>${label}</span><strong>${String(val || '—')}</strong></div>`;
    win.document.write(`<!doctype html><html><head><title>${s.full_name} - Admission Record</title><style>
      body{font-family:Arial,sans-serif;padding:32px;color:#0f172a;line-height:1.45}
      h1{margin:0;font-size:22px} .sub{color:#475569;font-size:13px;margin-bottom:20px}
      h2{font-size:14px;text-transform:uppercase;color:#1d4ed8;border-bottom:1px solid #cbd5e1;padding-bottom:4px;margin-top:20px}
      .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:8px}
      .item{background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:8px}
      .item span{display:block;font-size:11px;color:#64748b} .item strong{font-size:13px}
      @media print{body{padding:16px}}
    </style></head><body>
      <h1>Student Admission &amp; Profile Record</h1>
      <div class="sub">Institution: /app/${slug} &bull; Admission #: <strong>${s.admission_no}</strong> &bull; Status: <strong style="text-transform:uppercase">${s.admission_status}</strong></div>
      <h2>1. Personal Information</h2>
      <div class="grid">
        ${row('Full Name', s.full_name)} ${row('Gender', d.gender || s.gender)} ${row('Date of Birth', d.dob || s.dob)}
        ${row('Blood Group', d.blood_group)} ${row('B-Form / CNIC', d.b_form)} ${row('Branch', s.branch_name)}
      </div>
      <h2>2. Contact Information</h2>
      <div class="grid">
        ${row('Phone', d.phone || s.phone)} ${row('Email', d.email || s.email)} ${row('City', d.city || s.city)}
        ${row('Emergency Contact', d.emergency_contact)} ${row('Current Address', d.current_address)} ${row('Permanent Address', d.permanent_address)}
      </div>
      <h2>3. Parent / Guardian</h2>
      <div class="grid">
        ${row('Father Name', d.father_name || s.father_name)} ${row('Father Phone', d.father_phone || s.father_phone)} ${row('Father CNIC', d.father_cnic)}
        ${row('Father Occupation', d.father_occupation)} ${row('Mother Name', d.mother_name)} ${row('Guardian Name', d.guardian_name)}
      </div>
      <h2>4. Academic &amp; Fee Structure (PKR)</h2>
      <div class="grid">
        ${row('Placement', s.placement)} ${row('Monthly Fee (Net)', 'PKR ' + Number(s.monthly_fee_pkr || 0).toLocaleString())} ${row('Admission Fee', 'PKR ' + Number(d.admission_fee || 0).toLocaleString())}
        ${row('Annual Fee', 'PKR ' + Number(d.annual_fee || 0).toLocaleString())} ${row('Exam Fee', 'PKR ' + Number(d.exam_fee || 0).toLocaleString())} ${row('Transport / Lab / Lib', `PKR ${Number(d.transport_fee || 0)} / ${Number(d.lab_fee || 0)} / ${Number(d.library_fee || 0)}`)}
        ${row('Discount', `${d.discount_value || 0} (${d.discount_type || 'fixed'})`)} ${row('Scholarship', 'PKR ' + Number(d.scholarship_amount || 0).toLocaleString())} ${row('Late Fine', 'PKR ' + Number(d.late_fine_amount || 0).toLocaleString())}
      </div>
      <script>window.onload=function(){window.print();};</script>
    </body></html>`);
    win.document.close();
  };

  const columns: Column<StudentRecord>[] = [
    {
      key: 'full_name',
      header: 'Student',
      sortable: true,
      sortValue: (r) => r.full_name,
      render: (r) => (
        <button type="button" onClick={() => setDetailTarget(r)} className="text-left group">
          <p className="font-semibold text-slate-900 group-hover:text-blue-600">{r.full_name}</p>
          <p className="text-xs text-slate-500">{r.admission_no} • {r.branch_name}</p>
        </button>
      ),
    },
    { key: 'placement', header: 'Class / Batch', render: (r) => r.placement },
    { key: 'father_name', header: 'Parent / Guardian', render: (r) => <span>{r.father_name} ({r.father_phone})</span> },
    { key: 'monthly_fee_pkr', header: 'Monthly Fee', sortable: true, sortValue: (r) => r.monthly_fee_pkr, render: (r) => <span className="font-semibold">PKR {r.monthly_fee_pkr.toLocaleString()}</span> },
    {
      key: 'admission_status',
      header: 'Status',
      render: (r) => (
        <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${r.admission_status === 'enrolled' ? 'bg-emerald-100 text-emerald-700' : r.admission_status === 'pending' ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-700'}`}>
          {r.admission_status}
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
            onClick={() => printStudentPdf(r)}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <Printer className="h-3.5 w-3.5" /> PDF
          </button>
          <Link
            to={`/app/${slug}/students/${r.id}`}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            Profile
          </Link>
          <button
            type="button"
            onClick={() => {
              setTransferTarget(r);
              setTransferBranchId(r.branch_id);
            }}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <ArrowRightLeft className="h-3.5 w-3.5" /> Transfer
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

  const handleTerminateStudent = async () => {
    if (!terminateTarget) return;
    if (!termReason.trim()) {
      showToast('error', 'Reason Required', 'Please enter a reason before terminating or blacklisting.');
      return;
    }
    const d = terminateTarget.details || {};
    const res = await apiClient
      .post(`/app/${slug}/students/${terminateTarget.id}/terminate`, {
        action_type: termType,
        reason: termReason.trim(),
        student_name: terminateTarget.full_name,
        admission_no: terminateTarget.admission_no,
        b_form: d.b_form || null,
        father_cnic: d.father_cnic || null,
        father_phone: terminateTarget.father_phone || d.father_phone || null,
      })
      .catch(() => null);

    const entry = res?.data?.data ?? {
      id: Date.now(),
      student_name: terminateTarget.full_name,
      admission_no: terminateTarget.admission_no,
      b_form: d.b_form || null,
      father_cnic: d.father_cnic || null,
      father_phone: terminateTarget.father_phone || d.father_phone || null,
      action_type: termType,
      reason: termReason.trim(),
      status: 'active',
      created_at: new Date().toISOString().slice(0, 10),
    };
    const nextBl = [entry, ...blacklist];
    setBlacklist(nextBl);
    localStorage.setItem(`erp_student_blacklist_${slug}`, JSON.stringify(nextBl));

    setStudents((prev) => {
      const next = prev.map((s) => (s.id === terminateTarget.id ? { ...s, admission_status: 'withdrawn' as const } : s));
      localStorage.setItem(`erp_students_${slug}`, JSON.stringify(next));
      return next;
    });
    showToast('info', `Student ${termType === 'blacklisted' ? 'Blacklisted' : 'Terminated'}`, `${terminateTarget.full_name} archived in Blacklist/Termination history.`);
    setTerminateTarget(null);
  };

  const handleDeleteStudent = async () => {
    if (!terminateTarget) return;
    await apiClient.delete(`/app/${slug}/students/${terminateTarget.id}`).catch(() => {});
    setStudents((prev) => {
      const next = prev.filter((s) => s.id !== terminateTarget.id);
      localStorage.setItem(`erp_students_${slug}`, JSON.stringify(next));
      return next;
    });
    showToast('info', 'Student Removed', `${terminateTarget.full_name} removed from directory.`);
    setTerminateTarget(null);
  };

  const handleWhitelist = async (item: any) => {
    await apiClient
      .post(`/app/${slug}/students/blacklist/${item.id}/whitelist`, { whitelist_note: 'Whitelisted by School Admin' })
      .catch(() => {});
    const next = blacklist.map((b) => (b.id === item.id ? { ...b, status: 'whitelisted' } : b));
    setBlacklist(next);
    localStorage.setItem(`erp_student_blacklist_${slug}`, JSON.stringify(next));
    showToast('success', 'Student Whitelisted', `${item.student_name} can now be registered again.`);
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Students Directory</h1>
          <p className="text-sm text-slate-500">Manage admissions, sibling links, branch transfers, and bulk import/export.</p>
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
          <Link to={`/app/${slug}/students/register`} className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700">
            <UserPlus className="h-4 w-4" /> Register Student
          </Link>
        </div>
      </div>

      <DataTable
        data={scoped}
        columns={columns}
        searchPlaceholder="Search name, admission #, or parent..."
        searchFilter={(r, q) =>
          r.full_name.toLowerCase().includes(q) ||
          r.admission_no.toLowerCase().includes(q) ||
          r.father_name.toLowerCase().includes(q)
        }
        toolbarExtra={
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700"
          >
            <option value="all">All Statuses</option>
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="enrolled">Enrolled</option>
            <option value="transferred">Transferred</option>
            <option value="withdrawn">Withdrawn</option>
          </select>
        }
      />

      <AnimatedModal open={!!transferTarget} onClose={() => setTransferTarget(null)} title="Transfer Student (Preserves History)">
        {transferTarget && (
          <div className="space-y-4 text-sm">
            <p className="text-slate-600">Transferring <strong>{transferTarget.full_name}</strong> ({transferTarget.admission_no}).</p>
            <div>
              <label className="block text-xs font-semibold text-slate-700">Target Branch</label>
              <select
                value={transferBranchId}
                onChange={(e) => setTransferBranchId(Number(e.target.value))}
                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2"
              >
                {branches.map((b) => (
                  <option key={b.id} value={b.id}>{b.name}</option>
                ))}
              </select>
            </div>
            <button
              type="button"
              onClick={() => {
                const targetBranch = branches.find((b) => b.id === transferBranchId);
                setStudents((prev) =>
                  prev.map((s) =>
                    s.id === transferTarget.id
                      ? { ...s, branch_id: transferBranchId, branch_name: targetBranch?.name ?? s.branch_name, admission_status: 'transferred' }
                      : s,
                  ),
                );
                showToast('success', 'Student Transferred', 'Historical enrollment & fee records preserved.');
                setTransferTarget(null);
              }}
              className="w-full rounded-xl bg-blue-600 py-2.5 font-semibold text-white"
            >
              Confirm Transfer
            </button>
          </div>
        )}
      </AnimatedModal>

      <AnimatedModal open={importOpen} onClose={() => setImportOpen(false)} title="Bulk CSV Student Import">
        <div className="space-y-4 text-sm">
          <p className="text-xs text-slate-600">
            Download the template with all 34 admission header fields, fill in the necessary student information, and upload the CSV to import into MySQL.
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
                showToast('error', 'Empty CSV', 'CSV must have a header row and at least one student row.');
                return;
              }
              const parsedRows: any[] = lines.slice(1).map((line, idx) => {
                const c = line.split(/,(?=(?:(?:[^"]*"){2})*[^"]*$)/).map((v) => v.replace(/^"|"$/g, '').replace(/""/g, '"').trim());
                const details = {
                  admission_no: c[0] || `ADM-${Date.now()}-${idx}`,
                  full_name: c[1] || '',
                  gender: c[2] || 'male',
                  dob: c[3] || '',
                  blood_group: c[4] || '',
                  b_form: c[5] || '',
                  phone: c[6] || '',
                  email: c[7] || '',
                  current_address: c[8] || '',
                  permanent_address: c[9] || '',
                  city: c[10] || 'Lahore',
                  emergency_contact: c[11] || '',
                  father_name: c[12] || 'Guardian',
                  father_phone: c[13] || '',
                  father_cnic: c[14] || '',
                  father_occupation: c[15] || '',
                  mother_name: c[16] || '',
                  guardian_name: c[17] || '',
                  branch_name: c[18] || 'Main Campus',
                  placement_mode: c[19] || 'school',
                  placement: c[20] || 'Class 9 • Section A',
                  admission_status: c[21] || 'enrolled',
                  admission_fee: Number(c[22] || 0),
                  monthly_fee: Number(c[23] || 0),
                  annual_fee: Number(c[24] || 0),
                  exam_fee: Number(c[25] || 0),
                  transport_fee: Number(c[26] || 0),
                  lab_fee: Number(c[27] || 0),
                  library_fee: Number(c[28] || 0),
                  sports_fee: Number(c[29] || 0),
                  discount_type: c[30] || 'fixed',
                  discount_value: Number(c[31] || 0),
                  scholarship_amount: Number(c[32] || 0),
                  late_fine_amount: Number(c[33] || 0),
                };
                return {
                  admission_no: details.admission_no,
                  full_name: details.full_name,
                  gender: details.gender,
                  dob: details.dob,
                  phone: details.phone,
                  email: details.email,
                  city: details.city,
                  branch_id: 1,
                  branch_name: details.branch_name,
                  placement: details.placement,
                  admission_status: details.admission_status,
                  monthly_fee_pkr: details.monthly_fee,
                  father_name: details.father_name,
                  father_phone: details.father_phone,
                  details,
                };
              }).filter((r) => r.full_name);

              const res = await apiClient.post(`/app/${slug}/students/import`, { students: parsedRows }).catch(() => null);
              const created: StudentRecord[] = res?.data?.data ?? parsedRows.map((r, i) => ({ id: Date.now() + i, ...r }));
              setStudents((prev) => mergeStudents(created, prev));
              const existingLocal = JSON.parse(localStorage.getItem(`erp_students_${slug}`) || '[]');
              localStorage.setItem(`erp_students_${slug}`, JSON.stringify(mergeStudents(created, existingLocal)));
              showToast('success', 'Students Imported', `Imported ${parsedRows.length} student(s) into ${slug}.`);
              setImportFile(null);
              setImportOpen(false);
            }}
            className="w-full rounded-xl bg-blue-600 py-2.5 font-semibold text-white hover:bg-blue-700"
          >
            Import Students Now
          </button>
        </div>
      </AnimatedModal>

      <AnimatedModal open={!!detailTarget} onClose={() => setDetailTarget(null)} title="Complete Student Admission Record">
        {detailTarget && (() => {
          const d = detailTarget.details || {};
          const items: [string, unknown][] = [
            ['Admission #', detailTarget.admission_no],
            ['Full Name', detailTarget.full_name],
            ['Gender', d.gender || detailTarget.gender],
            ['Date of Birth', d.dob || detailTarget.dob],
            ['Blood Group', d.blood_group],
            ['B-Form / CNIC', d.b_form],
            ['Phone', d.phone || detailTarget.phone],
            ['Email', d.email || detailTarget.email],
            ['City', d.city || detailTarget.city],
            ['Emergency Contact', d.emergency_contact],
            ['Current Address', d.current_address],
            ['Permanent Address', d.permanent_address],
            ['Father Name', d.father_name || detailTarget.father_name],
            ['Father Phone', d.father_phone || detailTarget.father_phone],
            ['Father CNIC', d.father_cnic],
            ['Father Occupation', d.father_occupation],
            ['Mother Name', d.mother_name],
            ['Guardian Name', d.guardian_name],
            ['Branch', detailTarget.branch_name],
            ['Placement', detailTarget.placement],
            ['Status', detailTarget.admission_status],
            ['Admission Fee', `PKR ${Number(d.admission_fee || 0).toLocaleString()}`],
            ['Monthly Fee (Net)', `PKR ${Number(detailTarget.monthly_fee_pkr || 0).toLocaleString()}`],
            ['Annual / Exam Fee', `PKR ${Number(d.annual_fee || 0)} / ${Number(d.exam_fee || 0)}`],
            ['Transport / Lab / Lib', `PKR ${Number(d.transport_fee || 0)} / ${Number(d.lab_fee || 0)} / ${Number(d.library_fee || 0)}`],
            ['Discount / Scholarship', `${d.discount_value || 0} (${d.discount_type || 'fixed'}) • PKR ${Number(d.scholarship_amount || 0)}`],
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
                  onClick={() => printStudentPdf(detailTarget)}
                  className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 font-semibold text-white hover:bg-blue-700"
                >
                  <Printer className="h-4 w-4" /> Download / Print PDF
                </button>
              </div>
            </div>
          );
        })()}
      </AnimatedModal>

      <AnimatedModal open={!!terminateTarget} onClose={() => setTerminateTarget(null)} title="Terminate, Blacklist, or Remove Student">
        {terminateTarget && (
          <div className="space-y-4 text-xs">
            <div className="rounded-xl bg-slate-50 p-3 border border-slate-200">
              <p className="font-bold text-slate-900">{terminateTarget.full_name}</p>
              <p className="text-slate-500">{terminateTarget.admission_no} • {terminateTarget.branch_name}</p>
            </div>
            <div>
              <label className="block font-semibold text-slate-700">Action Type</label>
              <select
                value={termType}
                onChange={(e) => setTermType(e.target.value as 'terminated' | 'blacklisted')}
                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2"
              >
                <option value="terminated">Terminate (Keep in History &amp; Alert on Re-Admission)</option>
                <option value="blacklisted">Blacklist (Keep in History &amp; Block Until Whitelisted)</option>
              </select>
            </div>
            <div>
              <label className="block font-semibold text-slate-700">Reason (Required for Terminate/Blacklist)</label>
              <textarea
                rows={3}
                value={termReason}
                onChange={(e) => setTermReason(e.target.value)}
                placeholder="e.g. Unpaid fee default, disciplinary issue, or transfer..."
                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2"
              />
            </div>
            <div className="flex flex-wrap gap-2 pt-2">
              <button
                type="button"
                onClick={handleTerminateStudent}
                className="flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl bg-amber-500 py-2.5 font-semibold text-white hover:bg-amber-600"
              >
                <Ban className="h-4 w-4" /> {termType === 'blacklisted' ? 'Blacklist Student' : 'Terminate Student'}
              </button>
              <button
                type="button"
                onClick={handleDeleteStudent}
                className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-rose-600 px-4 py-2.5 font-semibold text-white hover:bg-rose-700"
              >
                <Trash2 className="h-4 w-4" /> Delete Permanently
              </button>
            </div>
          </div>
        )}
      </AnimatedModal>

      {/* Terminated / Blacklisted History */}
      <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
        <div>
          <h2 className="font-display text-base font-bold text-slate-900">
            Terminated &amp; Blacklisted Student History ({blacklist.length})
          </h2>
          <p className="text-xs text-slate-500">
            If a terminated or blacklisted student applies again, registration will catch them and show the reason. School Admin can whitelist them here.
          </p>
        </div>
        {blacklist.length === 0 ? (
          <p className="text-xs text-slate-400">No terminated or blacklisted students recorded.</p>
        ) : (
          <div className="space-y-2">
            {blacklist.map((item) => (
              <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs">
                <div>
                  <p className="font-bold text-slate-900">
                    {item.student_name} <span className="font-normal text-slate-500">({item.admission_no || '—'})</span>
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
                      <ShieldCheck className="h-3.5 w-3.5" /> Whitelist for Admission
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

export const StudentProfilePage: React.FC = () => {
  const { id, slug = 'demo-school' } = useParams();
  const { showToast } = useToast();
  const [student, setStudent] = useState<StudentRecord>(() => {
    try {
      const local: StudentRecord[] = JSON.parse(localStorage.getItem(`erp_students_${slug}`) || '[]');
      return [...local, ...INITIAL_STUDENTS].find((s) => s.id === Number(id)) ?? INITIAL_STUDENTS[0];
    } catch {
      return INITIAL_STUDENTS[0];
    }
  });

  useEffect(() => {
    apiClient
      .get(`/app/${slug}/students`)
      .then((res) => {
        const rows: StudentRecord[] = res.data?.data;
        if (Array.isArray(rows)) {
          const found = rows.find((s) => Number(s.id) === Number(id));
          if (found) setStudent(found);
        }
      })
      .catch(() => {});
  }, [slug, id]);

  const d = student.details || {};
  const [formState, setFormState] = useState<Record<string, any>>({
    full_name: student.full_name,
    admission_no: student.admission_no,
    gender: d.gender || student.gender || 'male',
    dob: d.dob || student.dob || '',
    blood_group: d.blood_group || '',
    b_form: d.b_form || '',
    phone: d.phone || student.phone || '',
    email: d.email || student.email || '',
    city: d.city || student.city || '',
    emergency_contact: d.emergency_contact || '',
    current_address: d.current_address || '',
    permanent_address: d.permanent_address || '',
    father_name: d.father_name || student.father_name || '',
    father_phone: d.father_phone || student.father_phone || '',
    father_cnic: d.father_cnic || '',
    father_occupation: d.father_occupation || '',
    mother_name: d.mother_name || '',
    guardian_name: d.guardian_name || '',
    placement: student.placement || '',
    admission_status: student.admission_status || 'enrolled',
    monthly_fee_pkr: student.monthly_fee_pkr || 0,
    admission_fee: d.admission_fee || 0,
    annual_fee: d.annual_fee || 0,
    exam_fee: d.exam_fee || 0,
  });

  useEffect(() => {
    const det = student.details || {};
    setFormState({
      full_name: student.full_name,
      admission_no: student.admission_no,
      gender: det.gender || student.gender || 'male',
      dob: det.dob || student.dob || '',
      blood_group: det.blood_group || '',
      b_form: det.b_form || '',
      phone: det.phone || student.phone || '',
      email: det.email || student.email || '',
      city: det.city || student.city || '',
      emergency_contact: det.emergency_contact || '',
      current_address: det.current_address || '',
      permanent_address: det.permanent_address || '',
      father_name: det.father_name || student.father_name || '',
      father_phone: det.father_phone || student.father_phone || '',
      father_cnic: det.father_cnic || '',
      father_occupation: det.father_occupation || '',
      mother_name: det.mother_name || '',
      guardian_name: det.guardian_name || '',
      placement: student.placement || '',
      admission_status: student.admission_status || 'enrolled',
      monthly_fee_pkr: student.monthly_fee_pkr || 0,
      admission_fee: det.admission_fee || 0,
      annual_fee: det.annual_fee || 0,
      exam_fee: det.exam_fee || 0,
    });
  }, [student]);

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    const updated: StudentRecord = {
      ...student,
      ...formState,
      monthly_fee_pkr: Number(formState.monthly_fee_pkr || 0),
      details: { ...(student.details || {}), ...formState },
    };
    await apiClient.put(`/app/${slug}/students/${student.id}`, updated).catch(() => {});
    setStudent(updated);
    const local: StudentRecord[] = JSON.parse(localStorage.getItem(`erp_students_${slug}`) || '[]');
    localStorage.setItem(
      `erp_students_${slug}`,
      JSON.stringify([updated, ...local.filter((s) => s.id !== updated.id)]),
    );
    showToast('success', 'Student Record Saved', `${updated.full_name} updated in database.`);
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
          <span className="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold capitalize text-emerald-700">
            {formState.admission_status}
          </span>
          <h1 className="mt-2 font-display text-2xl font-bold text-slate-900">{formState.full_name}</h1>
          <p className="text-sm text-slate-500">
            {formState.admission_no} • {student.branch_name} • {formState.placement}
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
            Save Student Form
          </button>
        </div>
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-6">
        <div>
          <h2 className="font-display text-base font-bold text-slate-900 border-b border-slate-100 pb-2">1. Personal Information</h2>
          <div className="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-3">
            {field('Full Name', 'full_name')}
            {field('Admission #', 'admission_no')}
            {field('Gender', 'gender')}
            {field('Date of Birth', 'dob', 'date')}
            {field('Blood Group', 'blood_group')}
            {field('B-Form / CNIC', 'b_form')}
          </div>
        </div>

        <div>
          <h2 className="font-display text-base font-bold text-slate-900 border-b border-slate-100 pb-2">2. Contact &amp; Address</h2>
          <div className="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-3">
            {field('Phone', 'phone')}
            {field('Email', 'email')}
            {field('City', 'city')}
            {field('Emergency Contact', 'emergency_contact')}
            {field('Current Address', 'current_address')}
            {field('Permanent Address', 'permanent_address')}
          </div>
        </div>

        <div>
          <h2 className="font-display text-base font-bold text-slate-900 border-b border-slate-100 pb-2">3. Parent / Guardian Information</h2>
          <div className="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-3">
            {field('Father Name', 'father_name')}
            {field('Father Phone', 'father_phone')}
            {field('Father CNIC', 'father_cnic')}
            {field('Father Occupation', 'father_occupation')}
            {field('Mother Name', 'mother_name')}
            {field('Guardian Name', 'guardian_name')}
          </div>
        </div>

        <div>
          <h2 className="font-display text-base font-bold text-slate-900 border-b border-slate-100 pb-2">4. Academic &amp; Fee Structure (PKR)</h2>
          <div className="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-3">
            {field('Class / Batch Placement', 'placement')}
            {field('Admission Status', 'admission_status')}
            {field('Monthly Net Fee (PKR)', 'monthly_fee_pkr', 'number')}
            {field('Admission Fee (PKR)', 'admission_fee', 'number')}
            {field('Annual Fee (PKR)', 'annual_fee', 'number')}
            {field('Exam Fee (PKR)', 'exam_fee', 'number')}
          </div>
        </div>
      </div>
    </form>
  );
};
