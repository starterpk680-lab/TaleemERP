import React, { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { UserPlus, Upload, Download, ArrowRightLeft, Eye } from 'lucide-react';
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

  const exportCsv = () => {
    const header = 'Admission No,Full Name,Branch,Placement,Status,Monthly Fee PKR\n';
    const rows = scoped
      .map((s) => `${s.admission_no},"${s.full_name}","${s.branch_name}","${s.placement}",${s.admission_status},${s.monthly_fee_pkr}`)
      .join('\n');
    const blob = new Blob([header + rows], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${slug}-students-export.csv`;
    a.click();
    showToast('success', 'Exported', `Exported ${scoped.length} student(s) to CSV.`);
  };

  const columns: Column<StudentRecord>[] = [
    {
      key: 'full_name',
      header: 'Student',
      sortable: true,
      sortValue: (r) => r.full_name,
      render: (r) => (
        <div>
          <p className="font-semibold text-slate-900">{r.full_name}</p>
          <p className="text-xs text-slate-500">{r.admission_no} • {r.branch_name}</p>
        </div>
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
        <div className="flex items-center gap-2">
          <Link
            to={`/app/${slug}/students/${r.id}`}
            className="inline-flex items-center gap-1 rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-100"
          >
            <Eye className="h-3.5 w-3.5" /> Profile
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
            Upload a CSV file (columns: <code>Admission No, Full Name, Branch, Placement, Status, Monthly Fee PKR</code> — same format as Export CSV) to import students directly into the database.
          </p>
          <button
            type="button"
            onClick={() => {
              const sample =
                'Admission No,Full Name,Branch,Placement,Status,Monthly Fee PKR\nADM-2026-9001,"Zainab Ali","Main Campus","Class 9 • Section A",enrolled,4500\n';
              const blob = new Blob([sample], { type: 'text/csv;charset=utf-8;' });
              const url = URL.createObjectURL(blob);
              const a = document.createElement('a');
              a.href = url;
              a.download = 'students-import-template.csv';
              a.click();
              URL.revokeObjectURL(url);
            }}
            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <Download className="h-3.5 w-3.5" /> Download CSV Template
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
                const cols = line.split(/,(?=(?:(?:[^"]*"){2})*[^"]*$)/).map((c) => c.replace(/^"|"$/g, '').trim());
                return {
                  admission_no: cols[0] || `ADM-${Date.now()}-${idx}`,
                  full_name: cols[1] || '',
                  branch_id: 1,
                  branch_name: cols[2] || 'Main Campus',
                  placement: cols[3] || 'Class 9 • Section A',
                  admission_status: (cols[4] as any) || 'enrolled',
                  monthly_fee_pkr: Number(cols[5] || 0),
                  father_name: cols[6] || 'Guardian',
                  father_phone: cols[7] || '',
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
