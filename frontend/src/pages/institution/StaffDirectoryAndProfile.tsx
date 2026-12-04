import React, { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { UserCheck, Eye, RefreshCw } from 'lucide-react';
import { DataTable, Column } from '../../components/ui/DataTable';
import { AnimatedModal } from '../../components/ui/MotionPrimitives';
import { useTenantWorkspace } from './InstitutionLayout';
import { EmployeeRecord, INITIAL_EMPLOYEES } from './institutionMockData';
import { useToast } from '../../context/ToastContext';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

const EMPLOYEE_PROFILE_TABS = [
  '1. Overview',
  '2. Personal Details',
  '3. Employment Details',
  '4. Qualifications',
  '5. Salary Structure',
  '6. Salary History',
  '7. Attendance',
  '8. Leave Records',
  '9. Payroll',
  '10. Advances & Loans',
  '11. Documents',
  '12. Activity History',
];

export const StaffDirectoryPage: React.FC = () => {
  const { slug, activeBranchId } = useTenantWorkspace();
  const { showToast } = useToast();
  const [employees, setEmployees] = useLiveModuleState<EmployeeRecord[]>(`tenant:${slug}`, 'staff', INITIAL_EMPLOYEES);
  const [categoryFilter, setCategoryFilter] = useState('all');
  const [lifecycleTarget, setLifecycleTarget] = useState<EmployeeRecord | null>(null);
  const [nextStatus, setNextStatus] = useState<EmployeeRecord['lifecycle_status']>('confirmation');

  const scoped = employees.filter((e) => {
    if (activeBranchId !== 'all' && e.branch_id !== activeBranchId) return false;
    if (categoryFilter !== 'all' && e.category !== categoryFilter) return false;
    return true;
  });

  const columns: Column<EmployeeRecord>[] = [
    {
      key: 'full_name',
      header: 'Employee',
      sortable: true,
      sortValue: (r) => r.full_name,
      render: (r) => (
        <div>
          <p className="font-semibold text-slate-900">{r.full_name}</p>
          <p className="text-xs text-slate-500">{r.employee_code} • {r.branch_name}</p>
        </div>
      ),
    },
    { key: 'designation', header: 'Designation', render: (r) => <span>{r.designation} ({r.category})</span> },
    { key: 'net_salary_pkr', header: 'Net Salary', sortable: true, sortValue: (r) => r.net_salary_pkr, render: (r) => <span className="font-semibold">PKR {r.net_salary_pkr.toLocaleString()}</span> },
    {
      key: 'lifecycle_status',
      header: 'Lifecycle',
      render: (r) => (
        <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold capitalize text-blue-700">
          {r.lifecycle_status}
        </span>
      ),
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (r) => (
        <div className="flex items-center gap-2">
          <Link to={`/app/${slug}/staff/${r.id}`} className="inline-flex items-center gap-1 rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
            <Eye className="h-3.5 w-3.5" /> 12-Tab Profile
          </Link>
          <button
            type="button"
            onClick={() => {
              setLifecycleTarget(r);
              setNextStatus(r.lifecycle_status);
            }}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700"
          >
            <RefreshCw className="h-3.5 w-3.5" /> Lifecycle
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
          <p className="text-sm text-slate-500">Manage teaching and non-teaching staff, lifecycle statuses, and salary agreements.</p>
        </div>
        <Link to={`/app/${slug}/staff/register`} className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white">
          <UserCheck className="h-4 w-4" /> Onboard Employee
        </Link>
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
              onClick={() => {
                setEmployees((prev) => prev.map((e) => (e.id === lifecycleTarget.id ? { ...e, lifecycle_status: nextStatus } : e)));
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
    </div>
  );
};

export const EmployeeProfilePage: React.FC = () => {
  const { id } = useParams();
  const { showToast } = useToast();
  const employee = INITIAL_EMPLOYEES.find((e) => e.id === Number(id)) ?? INITIAL_EMPLOYEES[0];
  const [activeTab, setActiveTab] = useState(0);
  const [salaryHistory, setSalaryHistory] = useState([
    { effective_from: employee.joining_date, gross: employee.gross_salary_pkr, net: employee.net_salary_pkr, reason: 'Initial Agreement', is_current: true },
  ]);
  const [reviseOpen, setReviseOpen] = useState(false);
  const [newBasic, setNewBasic] = useState(employee.basic_salary_pkr + 5000);
  const [reason, setReason] = useState('Annual Increment');

  return (
    <div className="space-y-6">
      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm flex flex-wrap items-center justify-between gap-4">
        <div>
          <span className="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold capitalize text-blue-700">
            {employee.lifecycle_status}
          </span>
          <h1 className="mt-2 font-display text-2xl font-bold text-slate-900">{employee.full_name}</h1>
          <p className="text-sm text-slate-500">
            {employee.employee_code} • {employee.designation} • {employee.branch_name}
          </p>
        </div>
        <div className="flex items-center gap-3">
          <div className="rounded-xl bg-emerald-50 px-4 py-3 text-right">
            <p className="text-xs font-semibold text-emerald-700">Current Net Salary</p>
            <p className="font-display text-xl font-bold text-emerald-900">
              PKR {salaryHistory[0].net.toLocaleString()}
            </p>
          </div>
          <button type="button" onClick={() => setReviseOpen(true)} className="rounded-xl bg-blue-600 px-4 py-2.5 text-xs font-semibold text-white">
            Revise Salary
          </button>
        </div>
      </div>

      <div className="flex flex-wrap gap-1.5 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm">
        {EMPLOYEE_PROFILE_TABS.map((tab, idx) => (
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
        {activeTab === 5 ? (
          <div className="space-y-3">
            <h3 className="font-display text-base font-bold text-slate-900">Immutable Salary Revision History</h3>
            {salaryHistory.map((h, i) => (
              <div key={i} className="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 p-3">
                <div>
                  <p className="font-semibold text-slate-900">{h.reason}</p>
                  <p className="text-xs text-slate-500">Effective From: {h.effective_from}</p>
                </div>
                <div className="text-right">
                  <p className="font-bold text-emerald-700">Net: PKR {h.net.toLocaleString()}</p>
                  <span className="text-[11px] text-slate-500">{h.is_current ? 'Current Active' : 'Historical'}</span>
                </div>
              </div>
            ))}
          </div>
        ) : (
          <p>
            Displaying <strong>{EMPLOYEE_PROFILE_TABS[activeTab]}</strong> for {employee.full_name} ({employee.employee_code}).
          </p>
        )}
      </div>

      <AnimatedModal open={reviseOpen} onClose={() => setReviseOpen(false)} title="Create Salary Revision (Preserves History)">
        <div className="space-y-4 text-sm">
          <div>
            <label className="block text-xs font-semibold text-slate-700">New Net Salary (PKR)</label>
            <input type="number" value={newBasic} onChange={(e) => setNewBasic(Number(e.target.value))} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700">Revision Reason</label>
            <input value={reason} onChange={(e) => setReason(e.target.value)} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
          </div>
          <button
            type="button"
            onClick={() => {
              setSalaryHistory((prev) => [
                { effective_from: new Date().toISOString().slice(0, 10), gross: newBasic + 5000, net: newBasic, reason, is_current: true },
                ...prev.map((x) => ({ ...x, is_current: false })),
              ]);
              showToast('success', 'Salary Revised', 'New salary agreement added; historical record preserved.');
              setReviseOpen(false);
              setActiveTab(5);
            }}
            className="w-full rounded-xl bg-blue-600 py-2.5 font-semibold text-white"
          >
            Save Salary Revision
          </button>
        </div>
      </AnimatedModal>
    </div>
  );
};
