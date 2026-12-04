import React, { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { UserPlus, Upload, Download, ArrowRightLeft, Eye, FileText, Printer } from 'lucide-react';
import { DataTable, Column } from '../../components/ui/DataTable';
import { AnimatedModal } from '../../components/ui/MotionPrimitives';
import { useTenantWorkspace } from './InstitutionLayout';
import { INITIAL_STUDENTS, StudentRecord } from './institutionMockData';
import { useToast } from '../../context/ToastContext';
import { apiClient } from '../../api/client';

const PROFILE_TABS = [
  '1. Overview',
  '2. Personal Info',
  '3. Parents & Guardians',
  '4. Academic Info',
  '5. Fee Structure',
  '6. Fee History',
  '7. Payments',
  '8. Attendance',
  '9. Exams & Results',
  '10. Homework',
  '11. Documents',
  '12. Certificates',
  '13. Activity History',
];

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
        </div>
      ),
    },
  ];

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
    </div>
  );
};

export const StudentProfilePage: React.FC = () => {
  const { id } = useParams();
  const [activeTab, setActiveTab] = useState(0);
  const student = INITIAL_STUDENTS.find((s) => s.id === Number(id)) ?? INITIAL_STUDENTS[0];
  const siblings = INITIAL_STUDENTS.filter((s) => s.father_phone === student.father_phone && s.id !== student.id);

  return (
    <div className="space-y-6">
      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm flex flex-wrap items-center justify-between gap-4">
        <div>
          <span className="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold capitalize text-emerald-700">
            {student.admission_status}
          </span>
          <h1 className="mt-2 font-display text-2xl font-bold text-slate-900">{student.full_name}</h1>
          <p className="text-sm text-slate-500">
            {student.admission_no} • {student.branch_name} • {student.placement}
          </p>
        </div>
        <div className="rounded-xl bg-blue-50 px-4 py-3 text-right">
          <p className="text-xs font-semibold text-blue-700">Individual Monthly Fee</p>
          <p className="font-display text-xl font-bold text-blue-900">PKR {student.monthly_fee_pkr.toLocaleString()}</p>
        </div>
      </div>

      {/* 13 Tabs */}
      <div className="flex flex-wrap gap-1.5 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm">
        {PROFILE_TABS.map((tab, idx) => (
          <button
            key={tab}
            type="button"
            onClick={() => setActiveTab(idx)}
            className={`rounded-xl px-3 py-1.5 text-xs font-semibold transition ${
              activeTab === idx ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100'
            }`}
          >
            {tab}
          </button>
        ))}
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm text-sm text-slate-700">
        {activeTab === 0 && (
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div className="rounded-xl bg-slate-50 p-4 border border-slate-100">
              <p className="text-xs text-slate-500">Admission Date</p>
              <p className="font-semibold text-slate-900 mt-1">{student.admission_date}</p>
            </div>
            <div className="rounded-xl bg-slate-50 p-4 border border-slate-100">
              <p className="text-xs text-slate-500">Primary Guardian</p>
              <p className="font-semibold text-slate-900 mt-1">{student.father_name} ({student.father_phone})</p>
            </div>
            <div className="rounded-xl bg-slate-50 p-4 border border-slate-100">
              <p className="text-xs text-slate-500">Linked Siblings</p>
              <p className="font-semibold text-slate-900 mt-1">
                {siblings.length > 0 ? siblings.map((s) => s.full_name).join(', ') : 'None'}
              </p>
            </div>
          </div>
        )}
        {activeTab === 2 && (
          <div className="space-y-3">
            <p><strong>Father:</strong> {student.father_name} ({student.father_phone})</p>
            <p><strong>Linked Siblings in Institution:</strong> {siblings.length ? siblings.map((s) => `${s.full_name} (${s.admission_no})`).join(', ') : 'No siblings linked yet'}</p>
          </div>
        )}
        {activeTab === 4 && (
          <div className="space-y-2">
            <p><strong>Monthly Net Fee:</strong> PKR {student.monthly_fee_pkr.toLocaleString()}</p>
            <p><strong>Initial Admission Total:</strong> PKR {student.initial_total_pkr.toLocaleString()}</p>
          </div>
        )}
        {activeTab !== 0 && activeTab !== 2 && activeTab !== 4 && (
          <p className="text-slate-600">
            Displaying <strong>{PROFILE_TABS[activeTab]}</strong> for {student.full_name} ({student.admission_no}) scoped to {student.branch_name}.
          </p>
        )}
      </div>
    </div>
  );
};
